<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Database\Db;
use AgentPress\Mcp\ToolError;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Text;

/** Redirecionamentos sem laço e sem corrente: o destino gravado é sempre o final. */
final readonly class Redirects
{
    public function __construct(private Db $db)
    {
    }

    /** @return array{target: string, status: int}|null */
    public function find(string $path): ?array
    {
        $r = $this->db->row('SELECT target, status_code FROM {redirects} WHERE source_hash = ?', [Projector::pathHash($path)]);

        return $r === null ? null : ['target' => Data::str($r, 'target'), 'status' => Data::int($r, 'status_code')];
    }

    /** Uma página mudou de endereço. */
    public function moved(string $from, string $to): void
    {
        $this->put($from, $to, 301, true);
    }

    /** Uma página passou a ocupar este endereço: o redirecionamento que saía dele não vale mais. */
    public function release(string $locale, string $path): void
    {
        $this->db->exec('DELETE FROM {redirects} WHERE source_hash = ?', [Projector::pathHash($path)]);
    }

    /** @return string destino final gravado */
    public function save(string $from, string $target, int $status): string
    {
        $from = Text::path($from);
        if (!Text::validPath($from)) {
            throw new ToolError('invalid_path', ['path' => $from]);
        }
        if ($this->db->value("SELECT 1 FROM {entries} WHERE path_hash = ? AND status = 'published'", [Projector::pathHash($from)]) !== null) {
            throw new ToolError('redirect_over_page', ['path' => $from]);
        }
        if (preg_match('#^https?://#i', $target) === 1) {
            if (filter_var($target, FILTER_VALIDATE_URL) === false) {
                throw new ToolError('invalid_path', ['path' => $target]);
            }
        } else {
            $target = Text::path($target);
            if (!Text::validPath($target)) {
                throw new ToolError('invalid_path', ['path' => $target]);
            }
        }

        return $this->put($from, $target, $status, false);
    }

    public function delete(string $from): bool
    {
        return $this->db->exec('DELETE FROM {redirects} WHERE source_hash = ?', [Projector::pathHash(Text::path($from))]) === 1;
    }

    private function put(string $from, string $to, int $status, bool $auto): string
    {
        // Segue o destino até o fim: se B já aponta para C, A aponta direto para C.
        $seen = [$from => true];
        while (!isset($seen[$to]) && ($next = $this->find($to)) !== null) {
            $seen[$to] = true;
            $to = $next['target'];
        }
        if (isset($seen[$to])) {
            if ($auto) {
                $this->db->exec('DELETE FROM {redirects} WHERE source_hash = ?', [Projector::pathHash($from)]);

                return $to;
            }
            throw new ToolError('redirect_loop', ['path' => $from]);
        }
        $this->db->exec(
            'INSERT INTO {redirects} (source_hash, source_path, target, status_code, is_auto, created_at) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE target = VALUES(target), status_code = VALUES(status_code), is_auto = VALUES(is_auto)',
            [Projector::pathHash($from), $from, $to, $status, $auto ? 1 : 0, Clock::sql()],
        );
        // Quem apontava para a origem passa a apontar para o destino final.
        $this->db->exec('UPDATE {redirects} SET target = ? WHERE target = ?', [$to, $from]);

        return $to;
    }

    /** @return list<array<string, mixed>> */
    public function list(int $limit): array
    {
        return $this->db->rows("SELECT source_path, target, status_code, is_auto FROM {redirects} ORDER BY id DESC LIMIT $limit");
    }

    public function count(): int
    {
        return $this->db->int('SELECT COUNT(*) FROM {redirects}');
    }
}
