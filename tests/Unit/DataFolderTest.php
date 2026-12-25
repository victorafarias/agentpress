<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use AgentPress\Installer\Installer;
use AgentPress\Installer\Setup;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Kernel;
use AgentPress\Kernel\Paths;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/** Vários sites na mesma conta de hospedagem: cada um acha a própria pasta de dados, e só ela. */
final class DataFolderTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    private string $account;

    private string|false $env;

    protected function setUp(): void
    {
        $this->env = getenv('AGENTPRESS_DATA');
        putenv('AGENTPRESS_DATA');
        $this->account = sys_get_temp_dir() . '/agentpress-conta-' . bin2hex(random_bytes(4));
        mkdir($this->account);
    }

    protected function tearDown(): void
    {
        if ($this->env !== false) {
            putenv('AGENTPRESS_DATA=' . $this->env);
        }
        self::remove($this->account);
    }

    public function testNeighbourSitesHaveTheirOwnData(): void
    {
        $dirs = [];
        foreach (['um', 'dois', 'tres'] as $name) {
            $public = $this->folder('public_html/' . $name);
            self::assertNull(Config::load($this->detect($public)->config()), "$name abriria com a configuração de outro site");
            $dirs[$name] = $this->install($public, $name);
        }
        self::assertCount(3, array_unique($dirs));
        self::assertSame($this->account . '/public_html/agentpress-dados', $dirs['um'], 'o primeiro fica com o nome simples');
        foreach ($dirs as $name => $dir) {
            $paths = $this->detect($this->account . '/public_html/' . $name);
            self::assertSame($dir, $paths->data);
            self::assertSame("https://$name.example", Config::load($paths->config())?->url());
        }
    }

    public function testSecondSiteOpensTheInstaller(): void
    {
        $this->install($this->folder('public_html/um'), 'um');
        $response = (new Kernel($this->detect($this->folder('public_html/dois'))))->handle(Request::create('https://dois.example/'));
        self::assertSame(302, $response->getStatusCode());
        self::assertStringEndsWith('/instalar', (string) $response->headers->get('Location'));
    }

    /** O subdomínio criado dentro do site principal, quando os dados do principal também ficaram ali dentro. */
    public function testSiteInsideAnotherSite(): void
    {
        $main = $this->install($this->folder('public_html'), 'principal', false);
        self::assertSame($this->account . '/public_html/agentpress-dados', $main);
        $blog = $this->install($this->folder('public_html/blog'), 'blog');
        self::assertNotSame($main, $blog);
        self::assertSame($main, $this->detect($this->account . '/public_html')->data);
        self::assertSame($blog, $this->detect($this->account . '/public_html/blog')->data);
    }

    /** Na ordem contrária, o principal não pode gravar por cima da configuração do que já estava ali. */
    public function testInstallingNeverOverwritesTheSettingsOfAnother(): void
    {
        $blog = $this->install($this->folder('public_html/blog'), 'blog');
        $main = $this->install($this->folder('public_html'), 'principal', false);
        self::assertNotSame($blog, $main);
        self::assertSame('https://blog.example', Config::load($blog . '/config.php')?->url());
        self::assertSame($main, $this->detect($this->account . '/public_html')->data);
    }

    public function testInstallationFromBeforeKeepsItsData(): void
    {
        $public = $this->folder('casa/public_html');
        $dir = $this->account . '/casa/agentpress-dados';
        Setup::folders($dir);
        Config::write($dir . '/config.php', self::values('casa'));
        self::assertFileDoesNotExist($public . '/' . Paths::POINTER);
        self::assertSame($dir, $this->detect($public)->data);

        // Dados dentro da pasta pública: o arquivo que os aponta já existia.
        $inside = $this->folder('interna/public_html');
        file_put_contents($inside . '/' . Paths::POINTER, "<?php\nreturn 'agentpress-dados';\n");
        self::assertSame($inside . '/agentpress-dados', $this->detect($inside)->data);
    }

    public function testMovingTheAccountOrLosingThePointerKeepsTheData(): void
    {
        $this->install($this->folder('sites/um'), 'um');
        $two = $this->install($this->folder('sites/dois'), 'dois');
        unlink($this->account . '/sites/dois/' . Paths::POINTER);
        self::assertSame($two, $this->detect($this->account . '/sites/dois')->data, 'sem o arquivo, a pasta ainda diz de quem são os dados');

        rename($this->account . '/sites', $this->account . '/outros');
        rename($this->account . '/outros/um', $this->account . '/outros/www');
        $moved = $this->detect($this->account . '/outros/www');
        self::assertSame($this->account . '/outros/agentpress-dados', $moved->data);
        self::assertSame('https://um.example', Config::load($moved->config())?->url());
    }

    /** O caminho de "Restaurar no mesmo lugar" do manual: config.php muda de nome e o instalador abre de novo. */
    public function testRestoringInPlaceKeepsTheFolder(): void
    {
        $this->install($this->folder('sites/um'), 'um');
        $public = $this->folder('sites/dois');
        $dir = $this->install($public, 'dois');
        rename($dir . '/config.php', $dir . '/config-antigo.php');
        self::assertSame($dir, $this->detect($public)->data);
        self::assertSame($dir, $this->install($public, 'dois'));
        self::assertFileExists($dir . '/config-antigo.php');
    }

    private function folder(string $path): string
    {
        $dir = $this->account . '/' . $path;
        if (!is_dir($dir)) {
            mkdir($dir, 0o755, true);
        }

        return $dir;
    }

    private function detect(string $public): Paths
    {
        return Paths::detect(self::ROOT, $public);
    }

    /** O que o instalador faz com as pastas, do passo do servidor ao último. */
    private function install(string $public, string $name, bool $outside = true): string
    {
        $installer = new Installer($this->detect($public));
        $dir = (new \ReflectionMethod(Installer::class, 'dataDir'))->invoke($installer, ['escrita_fora' => ['ok' => $outside]]);
        self::assertIsString($dir);
        Setup::folders($dir);
        (new \ReflectionMethod(Installer::class, 'activate'))->invoke($installer, new Paths(self::ROOT, $public, $dir), self::values($name));

        return $dir;
    }

    /** @return array<string, mixed> */
    private static function values(string $name): array
    {
        return Setup::config("https://$name.example", ['host' => 'localhost', 'name' => $name, 'user' => $name], 'senha');
    }

    private static function remove(string $dir): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        /** @var \SplFileInfo $f */
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }
}
