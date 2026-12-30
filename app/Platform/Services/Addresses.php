<?php

namespace App\Platform\Services;

use App\Platform\Exceptions\RefusedException;
use App\Platform\Models\Business;
use App\Platform\Models\BusinessDomain;

/** A shop at its own web address. The one we gave stays, so printed links and tills keep working. */
class Addresses
{
    public function add(Business $business, string $domain): BusinessDomain
    {
        $domain = strtolower(trim($domain));
        $base = strtolower((string) config('tenancy.base_domain'));
        if (! preg_match('/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $domain)) {
            throw new RefusedException('Write only the address, for example shop.example.co.za.');
        }
        if ($domain === $base || str_ends_with($domain, '.'.$base)) {
            throw new RefusedException('That is an address of ours.');
        }
        if ($taken = BusinessDomain::where('domain', $domain)->first()) {
            throw new RefusedException($taken->tenant_id === $business->id ? 'It has this address already.' : 'Another business has this address.');
        }
        if (array_intersect($this->ips($domain), $this->ips($base)) === []) {
            throw new RefusedException("{$domain} does not lead to us yet. The customer makes a CNAME record from it to {$business->slug}.{$base}. It can take some hours before everybody sees it.");
        }

        return $business->domains()->create(['domain' => $domain, 'is_primary' => false]);
    }

    /** The address in links, emails and on new documents. */
    public function main(Business $business, BusinessDomain $domain): void
    {
        $this->own($business, $domain);
        $business->domains()->update(['is_primary' => false]);
        $domain->update(['is_primary' => true]);
    }

    public function remove(Business $business, BusinessDomain $domain): void
    {
        $this->own($business, $domain);
        if ($domain->domain === $business->slug.'.'.config('tenancy.base_domain')) {
            throw new RefusedException('The address we gave always stays.');
        }
        $was = $domain->is_primary;
        $domain->delete();
        if ($was) {
            $business->domains()->where('domain', $business->slug.'.'.config('tenancy.base_domain'))->update(['is_primary' => true]);
        }
    }

    /** May the web server ask for a certificate for this address? */
    public function known(string $domain): bool
    {
        $domain = strtolower($domain);
        $base = config('tenancy.base_domain');

        return in_array($domain, [$base, "www.{$base}", config('tenancy.console_subdomain').".{$base}"], true)
            || BusinessDomain::where('domain', $domain)->whereIn('tenant_id', Business::whereNotIn('status', ['creating', 'deleted'])->select('id'))->exists();
    }

    /** @return list<string> */
    protected function ips(string $host): array
    {
        return array_merge(gethostbynamel($host) ?: [], array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'));
    }

    private function own(Business $business, BusinessDomain $domain): void
    {
        abort_unless($domain->tenant_id === $business->id, 404);
    }
}
