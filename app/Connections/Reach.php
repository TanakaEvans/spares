<?php

namespace App\Connections;

use App\Exceptions\ConnectionRefusedException;

/**
 * May we call this address? On a server with many shops nobody may use us to look inside our own network.
 * The address that was checked is given back, and that one is called: a name cannot change in between.
 */
class Reach
{
    /** @return array{host:string,port:int,ip:string} */
    public function url(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower(trim($parts['host'] ?? '', '[]'));
        if ($host === '' || ! in_array($scheme, $this->onlyPublic() ? ['https'] : ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass'])) {
            throw new ConnectionRefusedException($this->onlyPublic() ? 'The address must begin with https://.' : 'This is not a web address.');
        }
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        return ['host' => $host, 'port' => $port, 'ip' => $this->host($host)];
    }

    /** The first number of this name that may be called. */
    public function host(string $host): string
    {
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->lookUp($host);
        if ($ips === []) {
            throw new ConnectionRefusedException("There is no computer with the name {$host}.");
        }
        foreach ($ips as $ip) { // one that is not allowed makes the whole name suspect
            if ($this->onlyPublic() && ! $this->isPublic($ip)) {
                throw new ConnectionRefusedException("{$host} is not on the public internet.");
            }
        }

        return $ips[0];
    }

    public function onlyPublic(): bool
    {
        return (bool) (config('connections.only_public') ?? config('tenancy.enabled'));
    }

    /** @return list<string> */
    protected function lookUp(string $host): array
    {
        $found = gethostbynamel($host) ?: [];

        return $found ?: array_values(array_filter(array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6')));
    }

    private function isPublic(string $ip): bool
    {
        // These carry an ordinary number inside, which could be one of ours.
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false && ! preg_match('/^(64:ff9b|2002|::ffff)/i', $ip);
    }
}
