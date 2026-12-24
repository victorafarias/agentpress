<?php

declare(strict_types=1);

namespace AgentPress\Http;

/** Casa método e endereço com um controlador. As rotas vêm dos atributos #[Route]. */
final class Router
{
    /** @var list<array{0: string, 1: string, 2: class-string, 3: string, 4: Route}> */
    private array $routes = [];

    /** @param list<class-string> $controllers */
    public function __construct(array $controllers)
    {
        foreach ($controllers as $class) {
            foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
                foreach ($m->getAttributes(Route::class) as $a) {
                    $r = $a->newInstance();
                    $re = '#^' . preg_replace('/\\\\\{(\w+)\\\\\}/', '(?<$1>[^/]+)', preg_quote($r->path, '#')) . '$#D';
                    $this->routes[] = [$r->method, $re, $class, $m->getName(), $r];
                }
            }
        }
        // Endereço fixo vence endereço com parâmetro, seja qual for a ordem dos controladores.
        usort($this->routes, static fn (array $a, array $b): int => substr_count($a[4]->path, '{') <=> substr_count($b[4]->path, '{'));
    }

    /** @return array{class: class-string, method: string, route: Route, params: array<string, string>}|false|null null: não existe; false: método errado */
    public function match(string $method, string $path): array|false|null
    {
        $wrongMethod = false;
        foreach ($this->routes as [$m, $re, $class, $fn, $route]) {
            if (preg_match($re, $path, $found) !== 1) {
                continue;
            }
            if ($m !== $method && !($m === 'GET' && $method === 'HEAD') && $m !== 'ANY') {
                $wrongMethod = true;
                continue;
            }
            $params = [];
            foreach ($found as $k => $v) {
                if (is_string($k)) {
                    $params[$k] = rawurldecode($v);
                }
            }

            return ['class' => $class, 'method' => $fn, 'route' => $route, 'params' => $params];
        }

        return $wrongMethod ? false : null;
    }
}
