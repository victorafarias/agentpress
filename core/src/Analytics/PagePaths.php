<?php

declare(strict_types=1);

namespace AgentPress\Analytics;

use AgentPress\Content\Projector;
use AgentPress\Content\Types;
use AgentPress\Database\Db;
use AgentPress\Security\RateLimiter;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Text;

/** Endereços citados nos indicadores. Só entra como página o que existe no site; o resto conta como não encontrado. */
final readonly class PagePaths
{
    /** Um robô que inventa endereços não enche a tabela: passado o limite do dia, os novos são ignorados. */
    private const NEW_MISSING_PER_DAY = 500;

    public function __construct(private Db $db, private Types $types, private Settings $settings, private RateLimiter $limits)
    {
    }

    /** Identificador de uma página que existe, ou null. */
    public function known(string $path): ?int
    {
        $path = Text::path($path);
        if (!Text::validPath($path) || strlen($path) > 500) {
            return null;
        }
        $id = $this->id($path);
        $row = $this->db->row("SELECT object_id, type_handle FROM {entries} WHERE path_hash = ? AND status = 'published'", [Projector::pathHash($path)]);
        $object = $row === null || in_array($row['type_handle'], $this->types->pageless(), true) ? null : Data::int($row, 'object_id');
        if ($object === null && !$this->isListing($path)) {
            return null;
        }

        return $id ?? $this->create($path, $object);
    }

    /** Endereço que não existe no site. O texto vem do visitante: fica só com letras simples, números e sinais de endereço. */
    public function missing(string $path): ?int
    {
        $path = substr((string) preg_replace('#[^a-z0-9/._%-]+#', '-', Text::path(Text::clean($path, 300))), 0, 160);
        $id = $this->id($path);
        if ($id !== null) {
            return $id;
        }

        return $this->limits->hit('an-404', '*', self::NEW_MISSING_PER_DAY, 86_400) > 0 ? null : $this->create($path, null);
    }

    private function id(string $path): ?int
    {
        $v = $this->db->value('SELECT id FROM {an_paths} WHERE path_hash = ?', [Projector::pathHash($path)]);

        return $v === null ? null : Data::toInt($v);
    }

    private function create(string $path, ?int $object): int
    {
        // Duas visitas ao mesmo tempo criam o mesmo endereço: quem chegar depois usa o que já existe.
        $this->db->exec('INSERT INTO {an_paths} (path_hash, path, object_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE object_id = VALUES(object_id)', [Projector::pathHash($path), $path, $object]);

        return $this->id($path) ?? throw new \LogicException('Endereço não gravado.');
    }

    private function isListing(string $path): bool
    {
        if ($path === ($this->settings->str('site.locale') === 'en' ? '/search' : '/busca')) {
            return true;
        }
        foreach ($this->types->all() as $t) {
            $at = Data::str($t, 'archive_path');
            if ($at !== '' && ($t['archive'] ?? false) === true && ($path === $at || preg_match('#^' . preg_quote($at, '#') . '(/[a-z0-9_]+/[a-z0-9-]+)?(/(page|pagina)/[1-9]\d{0,4})?$#D', $path) === 1)) {
                return true;
            }
        }

        return false;
    }
}
