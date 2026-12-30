<?php

namespace App\Http\Controllers\MyBusiness;

use App\Connections\FileJobs;
use App\Connections\Messages;
use App\Connections\Reach;
use App\Connections\SftpDrop;
use App\Exceptions\ConnectionRefusedException;
use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\Branch;
use App\Models\FileJob;
use App\Models\User;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\AuditLogService;
use App\Services\BranchContext;
use App\Services\Companies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Keys for other programs, messages to them, and files on a schedule (10.16). */
class ConnectionController extends Controller
{
    public function __construct(private readonly AuditLogService $audit, private readonly Reach $reach) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $show = in_array($request->query('show'), ['messages', 'files'], true) ? $request->query('show') : 'keys';
        $calls = DB::table('api_days')->where('day', '>=', today()->subDays(29)->toDateString())->groupBy('api_key_id')->selectRaw('api_key_id, sum(calls) as calls, sum(refused) as refused')->get()->keyBy('api_key_id');
        $companies = app(Companies::class);

        return Inertia::render('MyBusiness/Connections', [
            'show' => $show,
            'keys' => $show !== 'keys' ? [] : ApiKey::with('user:id,name,status', 'company:id,name')->orderByRaw('stopped_at is not null')->latest('id')->get()->map(fn (ApiKey $k) => $k->only('id', 'name', 'starts_with', 'scopes', 'per_minute') + ['by' => $k->user?->name, 'works' => $k->works(), 'stopped' => (bool) $k->stopped_at,
                'for' => $k->company?->name, 'branches' => $k->branch_ids ? Branch::whereIn('id', $k->branch_ids)->orderBy('name')->pluck('name') : [], 'last_day' => $k->last_day?->toDateString(), 'last_used' => $k->last_used_at?->toIso8601String(), 'calls' => (int) ($calls[$k->id]->calls ?? 0), 'refused' => (int) ($calls[$k->id]->refused ?? 0)]),
            'hooks' => $show !== 'messages' ? [] : Webhook::orderByDesc('is_active')->orderBy('name')->withCount(['deliveries as waiting' => fn ($q) => $q->where('status', 'waiting'), 'deliveries as given_up' => fn ($q) => $q->where('status', 'given_up')])->get()->map(fn (Webhook $h) => $h->only('id', 'name', 'url', 'events', 'is_active', 'waiting', 'given_up', 'company_id')),
            'deliveries' => $show !== 'messages' ? null : WebhookDelivery::with('webhook:id,name')->when($request->query('state') === 'failed', fn ($q) => $q->where('status', '!=', 'sent')->where('tries', '>', 0))->latest('id')->pages(20)->withQueryString()
                ->through(fn (WebhookDelivery $d) => $d->only('id', 'event', 'status', 'tries', 'answer_code', 'answer', 'body') + ['to' => $d->webhook?->name, 'at' => $d->created_at->toIso8601String(), 'next' => $d->next_at?->toIso8601String()]),
            'state' => $request->query('state') === 'failed' ? 'failed' : '',
            'files' => $show !== 'files' ? [] : FileJob::with('user:id,name', 'branch:id,name')->orderByDesc('is_active')->orderBy('name')->get()->map(fn (FileJob $j) => $j->only('id', 'name', 'direction', 'what', 'place', 'host', 'path', 'every', 'at', 'is_active') + ['by' => $j->user?->name, 'branch' => $j->branch?->name, 'next' => $j->is_active ? $j->next_at?->toIso8601String() : null,
                'runs' => $j->runs()->limit(5)->get()->map(fn ($r) => $r->only('id', 'status', 'words', 'file', 'data_import_id') + ['at' => $r->created_at->toIso8601String()])]),
            'scopes' => collect(config('connections.scopes'))->filter(fn ($s) => $user->mayUse($s[1]))->map(fn ($s) => $s[0]),
            'scopeNames' => collect(config('connections.scopes'))->map(fn ($s) => $s[0]),
            'events' => config('connections.events'),
            'whats' => ['out' => $this->whats($user, 'out'), 'in' => $this->whats($user, 'in')],
            'branches' => $this->mine($user)->map->only('id', 'name')->values(),
            'companies' => $companies->many() ? $companies->all()->map->only('id', 'name')->values() : [],
            'folder' => filled(config('connections.folder')) && ! config('tenancy.enabled'),
            'address' => url('/api/v1'),
            'fresh' => $request->session()->get('fresh'),
        ]);
    }

    /** The key works in the name of whoever makes it, so it can never do more than they can. */
    public function storeKey(Request $request): RedirectResponse
    {
        $user = $request->user();
        $scopes = array_keys(array_filter(config('connections.scopes'), fn ($s) => $user->mayUse($s[1])));
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'scopes' => ['required', 'array', 'min:1'], 'scopes.*' => [Rule::in($scopes)], 'company_id' => ['nullable', 'exists:companies,id'], 'branch_ids' => ['nullable', 'array'], 'branch_ids.*' => [Rule::in($this->mine($user)->pluck('id'))],
            'per_minute' => ['required', 'integer', 'between:1,1000'], 'last_day' => ['nullable', 'date', 'after_or_equal:today']], ['scopes.required' => 'Tick what the program may do.']);
        [$key, $text] = ApiKey::make(['branch_ids' => array_map('intval', $data['branch_ids'] ?? []) ?: null, 'scopes' => array_values($data['scopes']), 'user_id' => $user->id, 'created_by' => $user->id] + $data);
        $this->audit->record('connections.key_made', $key, null, ['name' => $key->name, 'may' => $key->scopes], $key->name, $user->id);

        return to_route('my-business.connections.index')->with('fresh', ['title' => "The key of {$key->name}", 'text' => $text]);
    }

    public function stopKey(Request $request, ApiKey $key): RedirectResponse
    {
        $key->update(['stopped_at' => $key->stopped_at ?? now()]);
        $this->audit->record('connections.key_stopped', $key, null, ['name' => $key->name], $key->name, $request->user()->id);

        return back()->with('success', "The key of {$key->name} is stopped. It does nothing any more.");
    }

    public function storeHook(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'url' => ['required', 'string', 'max:500'], 'events' => ['required', 'array', 'min:1'], 'events.*' => [Rule::in(array_keys(config('connections.events')))], 'company_id' => ['nullable', 'exists:companies,id']], ['events.required' => 'Tick what the program wants to know.']);
        try {
            $this->reach->url($data['url']);
        } catch (ConnectionRefusedException $e) {
            return back()->withErrors(['url' => $e->userMessage()]);
        }
        $secret = 'sps_'.Str::random(40);
        $hook = Webhook::create($data + ['secret' => $secret, 'created_by' => $request->user()->id]);
        $this->audit->record('connections.address_added', $hook, null, ['name' => $hook->name, 'url' => $hook->url, 'events' => $hook->events], $hook->name, $request->user()->id);

        return to_route('my-business.connections.index', ['show' => 'messages'])->with('fresh', ['title' => "The secret of {$hook->name}", 'text' => $secret]);
    }

    public function switchHook(Request $request, Webhook $hook): RedirectResponse
    {
        $hook->update(['is_active' => ! $hook->is_active]);
        $this->audit->record($hook->is_active ? 'connections.address_on' : 'connections.address_off', $hook, null, ['name' => $hook->name], $hook->name, $request->user()->id);

        return back()->with('success', $hook->is_active ? 'On again. What waited is sent now.' : 'Off. Nothing is sent to this address.');
    }

    /** A message to see whether the other side hears us. */
    public function testHook(Webhook $hook, Messages $messages): RedirectResponse
    {
        $d = $messages->write($hook, 'test', 'test', null, ['words' => 'It works.']);
        $ok = $messages->one($d);
        $d->refresh();
        if (! $ok) {
            $d->update(['status' => 'given_up', 'next_at' => null]); // a test is not tried again
        }

        return back()->with($ok ? 'success' : 'error', $ok ? 'The other side answered: it works.' : 'It did not arrive. '.($d->answer_code ? "Their answer: {$d->answer_code}." : $d->answer));
    }

    public function again(WebhookDelivery $delivery): RedirectResponse
    {
        $delivery->update(['status' => 'waiting', 'tries' => 0, 'next_at' => now()]);

        return back()->with('success', 'It is sent again within a minute.');
    }

    /** The key an SFTP server shows, for somebody to compare before we trust it. */
    public function look(Request $request): JsonResponse
    {
        $data = $request->validate(['host' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9.\-:]+$/'], 'port' => ['required', 'integer', 'between:1,65535']]);
        try {
            return response()->json(['key' => SftpDrop::keyOf($data['host'], (int) $data['port'], $this->reach->host($data['host']))]);
        } catch (ConnectionRefusedException $e) {
            return response()->json(['message' => $e->userMessage()], 422);
        }
    }

    public function storeFile(Request $request, FileJobs $jobs): RedirectResponse
    {
        $user = $request->user();
        $direction = $request->input('direction') === 'in' ? 'in' : 'out';
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'direction' => ['required', 'in:in,out'], 'what' => ['required', Rule::in(array_keys($this->whats($user, $direction)))], 'place' => ['required', Rule::in(filled(config('connections.folder')) && ! config('tenancy.enabled') ? ['sftp', 'folder'] : ['sftp'])],
            'host' => ['nullable', 'required_if:place,sftp', 'string', 'max:200', 'regex:/^[A-Za-z0-9.\-:]+$/'], 'port' => ['required', 'integer', 'between:1,65535'], 'username' => ['nullable', 'required_if:place,sftp', 'string', 'max:100'], 'password' => ['nullable', 'required_if:place,sftp', 'string', 'max:200'], 'host_key' => ['nullable', 'required_if:place,sftp', 'string', 'max:100'],
            'path' => ['required', 'string', 'max:300', 'not_regex:/\.\.|[\x00-\x1f]/'], 'every' => ['required', 'in:hour,day'], 'at' => ['required', 'date_format:H:i'], 'branch_id' => ['nullable', Rule::in($this->mine($user)->pluck('id'))]],
            ['host_key.required_if' => 'First press Look at the server, and accept its key.']);
        $job = new FileJob($data + ['user_id' => $user->id]);
        $job->next_at = $jobs->next($job);
        $job->save();
        $this->audit->record('connections.file_added', $job, null, collect($data)->except('password')->all(), $job->name, $user->id);

        return to_route('my-business.connections.index', ['show' => 'files'])->with('success', 'Saved. Press Do it now to see whether it works.');
    }

    public function runFile(FileJob $file, FileJobs $jobs): RedirectResponse
    {
        $run = $jobs->run($file);

        return back()->with($run->status === 'failed' ? 'error' : 'success', $run->words);
    }

    public function stopFile(Request $request, FileJob $file): RedirectResponse
    {
        $file->update(['is_active' => ! $file->is_active, 'next_at' => $file->is_active ? null : app(FileJobs::class)->next($file)]);
        $this->audit->record($file->is_active ? 'connections.file_on' : 'connections.file_off', $file, null, ['name' => $file->name], $file->name, $request->user()->id);

        return back()->with('success', $file->is_active ? 'On again.' : 'Stopped.');
    }

    /** A place to try a key by hand. */
    public function tryIt(): Response
    {
        return Inertia::render('MyBusiness/ConnectionsTry', ['address' => url('/api/v1')]);
    }

    /** @return array<string,string> */
    private function whats(User $user, string $direction): array
    {
        return collect($direction === 'in' ? FileJobs::IN : FileJobs::OUT)->filter(fn ($w, $k) => FileJobs::may($user, $direction, $k))->map(fn ($w) => $w[0])->all();
    }

    private function mine(User $user)
    {
        $may = app(BranchContext::class)->reachableBy($user);

        return Branch::where('status', 'active')->when($may !== null, fn ($q) => $q->whereIn('id', $may))->orderBy('name')->get();
    }
}
