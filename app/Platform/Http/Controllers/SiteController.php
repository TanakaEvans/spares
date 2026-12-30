<?php

namespace App\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Platform\Exceptions\AddressNotAvailableException;
use App\Platform\Models\Business;
use App\Platform\Models\Partner;
use App\Platform\Models\Plan;
use App\Platform\Models\Signup;
use App\Platform\Services\PlatformRules;
use App\Platform\Services\ProvisionBusiness;
use App\Platform\Services\SubscriptionService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The public pages: what it is, what it costs, sign up, find my shop. Plain HTML, quick on a slow line. */
class SiteController extends Controller
{
    public function __construct(private readonly PlatformRules $rules) {}

    private function common(): array
    {
        return ['details' => collect(['company_name', 'company_email', 'company_phone'])->mapWithKeys(fn ($k) => [$k => $this->rules->detail($k)]), 'open' => $this->rules->detail('signup_open') === '1', 'trial' => $this->rules->int('trial_days')];
    }

    private function plans()
    {
        return Plan::where('public', true)->where('active', true)->orderBy('position')->get()->filter(fn ($p) => $p->current());
    }

    public function home(): View
    {
        return view('platform.site.home', $this->common() + ['plans' => $this->plans()]);
    }

    public function terms(): View
    {
        return view('platform.site.text', $this->common() + ['title' => 'Terms of service', 'text' => $this->rules->detail('terms')]);
    }

    public function privacy(): View
    {
        return view('platform.site.text', $this->common() + ['title' => 'Privacy notice', 'text' => $this->rules->detail('privacy')]);
    }

    public function find(): View
    {
        return view('platform.site.find', $this->common());
    }

    /** Mails the addresses; never says on the page whether an email is known. */
    public function mailShops(Request $request): RedirectResponse
    {
        $email = $request->validate(['email' => ['required', 'email']])['email'];
        $shops = Business::where('contact_email', $email)->where('status', 'active')->whereNull('practice_of')->get();
        if ($shops->isNotEmpty()) {
            Mail::raw("Your SparesPro shops:\n\n".$shops->map(fn ($b) => "{$b->name}: {$b->url()}")->implode("\n"), fn ($m) => $m->to($email)->subject('Your SparesPro web address'));
        }

        return back()->with('done', 'If we know that email, the web address of your shop is on its way to you.');
    }

    public function join(Request $request, string $code): RedirectResponse
    {
        $request->session()->put('partner', Partner::where('code', $code)->where('active', true)->value('id'));

        return redirect()->route('platform.signup');
    }

    public function signup(): View
    {
        return view('platform.site.signup', $this->common() + ['plans' => $this->plans(), 'stamp' => Crypt::encryptString((string) now()->timestamp), 'base' => config('tenancy.base_domain'), 'countries' => array_map(fn ($c) => $c['name'], config('countries.packs'))]);
    }

    public function store(Request $request, ProvisionBusiness $provision): RedirectResponse
    {
        abort_unless($this->rules->detail('signup_open') === '1', 404);
        // A hidden box only robots fill in, and nobody types a form in three seconds.
        try {
            $quick = now()->timestamp - (int) Crypt::decryptString((string) $request->input('stamp')) < 3;
        } catch (\Throwable) {
            $quick = true;
        }
        if ($request->filled('website') || $quick) {
            return back()->withInput()->withErrors(['email' => 'Please try again.']);
        }

        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:150'], 'slug' => ['required', 'string', 'max:60'], 'owner_name' => ['required', 'string', 'max:150'], 'email' => ['required', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'], 'city' => ['nullable', 'string', 'max:100'], 'country' => ['required', Rule::in(array_keys(config('countries.packs')))], 'type' => ['required', 'in:spares,both,workshop'],
            'plan_id' => ['required', Rule::in($this->plans()->pluck('id'))], 'terms' => ['accepted'],
        ], ['terms.accepted' => 'Please read and accept the terms.']);
        $email = Str::lower($data['email']);
        try {
            $slug = $provision->address($data['slug']);
        } catch (AddressNotAvailableException $e) {
            throw ValidationException::withMessages(['slug' => $e->userMessage()]);
        }
        $plain = Str::lower(preg_replace('/[^a-z]/i', '', $data['slug'].$data['business_name']));
        if (Str::contains($plain, config('platform.rude_words'))) {
            throw ValidationException::withMessages(['business_name' => 'Please choose another name.']);
        }
        if (in_array(Str::after($email, '@'), config('platform.throwaway_mail'), true)) {
            throw ValidationException::withMessages(['email' => 'Please use an email address you will keep.']);
        }
        if (Signup::where('ip', $request->ip())->where('created_at', '>', now()->subDay())->count() >= 5
            || Signup::where('email', $email)->whereNotNull('finished_at')->where('created_at', '>', now()->subDays(90))->exists()) {
            throw ValidationException::withMessages(['email' => 'There is already a trial for you. Please contact us and we will help.']);
        }

        $token = Str::random(48);
        Signup::create(['email' => $email, 'slug' => $slug] + collect($data)->except('terms')->all() + [
            'partner_id' => $request->session()->get('partner'), 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(),
            'terms_version' => $this->rules->detail('terms_version'), 'terms_accepted_at' => now(), 'ip' => $request->ip(),
        ]);
        $url = route('platform.signup.confirm', $token);
        Mail::raw("Hello {$data['owner_name']},\n\nOpen this link to start {$data['business_name']} on SparesPro. It works for one day:\n{$url}\n\nIf you did not ask for this, do nothing.", fn ($m) => $m->to($email)->subject('Start your shop on SparesPro'));

        return redirect()->route('platform.signup')->with('done', "We sent a link to {$email}. Open it to start your shop.");
    }

    public function confirm(string $token): View
    {
        return view('platform.site.confirm', $this->common() + ['signup' => $this->waiting($token), 'token' => $token]);
    }

    /** A button, not the link itself: mail programs open links by themselves. */
    public function finish(Request $request, string $token, ProvisionBusiness $provision, SubscriptionService $subscriptions): RedirectResponse
    {
        $signup = $this->waiting($token);
        // Taken in one step, so a double click makes one shop.
        if (! $signup || Signup::whereKey($signup->id)->whereNull('finished_at')->update(['finished_at' => now()]) === 0) {
            return back();
        }
        try {
            $made = $provision->create(['name' => $signup->business_name, 'slug' => $signup->slug, 'owner_name' => $signup->owner_name, 'owner_email' => $signup->email, 'phone' => $signup->phone, 'city' => $signup->city, 'country' => $signup->country]);
            $made['business']->within(fn () => app(SettingsService::class)->set('business.type', $signup->type));
            $subscriptions->start($made['business'], $signup->plan->current(), 'month', $signup->partner_id);
        } catch (AddressNotAvailableException) {
            $signup->update(['finished_at' => null]);

            return back()->withErrors(['slug' => 'Somebody else took that web address in the meantime. Please sign up again with another one.']);
        } catch (\Throwable $e) {
            $signup->update(['finished_at' => null]);
            report($e);

            return back()->withErrors(['slug' => 'Something went wrong on our side. Nothing was lost: please try again in a few minutes.']);
        }
        $signup->update(['business_id' => $made['business']->id]);

        return redirect()->away($made['link']);
    }

    private function waiting(string $token): ?Signup
    {
        return Signup::where('token_hash', hash('sha256', $token))->whereNull('finished_at')->where('expires_at', '>', now())->first();
    }
}
