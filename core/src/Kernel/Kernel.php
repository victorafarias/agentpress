<?php

declare(strict_types=1);

namespace AgentPress\Kernel;

use AgentPress\Database\LockBusy;
use AgentPress\Http\Context;
use AgentPress\Http\Headers;
use AgentPress\Http\HttpError;
use AgentPress\Http\Https;
use AgentPress\Http\Route;
use AgentPress\Http\Router;
use AgentPress\I18n\Translator;
use AgentPress\Log\FileLogger;
use AgentPress\Plugins\PluginRouter;
use AgentPress\Plugins\Sentinel;
use AgentPress\Plugins\Trials;
use AgentPress\Queue\Queue;
use AgentPress\Settings\Settings;
use AgentPress\Site\Isolation;
use AgentPress\Update\Upgrade;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Recebe a requisição, escolhe a entrada (site, painel, MCP, instalador) e devolve a resposta. */
final class Kernel
{
    private ?ContainerInterface $container = null;
    private string $area = 'public';

    private readonly FileLogger $log;

    public function __construct(private readonly Paths $paths)
    {
        $this->log = new FileLogger($paths);
    }

    public function run(): void
    {
        $request = Request::createFromGlobals();
        ignore_user_abort(true);
        ini_set('display_errors', '0');
        $response = $this->handle($request);
        $this->send($request, $response);
        // O painel nunca carrega plugins, nem depois da resposta: as tarefas deles esperam outra visita.
        $this->afterResponse($this->area !== 'panel');
    }

    public function handle(Request $request): Response
    {
        $area = 'public';
        try {
            $config = Config::load($this->paths->config());
            if ($config === null) {
                return (new \AgentPress\Installer\Installer($this->paths))->handle($request);
            }
            $path = self::relativePath($request, $config->basePath());
            $this->area = $area = self::areaOf($path);
            $c = $this->container($config);
            $response = $this->dispatch($c, $request, $path, $area);
        } catch (HttpError $e) {
            $response = $this->errorPage($request, $e->status, $e->key, $e->params, $area);
        } catch (LockBusy $e) {
            $this->log->warning('Espera longa demais', ['exception' => $e]);
            $response = $this->errorPage($request, 503, 'error.busy', [], $area);
            $response->headers->set('Retry-After', '10');
        } catch (\Throwable $e) {
            $code = strtoupper(bin2hex(random_bytes(4)));
            $this->log->error('Erro inesperado ' . $code, ['exception' => $e, 'codigo' => $code, 'endereco' => $request->getPathInfo(), 'metodo' => $request->getMethod()]);
            $db = $e instanceof \Doctrine\DBAL\Exception\ConnectionException;
            $response = $this->errorPage($request, $db ? 503 : 500, $db ? 'error.database' : 'error.unexpected', ['code' => $code], $area);
        }
        Headers::apply($request, $response, $area);
        if ($this->isolated()) {
            self::service($this->container ?? throw new \LogicException(), Isolation::class)->seal($response);
        }

        return $response->prepare($request);
    }

    public function container(?Config $config = null): ContainerInterface
    {
        if ($this->container === null) {
            $config ??= Config::load($this->paths->config()) ?? throw new \RuntimeException('AgentPress não instalado.');
            $c = ContainerFactory::get($this->paths, $config);
            if (Upgrade::needed($this->paths)) {
                self::service($c, Upgrade::class)->run();
            }
            $this->container = $c;
        }

        return $this->container;
    }

    private function dispatch(ContainerInterface $c, Request $request, string $path, string $area): Response
    {
        if ($path === '/mcp' && self::service($c, Emergency::class)->paused()) {
            // Antes de qualquer consulta: a pausa vale mesmo com o banco fora do ar.
            return \AgentPress\Mcp\Paused::response($request);
        }
        $ctx = self::service($c, Context::class);
        $ctx->request = $request;
        $ctx->path = $path;
        $ctx->area = $area;
        self::service($c, Translator::class)->setLocale(self::service($c, Settings::class)->str('site.locale'));
        if ($area !== 'panel') {
            $sentinel = self::service($c, Sentinel::class);
            [$sentinel->path, $sentinel->machine] = [$path, $area === 'machine'];
            if (!self::service($c, Trials::class)->open($request)) {
                throw new HttpError(403, 'error.forbidden');
            }
        }
        if ($area !== 'public' && !Https::ok($request)) {
            if ($area === 'panel' && $request->isMethodSafe()) {
                return new RedirectResponse('https://' . $request->headers->get('Host') . $request->getRequestUri(), 302);
            }
            throw new HttpError(403, 'error.https');
        }
        $match = self::service($c, Router::class)->match($request->getMethod(), $path);
        if ($area === 'public' && $match === null) {
            $response = self::service($c, PluginRouter::class)->dispatch($request, $path);
            if ($response !== null) {
                return $response;
            }
        }
        if ($match === null || $match === false) {
            if ($area === 'public' && $match === null && $request->isMethodSafe()) {
                $match = ['class' => \AgentPress\Site\SiteController::class, 'method' => 'page', 'route' => new Route('GET', '/'), 'params' => []];
            } else {
                throw new HttpError($match === false ? 405 : 404, $match === false ? 'error.method' : 'error.not_found');
            }
        }
        $controller = $c->get($match['class']);
        if ($area === 'panel') {
            $early = self::service($c, \AgentPress\Panel\Guard::class)->check($match['route']);
            if ($early !== null) {
                return $early;
            }
        }
        /** @var Response $response */
        $response = $controller->{$match['method']}(...$match['params']);
        if ($area === 'panel') {
            self::service($c, \AgentPress\Http\Csrf::class)->attach($response);
        }

        return $response;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public static function service(ContainerInterface $c, string $class): object
    {
        $s = $c->get($class);
        if (!$s instanceof $class) {
            throw new \LogicException('Serviço indisponível: ' . $class);
        }

        return $s;
    }

    private static function areaOf(string $path): string
    {
        if (preg_match('#^/painel(/|$)#', $path) === 1) {
            return 'panel';
        }

        return preg_match('#^/(mcp|oauth|\.well-known)(/|$)#', $path) === 1 ? 'machine' : 'public';
    }

    private static function relativePath(Request $r, string $base): string
    {
        $p = rawurldecode((string) parse_url($r->getRequestUri(), PHP_URL_PATH));
        if ($base !== '' && str_starts_with($p, $base)) {
            $p = substr($p, strlen($base));
        }
        $p = preg_replace('#^/index\.php(?=/|$)#', '', $p) ?? $p;

        return $p === '' ? '/' : (strlen($p) > 1 ? rtrim($p, '/') : $p);
    }

    /** @param array<string, string|int> $params */
    private function errorPage(Request $request, int $status, string $key, array $params, string $area): Response
    {
        return ErrorPage::response($this->paths, $request, $status, $key, $params, $area, $this->guessLocale($request));
    }

    private function guessLocale(Request $r): string
    {
        try {
            if ($this->container !== null) {
                return self::service($this->container, Settings::class)->str('site.locale');
            }
        } catch (\Throwable) {
            // Banco fora do ar: usa o idioma do navegador.
        }

        return str_starts_with(strtolower($r->headers->get('Accept-Language') ?? 'pt'), 'pt') ? 'pt-BR' : 'en';
    }

    private function send(Request $request, Response $response): void
    {
        $finish = function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
        if (!$finish && $this->container !== null && !$response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse && !$response instanceof \Symfony\Component\HttpFoundation\StreamedResponse && Queue::due($this->paths->storage())) {
            // Sem função própria para encerrar: o tamanho declarado faz o navegador concluir sem esperar a fila.
            $response->headers->set('Content-Length', (string) strlen((string) $response->getContent()));
            $response->headers->set('Connection', 'close');
            if (function_exists('apache_setenv')) {
                @apache_setenv('no-gzip', '1');
            }
        }
        $response->send(false);
        self::finish();
    }

    private static function finish(): void
    {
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
    }

    /** A página veio do cache, sem passar pelo núcleo. Encerra a resposta e trabalha na fila. */
    public function workAfterCachedPage(): void
    {
        ignore_user_abort(true);
        ini_set('display_errors', '0');
        self::finish();
        try {
            $config = Config::load($this->paths->config());
            if ($config !== null) {
                $this->container($config);
                $this->afterResponse();
            }
        } catch (\Throwable $e) {
            $this->log->error('Fila após página em cache', ['exception' => $e]);
        }
    }

    /** Se esta requisição mostrou algo que ainda não foi ao ar. */
    private function isolated(): bool
    {
        return $this->container !== null && self::service($this->container, Isolation::class)->active();
    }

    /** Gatilho "após a resposta": a pessoa já recebeu a página, então o tempo que sobra vai para a fila. */
    private function afterResponse(bool $plugins = true): void
    {
        if ($this->container === null || $this->isolated() || !Queue::due($this->paths->storage())) {
            // Prévia e ensaio têm a versão candidata carregada: a fila é trabalho de verdade e espera uma requisição do site no ar.
            return;
        }
        $budget = self::budget();
        if ((int) ini_get('max_execution_time') > 0 && function_exists('set_time_limit')) {
            // Em PHP com threads o limite conta também a espera pela rede, e uma tarefa pode baixar um arquivo grande.
            @set_time_limit(180);
        }
        try {
            self::service($this->container, Queue::class)->work($budget, plugins: $plugins);
        } catch (\Throwable $e) {
            $this->log->error('Fila após a resposta', ['exception' => $e]);
        }
    }

    private static function budget(): float
    {
        $max = (int) ini_get('max_execution_time');
        $used = microtime(true) - (defined('AGENTPRESS_START') && is_float(AGENTPRESS_START) ? AGENTPRESS_START : microtime(true));

        return max(1.0, min(15.0, ($max > 0 ? $max : 60) * 0.5 - $used));
    }
}
