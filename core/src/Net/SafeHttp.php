<?php

declare(strict_types=1);

namespace AgentPress\Net;

use AgentPress\Kernel\Version;

/**
 * Busca de endereços externos informados por agentes ou clientes. Só HTTPS, porta 443, sem redirecionamento,
 * com limite de tamanho e de tempo. O nome é resolvido uma vez e a conexão usa exatamente o IP conferido,
 * para o endereço não mudar entre a conferência e o uso.
 */
class SafeHttp
{
    /** Faixas que não são internet pública. */
    private const BLOCKED = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16',
        '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        '::/128', '::1/128', '::ffff:0:0/96', '64:ff9b::/96', '64:ff9b:1::/48', '100::/64', '2001::/23', '2001:db8::/32', '2002::/16', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8',
    ];

    /** @throws FetchError */
    public function get(string $url, int $maxBytes, int $seconds = 20, string $accept = '*/*'): Fetched
    {
        [$host, $ip] = $this->target($url);
        $body = '';
        $tooBig = false;
        $ch = curl_init($url);
        if ($ch === false) {
            throw new FetchError('invalid_url');
        }
        curl_setopt_array($ch, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_RESOLVE => [$host . ':443:' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip)],
            CURLOPT_PROXY => '',
            CURLOPT_CONNECTTIMEOUT => min(8, $seconds),
            CURLOPT_TIMEOUT => $seconds,
            CURLOPT_USERAGENT => 'AgentPress/' . Version::CURRENT,
            CURLOPT_HTTPHEADER => ['Accept: ' . $accept],
            CURLOPT_WRITEFUNCTION => static function (\CurlHandle $h, string $chunk) use (&$body, &$tooBig, $maxBytes): int {
                $body .= $chunk;
                if (strlen($body) > $maxBytes) {
                    $tooBig = true;

                    return 0;
                }

                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $type = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $used = curl_getinfo($ch, CURLINFO_PRIMARY_IP);
        curl_close($ch);
        if ($tooBig) {
            throw new FetchError('too_big');
        }
        if ($ok === false) {
            throw new FetchError('unreachable');
        }
        if (is_string($used) && $used !== '' && !self::isPublic(trim($used, '[]'))) {
            throw new FetchError('private_address');
        }
        if ($status >= 300 && $status < 400) {
            throw new FetchError('redirect');
        }
        if ($status !== 200) {
            throw new FetchError('status', $status);
        }

        return new Fetched($body, is_string($type) ? strtolower(trim(explode(';', $type)[0])) : '');
    }

    /**
     * @return array{string, string} nome e IP público conferido
     *
     * @throws FetchError
     */
    protected function target(string $url): array
    {
        $p = parse_url($url);
        if (!is_array($p) || strtolower($p['scheme'] ?? '') !== 'https' || !isset($p['host']) || isset($p['user']) || isset($p['pass']) || ($p['port'] ?? 443) !== 443 || preg_match('/[\x00-\x20\x7F\\\\]/', $url) === 1) {
            throw new FetchError('invalid_url');
        }
        $host = strtolower($p['host']);
        $literal = trim($host, '[]');
        $ips = filter_var($literal, FILTER_VALIDATE_IP) !== false ? [$literal] : $this->resolve($host);
        if ($ips === []) {
            throw new FetchError('unreachable');
        }
        foreach ($ips as $ip) {
            // Basta um endereço interno na resposta para recusar: o nome não é confiável.
            if (!self::isPublic($ip)) {
                throw new FetchError('private_address');
            }
        }

        return [$host, $ips[0]];
    }

    /** @return list<string> */
    protected function resolve(string $host): array
    {
        $ips = gethostbynamel($host) ?: [];
        if (function_exists('dns_get_record')) {
            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $r) {
                if (is_string($r['ipv6'] ?? null)) {
                    $ips[] = $r['ipv6'];
                }
            }
        }

        return array_values(array_unique($ips));
    }

    public static function isPublic(string $ip): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        foreach (self::BLOCKED as $range) {
            [$net, $bits] = explode('/', $range);
            $n = (string) inet_pton($net);
            if (strlen($n) !== strlen($bin)) {
                continue;
            }
            $full = intdiv((int) $bits, 8);
            $rest = (int) $bits % 8;
            if (substr($n, 0, $full) === substr($bin, 0, $full) && ($rest === 0 || (ord($n[$full]) >> (8 - $rest)) === (ord($bin[$full]) >> (8 - $rest)))) {
                return false;
            }
        }

        return true;
    }
}
