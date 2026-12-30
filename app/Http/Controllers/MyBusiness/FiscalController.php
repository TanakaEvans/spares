<?php

namespace App\Http\Controllers\MyBusiness;

use App\Exceptions\DomainException;
use App\Fiscal\FiscalChecks;
use App\Fiscal\FiscalConnect;
use App\Fiscal\FiscalPaper;
use App\Fiscal\FiscalService;
use App\Fiscal\FiscalState;
use App\Fiscal\Models\FiscalDay;
use App\Fiscal\Models\FiscalDevice;
use App\Fiscal\Zimbabwe\FdmsException;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Services\BranchContext;
use App\Services\CountryService;
use App\Services\DocumentPdfService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Connect a branch with the tax office in five steps, and see afterwards how it goes (docs/product/15 §15.2). */
class FiscalController extends Controller
{
    public function __construct(private readonly FiscalConnect $connect, private readonly BranchContext $branches, private readonly CountryService $country) {}

    public function show(Request $request, FiscalState $state, FiscalChecks $checks): Response
    {
        $mine = $this->branches->reachable();
        $all = Branch::where('status', 'active')->when($mine !== null, fn ($q) => $q->whereIn('id', $mine))->orderBy('name')->get();
        $branch = $all->firstWhere('id', $request->integer('branch')) ?? $all->firstWhere('id', $this->branches->current()->id) ?? $all->firstOrFail();
        $devices = FiscalDevice::whereIn('branch_id', $all->pluck('id'))->get()->keyBy('branch_id');
        $device = $devices->get($branch->id);
        $live = $this->connect->live();
        $company = Company::first();

        return Inertia::render('MyBusiness/Fiscal', [
            'office' => $this->country->fact('tax_office'),
            'live' => $live,
            'branch' => $branch->only(['id', 'name']),
            'branches' => $all->map(fn (Branch $b) => ['id' => $b->id, 'name' => $b->name, 'state' => ($d = $devices->get($b->id)) ? ($d->counts() ? $state->of($d)['status'] : 'connecting') : null])->values(),
            'serial' => $this->connect->serial($branch),
            'letter' => ['name' => $company?->name, 'tin' => $company?->tax_number, 'vat' => $company?->vat_number, 'address' => collect([$branch->address, $branch->city])->filter()->join(', '),
                'product' => config('fiscal')[$this->country->code()]['product'] ?? null, 'version' => config('fiscal')[$this->country->code()]['version'] ?? null],
            'device' => $device ? [
                'no' => $device->device_no, 'serial' => $device->serial_no, 'live' => $device->live, 'again' => $live && ! $device->live,
                'starts_on' => $device->starts_on?->toDateString(), 'counts' => $device->counts(), 'sold' => $device->last_global_no > 0,
                'certificate_until' => $device->certificate_until?->toDateString(), 'stopped' => $device->stopped_because, 'next_try' => $device->next_try_at?->toIso8601String(), 'tries' => $device->tries,
                'name' => $device->config['taxPayerName'] ?? null,
            ] + $state->of($device) : null,
            'checks' => $device && ! $device->counts() ? $checks->of($device) : [],
            'days' => $device ? $device->days()->withCount(['receipts', 'receipts as waiting' => fn ($q) => $q->whereNull('sent_at')])->latest('day_no')->limit(14)->get()
                ->map(fn (FiscalDay $d) => ['id' => $d->id, 'no' => $d->day_no, 'opened' => $d->opened_at->toIso8601String(), 'closed' => $d->closed_at?->toIso8601String(), 'accepted' => $d->accepted_at !== null,
                    'receipts' => $d->receipts_count, 'waiting' => $d->waiting, 'problem' => $d->answer['problem'] ?? null]) : [],
            'messages' => $device ? DB::table('fiscal_messages')->where('fiscal_device_id', $device->id)->where('ok', false)->latest('id')->limit(8)->get(['id', 'step', 'said', 'created_at']) : [],
        ]);
    }

    /** Step 2: who are they, according to the tax office? */
    public function who(Request $request): JsonResponse
    {
        [$branch, $data] = $this->typed($request);
        try {
            return response()->json($this->connect->whoIs($data['device_no'], $data['activation_key'], $this->connect->serial($branch), $this->connect->live()));
        } catch (FdmsException $e) {
            return response()->json(['message' => $e->userMessage()], 422);
        }
    }

    public function connect(Request $request): RedirectResponse
    {
        [$branch, $data] = $this->typed($request);

        return $this->try(function () use ($branch, $data) {
            $this->connect->connect($branch, $data['device_no'], $data['activation_key'], $this->connect->serial($branch), $this->connect->live());

            return "{$branch->name} is connected. Two steps are left.";
        });
    }

    public function start(Request $request): RedirectResponse
    {
        $device = $this->device($request);
        $day = $request->validate(['starts_on' => ['required', 'date_format:Y-m-d']])['starts_on'];

        return $this->try(function () use ($device, $day) {
            $this->connect->startOn($device, Carbon::parse($day));

            return $day === today()->toDateString() ? 'From now on every sale of this branch is a fiscal receipt.' : 'Saved. Fiscal receipts start by themselves on that day.';
        });
    }

    public function sample(Request $request, FiscalPaper $paper, DocumentPdfService $pdf): HttpResponse
    {
        $device = $this->device($request);
        abort_unless($device->config !== null, 404);

        return $pdf->slip('print.fiscal-receipt', ['f' => $paper->receipt($this->connect->sample($device))], $device->branch_id)->stream('sample.pdf');
    }

    /** "Try again": now, and not in half an hour. */
    public function retry(Request $request, FiscalService $fiscal): RedirectResponse
    {
        $device = $this->device($request);

        return $this->try(function () use ($device, $fiscal) {
            try {
                $this->connect->recheck($device);
            } catch (DecryptException) {
                return null; // the words on the page say what to do
            }
            $device->config_at === null || ! $device->counts() ? $device->update(['config_at' => null]) : null;
            $fiscal->work($device->refresh(), true);
            $device->refresh();

            return $device->stopped_because || $device->problem || $device->tries > 0 ? null : 'Done. '.app(FiscalState::class)->of($device)['words'];
        });
    }

    private function try(callable $what): RedirectResponse
    {
        try {
            $said = $what();
        } catch (DomainException|FdmsException $e) {
            return back()->with('error', $e->userMessage());
        }

        return $said ? back()->with('success', $said) : back()->with('error', 'That did not work yet. See below.');
    }

    /** @return array{0:Branch, 1:array{device_no:int, activation_key:string}} */
    private function typed(Request $request): array
    {
        $data = $request->validate(['branch_id' => ['required', 'integer'], 'device_no' => ['required', 'integer', 'min:1', 'max:9999999999'], 'activation_key' => ['required', 'string', 'size:8']],
            ['activation_key.size' => 'The activation key has 8 characters.']);

        return [Branch::findOrFail($this->mine((int) $data['branch_id'])), ['device_no' => (int) $data['device_no'], 'activation_key' => strtoupper($data['activation_key'])]];
    }

    private function device(Request $request): FiscalDevice
    {
        return FiscalDevice::where('branch_id', $this->mine($request->integer('branch_id')))->firstOrFail();
    }

    private function mine(int $branch): int
    {
        $mine = $this->branches->reachable();
        abort_unless($mine === null || in_array($branch, $mine, true), 403);

        return $branch;
    }
}
