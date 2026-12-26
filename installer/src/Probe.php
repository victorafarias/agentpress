<?php

declare(strict_types=1);

namespace AgentPress\Installer;

/**
 * Sonda de hospedagem: mede o que o servidor permite, em vez de confiar no que ele declara.
 * Não depende de nenhuma outra classe, porque também é distribuída como arquivo único
 * (tools/sonda/gerar.php). Os testes que precisam de rede chamam o próprio endereço.
 */
final class Probe
{
    public const EXTENSIONS = ['pdo_mysql', 'mbstring', 'openssl', 'sodium', 'curl', 'fileinfo', 'dom', 'zip'];

    /** A hospedagem pode carregar a extensão e desligar a função de que ela depende: para o sistema, dá no mesmo que faltar. */
    private const FUNCTIONS = ['sodium' => 'sodium_crypto_secretbox', 'curl' => 'curl_exec'];

    /** Texto parecido com o que plugin_write envia: serve para descobrir firewalls. */
    public const CODE_SAMPLE = "namespace Plugin\\Teste;\n\$q = \$pdo->prepare('SELECT * FROM users WHERE id = ? UNION SELECT 1');\n\$dados = \$_POST['x'];\nfile_put_contents(__DIR__ . '/a.txt', base64_decode(\$dados));\ncurl_exec(\$h);\n// ../../etc/passwd <script>alert(1)</script>\n";

    /**
     * @param string $public pasta pública
     * @param string $self URL completa que devolve respond(); recebe &sonda=...
     * @param string $baseUrl URL pública da pasta $public
     * @param string $token segredo das chamadas internas
     */
    public function __construct(
        private readonly string $public,
        private readonly string $self,
        private readonly string $baseUrl,
        private readonly string $token,
        private readonly string $tmp,
    ) {
    }

    /** @return array<string, array<string, mixed>> cada item: ok (bool|null), valor e detalhes */
    public function run(): array
    {
        $loop = $this->loopback();
        $reach = $loop['ok'] === true;
        $skip = ['ok' => null, 'valor' => 'nao_medido'];

        return [
            'php' => ['ok' => PHP_VERSION_ID >= 80300, 'valor' => PHP_VERSION, 'sapi' => PHP_SAPI],
            'extensoes' => $this->extensions(),
            'servidor' => ['ok' => true, 'valor' => $this->server(), 'cdn' => $this->cdn()],
            'https' => ['ok' => str_starts_with($this->baseUrl, 'https://') || $this->isLocal(), 'valor' => (string) parse_url($this->baseUrl, PHP_URL_SCHEME)],
            'escrita_publica' => ['ok' => $this->writable($this->public), 'valor' => $this->writable($this->public)],
            'escrita_fora' => ['ok' => $this->writable(dirname($this->public)), 'valor' => $this->writable(dirname($this->public))],
            'chamada_a_si' => $loop,
            'enderecos' => $reach ? $this->rewrite() : $skip,
            'vazamento' => $reach ? $this->leak() : $skip,
            'autorizacao' => $reach ? $this->authorization() : $skip,
            'bem_conhecidos' => $reach ? $this->wellKnown() : $skip,
            'texto_com_codigo' => $reach ? $this->firewall() : $skip,
            'apos_resposta' => $reach ? $this->afterResponse() : $skip,
            'limites' => $this->limits(),
            'opcache' => $this->opcache(),
            'cron' => ['ok' => null, 'valor' => $this->callable('exec') ? 'linha_de_comando' : 'painel_da_hospedagem'],
            'argon2id' => ['ok' => defined('PASSWORD_ARGON2ID'), 'valor' => defined('PASSWORD_ARGON2ID')],
            'email' => ['ok' => $this->callable('mail'), 'valor' => $this->callable('mail')],
        ];
    }

    /** Responde às chamadas que a sonda faz a si mesma. Devolve null se a requisição não for dela. */
    public static function respond(string $token, string $tmp): ?string
    {
        $what = $_GET['sonda'] ?? null;
        $key = $_GET['chave'] ?? '';
        if (!is_string($what) || !is_string($key) || $token === '' || !hash_equals($token, $key)) {
            return null;
        }
        if ($what === 'depois') {
            $mark = $tmp . '/sonda-depois.txt';
            @unlink($mark);
            ignore_user_abort(true);
            $body = '{"ok":true}';
            // Antes do texto: sem buffer de saída, o echo já envia os cabeçalhos e o navegador ficaria esperando o fim.
            header('Connection: close');
            header('Content-Length: ' . strlen($body));
            echo $body;
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            } else {
                while (ob_get_level() > 0) {
                    ob_end_flush();
                }
                flush();
            }
            usleep(1_500_000);
            file_put_contents($mark, (string) time());

            return '';
        }

        return (string) json_encode([
            'ok' => true,
            'autorizacao' => $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null,
            'corpo' => hash('sha256', (string) file_get_contents('php://input')),
        ]);
    }

    /** @return array<string, mixed> */
    private function extensions(): array
    {
        $missing = array_values(array_filter(self::EXTENSIONS, static fn (string $e): bool => !extension_loaded($e)));
        if (!extension_loaded('gd') && !extension_loaded('imagick')) {
            $missing[] = 'gd';
        }
        foreach (self::FUNCTIONS as $e => $fn) {
            if (extension_loaded($e) && !function_exists($fn)) {
                $missing[] = $e . ' (' . $fn . ')';
            }
        }

        return ['ok' => $missing === [], 'valor' => $missing === [] ? 'completas' : 'faltam', 'faltam' => $missing];
    }

    private function server(): string
    {
        $s = $_SERVER['SERVER_SOFTWARE'] ?? '';

        return is_string($s) && $s !== '' ? (string) preg_replace('/[^\w .\/()-]/', '', $s) : 'desconhecido';
    }

    private function cdn(): ?string
    {
        foreach (['HTTP_CF_RAY' => 'cloudflare', 'HTTP_X_HCDN_REQUEST_ID' => 'hostinger', 'HTTP_CDN_LOOP' => 'cdn', 'HTTP_X_FORWARDED_FOR' => 'proxy'] as $h => $name) {
            if (isset($_SERVER[$h])) {
                return $name;
            }
        }

        return null;
    }

    private function isLocal(): bool
    {
        $h = (string) parse_url($this->baseUrl, PHP_URL_HOST);

        return in_array($h, ['localhost', '127.0.0.1'], true) || str_ends_with($h, '.localhost');
    }

    private function writable(string $dir): bool
    {
        $f = $dir . '/.agentpress-teste-' . bin2hex(random_bytes(4));
        $ok = @file_put_contents($f, 'x') === 1;
        @unlink($f);

        return $ok;
    }

    private function callable(string $fn): bool
    {
        $off = array_map(trim(...), explode(',', (string) ini_get('disable_functions')));

        return function_exists($fn) && !in_array($fn, $off, true);
    }

    /** @return array<string, mixed> */
    private function loopback(): array
    {
        $t = microtime(true);
        [$status, $body, $error] = $this->http($this->url('eco'));
        $ok = $status === 200 && str_contains($body, '"ok":true');

        return ['ok' => $ok, 'valor' => $ok ? 'funciona' : 'bloqueada', 'status' => $status, 'ms' => (int) ((microtime(true) - $t) * 1000), 'erro' => $error];
    }

    /** @return array<string, mixed> */
    private function rewrite(): array
    {
        [$status] = $this->http($this->baseUrl . '/agentpress-teste-de-endereco?sonda=eco&chave=' . $this->token);

        return ['ok' => $status === 200, 'valor' => $status]
            // Quem lê o relatório não tem como distinguir "não aceita" de "ainda não leu".
            + ($status !== 200 && str_contains($this->server(), 'LiteSpeed') ? ['nota' => 'o OpenLiteSpeed pode seguir com as regras antigas do .htaccess até reiniciar'] : []);
    }

    /**
     * Um arquivo de texto dentro de agentpress-dados/ não pode ser lido pela internet.
     *
     * @return array<string, mixed>
     */
    private function leak(): array
    {
        $dir = $this->public . '/agentpress-dados';
        $made = !is_dir($dir);
        if (!is_dir($dir) && !@mkdir($dir, 0o755, true)) {
            return ['ok' => null, 'valor' => 'sem_escrita'];
        }
        $name = 'teste-' . bin2hex(random_bytes(6)) . '.txt';
        $secret = bin2hex(random_bytes(16));
        file_put_contents($dir . '/' . $name, $secret);
        [$status, $body] = $this->http($this->baseUrl . '/agentpress-dados/' . $name);
        @unlink($dir . '/' . $name);
        if ($made) {
            @rmdir($dir);
        }

        return ['ok' => !str_contains($body, $secret), 'valor' => $status];
    }

    /** @return array<string, mixed> */
    private function authorization(): array
    {
        [$status, $body] = $this->http($this->url('eco'), ['Authorization: Bearer agentpress-teste']);
        $d = json_decode($body, true);
        $ok = is_array($d) && ($d['autorizacao'] ?? null) === 'Bearer agentpress-teste';

        return ['ok' => $ok, 'valor' => $ok ? 'chega' : 'removido', 'status' => $status];
    }

    /** @return array<string, mixed> */
    private function wellKnown(): array
    {
        [$status, $body] = $this->http($this->baseUrl . '/.well-known/agentpress-teste?sonda=eco&chave=' . $this->token);

        return ['ok' => $status === 200 && str_contains($body, '"ok":true'), 'valor' => $status];
    }

    /** @return array<string, mixed> */
    private function firewall(): array
    {
        $json = (string) json_encode(['jsonrpc' => '2.0', 'method' => 'tools/call', 'params' => ['name' => 'plugin_write', 'arguments' => ['content' => self::CODE_SAMPLE]]]);
        [$status, $body] = $this->http($this->url('eco'), ['Content-Type: application/json'], $json);
        $d = json_decode($body, true);
        $ok = $status === 200 && is_array($d) && ($d['corpo'] ?? null) === hash('sha256', $json);

        return ['ok' => $ok, 'valor' => $ok ? 'liberado' : 'bloqueado', 'status' => $status];
    }

    /** @return array<string, mixed> */
    private function afterResponse(): array
    {
        $mark = $this->tmp . '/sonda-depois.txt';
        @unlink($mark);
        $t = microtime(true);
        [$status] = $this->http($this->url('depois'));
        $ms = (int) ((microtime(true) - $t) * 1000);
        for ($i = 0; $i < 15 && !is_file($mark); ++$i) {
            usleep(200_000);
            clearstatcache();
        }
        $ran = is_file($mark);
        @unlink($mark);

        return ['ok' => $ran && $ms < 1400, 'valor' => !$ran ? 'interrompido' : ($ms < 1400 ? 'funciona' : 'segura_a_resposta'), 'ms' => $ms, 'status' => $status];
    }

    /** @return array<string, mixed> */
    private function limits(): array
    {
        $mem = (string) ini_get('memory_limit');
        $bytes = self::bytes($mem);
        $time = (int) ini_get('max_execution_time');

        return [
            'ok' => ($bytes < 0 || $bytes >= 134_217_728) && ($time === 0 || $time >= 30),
            'valor' => $mem . ', ' . $time . ' s', 'memoria' => $mem, 'segundos' => $time,
            'pode_estender' => $this->callable('set_time_limit') && @set_time_limit(max($time, 30)),
            'envio' => (string) ini_get('upload_max_filesize'), 'corpo' => (string) ini_get('post_max_size'),
        ];
    }

    /** @return array<string, mixed> */
    private function opcache(): array
    {
        $on = extension_loaded('Zend OPcache') && filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOL);

        return ['ok' => $on, 'valor' => $on, 'arquivos' => (int) ini_get('opcache.max_accelerated_files'), 'confere_data' => filter_var(ini_get('opcache.validate_timestamps'), FILTER_VALIDATE_BOOL), 'intervalo' => (int) ini_get('opcache.revalidate_freq')];
    }

    public static function bytes(string $v): int
    {
        $n = (int) $v;

        return match (strtoupper(substr(trim($v), -1))) {
            'G' => $n * 1_073_741_824, 'M' => $n * 1_048_576, 'K' => $n * 1024, default => $n,
        };
    }

    private function url(string $what): string
    {
        return $this->self . (str_contains($this->self, '?') ? '&' : '?') . 'sonda=' . $what . '&chave=' . $this->token;
    }

    /**
     * @param list<string> $headers
     *
     * @return array{int, string, string}
     */
    private function http(string $url, array $headers = [], ?string $body = null): array
    {
        if (!function_exists('curl_init') || !function_exists('curl_exec')) {
            return [0, '', 'sem curl'];
        }
        $h = curl_init($url);
        if ($h === false) {
            return [0, '', 'endereço inválido'];
        }
        curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'AgentPress-Sonda']);
        if ($body !== null) {
            curl_setopt($h, CURLOPT_POSTFIELDS, $body);
        }
        // Contêiner local: o endereço público (porta publicada) não existe do lado de dentro.
        $inside = getenv('AGENTPRESS_LOOPBACK');
        if (is_string($inside) && $inside !== '') {
            curl_setopt($h, CURLOPT_CONNECT_TO, [parse_url($url, PHP_URL_HOST) . ':' . (parse_url($url, PHP_URL_PORT) ?? 80) . ':' . $inside]);
        }
        $r = curl_exec($h);
        $status = (int) curl_getinfo($h, CURLINFO_RESPONSE_CODE);
        $error = curl_error($h);

        return [$status, is_string($r) ? $r : '', $error];
    }
}
