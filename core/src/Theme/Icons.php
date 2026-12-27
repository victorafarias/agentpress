<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Content\Changeset;
use AgentPress\Content\Changesets;
use AgentPress\Content\ObjectStore;
use AgentPress\Content\Revision;
use AgentPress\Content\StoredObject;
use AgentPress\Database\Db;
use AgentPress\Mcp\ToolError;
use AgentPress\Media\SvgCleaner;
use AgentPress\Support\Data;
use AgentPress\Support\Text;

/** Ícones: os do núcleo e os do site, que são desenhos SVG limpos e têm versão como o resto do conteúdo. */
final readonly class Icons
{
    public const CORE = [
        'arrow' => '<path d="M4 12h15M13 6l6 6-6 6"/>', 'check' => '<path d="M5 13l4.5 4.5L19 7"/>', 'close' => '<path d="M6 6l12 12M18 6L6 18"/>', 'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'search' => '<circle cx="11" cy="11" r="6"/><path d="M15.5 15.5L20 20"/>', 'phone' => '<path d="M6 4h3l1.5 4-2 1.5a11 11 0 005 5l1.5-2 4 1.5v3a2 2 0 01-2 2A15 15 0 014 6a2 2 0 012-2z"/>', 'mail' => '<rect x="3.5" y="5.5" width="17" height="13" rx="1.5"/><path d="M4 7l8 6 8-6"/>',
        'pin' => '<path d="M12 21c4-5 6.5-8 6.5-11.5a6.5 6.5 0 10-13 0C5.5 13 8 16 12 21z"/><circle cx="12" cy="9.5" r="2.3"/>', 'clock' => '<circle cx="12" cy="12" r="8"/><path d="M12 7.5V12l3 2"/>', 'calendar' => '<rect x="4" y="5.5" width="16" height="14" rx="1.5"/><path d="M4 10h16M8.5 3.5v4M15.5 3.5v4"/>',
        'star' => '<path d="M12 4l2.4 5 5.6.7-4.1 3.8 1.1 5.5-5-2.8-5 2.8 1.1-5.5L4 9.7 9.6 9z"/>', 'play' => '<path d="M8 5.5v13l10.5-6.5z" fill="currentColor"/>', 'user' => '<circle cx="12" cy="8.5" r="3.5"/><path d="M5 20c.8-4 3.5-6 7-6s6.2 2 7 6"/>', 'lock' => '<rect x="5.5" y="10.5" width="13" height="9" rx="1.5"/><path d="M8.5 10.5V8a3.5 3.5 0 017 0v2.5"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 3v2M12 19v2M3 12h2M19 12h2M5.6 5.6L7 7M17 17l1.4 1.4M18.4 5.6L17 7M7 17l-1.4 1.4"/>', 'moon' => '<path d="M19.5 14.2A8 8 0 019.8 4.5a8 8 0 109.7 9.7z"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>', 'heart' => '<path d="M12 20s-7.5-4.6-7.5-10A4.2 4.2 0 0112 7.6 4.2 4.2 0 0119.5 10c0 5.4-7.5 10-7.5 10z"/>', 'external' => '<path d="M13 5h6v6M19 5l-8 8M10 6H6v12h12v-4"/>',
    ];
    public const COLORS = ['current', 'original'];
    /** Um ícone entra dentro de cada página que o usa: desenho grande vai para a biblioteca, como imagem. */
    public const MAX_BYTES = 24_000;
    private const MAX_ICONS = 200;

    public function __construct(private ObjectStore $store, private Changesets $changesets, private Db $db)
    {
    }

    public static function exists(ObjectStore $store, string $name): bool
    {
        return isset(self::CORE[$name]) || $store->get('icon', $name) !== null;
    }

    /** @return list<string> todos os nomes que icon() aceita */
    public static function names(ObjectStore $store): array
    {
        return [...array_keys(self::CORE), ...array_map(strval(...), array_keys($store->all('icon')))];
    }

    /** @return array<string, array<string, mixed>> só os do site */
    public function all(): array
    {
        return $this->store->all('icon');
    }

    /** @return array{StoredObject, Revision} */
    public function save(Changeset $c, string $name, string $svg, string $label, string $color): array
    {
        if (preg_match('/^[a-z][a-z0-9-]{0,39}$/D', $name) !== 1) {
            throw new ToolError('invalid_handle', ['handle' => $name]);
        }
        if (isset(self::CORE[$name])) {
            throw new ToolError('icon_reserved', ['icon' => $name]);
        }

        return $this->store->with($c->id, function () use ($c, $name, $svg, $label, $color): array {
            $before = $this->store->get('icon', $name);
            if ($svg === '' && $before === null) {
                throw new ToolError('icon_invalid', ['icon' => $name]);
            }
            $clean = $svg === '' ? Data::str($before ?? [], 'svg') : (string) SvgCleaner::clean($svg);
            $parts = self::parts($clean);
            if ($parts === null) {
                throw new ToolError('icon_invalid', ['icon' => $name]);
            }
            if (strlen($clean) > self::MAX_BYTES) {
                throw new ToolError('icon_too_big', ['kb' => (int) ceil(strlen($clean) / 1000), 'max' => intdiv(self::MAX_BYTES, 1000)]);
            }
            if ($before === null && count($this->all()) >= self::MAX_ICONS) {
                throw new ToolError('too_many_icons', ['max' => self::MAX_ICONS]);
            }
            $o = $this->store->ensure('icon', $name);

            return [$o, $this->changesets->stage($c, $o, [
                'name' => Text::clean($label !== '' ? $label : Data::str($before ?? [], 'name', $name), 80), 'svg' => $clean,
                'color' => in_array($color, self::COLORS, true) ? $color : Data::str($before ?? [], 'color', 'current'),
            ])];
        });
    }

    /** Uma versão que nunca foi ao ar só sai do pacote. */
    public function remove(Changeset $c, string $name): StoredObject
    {
        return $this->store->with($c->id, function () use ($c, $name): StoredObject {
            $o = $this->store->byHandle('icon', $name);
            $icon = $this->store->get('icon', $name);
            if ($o === null || $icon === null) {
                throw new ToolError('icon_not_found', ['icon' => $name], ['available' => self::names($this->store)]);
            }
            $used = $this->used($name, $c);
            if ($used !== []) {
                throw new ToolError('icon_in_use', ['icon' => $name], ['used_in' => $used]);
            }

            if ($this->store->current($o) === null) {
                $this->changesets->unstage($c, $o);
            } else {
                $this->changesets->stage($c, $o, $icon, 'trash');
            }

            return $o;
        });
    }

    /** @return list<string> páginas e componentes que mostram este ícone, contando o que o pacote já muda */
    private function used(string $name, Changeset $c): array
    {
        $has = static fn (string $json): bool => preg_match('/"icon(?:_dark)?":\s*"' . preg_quote($name, '/') . '"|icon\(\s*(\'|\\\\")' . preg_quote($name, '/') . '\1/', $json) === 1;
        $out = [];
        $staged = [];
        foreach ($this->store->stagedIn($c->id) as $r) {
            $staged[] = $r->objectId;
            if ($r->operation === 'upsert' && $has((string) json_encode($r->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))) {
                $out[] = Data::str($r->payload, 'path', Data::str($r->payload, 'label', Data::str($r->payload, 'name')));
            }
        }
        foreach ($this->db->rows("SELECT o.id, COALESCE(e.path, o.handle) AS place, r.payload FROM {objects} o JOIN {revisions} r ON r.id = o.published_revision_id LEFT JOIN {entries} e ON e.object_id = o.id WHERE o.kind IN ('entry', 'component', 'template') AND r.payload LIKE ? LIMIT 500", ['%' . $name . '%']) as $r) {
            if (!in_array(Data::int($r, 'id'), $staged, true) && $has(Data::str($r, 'payload'))) {
                $out[] = Data::str($r, 'place');
            }
        }

        return array_slice($out, 0, 20);
    }

    /**
     * O desenho pronto para entrar na página.
     *
     * @param array<string, mixed>|null $icon ícone do site, ou null para um do núcleo
     * @param int $n número deste desenho na página: os nomes internos de um não podem apontar para outro
     */
    public static function html(string $name, ?array $icon, int $n, string $label = ''): string
    {
        $say = $label === '' ? ' aria-hidden="true"' : ' role="img" aria-label="' . htmlspecialchars($label) . '"';
        if (isset(self::CORE[$name])) {
            return '<svg class="icone" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"' . $say . '>' . self::CORE[$name] . '</svg>';
        }
        // Limpo de novo na saída: uma cópia restaurada ou o banco mexido por fora não põem nada além de desenho na página.
        $parts = $icon === null ? null : self::parts((string) SvgCleaner::clean(Data::str($icon, 'svg')));
        if ($parts === null) {
            return '';
        }
        [$box, $body] = $parts;
        $body = (string) preg_replace(['/\bid="([^"]*)"/', '/\bhref="#([^"]*)"/', '/url\(\s*(?:&quot;|\'|)#([\w-]+)(?:&quot;|\'|)\s*\)/'], ["id=\"i$n-$1\"", "href=\"#i$n-$1\"", "url(#i$n-$1)"], $body);
        $current = Data::str($icon, 'color', 'current') === 'current';
        if ($current) {
            // Uma cor só, a do texto em volta: serve no claro, no escuro e dentro de um botão.
            $body = (string) preg_replace('/\b(fill|stroke|stop-color|color)="(?!none|transparent|url\()[^"]*"/i', '$1="currentColor"', $body);
        }

        return '<svg class="icone" viewBox="' . $box . '" width="24" height="24"' . ($current ? ' fill="currentColor"' : '') . $say . '>' . $body . '</svg>';
    }

    /** @return array{string, string}|null área do desenho e o que vai dentro dela */
    private static function parts(string $svg): ?array
    {
        $doc = $svg === '' ? null : SvgCleaner::document($svg);
        $root = $doc?->documentElement;
        if ($doc === null || $root === null || $root->childElementCount === 0) {
            return null;
        }
        $box = '';
        $keep = '';
        /** @var \DOMAttr $a */
        foreach ($root->attributes as $a) {
            $k = strtolower($a->nodeName);
            if ($k === 'viewbox') {
                $box = trim((string) preg_replace('/[\s,]+/', ' ', $a->value));
            } elseif (!in_array($k, ['width', 'height', 'x', 'y', 'id', 'role', 'aria-label', 'preserveaspectratio', 'xmlns'], true)) {
                // Traço e preenchimento do desenho inteiro continuam valendo, agora em um grupo.
                $keep .= ' ' . $a->nodeName . '="' . htmlspecialchars($a->value) . '"';
            }
        }
        if ($box === '' && (float) $root->getAttribute('width') > 0 && (float) $root->getAttribute('height') > 0) {
            $box = '0 0 ' . (float) $root->getAttribute('width') . ' ' . (float) $root->getAttribute('height');
        }
        if (preg_match('/^-?[\d.]+ -?[\d.]+ [\d.]+ [\d.]+$/D', $box) !== 1) {
            return null;
        }
        $body = '';
        foreach ($root->childNodes as $child) {
            $body .= $doc->saveXML($child);
        }

        return [$box, '<g' . $keep . '>' . str_replace(' xmlns="http://www.w3.org/2000/svg"', '', $body) . '</g>'];
    }
}
