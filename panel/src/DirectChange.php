<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Content\Changeset;
use AgentPress\Content\Changesets;
use AgentPress\Database\Db;
use AgentPress\I18n\Translator;
use AgentPress\Mcp\ToolError;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;

/**
 * Uma mudança feita na tela passa pelo mesmo caminho das mudanças do agente: um pacote com nome, publicado na hora,
 * que aparece em Histórico e pode ser desfeito. Ou entra inteira, ou nada muda.
 */
final readonly class DirectChange
{
    public function __construct(private Changesets $changesets, private AuditLog $audit, private Db $db, private Translator $t, private Settings $settings)
    {
    }

    /**
     * @param string $title chave do texto que dá nome à mudança
     * @param array<string, string|int> $params
     * @param \Closure(Changeset): void $do
     *
     * @throws ToolError
     */
    public function run(string $title, array $params, Actor $by, \Closure $do): Changeset
    {
        // O histórico fala o idioma do site, e não o de quem está na tela.
        $name = $this->t->t($title, $params, $this->settings->str('site.locale'));
        $reason = $this->t->t('adjust.reason', [], $this->settings->str('site.locale'));
        try {
            $c = $this->db->tx(function () use ($name, $reason, $by, $do): Changeset {
                $c = $this->changesets->open($name, $reason, $by);
                $do($c);

                return $this->changesets->publish($c, $by);
            });
        } catch (ToolError $e) {
            $this->audit->write($by, 'changeset.published', 'error', ['error' => $e->error, 'panel' => $name]);
            throw $e;
        }
        $this->audit->write($by, 'changeset.published', 'ok', ['panel' => $name], 'changeset', $c->publicId, $c->id);

        return $c;
    }

    /**
     * O erro em palavras de quem está na tela. Os detalhes de uma ferramenta são para o agente e estão em inglês.
     *
     * @return array{chave: string, params: array<string, string|int|float>}
     */
    public function problem(ToolError $e): array
    {
        foreach (Data::maps($e->details, 'problems') as $p) {
            $parts = explode('.', Data::str($p, 'field'));
            // O nome mais de dentro é o mais exato. No botão do aviso, não: o fundo e o texto dele têm regra própria, e não a de um bloco.
            foreach ($parts[0] === 'cookie_button' ? $parts : array_reverse($parts) as $part) {
                if ($this->t->has('adjust.e_' . $part)) {
                    // Um código sem linha apontada é recusado inteiro: passou do tamanho.
                    $whole = !isset($p['line']) && $this->t->has('adjust.e_' . $part . '_size') ? '_size' : '';

                    return ['chave' => 'adjust.e_' . $part . $whole, 'params' => ['line' => Data::int($p, 'line')]];
                }
            }
        }

        return $this->t->has('adjust.e_' . $e->error) ? ['chave' => 'adjust.e_' . $e->error, 'params' => $e->params] : ['chave' => 'tool.' . $e->error, 'params' => $e->params];
    }
}
