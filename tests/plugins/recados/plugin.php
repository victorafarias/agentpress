<?php

declare(strict_types=1);

namespace Plugin\Recados;

use AgentPress\Plugin\Events;
use AgentPress\Plugin\Plugin;
use AgentPress\Plugin\Registry;
use AgentPress\Plugin\Site;
use AgentPress\Plugin\Tool;

return new class implements Plugin {
    public function register(Registry $r): void
    {
        $r->route('GET', '/recados/{id}', [Notes::class, 'show']);
        $r->route('POST', '/recados', [Notes::class, 'add']);
        $r->component('mural', static fn (Site $site): array => ['notes' => $site->db->rows('SELECT text FROM {notes} ORDER BY id DESC LIMIT 5'), 'greeting' => $site->settings->text('greeting')]);
        $r->on(Events::FORM_SUBMITTED, static function (Site $site, array $e): void {
            $site->mail->owner('Mensagem', 'De ' . $e['fields']['nome']);
        });
        $r->job('tidy', [Notes::class, 'tidy']);
        $r->schedule('daily', 1440, static fn (Site $site) => $site->db->exec('DELETE FROM {notes} WHERE id < 0'));
        $r->tool(new Tool('list', 'Lists the notes.', ['properties' => ['limit' => ['type' => 'integer', 'minimum' => 1]]], static fn (Site $site, int $limit = 10): array => $site->db->rows('SELECT text FROM {notes} ORDER BY id LIMIT ?', [$limit])));
        $r->tool(new Tool('count', 'Counts the notes.', [], static fn (Site $site): array => ['total' => $site->db->int('SELECT COUNT(*) FROM {notes}')], visitorData: false));
    }
};
