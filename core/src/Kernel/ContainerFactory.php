<?php

declare(strict_types=1);

namespace AgentPress\Kernel;

use AgentPress\Database\Migrator;
use AgentPress\Http\Router;
use AgentPress\I18n\Translator;
use AgentPress\Log\FileLogger;
use AgentPress\Mcp\ToolProvider;
use AgentPress\Mcp\ToolRegistry;
use AgentPress\Queue\JobHandler;
use AgentPress\Queue\Queue;
use AgentPress\System\DailyJob;
use AgentPress\System\DailyTask;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Alias;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Contêiner de dependências compilado em um arquivo PHP. Todas as classes de core/src e panel/src
 * são ligadas pelo tipo dos parâmetros; aqui ficam só as exceções. Vem pronto no pacote de instalação.
 */
final class ContainerFactory
{
    private const SYNTHETIC = [Paths::class, Config::class];

    /** Espaço de nomes do arquivo gerado. É do AgentPress, então o empacotador não o renomeia. */
    private const COMPILED = 'AgentPress\Compiled';

    /** Quem atende cada interface. */
    private const IMPLEMENTATIONS = [
        \AgentPress\Content\ChangesetExtensions::class => \AgentPress\Content\ChangesetParts::class,
        \AgentPress\Mcp\PluginTools::class => \AgentPress\Plugins\Host::class,
        \AgentPress\Theme\ComponentData::class => \AgentPress\Plugins\Host::class,
    ];

    public static function get(Paths $paths, Config $config): ContainerInterface
    {
        $name = 'Container_' . self::fingerprint($paths, $config->dev());
        $class = self::COMPILED . '\\' . $name;
        if (!class_exists($class, false)) {
            $file = $paths->root . '/core/' . $name . '.php';
            if (!is_file($file)) {
                $file = $paths->storage('cache') . '/' . $name . '.php';
                if (!is_file($file)) {
                    self::dump($paths->root, $name, $file);
                }
            }
            require_once $file;
        }
        /** @var \Symfony\Component\DependencyInjection\Container $c */
        $c = new $class();
        $c->set(Paths::class, $paths);
        $c->set(Config::class, $config);

        return $c;
    }

    public static function dump(string $root, string $name, string $file): void
    {
        $code = (new PhpDumper(self::build($root)))->dump(['class' => $name, 'namespace' => self::COMPILED]);
        if (!is_string($code)) {
            throw new \LogicException('Contêiner em formato inesperado.');
        }
        $tmp = $file . '.' . bin2hex(random_bytes(4));
        file_put_contents($tmp, $code);
        rename($tmp, $file);
    }

    public static function fingerprint(Paths $paths, bool $dev = false): string
    {
        $seed = Version::stamp();
        if ($dev) {
            foreach (self::classes($paths->root) as $f) {
                $seed .= filemtime($f);
            }
        }

        return substr(hash('sha256', $seed), 0, 12);
    }

    public static function build(string $root): ContainerBuilder
    {
        $b = new ContainerBuilder();
        $controllers = $jobs = $tools = $daily = [];
        foreach (self::services(array_keys(self::classes($root))) as $class) {
            $r = new \ReflectionClass($class);
            // Tudo público: o Kernel, o instalador e os testes pedem serviços pelo nome da classe.
            $b->autowire($class, $class)->setPublic(true);
            if (str_ends_with($class, 'Controller')) {
                $controllers[] = $class;
            }
            if ($r->implementsInterface(JobHandler::class)) {
                /** @var class-string<JobHandler> $class */
                $jobs[$class::type()] = $class;
            }
            if ($r->implementsInterface(ToolProvider::class)) {
                $tools[] = $class;
            }
            if ($r->implementsInterface(DailyTask::class)) {
                $daily[] = $class;
            }
        }
        foreach (self::SYNTHETIC as $s) {
            $b->register($s, $s)->setSynthetic(true)->setPublic(true);
        }
        sort($controllers);
        sort($tools);
        sort($daily);
        ksort($jobs);
        $b->setAlias(LoggerInterface::class, new Alias(FileLogger::class, true));
        $b->setAlias(ContainerInterface::class, 'service_container');
        foreach (self::IMPLEMENTATIONS as $interface => $class) {
            $b->setAlias($interface, new Alias($class, true));
        }
        $b->getDefinition(Router::class)->setArgument('$controllers', $controllers);
        $b->getDefinition(Queue::class)->setArgument('$handlers', $jobs)->setArgument('$container', new Reference('service_container'));
        $b->getDefinition(ToolRegistry::class)->setArgument('$providers', $tools)->setArgument('$container', new Reference('service_container'));
        $b->getDefinition(Translator::class)->setFactory([self::class, 'translator'])->setArguments([new Reference(Paths::class)]);
        $b->getDefinition(Migrator::class)->setFactory([self::class, 'migrator'])->setArguments([new Reference(\AgentPress\Database\Db::class), new Reference(Paths::class)]);
        $b->getDefinition(DailyJob::class)->setArgument('$tasks', $daily);
        $b->compile();

        return $b;
    }

    /** Classes cujos argumentos são configurados à mão em build(). */
    private const MANUAL = [Router::class, Queue::class, ToolRegistry::class, DailyJob::class, Translator::class, Migrator::class];

    /**
     * Separa serviços de objetos de valor: só é serviço a classe cujos parâmetros obrigatórios
     * são, todos, outros serviços.
     *
     * @param list<class-string> $classes
     *
     * @return list<class-string>
     */
    private static function services(array $classes): array
    {
        $known = array_fill_keys([...self::SYNTHETIC, LoggerInterface::class, ContainerInterface::class], []) + array_map(static fn (string $c): array => [$c], self::IMPLEMENTATIONS);
        foreach ($classes as $class) {
            $r = new \ReflectionClass($class);
            if (!$r->isInstantiable() || $r->isSubclassOf(\Throwable::class) || in_array($class, self::SYNTHETIC, true)) {
                continue;
            }
            $needs = [];
            foreach (in_array($class, self::MANUAL, true) ? [] : ($r->getConstructor()?->getParameters() ?? []) as $p) {
                $t = $p->getType();
                if (!$p->isDefaultValueAvailable()) {
                    $needs[] = $t instanceof \ReflectionNamedType && !$t->isBuiltin() ? $t->getName() : '';
                }
            }
            $known[$class] = $needs;
        }
        do {
            $before = count($known);
            $known = array_filter($known, static fn (array $needs): bool => array_filter($needs, static fn (string $n): bool => !isset($known[$n])) === []);
        } while (count($known) < $before);

        return array_values(array_filter($classes, static fn (string $c): bool => isset($known[$c]) && !in_array($c, self::SYNTHETIC, true)));
    }

    public static function translator(Paths $p): Translator
    {
        return new Translator($p->root . '/core/lang');
    }

    public static function migrator(\AgentPress\Database\Db $db, Paths $p): Migrator
    {
        return new Migrator($db, $p->root . '/core/migrations');
    }

    /** @return array<class-string, string> */
    private static function classes(string $root): array
    {
        $out = [];
        foreach (['core/src' => 'AgentPress\\', 'panel/src' => 'AgentPress\\Panel\\'] as $dir => $ns) {
            $base = $root . '/' . $dir;
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
            /** @var \SplFileInfo $f */
            foreach ($it as $f) {
                if ($f->getExtension() !== 'php' || str_starts_with(str_replace('\\', '/', substr($f->getPathname(), strlen($base))), '/Plugin/')) {
                    // Plugin/ é a API pública: objetos entregues aos plugins, não serviços.
                    continue;
                }
                $class = $ns . str_replace('/', '\\', substr(str_replace('\\', '/', $f->getPathname()), strlen($base) + 1, -4));
                if (class_exists($class) || interface_exists($class)) {
                    $out[$class] = $f->getPathname();
                }
            }
        }
        ksort($out);

        return $out;
    }
}
