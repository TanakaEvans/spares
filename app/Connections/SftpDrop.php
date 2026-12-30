<?php

namespace App\Connections;

use App\Exceptions\ConnectionRefusedException;

/** An SFTP server, through the curl that PHP already has. We only talk to a server whose key we know. */
class SftpDrop implements Drop
{
    public function __construct(private readonly string $host, private readonly int $port, private readonly string $user, private readonly string $password, private readonly string $hostKey, private readonly string $ip) {}

    /** The key a server shows now, for somebody to compare and accept. */
    public static function keyOf(string $host, int $port, string $ip): string
    {
        $seen = null;
        $curl = curl_init();
        curl_setopt_array($curl, self::to($host, $port, $ip) + [CURLOPT_URL => self::url($host, $port, '/'), CURLOPT_USERPWD => 'nobody:nothing', CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSH_HOSTKEYFUNCTION => function ($curl, int $type, string $key) use (&$seen) {
                $seen = rtrim(base64_encode(hash('sha256', $key, true)), '=');

                return CURLKHMATCH_MISMATCH; // looked at, and no further
            }]);
        curl_exec($curl);

        return $seen ?? throw new ConnectionRefusedException("{$host} does not answer as an SFTP server.");
    }

    public function put(string $folder, string $name, string $file): void
    {
        $path = $this->path($folder, $name);
        $in = fopen($file, 'r');
        try {
            // Under another name first, so that nobody reads half a file.
            $this->run("{$path}.part", [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $in, CURLOPT_INFILESIZE => filesize($file), CURLOPT_FTP_CREATE_MISSING_DIRS => 1, CURLOPT_POSTQUOTE => ['*rm '.self::quote($path), 'rename '.self::quote("{$path}.part").' '.self::quote($path)]]);
        } finally {
            fclose($in);
        }
    }

    public function waiting(string $folder): array
    {
        $names = preg_split('/\r?\n/', $this->run(rtrim($this->path($folder, ''), '/').'/', [CURLOPT_DIRLISTONLY => true]));
        $names = array_filter($names, fn ($n) => preg_match('/^[^.\/\\\\][^\/\\\\]*\.csv$/i', $n) === 1);
        sort($names);

        return $names;
    }

    public function get(string $folder, string $name, string $file): void
    {
        file_put_contents($file, $this->run($this->path($folder, $name)));
    }

    public function done(string $folder, string $name): void
    {
        $done = $this->path($folder, 'done');
        $this->run(rtrim($this->path($folder, ''), '/').'/', [CURLOPT_DIRLISTONLY => true, CURLOPT_QUOTE => ['*mkdir '.self::quote($done), 'rename '.self::quote($this->path($folder, $name)).' '.self::quote("{$done}/".now()->format('Ymd-His')."-{$name}")]]);
    }

    private function run(string $path, array $more = []): string
    {
        $curl = curl_init();
        curl_setopt_array($curl, $more + self::to($this->host, $this->port, $this->ip) + [CURLOPT_URL => self::url($this->host, $this->port, $path), CURLOPT_USERNAME => $this->user, CURLOPT_PASSWORD => $this->password, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSH_AUTH_TYPES => CURLSSH_AUTH_PASSWORD | CURLSSH_AUTH_KEYBOARD, CURLOPT_SSH_HOST_PUBLIC_KEY_SHA256 => $this->hostKey]);
        $answer = curl_exec($curl);
        if ($answer === false) {
            // Numbers of libcurl: PHP does not name them all.
            throw new ConnectionRefusedException(match (curl_errno($curl)) {
                60 => "{$this->host} shows another key than before. Ask its owner whether that is right, then enter this place again.",
                67 => "{$this->host} does not accept the username or password.",
                7, 28 => "{$this->host} does not answer.",
                9, 21, 78 => "The folder is not there on {$this->host}, or we may not write in it.",
                default => "{$this->host}: ".curl_error($curl),
            });
        }

        return (string) $answer;
    }

    private static function to(string $host, int $port, string $ip): array
    {
        return [CURLOPT_PROTOCOLS_STR => 'sftp', CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 120, CURLOPT_RESOLVE => ["{$host}:{$port}:".(str_contains($ip, ':') ? "[{$ip}]" : $ip)]];
    }

    private static function url(string $host, int $port, string $path): string
    {
        return "sftp://{$host}:{$port}".implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }

    /** From the top of what the server shows us: every path starts with a slash. */
    private function path(string $folder, string $name): string
    {
        return '/'.ltrim(trim($folder, '/').'/'.$name, '/');
    }

    private static function quote(string $path): string
    {
        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $path).'"';
    }
}
