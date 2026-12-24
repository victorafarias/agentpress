<?php

declare(strict_types=1);

namespace AgentPress\Tests;

/**
 * Um servidor web de verdade para um site de teste: o que derruba um processo só pode ser testado de fora dele.
 * Por padrão, o servidor embutido do PHP. Com AP_TEST_SERVER (endereço) e AP_TEST_SERVER_DATA (pasta), usa um
 * servidor já no ar, e a mesma coleção de testes vale para Apache, FPM e LiteSpeed.
 */
final class Server
{
    /** @var resource|null */
    private $process;

    private function __construct(public readonly Site $site, public readonly string $url, private readonly int $port = 0)
    {
    }

    /** @param array<string, mixed> $answers */
    public static function start(array $answers = []): self
    {
        $given = getenv('AP_TEST_SERVER');
        $data = getenv('AP_TEST_SERVER_DATA');
        if (is_string($given) && $given !== '' && is_string($data)) {
            return new self(Site::create($answers, $given, $data), $given);
        }
        $port = self::freePort();
        $s = new self(Site::create($answers, 'http://127.0.0.1:' . $port), 'http://127.0.0.1:' . $port, $port);
        $s->up();

        return $s;
    }

    /**
     * Uma porta livre abaixo da faixa que o sistema usa nas conexões de saída (no Linux, de 32768 em diante). Dentro dela,
     * uma conexão com o banco que acabou de fechar prende a porta por um minuto, e o servidor não sobe.
     */
    private static function freePort(): int
    {
        for ($i = 0; $i < 50; ++$i) {
            $port = random_int(20000, 32000);
            $s = @stream_socket_server('tcp://127.0.0.1:' . $port);
            if ($s !== false) {
                fclose($s);

                return $port;
            }
        }
        throw new \RuntimeException('Nenhuma porta livre para o servidor de teste.');
    }

    /** Servidores web repõem um processo que morreu; o embutido do PHP morre junto, então é religado aqui. */
    private function up(): void
    {
        if ($this->port === 0 || ($this->process !== null && proc_get_status($this->process)['running'])) {
            return;
        }
        $root = dirname(__DIR__);
        $this->process = proc_open(
            ['php', '-d', 'memory_limit=128M', '-d', 'max_execution_time=30', '-d', 'zend.assertions=-1', '-S', '127.0.0.1:' . $this->port, '-t', $root . '/public', $root . '/tools/avaliacao/roteador.php'],
            [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', $this->site->paths->data . '/servidor.log', 'w']],
            $pipes,
            $root,
            ['AGENTPRESS_DATA' => $this->site->paths->data, 'AGENTPRESS_ENV' => 'dev', 'PHP_CLI_SERVER_WORKERS' => '8', 'PATH' => (string) getenv('PATH')],
        ) ?: null;
        for ($i = 0; $i < 100; ++$i) {
            if (@fsockopen('127.0.0.1', $this->port) !== false) {
                return;
            }
            usleep(50_000);
        }
        throw new \RuntimeException('O servidor de teste não subiu na porta ' . $this->port . ': ' . @file_get_contents($this->site->paths->data . '/servidor.log'));
    }

    public function stop(): void
    {
        if ($this->process !== null) {
            $pid = proc_get_status($this->process)['pid'];
            foreach (explode(' ', trim((string) @file_get_contents("/proc/$pid/task/$pid/children"))) as $child) {
                $child === '' || posix_kill((int) $child, SIGKILL);
            }
            proc_terminate($this->process, SIGKILL);
            proc_close($this->process);
        }
        $this->site->destroy();
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{status: int, body: string, headers: string}
     */
    public function request(string $method, string $path, string $body = '', array $headers = []): array
    {
        $this->up();
        $h = curl_init($this->url . $path);
        $send = [];
        foreach ($headers as $k => $v) {
            $send[] = "$k: $v";
        }
        curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_CUSTOMREQUEST => $method === '' ? 'GET' : $method, CURLOPT_TIMEOUT => 180, CURLOPT_HTTPHEADER => $send]);
        if ($method !== 'GET') {
            curl_setopt($h, CURLOPT_POSTFIELDS, $body);
        }
        $r = (string) curl_exec($h);
        if ($r === '' && $this->port !== 0) {
            // O processo morreu: a conexão cai um instante antes de o sistema dar a morte por encerrada.
            usleep(100_000);
        }
        $size = (int) curl_getinfo($h, CURLINFO_HEADER_SIZE);

        return ['status' => (int) curl_getinfo($h, CURLINFO_RESPONSE_CODE), 'body' => substr($r, $size), 'headers' => substr($r, 0, $size)];
    }

    /**
     * Várias visitas ao mesmo tempo, seguindo redirecionamentos como um navegador.
     *
     * @param list<string> $paths
     * @param int $abortMs desiste da resposta depois disto; 0 espera
     *
     * @return list<array{status: int, body: string}>
     */
    public function together(array $paths, int $abortMs = 0): array
    {
        $this->up();
        $m = curl_multi_init();
        $all = [];
        foreach ($paths as $p) {
            $h = curl_init($this->url . $p);
            curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT_MS => $abortMs > 0 ? $abortMs : 90_000]);
            curl_multi_add_handle($m, $h);
            $all[] = $h;
        }
        do {
            curl_multi_exec($m, $running);
            curl_multi_select($m, 0.1);
        } while ($running > 0);

        return array_map(static fn (\CurlHandle $h): array => ['status' => (int) curl_getinfo($h, CURLINFO_RESPONSE_CODE), 'body' => (string) curl_multi_getcontent($h)], $all);
    }

    /** @return array{status: int, body: string, headers: string} */
    public function get(string $path): array
    {
        return $this->request('GET', $path);
    }

    /**
     * Formulário enviado do próprio site.
     *
     * @param array<string, string> $data
     *
     * @return array{status: int, body: string, headers: string}
     */
    public function post(string $path, array $data): array
    {
        return $this->request('POST', $path, http_build_query($data), ['Origin' => $this->url, 'Sec-Fetch-Site' => 'same-origin']);
    }
}
