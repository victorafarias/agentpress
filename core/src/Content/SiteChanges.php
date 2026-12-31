<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Audit\Actor;
use AgentPress\Database\Db;
use AgentPress\Kernel\Kernel;
use AgentPress\Mcp\ToolError;
use AgentPress\Media\MediaLibrary;
use AgentPress\Settings\Settings;
use AgentPress\Settings\SettingsEditor;
use AgentPress\Site\PageCache;
use AgentPress\Support\Data;
use AgentPress\Tracking\Tracking;
use Psr\Container\ContainerInterface;

/**
 * Configurações, medição, redirecionamentos, termos e dados de mídia dentro de um pacote. Entram com as páginas, na mesma transação.
 * Se alguém mudou o mesmo valor direto no site depois que o pacote partiu dele, nada entra: o valor mais novo não é apagado sem ninguém ver.
 */
final readonly class SiteChanges implements ChangesetExtensions
{
    /** O que pede a permissão de configurações para ser gravado, e por isso também para entrar ou sair do ar. */
    private const SETTINGS_SCOPE = [StagedWrites::SETTING, StagedWrites::REDIRECT];

    public function __construct(
        private Db $db,
        private StagedWrites $staged,
        private Settings $settings,
        private Redirects $redirects,
        private Terms $terms,
        private MediaLibrary $media,
        private PageCache $cache,
        private ContainerInterface $services,
    ) {
    }

    public function has(Changeset $c): bool
    {
        return $this->staged->in($c) !== [];
    }

    public function scopes(Changeset $c): array
    {
        return array_filter($this->staged->in($c), static fn (StagedWrite $w): bool => in_array($w->kind, self::SETTINGS_SCOPE, true)) === [] ? [] : ['settings:write'];
    }

    public function describe(Changeset $c, bool $full = false): array
    {
        return array_map(static fn (StagedWrite $w): array => [
            'kind' => $w->kind, 'handle' => $w->handle, 'title' => self::title($w),
            'operation' => $w->before === null ? 'create' : ($w->after === null || (Data::bool($w->after, 'trashed') && !Data::bool($w->before, 'trashed')) ? 'trash' : 'update'),
            'changes' => Diff::of(self::readable($w, $w->before), self::readable($w, $w->after), PHP_INT_MAX, $full),
        ], $this->staged->in($c));
    }

    public function conflicts(Changeset $c): array
    {
        $out = [];
        foreach ($c->status === 'open' ? $this->staged->in($c) : [] as $w) {
            $live = $this->live($w);
            if (!StagedWrites::same($live, $w->before)) {
                $out[] = self::conflict($w, $live);
            }
        }

        return $out;
    }

    public function prepare(Changeset $c, Actor $by): void
    {
    }

    /** O que as páginas do pacote citam precisa existir antes delas: termos e mídia. As configurações vão junto. */
    public function begin(Changeset $c, Actor $by): void
    {
        $writes = $this->staged->in($c);
        // Uma tentativa anterior desta transação pode ter deixado aqui valores que não valem.
        $this->settings->forget();
        foreach ($writes as $w) {
            if ($w->kind === StagedWrites::SETTING) {
                // Lê de novo e segura a linha: uma gravação direta que chegou agora conta como mudança.
                $this->settings->hold($w->handle);
            }
        }
        $conflicts = $this->conflicts($c);
        if ($conflicts !== []) {
            throw self::error($conflicts);
        }
        $settings = [];
        foreach ($writes as $w) {
            if ($w->kind === StagedWrites::SETTING && $w->after !== null) {
                $settings[$w->handle] = $w->after['value'] ?? null;
            } elseif ($w->kind === StagedWrites::TERM && $w->after !== null) {
                $this->terms->apply($w->handle, $w->after);
            } elseif ($w->kind === StagedWrites::MEDIA && $w->after !== null) {
                $this->media->apply($w->handle, $w->after);
            }
        }
        foreach ($writes as $w) {
            if ($w->kind === StagedWrites::TERM && $w->after !== null && Data::strOrNull($w->after, 'parent') !== null) {
                // O termo de cima pode ter entrado depois deste.
                $this->terms->apply($w->handle, $w->after);
            }
        }
        if ($settings !== []) {
            // Pedido só na hora: ele confere as cores com o tema, que por sua vez usa pacotes de mudança.
            Kernel::service($this->services, SettingsEditor::class)->apply($settings);
        }
        if ($writes !== []) {
            $this->db->afterCommit(fn () => $this->cache->clear());
        }
    }

    /** Depois das páginas: um redirecionamento sai do endereço que uma delas deixou, e um termo só some quando nenhuma o usa. */
    public function commit(Changeset $c, Actor $by): void
    {
        $writes = $this->staged->in($c);
        foreach ([true, false] as $removing) {
            foreach ($writes as $w) {
                if ($w->kind === StagedWrites::REDIRECT && ($w->after === null) === $removing) {
                    $this->redirects->apply($w->handle, $w->after);
                }
            }
        }
        foreach ($writes as $w) {
            if ($w->kind === StagedWrites::TERM && $w->after === null) {
                $this->terms->apply($w->handle, null);
            }
        }
    }

    public function abort(Changeset $c): void
    {
        // O que foi lido dentro da transação desfeita não vale mais.
        $this->settings->forget();
    }

    public function revert(Changeset $c, Changeset $back, Actor $by): void
    {
        $conflicts = [];
        foreach ($this->staged->in($c) as $w) {
            $live = $this->live($w);
            if (StagedWrites::same($live, $w->before)) {
                // Alguém já devolveu o valor de antes.
                continue;
            }
            if (!StagedWrites::same($live, $w->after)) {
                $conflicts[] = self::conflict($w, $live);
                continue;
            }
            $this->staged->put($back, $w->kind, $w->handle, $live, $w->before);
        }
        if ($conflicts !== []) {
            throw self::error($conflicts);
        }
    }

    public function discard(Changeset $c): void
    {
    }

    public function preview(Changeset $c): void
    {
    }

    /** @return array<string, mixed>|null */
    private function live(StagedWrite $w): ?array
    {
        return match ($w->kind) {
            StagedWrites::SETTING => ['value' => $this->settings->live($w->handle)],
            StagedWrites::REDIRECT => $this->redirects->live($w->handle),
            StagedWrites::TERM => $this->terms->live($w->handle),
            default => $this->media->live($w->handle),
        };
    }

    private static function title(StagedWrite $w): string
    {
        return in_array($w->kind, self::SETTINGS_SCOPE, true) ? $w->handle : Data::str($w->after ?? $w->before ?? [], 'name');
    }

    /**
     * O valor com nomes que dizem o que ele é. A lista de serviços vira um mapa pelo id: assim aparece qual deles mudou, e não a lista inteira.
     *
     * @param array<string, mixed>|null $v
     *
     * @return array<string, mixed>
     */
    private static function readable(StagedWrite $w, ?array $v): array
    {
        if ($w->kind === StagedWrites::REDIRECT && $v !== null) {
            // Com o nome que redirect_save usa.
            return ['to' => $v['target'] ?? ''] + array_diff_key($v, ['target' => 1]);
        }
        if ($w->kind !== StagedWrites::SETTING) {
            return $v ?? [];
        }

        return [$w->handle => $w->handle === Tracking::SETTING ? array_column(Data::maps($v ?? [], 'value'), null, 'id') : ($v['value'] ?? null)];
    }

    /**
     * @param array<string, mixed>|null $live
     *
     * @return array<string, mixed>
     */
    private static function conflict(StagedWrite $w, ?array $live): array
    {
        return ['kind' => $w->kind, 'handle' => $w->handle, 'title' => self::title($w), 'changed_on_the_site' => Diff::of(self::readable($w, $w->before), self::readable($w, $live), 10)];
    }

    /** @param non-empty-list<array<string, mixed>> $conflicts */
    private static function error(array $conflicts): ToolError
    {
        return new ToolError('live_value_changed', ['title' => Data::str($conflicts[0], 'title')], ['conflicts' => $conflicts]);
    }
}
