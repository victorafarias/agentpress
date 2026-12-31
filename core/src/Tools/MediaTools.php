<?php

declare(strict_types=1);

namespace AgentPress\Tools;

use AgentPress\Content\Changesets;
use AgentPress\Kernel\Config;
use AgentPress\Mcp\S;
use AgentPress\Mcp\Tool;
use AgentPress\Mcp\ToolContext;
use AgentPress\Mcp\ToolError;
use AgentPress\Mcp\ToolProvider;
use AgentPress\Media\MediaLibrary;
use AgentPress\Site\PageCache;
use AgentPress\Support\Data;
use AgentPress\Users\OneTimeTokens;

final readonly class MediaTools implements ToolProvider
{
    public function __construct(private MediaLibrary $media, private OneTimeTokens $tokens, private Config $config, private PageCache $cache, private Changesets $changesets)
    {
    }

    public function tools(): array
    {
        $item = S::obj(['media' => S::map('id, url, width, height, alt.')], ['media'], '', true);

        return [
            new Tool(
                'media_search',
                'content:read',
                'Find images and files already in the library, by file name, alt text or caption.',
                S::obj(['query' => S::str('', 200), 'kind' => S::enum(['image', 'file', 'font']), 'limit' => S::int('Default 20.', 1, 100), 'offset' => S::int('', 0)]),
                function (array $a): array {
                    $limit = Data::int($a, 'limit', 20);
                    $offset = Data::int($a, 'offset');
                    $r = $this->media->search(Data::str($a, 'query'), Data::str($a, 'kind'), $limit, $offset);

                    return ['media' => array_map($this->media->describe(...), $r['rows']), 'total' => $r['total']] + ($offset + count($r['rows']) < $r['total'] ? ['next_offset' => $offset + count($r['rows'])] : []);
                },
                output: S::obj(['media' => S::arr(S::map()), 'total' => S::int()], ['media', 'total'], '', true),
            ),
            new Tool(
                'media_upload',
                'content:write',
                'Add an image, PDF, video, audio, caption (WebVTT) or font (woff2, woff, ttf, otf: then declare it in "fonts" of theme_update) file. Send url (public https, no redirects) and the server fetches it; or leave url out to receive a temporary upload address, usable with: curl -T file.jpg "<upload_url>". Always give alt text for images.',
                S::obj(['url' => S::str('Public https address of the file.', 2000), 'file_name' => S::str('Descriptive name, for example veranda-in-winter.jpg.', 150), 'alt' => S::str('What the image shows, in the site language.', 500), 'caption' => S::str('', 2000), 'visibility' => S::enum(['public', 'members'], 'members: only signed-in members can open the file.'), 'groups' => S::arr(S::str(), 'Member group slugs that can open the file. Use the same as the page that shows it.'), 'keep_original' => S::bool('True: keep a PNG, JPEG, WebP or GIF exactly as sent, without recompressing or making smaller sizes. For icons, logos and pixel-exact pictures. Location and other camera data are still removed. SVG, PDF, fonts and media are never recompressed. Default false.')]),
                function (array $a, ToolContext $x): array {
                    $groups = Data::str($a, 'visibility') === 'members' || Data::strings($a, 'groups') !== [] ? Data::strings($a, 'groups') : null;
                    if (Data::str($a, 'url') !== '') {
                        $m = $this->media->fromUrl(Data::str($a, 'url'), Data::str($a, 'file_name'), Data::str($a, 'alt'), Data::str($a, 'caption'), $groups, $x->actor(), Data::bool($a, 'keep_original'));
                        $x->target('media', $m->publicId);

                        return ['media' => $this->media->describe($m)];
                    }
                    $x->target('media', null);
                    $raw = $this->tokens->issue('upload', 'panel', $x->principal->agentId, '+30 minutes', [
                        'file_name' => Data::str($a, 'file_name'), 'alt' => Data::str($a, 'alt'), 'caption' => Data::str($a, 'caption'), 'restricted' => $groups !== null, 'groups' => $groups ?? [], 'keep_original' => Data::bool($a, 'keep_original'), 'token' => $x->principal->tokenId, 'agent' => $x->principal->agentId,
                    ]);

                    return ['upload_url' => $this->config->url() . '/_ap/envio/' . $raw, 'expires_in_minutes' => 30, 'max_bytes' => MediaLibrary::MAX_BYTES, 'how' => 'Send the file once with PUT (curl -T) or POST field "file". The response has the media id.'];
                },
                write: true,
                transactional: false,
                output: S::obj(['media' => S::map(), 'upload_url' => S::str()], [], '', true),
            ),
            new Tool(
                'media_update',
                'content:write',
                'Change alt text, caption, focal point or who can open a file, or move it to the trash. With changeset_id the change waits for changeset_publish; without it, it is live right away.',
                S::obj(['changeset_id' => Timing::param(), 'media_id' => S::id('Media id.'), 'alt' => S::str('', 500), 'caption' => S::str('', 2000), 'focal_point' => S::obj(['x' => S::int('0 left, 100 right.', 0, 100), 'y' => S::int('0 top, 100 bottom.', 0, 100)], ['x', 'y'], 'Part that must stay visible when the image is cropped.'), 'visibility' => S::enum(['public', 'members']), 'groups' => S::arr(S::str(), 'Member group slugs that can open the file. Empty: any member.'), 'trash' => S::bool()], ['media_id']),
                function (array $a, ToolContext $x): array {
                    $m = $this->media->find(Data::str($a, 'media_id')) ?? throw new ToolError('media_not_found', ['id' => Data::str($a, 'media_id')]);
                    $c = Timing::changeset($this->changesets, $a);
                    $x->target('media', $m->publicId, $c?->id);
                    $m = $this->media->update($m, $a, $c);
                    if ($c === null) {
                        $this->cache->purge(['media:' . $m->publicId]);
                    }

                    return ['media' => $this->media->describe($m)] + ($m->trashed ? ['trashed' => true] : []) + Timing::answer($c)
                        + ($c !== null && (isset($a['visibility']) || isset($a['groups'])) ? ['access' => 'who can open the file only changes on publishing: until then it opens as before, also in the preview'] : []);
                },
                write: true,
                output: $item,
            ),
        ];
    }
}
