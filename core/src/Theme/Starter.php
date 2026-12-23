<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Content\Changesets;
use AgentPress\Content\Entries;
use AgentPress\Content\Menus;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Paths;
use AgentPress\Settings\Settings;
use AgentPress\Support\Json;

/**
 * Primeira versão do site, criada na instalação: identidade, início, contato, privacidade e menus.
 * Só diz o que é verdade sobre um site vazio. O agente troca tudo depois, por um pacote comum.
 */
final readonly class Starter
{
    public const NAMES = ['serra', 'litoral', 'neutro'];

    public function __construct(private Paths $paths, private Changesets $changesets, private Themes $themes, private Entries $entries, private Menus $menus, private Settings $settings, private Translator $t, private AuditLog $audit)
    {
    }

    public function apply(string $name): void
    {
        if (!in_array($name, self::NAMES, true) || $this->changesets->count(['open', 'published', 'reverted', 'discarded']) > 0) {
            return;
        }
        $site = $this->settings->str('site.name');
        $email = $this->settings->str('privacy.contact');
        $mail = '<a href="mailto:' . self::esc($email) . '">' . self::esc($email) . '</a>';
        $by = Actor::system();
        $c = $this->changesets->open($this->text('changeset'), $this->text('reason'), $by);
        $this->themes->update($c, Json::map((string) file_get_contents($this->paths->root . "/themes/base/starters/$name.json")));
        $block = static fn (string $html): array => ['component' => 'core/text', 'props' => ['html' => $html]];
        $this->entries->create($c, ['type' => 'page', 'title' => $site, 'path' => '/', 'seo' => ['description' => $this->text('home.description', ['site' => $site])], 'blocks' => [
            ['id' => 'abertura', 'component' => 'core/hero', 'props' => ['title' => $site, 'text' => '<p>' . self::esc($this->text('home.text')) . '</p>', 'layout' => 'plain', 'action' => ['label' => $this->text('home.action'), 'href' => $this->text('contact.path')]]],
        ]]);
        [$contact] = $this->entries->create($c, ['type' => 'page', 'title' => $this->text('contact.title'), 'path' => $this->text('contact.path'), 'seo' => ['description' => $this->text('contact.description', ['site' => $site])], 'blocks' => [$block('<p>' . self::esc($this->text('contact.text')) . ' ' . $mail . '</p>')]]);
        $consent = $this->settings->bool('consent.enabled');
        $policy = '<p>' . self::esc($this->text('privacy.controller', ['controller' => $this->settings->str('privacy.controller') ?: $site])) . '</p><h2>' . self::esc($this->text('privacy.collect')) . '</h2><p>' . self::esc($this->text('privacy.collect_text')) . '</p>'
            . ($consent ? '<h2>' . self::esc($this->text('privacy.stats')) . '</h2><p>' . self::esc($this->text('privacy.stats_text')) . '</p>' : '') . '<h2>' . self::esc($this->text('privacy.rights')) . '</h2><p>' . self::esc($this->text('privacy.rights_text')) . ' ' . $mail . '</p>';
        [$privacy] = $this->entries->create($c, ['type' => 'page', 'title' => $this->text('privacy.title'), 'path' => $this->text('privacy.path'), 'seo' => ['description' => $this->text('privacy.description', ['site' => $site])], 'blocks' => [$block($policy)]]);
        $this->menus->save($c, 'principal', $this->text('menu.main'), [['entry_id' => $contact->publicId]]);
        $this->menus->save($c, 'rodape', $this->text('menu.footer'), [['entry_id' => $privacy->publicId]]);
        $this->changesets->publish($c, $by);
        $this->settings->set('privacy.policy_path', $this->text('privacy.path'));
        $this->audit->write($by, 'changeset.published', 'ok', ['starter' => $name], 'changeset', $c->publicId, $c->id);
    }

    /** @param array<string, string> $params */
    private function text(string $key, array $params = []): string
    {
        return $this->t->t('new_site.' . $key, $params, $this->settings->str('site.locale'));
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s);
    }
}
