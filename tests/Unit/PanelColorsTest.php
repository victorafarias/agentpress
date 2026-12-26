<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use AgentPress\Theme\Color;
use PHPUnit\Framework\TestCase;

/** O axe confere o contraste do texto, e não o de contornos, ícones e foco: a WCAG 1.4.11 pede 3:1 para eles. */
final class PanelColorsTest extends TestCase
{
    public function testBordersFocusAndStatesStandOutOnEverySurface(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../../docs/design/tokens.css');
        preg_match_all('/([^{}]*)\{([^{}]*)\}/', $css, $blocks, PREG_SET_ORDER);
        $themes = 0;
        foreach ($blocks as [, $name, $body]) {
            preg_match_all('/--([a-z-]+):\s*(#[0-9a-f]{6});/', $body, $m);
            $c = array_combine($m[1], $m[2]);
            if (!isset($c['painel'])) {
                continue;
            }
            ++$themes;
            foreach (['linha-forte', 'pena', 'pena-traco', 'ok', 'atencao', 'falha'] as $mark) {
                foreach (['painel', 'painel-fundo', 'console'] as $surface) {
                    self::assertGreaterThanOrEqual(3.0, Color::contrast($c[$mark], $c[$surface]), trim($name) . ": --$mark sobre --$surface");
                }
            }
        }
        self::assertSame(3, $themes, 'claro, escuro do sistema e escuro escolhido');
    }
}
