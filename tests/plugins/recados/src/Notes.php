<?php

declare(strict_types=1);

namespace Plugin\Recados;

use AgentPress\Plugin\PluginError;
use AgentPress\Plugin\Request;
use AgentPress\Plugin\Response;
use AgentPress\Plugin\Site;

final class Notes
{
    public function __construct(private Site $site)
    {
    }

    public function add(Request $request): Response
    {
        $text = $request->input('text');
        if ($text === '') {
            throw new PluginError('Escreva o recado.');
        }
        $this->site->db->insert('notes', ['text' => $text]);
        $this->site->refreshPages();

        return Response::page($this->site->settings->text('greeting'), '<p>' . htmlspecialchars($text) . '</p>');
    }

    public function show(int $id): Response
    {
        $n = $this->site->db->row('SELECT * FROM {notes} WHERE id = ?', [$id]);

        return $n === null ? Response::json(['found' => false], 404) : Response::json($n);
    }

    public function tidy(array $data): void
    {
        $this->site->log->info('Limpeza', ['keep' => $data['keep'] ?? 0]);
    }
}
