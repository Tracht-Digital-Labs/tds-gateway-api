<?php
declare(strict_types=1);

namespace Tds\CoreFrontendApi\Jobs;

/**
 * Reads a public https address: a panel job's target or a page to check.
 *
 * The address is typed by a person, so the server must not become a way into
 * its own network: https on the default port only, every address the name
 * resolves to has to be public, the connection is pinned to what was checked,
 * and redirects are reported, never followed.
 */
final class UrlFetch
{
    /** @throws \InvalidArgumentException with a German message */
    public static function assertAllowed(string $url): void
    {
        $p = parse_url($url);
        if (!is_array($p) || strtolower($p['scheme'] ?? '') !== 'https' || ($p['host'] ?? '') === '') {
            throw new \InvalidArgumentException('Die Adresse muss mit https:// beginnen.');
        }
        if (isset($p['user']) || isset($p['pass']) || ($p['port'] ?? 443) !== 443) {
            throw new \InvalidArgumentException('Die Adresse darf weder Zugangsdaten noch einen eigenen Port enthalten.');
        }
    }

    public static function isPublicIp(string $ip): bool
    {
        // NAT64 and 6to4 wrap an IPv4 address the flag below does not look into.
        if (preg_match('/^(64:ff9b|2002):/i', $ip) === 1) {
            return false;
        }
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false;
    }

    /**
     * @param ?string $json posted as JSON when given
     * @return array{status:int,body:string,type:string,location:string,ms:int}
     * @throws \RuntimeException with a German message
     */
    public static function get(string $url, int $timeout = 20, int $maxBytes = 2_000_000, ?string $json = null): array
    {
        self::assertAllowed($url);
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : self::resolve($host);
        if ($ips === []) {
            throw new \RuntimeException("Die Adresse {$host} ist nicht auffindbar.");
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                throw new \RuntimeException("{$host} zeigt auf ein internes Netz und wird nicht abgerufen.");
            }
        }
        $body = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => ["{$host}:443:" . implode(',', array_map(static fn (string $ip): string => str_contains($ip, ':') ? "[{$ip}]" : $ip, $ips))],
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'TDS-Backend/1.0',
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body, $maxBytes): int {
                $body .= $chunk;
                return strlen($body) > $maxBytes ? 0 : strlen($chunk);
            },
        ] + ($json === null ? [] : [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
        ]));
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($status === 0) {
            throw new \RuntimeException("{$host} antwortet nicht: " . curl_error($ch));
        }
        return [
            'status' => $status,
            'body' => $body,
            'type' => (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE),
            'location' => (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL),
            'ms' => (int) round(1000 * (float) curl_getinfo($ch, CURLINFO_TOTAL_TIME)),
        ];
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        $ips = gethostbynamel($host) ?: [];
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            $ips[] = (string) $record['ipv6'];
        }
        return array_values(array_unique($ips));
    }
}
