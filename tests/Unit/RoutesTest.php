<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use AgentPress\Http\Route;
use PHPUnit\Framework\TestCase;

/** Toda rota nova passa por aqui: quem pode abrir, o que pede senha de novo e o que muda dados. */
final class RoutesTest extends TestCase
{
    /** Telas do painel que existem justamente para quem ainda não entrou. */
    private const OPEN = ['/painel/entrar', '/painel/codigo', '/painel/sair', '/painel/esqueci', '/painel/redefinir/{token}', '/painel/convite/{token}'];

    /** Ações que dão ou ampliam acesso, ou mexem em segredo. */
    private const SUDO = ['/painel/agentes/novo', '/painel/agentes/{id}/token', '/painel/autorizar', '/painel/conta/2fa', '/painel/conta/2fa/desligar', '/painel/conta/codigos', '/painel/sistema/email', '/painel/pessoas/convidar', '/painel/pessoas/equipe/{id}/papel', '/painel/pessoas/equipe/{id}/situacao', '/painel/pessoas/dados', '/painel/pessoas/mensagens', '/painel/pessoas/cookies/servicos', '/painel/plugins/{slug}/ligar', '/painel/plugins/{slug}/voltar', '/painel/plugins/{slug}/ajustes'];

    public function testPanelRoutesDeclareWhoCanUseThem(): void
    {
        $sudo = [];
        foreach ($this->routes() as [$r, $where]) {
            $panel = str_starts_with($r->path, '/painel');
            self::assertSame($panel, $r->area === 'panel', "$where: a área precisa combinar com o endereço");
            self::assertContains($r->method, ['GET', 'POST', 'PUT', 'ANY'], $where);
            if (!$panel) {
                continue;
            }
            self::assertSame(in_array($r->path, self::OPEN, true), $r->role === '', "$where: rota do painel sem papel mínimo");
            self::assertTrue($r->csrf, "$where: formulário sem token");
            self::assertNotSame('ANY', $r->method, $where);
            if ($r->sudo) {
                $sudo[] = $r->path;
            }
        }
        self::assertSame([], array_diff(self::SUDO, $sudo), 'ação sensível sem confirmação de senha');
    }

    /** @return iterable<array{Route, string}> */
    private function routes(): iterable
    {
        $n = 0;
        foreach (['core/src' => 'AgentPress\\', 'panel/src' => 'AgentPress\\Panel\\'] as $dir => $ns) {
            $base = dirname(__DIR__, 2) . '/' . $dir;
            /** @var \SplFileInfo $f */
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)) as $f) {
                if (!str_ends_with($f->getFilename(), 'Controller.php')) {
                    continue;
                }
                $class = $ns . str_replace('/', '\\', substr($f->getPathname(), strlen($base) + 1, -4));
                self::assertTrue(class_exists($class), $class);
                foreach ((new \ReflectionClass($class))->getMethods() as $m) {
                    foreach ($m->getAttributes(Route::class) as $a) {
                        ++$n;
                        yield [$a->newInstance(), $class . '::' . $m->getName()];
                    }
                }
            }
        }
        self::assertGreaterThan(50, $n);
    }
}
