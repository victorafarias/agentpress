<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

/**
 * O que o plugin oferece. Um manipulador é uma função anônima ou [Classe::class, 'metodo'];
 * os parâmetros dele são preenchidos pelo tipo (Site, Request) ou pelo nome.
 */
final class Registry
{
    /** Endereços que pertencem ao sistema. */
    private const RESERVED = '#^/($|painel(/|$)|mcp(/|$)|oauth(/|$)|\.well-known(/|$)|_ap(/|$)|assets(/|$)|media(/|$))#';

    /** @var list<array{method: string, path: string, handler: \Closure|array{class-string, string}, cross_site: bool}> */
    private array $routes = [];
    /** @var array<string, array{data: \Closure|array{class-string, string}, live: bool}> */
    private array $components = [];
    /** @var array<string, list<\Closure|array{class-string, string}>> */
    private array $events = [];
    /** @var array<string, \Closure|array{class-string, string}> */
    private array $jobs = [];
    /** @var array<string, array{minutes: int, handler: \Closure|array{class-string, string}}> */
    private array $schedules = [];
    /** @var array<string, Tool> */
    private array $tools = [];

    /** @internal */
    public function __construct()
    {
    }

    /** @param \Closure|array{class-string, string} $handler */
    public function route(string $method, string $path, \Closure|array $handler, bool $crossSite = false): void
    {
        $method = strtoupper($method);
        if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            throw new \InvalidArgumentException("route: unknown method \"$method\"");
        }
        if (!self::allowed($path)) {
            throw new \InvalidArgumentException("route: \"$path\" is not allowed. Use lowercase paths such as /reservas/{id}. The home page, /painel, /mcp, /oauth, /.well-known, /_ap, /assets and /media belong to the system");
        }
        $this->routes[] = ['method' => $method, 'path' => $path, 'handler' => $handler, 'cross_site' => $crossSite];
    }

    /** @param \Closure|array{class-string, string} $data */
    public function component(string $name, \Closure|array $data, bool $live = false): void
    {
        $this->components[self::name('component', $name)] = ['data' => $data, 'live' => $live];
    }

    /** @param \Closure|array{class-string, string} $handler */
    public function on(string $event, \Closure|array $handler): void
    {
        if (!in_array($event, Events::ALL, true)) {
            throw new \InvalidArgumentException("on: unknown event \"$event\". Events: " . implode(', ', Events::ALL));
        }
        $this->events[$event][] = $handler;
    }

    /** @param \Closure|array{class-string, string} $handler */
    public function job(string $name, \Closure|array $handler): void
    {
        $this->jobs[self::name('job', $name)] = $handler;
    }

    /** @param \Closure|array{class-string, string} $handler */
    public function schedule(string $name, int $everyMinutes, \Closure|array $handler): void
    {
        $this->schedules[self::name('schedule', $name)] = ['minutes' => max(10, $everyMinutes), 'handler' => $handler];
    }

    public function tool(Tool $tool): void
    {
        if (isset($this->tools[$tool->name])) {
            throw new \InvalidArgumentException("tool: \"{$tool->name}\" registered twice");
        }
        $this->tools[$tool->name] = $tool;
    }

    /**
     * @internal
     *
     * @return array{routes: list<array{method: string, path: string, handler: \Closure|array{class-string, string}, cross_site: bool}>, components: array<string, array{data: \Closure|array{class-string, string}, live: bool}>, events: array<string, list<\Closure|array{class-string, string}>>, jobs: array<string, \Closure|array{class-string, string}>, schedules: array<string, array{minutes: int, handler: \Closure|array{class-string, string}}>, tools: array<string, Tool>}
     */
    public function items(): array
    {
        return ['routes' => $this->routes, 'components' => $this->components, 'events' => $this->events, 'jobs' => $this->jobs, 'schedules' => $this->schedules, 'tools' => $this->tools];
    }

    /** @internal o endereço pode ser de um plugin */
    public static function allowed(string $path): bool
    {
        return preg_match('#^/[a-z0-9{}_/.-]*$#D', $path) === 1 && preg_match(self::RESERVED, $path) !== 1;
    }

    private static function name(string $what, string $name): string
    {
        if (preg_match('/^[a-z][a-z0-9_-]{1,39}$/D', $name) !== 1) {
            throw new \InvalidArgumentException("$what: \"$name\" is not a valid name. Use lowercase letters, numbers, - and _");
        }

        return $name;
    }
}
