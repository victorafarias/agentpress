<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Uma hospedagem sem uma extensão obrigatória, ou com a função dela desligada. O instalador tem de chegar à tela que
 * diz o que falta, e não parar antes na página de erro. Em outro processo: não se desliga uma função neste.
 */
final class InstallerWithoutExtensionsTest extends TestCase
{
    private const VISIT = <<<'PHP'
        [, $root, $public] = $argv;
        require $root . '/vendor/autoload.php';
        $browser = str_repeat('a', 43);
        $out = [];
        foreach ([['POST', 'idioma', ['locale' => 'pt-BR', '_csrf' => hash('sha256', 'csrf|' . $browser)]], ['GET', 'servidor', []]] as [$method, $step, $form]) {
            $request = Symfony\Component\HttpFoundation\Request::create('http://127.0.0.1:1/instalar/' . $step, $method, $form, ['ap_instalador' => $browser], [], ['HTTP_ACCEPT_LANGUAGE' => 'pt-BR']);
            $response = (new AgentPress\Kernel\Kernel(AgentPress\Kernel\Paths::detect($root, $public)))->handle($request);
            $out[] = [$response->getStatusCode(), (string) $response->getContent()];
        }
        echo json_encode($out, JSON_THROW_ON_ERROR);
        PHP;

    private string $account;

    protected function setUp(): void
    {
        $this->account = sys_get_temp_dir() . '/agentpress-extensoes-' . bin2hex(random_bytes(4));
        mkdir($this->account . '/public_html', 0o755, true);
    }

    protected function tearDown(): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->account, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        /** @var \SplFileInfo $f */
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($this->account);
    }

    /** @return array<string, array{string, string, int}> */
    public static function missing(): array
    {
        return [
            'a que cifra as respostas' => ['sodium_crypto_secretbox', 'sodium (sodium_crypto_secretbox)', 422],
            'a que chama endereços' => ['curl_exec', 'curl (curl_exec)', 303],
        ];
    }

    #[DataProvider('missing')]
    public function testTheWizardSaysWhatIsMissing(string $function, string $name, int $first): void
    {
        [[$status, $body], [$then, $page]] = $this->visit($function);
        self::assertSame($first, $status, $body);
        self::assertSame(200, $then, $page);
        self::assertStringContainsString('Faltam: ' . $name . '.', $page);
        if ($first === 422) {
            self::assertStringContainsString('Faltam: ' . $name . '.', $body, 'sem guardar o idioma, a verificação vem já no primeiro passo');
        }
    }

    /** @return array{array{int, string}, array{int, string}} */
    private function visit(string $disabled): array
    {
        $env = array_diff_key(getenv(), ['AGENTPRESS_DATA' => '', 'AGENTPRESS_LOOPBACK' => '']);
        $p = proc_open([PHP_BINARY, '-d', 'disable_functions=' . $disabled, '-r', self::VISIT, dirname(__DIR__, 2), $this->account . '/public_html'], [1 => ['pipe', 'w']], $pipes, null, ['TMPDIR' => $this->account] + $env);
        self::assertIsResource($p);
        $out = (string) stream_get_contents($pipes[1]);
        proc_close($p);
        $d = json_decode($out, true);
        self::assertIsArray($d, $out);

        /** @var array{array{int, string}, array{int, string}} $d */
        return $d;
    }
}
