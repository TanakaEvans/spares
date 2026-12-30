<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\GlAccount;
use App\Models\GlYear;
use App\Services\AccountantFiles;
use App\Services\AuditLogService;
use App\Services\AuditPack;
use App\Services\Companies;
use App\Services\MonthPack;
use App\Support\CsvExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** For the accountant (docs/modules/07-finance-accounts/7.12-for-the-accountant.md). */
class AccountantController extends Controller
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Finance/Accountant', [
            'layouts' => AccountantFiles::LAYOUTS,
            'accounts' => GlAccount::orderBy('account_code')->get()->map(fn (GlAccount $a) => ['id' => $a->id, 'code' => $a->account_code, 'name' => $a->plain(), 'theirs' => $a->export_code])->values(),
            'year' => ($y = GlYear::ofCompany(app(Companies::class)->onScreen()?->id)->beforeDay('end_date', today())->orderByDesc('end_date')->first()) ? ['name' => $y->name, 'from' => $y->start_date->toDateString(), 'to' => $y->end_date->toDateString()] : null,
            'files' => (bool) $request->user()->mayUse('see.cost'),
        ]);
    }

    public function pack(Request $request, MonthPack $pack): HttpResponse
    {
        [$from, $to] = $this->period($request);
        set_time_limit(300);
        $file = $pack->build($from, $to);

        return $this->send($file, "month-pack-{$from}-to-{$to}", $from, $to);
    }

    /** Everything with its documents, for the auditor. */
    public function audit(Request $request, AuditPack $pack): HttpResponse
    {
        [$from, $to] = $this->period($request);
        set_time_limit(900);

        return $this->send($pack->build($from, $to, $request->boolean('slips')), "audit-pack-{$from}-to-{$to}", $from, $to);
    }

    public function journals(Request $request, AccountantFiles $files): HttpResponse
    {
        [$from, $to] = $this->period($request);
        $data = $request->validate(['layout' => ['required', Rule::in(array_keys(AccountantFiles::LAYOUTS))], 'each' => ['required', 'in:day,entry']]);
        set_time_limit(300);

        return $this->send($files->journals($data['layout'], $from, $to, $data['each'] === 'day'), "journals-{$data['layout']}-{$from}-to-{$to}", $from, $to);
    }

    public function people(Request $request, AccountantFiles $files): HttpResponse
    {
        [$from, $to] = $this->period($request);
        $data = $request->validate(['layout' => ['required', Rule::in(array_keys(AccountantFiles::LAYOUTS))], 'who' => ['required', 'in:customers,suppliers']]);
        $this->audit->record('money.for_accountant', note: "{$data['who']}, {$to}");

        return CsvExport::download("{$data['who']}-{$to}", ...$files->people($data['who'], $data['layout'], $to));
    }

    public function codes(Request $request): RedirectResponse
    {
        $data = $request->validate(['codes' => ['required', 'array', 'max:2000'], 'codes.*' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9 .\/\-]*$/']], ['codes.*.regex' => 'Use only letters and figures.', 'codes.*.max' => 'This number is too long.']);
        foreach (GlAccount::whereIn('id', array_keys($data['codes']))->get() as $account) {
            $account->update(['export_code' => $data['codes'][$account->id] ?: null]);
        }

        return back()->with('success', 'Saved.');
    }

    /** @return array{0:string,1:string} */
    private function period(Request $request): array
    {
        abort_unless($request->user()->mayUse('see.cost'), 403);
        $data = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);

        return [$data['from'], $data['to']];
    }

    private function send(string $file, string $name, string $from, string $to): HttpResponse
    {
        $this->audit->record('money.for_accountant', note: $name);

        return response()->download($file, $name.'.'.pathinfo($file, PATHINFO_EXTENSION))->deleteFileAfterSend();
    }
}
