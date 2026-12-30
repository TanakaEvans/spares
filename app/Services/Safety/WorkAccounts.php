<?php

namespace App\Services\Safety;

use App\Connections\Reach;
use App\Models\User;
use App\Models\WorkAccount;
use App\Platform\Exceptions\RefusedException;
use App\Services\AuditLogService;
use App\Services\FeatureService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sign in with the account of work: OpenID Connect, code flow with PKCE (10.17). The answer comes straight from
 * the service over HTTPS, which is what vouches for it (OpenID Connect Core 3.1.3.7, point 6).
 */
class WorkAccounts
{
    public function __construct(private readonly Reach $reach, private readonly AuditLogService $audit, private readonly FeatureService $features) {}

    public function used(): ?WorkAccount
    {
        return $this->features->enabled('business.work_account') ? WorkAccount::first() : null;
    }

    /** What the service says about itself. @return array{authorization_endpoint:string,token_endpoint:string,issuer:string} */
    public function about(string $issuer): array
    {
        $issuer = rtrim($issuer, '/');
        if (! str_starts_with($issuer, 'https://')) {
            throw new RefusedException('The address of the service must begin with https://.');
        }
        try {
            $said = $this->http($issuer)->get("{$issuer}/.well-known/openid-configuration")->throw()->json();
        } catch (RefusedException $e) {
            throw $e;
        } catch (Throwable) {
            throw new RefusedException('The service does not answer at this address.');
        }
        if (rtrim((string) ($said['issuer'] ?? ''), '/') !== $issuer || ! str_starts_with((string) ($said['authorization_endpoint'] ?? ''), 'https://') || ! str_starts_with((string) ($said['token_endpoint'] ?? ''), 'https://')) {
            throw new RefusedException('This is not the address of one organisation. For Microsoft it holds the number of your own organisation, not "common".');
        }

        return $said;
    }

    /** Where to send the person. */
    public function start(WorkAccount $account, Request $request): string
    {
        $about = $this->about($account->issuer);
        $trip = ['state' => Str::random(40), 'nonce' => Str::random(40), 'verifier' => Str::random(64), 'until' => now()->addMinutes(10)->getTimestamp()];
        $request->session()->put('work_account.trip', $trip);

        return $about['authorization_endpoint'].(str_contains($about['authorization_endpoint'], '?') ? '&' : '?').http_build_query(['response_type' => 'code', 'client_id' => $account->client_id, 'redirect_uri' => route('login.work.back'), 'scope' => 'openid email profile',
            'state' => $trip['state'], 'nonce' => $trip['nonce'], 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $trip['verifier'], true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256']);
    }

    /** Who came back. */
    public function finish(WorkAccount $account, Request $request): User
    {
        $trip = $request->session()->pull('work_account.trip');
        if (! $trip || $trip['until'] < now()->getTimestamp() || ! is_string($request->query('state')) || ! hash_equals($trip['state'], $request->query('state'))) {
            throw new RefusedException('That took too long. Please try again.');
        }
        if (! is_string($request->query('code'))) {
            throw new RefusedException("{$account->name} did not let you in.");
        }
        $about = $this->about($account->issuer);
        try {
            $answer = $this->http($about['token_endpoint'])->asForm()->post($about['token_endpoint'], ['grant_type' => 'authorization_code', 'code' => $request->query('code'), 'redirect_uri' => route('login.work.back'), 'client_id' => $account->client_id, 'client_secret' => $account->client_secret, 'code_verifier' => $trip['verifier']])->throw()->json();
        } catch (Throwable) {
            throw new RefusedException("{$account->name} does not accept us. Whoever set this up must look at the client ID and the secret.");
        }
        $says = json_decode((string) base64_decode(strtr(explode('.', (string) ($answer['id_token'] ?? ''))[1] ?? '', '-_', '+/')), true) ?: [];
        $for = (array) ($says['aud'] ?? []);
        $good = rtrim((string) ($says['iss'] ?? ''), '/') === rtrim($account->issuer, '/') && in_array($account->client_id, $for, true) && (count($for) === 1 || ($says['azp'] ?? null) === $account->client_id)
            && (int) ($says['exp'] ?? 0) > now()->subMinute()->getTimestamp() && hash_equals($trip['nonce'], (string) ($says['nonce'] ?? '')) && filled($says['sub'] ?? null);
        if (! $good) {
            throw new RefusedException("The answer of {$account->name} is not right. Please try again.");
        }

        return $this->person($account, (string) $says['sub'], (string) ($says['email'] ?? ''), ($says['email_verified'] ?? true) !== false);
    }

    /** Somebody known here. A work account never makes a new person. */
    private function person(WorkAccount $account, string $number, string $email, bool $sure): User
    {
        $mine = hash('sha256', rtrim($account->issuer, '/').'|'.$number);
        $people = User::where('is_support', false);
        $user = (clone $people)->where('work_account_id', $mine)->first();
        if (! $user && $email !== '' && $sure) {
            $found = (clone $people)->whereRaw('lower(email) = ?', [mb_strtolower($email)])->get();
            $user = $found->count() === 1 && $found[0]->work_account_id === null ? $found[0] : null;
            if ($user) {
                $user->forceFill(['work_account_id' => $mine])->saveQuietly();
                $this->audit->record('user.work_account_linked', $user, null, ['email' => $email], $account->name, $user->id);
            }
        }
        if (! $user || $user->status !== 'active') {
            throw new RefusedException(($email ?: 'This account').' is not known here. Ask whoever looks after the people to add you with this email address.');
        }

        return $user;
    }

    /** May this person still come in with a password? The owner always may, for the day the service is down. */
    public function passwordAllowed(User $user): bool
    {
        return ! $this->used()?->only || $user->hasRole('Superuser');
    }

    private function http(string $url): PendingRequest
    {
        $to = $this->reach->url($url);

        return Http::withUserAgent('SparesPro')->acceptJson()->connectTimeout(5)->timeout(10)->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => ["{$to['host']}:{$to['port']}:".(str_contains($to['ip'], ':') ? "[{$to['ip']}]" : $to['ip'])]]]);
    }
}
