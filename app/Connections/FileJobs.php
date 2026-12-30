<?php

namespace App\Connections;

use App\Exceptions\ConnectionRefusedException;
use App\Exceptions\DomainException;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\DataImport;
use App\Models\FileJob;
use App\Models\FileRun;
use App\Models\Part;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Models\User;
use App\Services\BranchContext;
use App\Services\CsvImportService;
use App\Services\DataLoads;
use App\Services\FeatureService;
use App\Services\NotificationRouterService;
use App\Services\PricingService;
use Generator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/** Files that go out and come in by themselves (10.16). Files hold what the API holds: never what something cost. */
class FileJobs
{
    /** What => [words, the permission its person must have] */
    public const OUT = ['parts' => ['Parts and selling prices', 'inventory.parts.index'], 'stock' => ['How many there are', 'inventory.stock.index'], 'customers' => ['Customers', 'customers.index'], 'invoices' => ['Invoices and returns of yesterday', 'sales.invoices.index']];

    public const IN = ['parts' => ['Parts', 'imports.store'], 'suppliers' => ['Suppliers', 'imports.store'], 'customers' => ['Customers', 'imports.store']];

    public function __construct(private readonly Reach $reach, private readonly CsvImportService $csv, private readonly DataLoads $loads) {}

    public static function may(User $user, string $direction, string $what): bool
    {
        $needs = ($direction === 'in' ? self::IN : self::OUT)[$what][1] ?? null;

        return $needs !== null && $user->mayUse($needs);
    }

    /** Everything that is due now. */
    public function work(): int
    {
        if (! app(FeatureService::class)->enabled('business.connections')) {
            return 0;
        }
        $n = 0;
        foreach (FileJob::where('is_active', true)->where('next_at', '<=', now())->with('user')->orderBy('next_at')->get() as $job) {
            $this->run($job);
            $n++;
        }

        return $n;
    }

    public function next(FileJob $job): Carbon
    {
        if ($job->every === 'hour') {
            return now()->addHour()->startOfHour();
        }
        $at = today()->setTimeFromTimeString($job->at);

        return $at->isFuture() ? $at : $at->addDay();
    }

    public function run(FileJob $job): FileRun
    {
        $job->update(['next_at' => $this->next($job)]); // first: a run that dies is not started again every minute
        $before = Auth::user();
        try {
            if ($job->user?->status !== 'active' || ! self::may($job->user, $job->direction, $job->what)) {
                throw new ConnectionRefusedException('Whoever made this may not do it any more.');
            }
            Auth::setUser($job->user);
            app(BranchContext::class)->forget();
            $answer = $job->direction === 'out' ? $this->out($job) : $this->in($job);
        } catch (Throwable $e) {
            $answer = ['status' => 'failed', 'words' => $e instanceof DomainException ? $e->userMessage() : 'It stopped because of a fault.'];
            Log::error('connections.file_failed', ['job' => $job->id, 'error' => $e->getMessage()]);
        } finally {
            $before ? Auth::setUser($before) : Auth::forgetUser();
            app(BranchContext::class)->forget();
        }
        $last = $job->runs()->first()?->status;
        $run = $job->runs()->create(['words' => Str::limit($answer['words'], 290)] + $answer);
        if ($run->status === 'failed' && $last !== 'failed') { // told once, not every hour
            app(NotificationRouterService::class)->fire('connections.failed', ['title' => "File \"{$job->name}\" did not work", 'message' => $run->words, 'url' => route('my-business.connections.index', ['show' => 'files'])]);
        }
        $job->runs()->where('created_at', '<', now()->subDays(90))->delete();

        return $run;
    }

    private function drop(FileJob $job): Drop
    {
        return $job->place === 'folder' ? new FolderDrop : new SftpDrop($job->host, $job->port, (string) $job->username, (string) $job->password, (string) $job->host_key, $this->reach->host($job->host));
    }

    private function out(FileJob $job): array
    {
        $file = tempnam(sys_get_temp_dir(), 'sp_');
        try {
            $to = fopen($file, 'w');
            $n = -1; // the first line holds the names
            foreach ($this->rows($job) as $row) {
                fputcsv($to, $row, ',', '"', '', "\n");
                $n++;
            }
            fclose($to);
            $name = $job->what.'-'.now()->format('Ymd-Hi').'.csv';
            $this->drop($job)->put($job->path, $name, $file);
        } finally {
            @unlink($file);
        }

        return ['status' => 'ok', 'words' => $n === 1 ? '1 line sent.' : "{$n} lines sent.", 'file' => $name];
    }

    /** @return Generator<int, list<mixed>> the names of the columns first */
    private function rows(FileJob $job): Generator
    {
        $mine = $job->branch_id ? [$job->branch_id] : app(BranchContext::class)->reachableBy($job->user);
        switch ($job->what) {
            case 'parts':
                $pricing = app(PricingService::class);
                $branch = $job->branch_id ?? Branch::where('status', 'active')->when($mine, fn ($q) => $q->whereIn('id', $mine))->orderByDesc('is_main_branch')->value('id');
                yield ['part_number', 'description', 'oem_number', 'barcode', 'category', 'brand', 'unit', 'price_before_vat', 'vat_percent', 'active'];
                foreach (Part::with('category:id,name', 'brand:id,name', 'unit:id,name')->lazyById(500)->chunk(500) as $some) {
                    $prices = $pricing->many($some->pluck('id')->all(), null, $branch);
                    foreach ($some as $p) {
                        $s = Shapes::part($p);
                        yield [$s['number'], $s['description'], $s['oem_number'], $s['barcode'], $s['category'], $s['brand'], $s['unit'], Shapes::money($prices[$p->id]['price']), Shapes::money($pricing->rateFor($p->id)), $s['active'] ? 'yes' : 'no'];
                    }
                }
                break;
            case 'stock':
                yield ['part_number', 'branch', 'on_hand', 'kept_aside', 'free'];
                foreach (StockLevel::with('part:id,part_number', 'branch:id,code')->when($mine !== null, fn ($q) => $q->whereIn('branch_id', $mine))->whereHas('part')->lazyById(500) as $l) {
                    yield [$l->part->part_number, $l->branch?->code, $l->qty_on_hand, $l->qty_reserved, Shapes::money((float) $l->qty_on_hand - (float) $l->qty_reserved)];
                }
                break;
            case 'customers':
                yield ['customer_number', 'name', 'type', 'phone', 'email', 'city', 'credit_limit', 'payment_terms_days'];
                foreach (Customer::where('is_walk_in', false)->lazyById(500) as $c) {
                    yield [$c->customer_number, $c->name, $c->type, $c->phone, $c->email, $c->city, Shapes::money($c->credit_limit), $c->payment_terms_days];
                }
                break;
            case 'invoices':
                yield ['number', 'type', 'date', 'branch', 'customer_number', 'customer', 'part_number', 'description', 'quantity', 'price_before_vat', 'line_before_vat', 'line_vat', 'document_total'];
                $day = today()->subDay();
                foreach (SalesDocument::whereIn('document_type', ['invoice', 'credit_note'])->onDay('document_date', $day)->when($mine !== null, fn ($q) => $q->whereIn('branch_id', $mine))->with('lines.part', 'customer', 'branch')->lazyById(200) as $d) {
                    $s = Shapes::document($d);
                    foreach ($s['lines'] as $l) {
                        yield [$s['number'], $s['type'], $s['date'], $s['branch'], $s['customer']['number'], $s['customer']['name'], $l['part_number'], $l['description'], $l['quantity'], $l['price_before_vat'], $l['before_vat'], $l['vat'], $s['total']];
                    }
                }
        }
    }

    /** Every file that waits there, one after the other. */
    private function in(FileJob $job): array
    {
        $drop = $this->drop($job);
        $names = $drop->waiting($job->path);
        if ($names === []) {
            return ['status' => 'nothing', 'words' => 'No new file.'];
        }
        $config = $this->loads->entities()[$job->what];
        $branch = $job->branch ?? app(BranchContext::class)->current();
        $sum = ['created' => 0, 'updated' => 0, 'skipped' => 0];
        $import = null;
        foreach ($names as $name) {
            $file = tempnam(sys_get_temp_dir(), 'sp_');
            try {
                $drop->get($job->path, $name, $file);
                [$header] = $this->csv->parse($file);
                $map = $this->csv->guessAll($header, $config['fields']);
                foreach ($config['fields'] as $key => $field) {
                    if (($field['required'] ?? false) && ! is_numeric($map[$key] ?? null)) {
                        throw new ConnectionRefusedException("{$name} has no column \"{$field['label']}\". Nothing of it was loaded.");
                    }
                }
                $import = DataImport::create(['entity' => $job->what, 'file_name' => $name, 'user_id' => $job->user_id]);
                $result = $this->csv->import($file, $map, $this->loads->persister($job->what, $branch, $import->id, $job->user));
                $import->update(['created_count' => $result['created'], 'updated_count' => $result['updated'], 'skipped_count' => $result['skipped'], 'errors' => $result['errors']]);
                $drop->done($job->path, $name);
            } finally {
                @unlink($file);
            }
            foreach ($sum as $k => $n) {
                $sum[$k] += $result[$k];
            }
        }

        return ['status' => $sum['skipped'] > 0 && $sum['created'] + $sum['updated'] === 0 ? 'failed' : 'ok', 'words' => "{$sum['created']} new, {$sum['updated']} changed, {$sum['skipped']} not loaded.", 'file' => implode(', ', array_map(fn ($n) => Str::limit($n, 60), array_slice($names, 0, 3))), 'data_import_id' => $import?->id];
    }
}
