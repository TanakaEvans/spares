<?php

namespace App\Services;

use App\Models\CustomerVehicle;
use App\Models\EngineCode;
use App\Models\Part;
use App\Models\PartFitment;
use App\Models\SerialNumber;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Support\LicenceDisc;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Numbers that belong to a car and not to a part: VIN, number plate, engine number, frame number, a scanned
 * licence disc. In every part search (Part::narrow) they are read as the car they stand for, so that
 * "AHTFR22G806012345 brake pad" finds brake pads for that car. Spec 8.4, "Search by any number".
 *
 * A number that a part has is always the part. What is only worked out from the number, and not written down
 * with a car of ours, is said so ("sure" is false): the counter must check it.
 */
class CarNumbers
{
    private const VIN = 17;

    /** A plate or a VIN is sometimes typed with spaces: so many words may be one number. */
    private const TOGETHER = 5;

    private const WORDS = 10;

    /**
     * @param  bool  $ours  look at the cars of our customers too; never for somebody from outside (portal, API)
     * @return array{asked:list<array<string,bool>>, engines?:list<string>, fits:?array{make:int,model:?int,variant:?int,year:?int}, found:?array}
     *                                                                                                                                             asked: the words that are left to look for; fits: only parts for this car;
     *                                                                                                                                             found: what the number was, for the screen
     */
    public function read(string $term, bool $ours = true): array
    {
        $nothing = ['asked' => Part::wordsOf($term), 'fits' => null, 'found' => null];
        if (! preg_match('/\d/', $term) || mb_strlen(trim($term)) < 4) {
            return $nothing;
        }
        if (substr_count($term, '%') >= 9 && ($disc = LicenceDisc::read($term))) {
            return $this->disc($disc, $ours);
        }
        $words = array_slice(preg_split('/\s+/', trim($term), -1, PREG_SPLIT_NO_EMPTY), 0, self::WORDS);
        $tries = $this->tries($words);
        if ($tries === []) {
            return $nothing;
        }

        return ($ours ? $this->ourCar($tries) : null)
            ?? $this->vin($tries, $ours, whole: true)
            ?? $this->frame($tries)
            ?? $this->engine($tries)
            ?? $this->vin($tries, $ours, whole: false)
            ?? ($ours ? $this->serial($tries) : null)
            ?? $nothing;
    }

    /** The model a licence disc names: "HILUX 2.8 GD-6" is a Hilux. */
    public static function named(string $make, string $model): array
    {
        $of = VehicleMake::whereRaw('UPPER(name) = ?', [strtoupper(trim($make))])->first();
        $is = $of ? VehicleModel::where('make_id', $of->id)->get(['id', 'name'])
            ->filter(fn ($m) => str_starts_with(strtoupper($model).' ', strtoupper($m->name).' '))->sortByDesc(fn ($m) => strlen($m->name))->first() : null;

        return [$of, $is];
    }

    /** @return list<array{n:string, words:list<string>, rest:string}> each word, and words side by side, as one number; longest first */
    private function tries(array $words): array
    {
        $tries = [];
        for ($size = min(self::TOGETHER, count($words)); $size > 0; $size--) {
            for ($i = 0; $i + $size <= count($words); $i++) {
                $these = array_slice($words, $i, $size);
                $n = LicenceDisc::plain(implode('', $these));
                if (strlen($n) >= 4 && strlen($n) <= 20 && preg_match('/\d/', $n)) {
                    $tries[] = ['n' => $n, 'words' => $these, 'rest' => implode(' ', [...array_slice($words, 0, $i), ...array_slice($words, $i + $size)])];
                }
            }
        }

        return $tries;
    }

    /** A car we know: by its VIN (or the last part of it), its plate, or the engine number written down with it. */
    private function ourCar(array $tries): ?array
    {
        $numbers = array_values(array_unique(array_column($tries, 'n')));
        $plain = fn (string $column) => "REPLACE(REPLACE(UPPER({$column}), ' ', ''), '-', '')";
        $marks = implode(',', array_fill(0, count($numbers), '?'));
        $ends = array_filter($numbers, fn ($n) => strlen($n) < self::VIN && preg_match('/\d{5}$/', $n) && strlen($n) >= 6);
        $cars = CustomerVehicle::with('make:id,name', 'model:id,name')->where('is_active', true)
            ->where(function ($q) use ($plain, $marks, $numbers, $ends) {
                $q->whereRaw("{$plain('registration')} IN ({$marks})", $numbers)->orWhereIn('vin', $numbers)->orWhereRaw("{$plain('engine_code')} IN ({$marks})", $numbers);
                foreach ($ends as $end) {
                    $q->orWhere('vin', 'like', '%'.$end);
                }
            })->latest('id')->limit(50)->get();
        if ($cars->isEmpty()) {
            return null;
        }
        foreach ($tries as $try) {
            $n = $try['n'];
            $vin = $cars->first(fn ($c) => strtoupper((string) $c->vin) === $n);
            $plate = $cars->first(fn ($c) => LicenceDisc::plain($c->registration) === $n);
            // An engine code alone ("2KD-FTV") is on many cars; an engine number is on one.
            $engine = preg_match('/\d{5}/', $n) ? $cars->filter(fn ($c) => LicenceDisc::plain((string) $c->engine_code) === $n) : collect();
            $end = in_array($n, $ends, true) ? $cars->filter(fn ($c) => str_ends_with(strtoupper((string) $c->vin), $n)) : collect();
            [$car, $kind] = match (true) {
                $vin !== null => [$vin, 'VIN'],
                $plate !== null => [$plate, 'Number plate'],
                $engine->count() === 1 => [$engine->first(), 'Engine number'],
                $end->count() === 1 => [$end->first(), 'End of the VIN'],
                default => [null, ''],
            };
            if ($car && $car->make_id && ($kind === 'VIN' || ! $this->isPart($n))) {
                return $this->forCar($car, $kind, $try['rest']);
            }
        }

        return null;
    }

    private function forCar(CustomerVehicle $car, string $kind, string $rest): array
    {
        $name = trim("{$car->make?->name} {$car->model?->name} {$car->year}");

        return $this->answer($rest, null, ['make' => $car->make_id, 'model' => $car->model_id, 'variant' => $car->variant_id, 'year' => $car->year], [
            'kind' => $kind, 'says' => "{$name}, number plate {$car->registration}.".($car->model_id ? '' : ' Its model is not written down.'),
            'sure' => $car->model_id !== null, 'car' => ['id' => $car->id, 'registration' => $car->registration],
            'models' => $car->model_id ? [] : $this->models($car->make, $rest),
        ]);
    }

    /** A VIN of a car we do not know: the first letters are the maker. More is not in it for most makers. */
    private function vin(array $tries, bool $ours, bool $whole): ?array
    {
        foreach ($tries as $try) {
            $long = strlen($try['n']);
            $one = count($try['words']) === 1;
            $vin = strtr($try['n'], ['I' => '1', 'O' => '0', 'Q' => '0']); // these letters are never in a VIN
            if ($whole !== ($long === self::VIN) || $long < 11 || $long > 19 || ! preg_match('/[A-Z]/', $vin) || ! preg_match('/\d{4}$/', $vin)) {
                continue;
            }
            [$code, $country] = $this->maker($vin);
            if (! $code && ! ($one && $long === self::VIN)) {
                continue;
            }
            if ($long !== self::VIN && $this->isPart($try['n'])) {
                continue;
            }
            $make = $code ? VehicleMake::where('code', $code)->first() : null;
            if (! $make) {
                return $this->answer($try['rest'], null, null, ['kind' => 'VIN', 'sure' => false, 'models' => [],
                    'says' => 'This number does not tell us which car it is. Type the car and the part, for example "hilux brake pad".']);
            }
            $length = $long === self::VIN ? '' : " A full VIN has 17 characters, this one has {$long}.";

            if ($ours && $long === self::VIN && ($like = $this->sameKind($vin))) {
                return $this->answer($try['rest'], null, ['make' => $like->make_id, 'model' => $like->model_id, 'variant' => null, 'year' => null], [
                    'kind' => 'VIN', 'sure' => false, 'models' => [],
                    'says' => trim("{$like->make?->name} {$like->model?->name}").'. A car on our list has a VIN that starts the same. Check the car before you sell.',
                ]);
            }
            // Mercedes-Benz writes the series in it: WDB203... is a W203.
            if ($code === 'MB' && preg_match('/^.{3}(\d{3})/', $vin, $m) && DB::table('part_terms')->where('term', "w{$m[1]}")->exists()) {
                return $this->answer($try['rest'], ["w{$m[1]}" => true], null, ['kind' => 'VIN', 'sure' => false, 'models' => [],
                    'says' => "{$make->name} W{$m[1]}, read from the VIN. Check the car before you sell.{$length}"]);
            }

            return $this->answer($try['rest'], Part::wordsOf($make->name)[0], null, ['kind' => 'VIN', 'sure' => false, 'models' => $this->models($make, $try['rest']),
                'says' => "{$make->name}, built in {$country}. The VIN does not tell us the model: choose it.{$length}"]);
        }

        return null;
    }

    /** @return array{?string, string} code of the make, and the country it was built in */
    private function maker(string $vin): array
    {
        $file = fopen(database_path('data/vin_makers.csv'), 'r');
        try {
            while (($row = fgetcsv($file, null, ',', '"', '')) !== false) {
                if ($row[0] === substr($vin, 0, 3)) {
                    return [$row[1], $row[2]];
                }
            }
        } finally {
            fclose($file);
        }

        return [null, ''];
    }

    /** The first eight characters say maker and type. When all our cars that start so are one model, this is one too. */
    private function sameKind(string $vin): ?CustomerVehicle
    {
        $like = CustomerVehicle::with('make:id,name', 'model:id,name')->where('vin', 'like', substr($vin, 0, 8).'%')->whereNotNull('model_id')->whereNotNull('make_id')->limit(50)->get();

        return $like->unique('model_id')->count() === 1 ? $like->first() : null;
    }

    /** Cars built for Japan have a frame number: KDJ120-0012345 is a KDJ120. */
    private function frame(array $tries): ?array
    {
        foreach ($tries as $try) {
            if (count($try['words']) > 2 || ! preg_match('/^([A-Z]{1,5}\d{1,3}[A-Z]{0,2})[\s-]?\d{7}$/', strtoupper(implode(' ', $try['words'])), $m) || $this->isPart($try['n'])) {
                continue;
            }
            $of = PartFitment::with('make:id,name', 'model:id,name')->where('notes', 'like', "Chassis {$m[1]}%")->first();
            if ($of) {
                return $this->answer($try['rest'], [$m[1] => false], null, ['kind' => 'Frame number', 'sure' => false, 'models' => [],
                    'says' => trim("{$of->make?->name} {$of->model?->name}")." {$m[1]}, read from the number. Check the car before you sell."]);
            }
        }

        return null;
    }

    /** An engine number is the engine code with a serial number behind it: 1KD-7654321, G4FCAU123456, HR16 123456. */
    private function engine(array $tries): ?array
    {
        $tries = array_filter($tries, fn ($t) => count($t['words']) < 3 && preg_match('/^(?=.*[A-Z]).+\d{5}[A-Z]?$/', $t['n']));
        if ($tries === []) {
            return null;
        }
        $codes = EngineCode::pluck('code')->map(fn ($c) => ['name' => $c, 'full' => LicenceDisc::plain($c), 'short' => LicenceDisc::plain(explode('-', $c)[0])]);
        foreach ($tries as $try) {
            $typed = preg_split('/[^A-Z0-9]+/', strtoupper(implode(' ', $try['words'])), -1, PREG_SPLIT_NO_EMPTY);
            $best = '';
            foreach ($codes->flatMap(fn ($c) => [$c['full'], $c['short']])->unique() as $start) {
                // "2L" and "FE" are only an engine when the serial number stands apart from it.
                $apart = count($typed) > 1 && $typed[0] === $start;
                if (strlen($start) > strlen($best) && str_starts_with($try['n'], $start) && ($apart || strlen($start) > 2) && preg_match('/^[A-Z]{0,2}\d{5,8}[A-Z]?$/', substr($try['n'], strlen($start)))) {
                    $best = $start;
                }
            }
            $is = $codes->filter(fn ($c) => $best !== '' && in_array($best, [$c['full'], $c['short']], true));
            if ($is->isEmpty() && count($typed) === 2 && strlen($typed[0]) > 2 && preg_match('/^\d{5,8}[A-Z]?$/', $typed[1])) {
                $is = $codes->filter(fn ($c) => str_starts_with($c['full'], $typed[0])); // Nissan leaves the end away: HR16 for HR16DE
            }
            // "1KD 90915": the second word may be the beginning of a part number.
            if ($is->isEmpty() || $this->isPart($try['n']) || (count($try['words']) === 2 && $this->isPart(LicenceDisc::plain($try['words'][1])))) {
                continue;
            }
            $words = $is->flatMap(fn ($c) => [$c['full'], $c['short']])->unique()->mapWithKeys(fn ($w) => [strtolower($w) => true])->all();

            return ['engines' => $is->flatMap(fn ($c) => [$c['name'], explode('-', $c['name'])[0]])->unique()->values()->all()] + $this->answer($try['rest'], $words, null, [
                'kind' => 'Engine number', 'sure' => false, 'models' => [], 'engines' => $is->pluck('name')->values()->all(),
                'says' => 'Engine '.$is->pluck('name')->take(4)->implode(' or ').'. These are parts that name this engine.',
            ]);
        }

        return null;
    }

    /** The serial number of one thing on the shelf, or one we sold. */
    private function serial(array $tries): ?array
    {
        $words = collect($tries)->filter(fn ($t) => count($t['words']) === 1)->keyBy(fn ($t) => strtoupper($t['words'][0]));
        $row = $words->isEmpty() ? null : SerialNumber::with('part:id,part_number')->whereIn('serial', $words->flatMap(fn ($t, $w) => [$t['words'][0], $w])->unique()->all())->latest('id')->first();
        $try = $row ? $words->get(strtoupper($row->serial)) : null;
        if (! $try || ! $row->part || $this->isPart($try['n'])) {
            return null;
        }

        return $this->answer($try['rest'], [$row->part->part_number => false], null, ['kind' => 'Serial number', 'sure' => true, 'models' => [], 'says' => "This serial number belongs to part {$row->part->part_number}."]);
    }

    private function disc(array $disc, bool $ours): array
    {
        $tries = array_values(array_filter([$disc['vin'], $disc['registration']], fn ($n) => strlen(LicenceDisc::plain($n)) >= 4));
        $car = $ours ? $this->ourCar(array_map(fn ($n) => ['n' => LicenceDisc::plain($n), 'words' => [$n], 'rest' => ''], $tries)) : null;
        if ($car) {
            return $car;
        }
        [$make, $model] = self::named($disc['make'], $disc['model']);
        $on = trim("{$disc['make']} {$disc['model']}");
        if (! $make) {
            return $this->answer('', null, null, ['kind' => 'Licence disc', 'sure' => false, 'models' => [], 'says' => "{$on}. We have no parts list for this make."]);
        }

        return $this->answer('', null, ['make' => $make->id, 'model' => $model?->id, 'variant' => null, 'year' => null], ['kind' => 'Licence disc', 'sure' => $model !== null,
            'says' => "{$on}.".($model ? '' : ' Choose the model.'), 'models' => $model ? [] : $this->models($make, '')]);
    }

    /** Is this the number of a part, or the beginning of one? */
    private function isPart(string $n): bool
    {
        return DB::table('part_terms')->where('term', 'like', strtolower($n).'%')->exists();
    }

    /** The models of a make to choose from, as far as we have parts for them. */
    private function models(?VehicleMake $make, string $rest): Collection
    {
        if (! $make) {
            return collect();
        }

        // Our own list of cars on the road here was loaded first, so the lowest numbers are the usual ones.
        return VehicleModel::where('make_id', $make->id)->where('is_active', true)->whereIn('id', PartFitment::where('make_id', $make->id)->whereNotNull('model_id')->select('model_id'))
            ->orderBy('id')->limit(20)->get(['id', 'name'])->sortBy('name')->values()->map(fn ($m) => ['id' => $m->id, 'make_id' => $make->id, 'name' => $m->name, 'search' => trim("{$make->name} {$m->name} {$rest}")]);
    }

    /** @param  array<string,bool>|null  $instead  what to look for in place of the number */
    private function answer(string $rest, ?array $instead, ?array $fits, array $found): array
    {
        $asked = $rest === '' ? [] : Part::wordsOf($rest);

        return ['asked' => $instead ? [$instead, ...$asked] : $asked, 'fits' => $fits, 'found' => $found + ['rest' => $rest]];
    }
}
