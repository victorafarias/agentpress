<?php

declare(strict_types=1);

namespace AgentPress\Media;

use AgentPress\Audit\Actor;
use AgentPress\Database\Db;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Paths;
use AgentPress\Mcp\ToolError;
use AgentPress\Net\FetchError;
use AgentPress\Net\SafeHttp;
use AgentPress\Queue\Queue;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;
use AgentPress\Support\Text;

/**
 * Biblioteca de mídia. O tipo vem do conteúdo do arquivo, nunca do nome. Imagens são regravadas.
 * Público fica em media/; restrito fica fora da pasta pública e só sai depois de conferir a permissão.
 */
final class MediaLibrary
{
    public const MAX_BYTES = 30_000_000;
    private const IMAGES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'];
    private const FILES = ['application/pdf' => 'pdf', 'video/mp4' => 'mp4', 'video/webm' => 'webm', 'audio/mpeg' => 'mp3', 'text/vtt' => 'vtt'];

    /** @var array<string, Media|null> */
    private array $cache = [];

    public function __construct(private readonly Db $db, private readonly Paths $paths, private readonly Config $config, private readonly Queue $queue, private readonly SafeHttp $http)
    {
    }

    public function find(string $publicId): ?Media
    {
        if (!array_key_exists($publicId, $this->cache)) {
            $r = Ids::isUlid($publicId) ? $this->db->row('SELECT * FROM {media} WHERE public_id = ? AND trashed_at IS NULL', [$publicId]) : null;
            $this->cache[$publicId] = $r === null ? null : Media::from($r);
        }

        return $this->cache[$publicId];
    }

    public function exists(string $publicId): bool
    {
        return $this->find($publicId) !== null;
    }

    /** @param list<string>|null $groups null = público; lista vazia = qualquer membro */
    public function fromUrl(string $url, string $name, string $alt, string $caption, ?array $groups, Actor $by, bool $keep = false): Media
    {
        try {
            $f = $this->http->get($url, self::MAX_BYTES, 25, 'image/*, font/*, application/pdf, video/*;q=0.8');
        } catch (FetchError $e) {
            throw new ToolError('fetch_' . $e->why, ['status' => $e->status]);
        }

        return $this->add($f->body, $name !== '' ? $name : basename((string) parse_url($url, PHP_URL_PATH)), $alt, $caption, $groups, $by, $keep);
    }

    /**
     * @param list<string>|null $groups null = público; lista vazia = qualquer membro
     * @param bool $keep guardar a imagem como veio, sem recomprimir nem gerar tamanhos menores
     */
    public function add(string $bytes, string $name, string $alt, string $caption, ?array $groups, Actor $by, bool $keep = false): Media
    {
        $restricted = $groups !== null;
        $list = $this->groups($groups ?? []);
        if ($bytes === '') {
            throw new ToolError('media_empty');
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new ToolError('fetch_too_big');
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        // Legenda de vídeo é texto simples: o que a identifica é a primeira palavra, e nem toda versão da biblioteca do PHP a conhece.
        if (in_array($mime, ['text/plain', 'text/vtt'], true)) {
            $mime = strlen($bytes) <= 2_000_000 && mb_check_encoding($bytes, 'UTF-8') && preg_match('/^(\xEF\xBB\xBF)?WEBVTT([ \t\r\n]|$)/', $bytes) === 1 ? 'text/vtt' : 'text/plain';
        }
        $source = hash('sha256', $bytes, true);
        $width = $height = null;
        $original = false;
        $font = FontFile::kind($bytes);
        if (in_array($mime, self::IMAGES, true)) {
            if ($keep && $mime === 'image/avif') {
                throw new ToolError('media_original_format', ['mime' => $mime]);
            }
            $original = $keep || OriginalFile::animated($bytes, $mime);
            $img = $original ? OriginalFile::keep($bytes, $mime) : ImageTools::rewrite($bytes, $mime);
            if ($img === null) {
                throw new ToolError('media_unreadable', ['mime' => $mime]);
            }
            [$bytes, $ext, $mime, $width, $height] = [$img['bytes'], $img['ext'], $img['mime'], $img['width'], $img['height']];
        } elseif ($mime === 'image/svg+xml' || (in_array($mime, ['text/xml', 'application/xml', 'text/plain', 'text/html'], true) && stripos(substr($bytes, 0, 2000), '<svg') !== false)) {
            $svg = strlen($bytes) > 2_000_000 ? null : SvgCleaner::clean($bytes);
            if ($svg === null) {
                throw new ToolError('media_unreadable', ['mime' => 'image/svg+xml']);
            }
            [$bytes, $ext, $mime] = [$svg, 'svg', 'image/svg+xml'];
            if (preg_match('/viewBox="[\d.\s-]*?([\d.]+)\s+([\d.]+)"/i', $svg, $m) === 1) {
                [$width, $height] = [max(1, (int) $m[1]), max(1, (int) $m[2])];
            }
        } elseif (in_array($mime, ['image/vnd.microsoft.icon', 'image/x-icon'], true)) {
            $original = true;
            $ico = OriginalFile::ico($bytes) ?? throw new ToolError('media_unreadable', ['mime' => 'image/x-icon']);
            [$bytes, $ext, $mime, $width, $height] = [$ico['bytes'], $ico['ext'], $ico['mime'], $ico['width'], $ico['height']];
        } elseif ($font !== null) {
            [$ext, $mime] = [$font, 'font/' . $font];
        } elseif (isset(self::FILES[$mime])) {
            $ext = self::FILES[$mime];
        } else {
            throw new ToolError('media_type', ['mime' => $mime]);
        }
        $sha = hash('sha256', $bytes, true);
        foreach ($this->db->rows('SELECT * FROM {media} WHERE sha256 = ? AND visibility = ? AND is_original = ? AND trashed_at IS NULL', [$sha, $restricted ? 'members' : 'public', $original ? 1 : 0]) as $same) {
            // O mesmo arquivo com outro acesso é outro registro: reaproveitar abriria para quem não devia.
            // Só é o mesmo se também chegou igual: dois desenhos diferentes podem ficar iguais depois de limpos, e quem enviou o segundo receberia o primeiro.
            if (Json::strings($same['member_groups'] ?? null) === $list && Data::str($same, 'source_sha256', Data::str($same, 'sha256')) === $source) {
                return Media::from($same, true);
            }
        }
        $slug = Text::slug(pathinfo($name, PATHINFO_FILENAME), 60);
        $slug = $slug === '' ? 'arquivo' : $slug;
        $path = Clock::now()->format('Y/m') . '/' . $slug . '-' . substr(bin2hex($sha), 0, 8) . '.' . $ext;
        if ($this->db->value('SELECT 1 FROM {media} WHERE storage_path = ?', [$path]) !== null) {
            // Cada registro tem o próprio arquivo: mudar o acesso de um move só o dele.
            $path = substr($path, 0, -strlen($ext) - 1) . '-' . strtolower(substr(Ids::ulid(), -6)) . '.' . $ext;
        }
        $this->write($restricted, $path, $bytes);
        $id = $this->db->insert('media', [
            'public_id' => Ids::ulid(), 'storage_path' => $path, 'file_name' => $slug . '.' . $ext, 'mime' => $mime, 'bytes' => strlen($bytes), 'width' => $width, 'height' => $height, 'sha256' => $sha, 'source_sha256' => $source, 'is_original' => $original ? 1 : 0,
            'alt' => Text::clean($alt, 500), 'caption' => $caption === '' ? null : Text::clean($caption, 2000), 'visibility' => $restricted ? 'members' : 'public', 'member_groups' => $list === [] ? null : Json::encode($list),
            'actor_type' => $by->type === 'anonymous' ? 'system' : $by->type, 'actor_id' => $by->id, 'created_at' => Clock::sql(),
        ]);
        $m = $this->byId($id);
        if (!$original && $width !== null && $ext !== 'svg' && $width > ImageTools::WIDTHS[0]) {
            $this->queue->push(VariantsJob::type(), ['media' => $m->publicId]);
        }

        return $m;
    }

    public function byId(int $id): Media
    {
        return Media::from($this->db->row('SELECT * FROM {media} WHERE id = ?', [$id]) ?? throw new \LogicException('Mídia inexistente.'));
    }

    /** @param array<string, mixed> $changes alt, caption, focal_point, visibility, groups, trash */
    public function update(Media $m, array $changes): Media
    {
        $set = [];
        if (array_key_exists('alt', $changes)) {
            $set['alt'] = Text::clean(Data::str($changes, 'alt'), 500);
        }
        if (array_key_exists('caption', $changes)) {
            $set['caption'] = Text::clean(Data::str($changes, 'caption'), 2000);
        }
        if (is_array($changes['focal_point'] ?? null)) {
            $set['focal_point'] = Json::encode(['x' => max(0, min(100, Data::int($changes, 'focal_point.x', 50))), 'y' => max(0, min(100, Data::int($changes, 'focal_point.y', 50)))]);
        }
        $list = array_key_exists('groups', $changes) ? $this->groups(Data::strings($changes, 'groups')) : $m->groups;
        $vis = Data::str($changes, 'visibility', $list !== [] ? 'members' : $m->visibility);
        if ($vis !== $m->visibility) {
            $set['visibility'] = $vis;
        }
        $list = $vis === 'members' ? $list : [];
        if ($list !== $m->groups) {
            $set['member_groups'] = $list === [] ? null : Json::encode($list);
        }
        if (Data::bool($changes, 'trash')) {
            $set['trashed_at'] = Clock::sql();
        }
        if ($set !== []) {
            $this->db->update('media', $set, ['id' => $m->id]);
        }
        if (isset($set['visibility'])) {
            // O arquivo muda de lugar: o endereço público antigo deixa de existir.
            foreach ([$m->path, ...array_column($m->variants, 'path')] as $p) {
                $from = $this->base($m->restricted()) . '/' . $p;
                if (is_file($from)) {
                    $this->write($vis === 'members', $p, (string) file_get_contents($from));
                    $this->db->afterCommit(static fn () => @unlink($from));
                }
            }
        }
        unset($this->cache[$m->publicId]);

        return $this->byId($m->id);
    }

    /**
     * @param list<string> $slugs
     *
     * @return list<string>
     */
    private function groups(array $slugs): array
    {
        $slugs = array_values(array_unique($slugs));
        sort($slugs);
        foreach ($slugs as $g) {
            if ($this->db->value('SELECT 1 FROM {member_groups} WHERE slug = ?', [$g]) === null) {
                throw new ToolError('group_not_found', ['group' => $g], ['available' => $this->db->column('SELECT slug FROM {member_groups} ORDER BY slug')]);
            }
        }

        return $slugs;
    }

    /** @param list<array{path: string, width: int, height: int}> $variants */
    public function setVariants(Media $m, array $variants): void
    {
        $this->db->update('media', ['variants' => Json::encode($variants)], ['id' => $m->id]);
        unset($this->cache[$m->publicId]);
    }

    public function write(bool $restricted, string $path, string $bytes): void
    {
        $file = $this->base($restricted) . '/' . $path;
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0o755, true) && !is_dir($dir)) {
            throw new ToolError('media_storage');
        }
        $tmp = $file . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $bytes) !== strlen($bytes) || !@rename($tmp, $file)) {
            @unlink($tmp);
            throw new ToolError('media_storage');
        }
        @chmod($file, 0o644);
    }

    public function read(Media $m, ?string $path = null): ?string
    {
        $b = @file_get_contents($this->file($m, $path));

        return $b === false ? null : $b;
    }

    public function file(Media $m, ?string $path = null): string
    {
        return $this->base($m->restricted()) . '/' . ($path ?? $m->path);
    }

    private function base(bool $restricted): string
    {
        return $restricted ? $this->paths->storage('media-restrita') : $this->paths->media();
    }

    /** Endereço para o navegador. Restrito passa por MediaController, que confere a permissão. */
    public function url(Media $m, ?string $path = null, bool $absolute = false): string
    {
        $base = $absolute ? $this->config->url() : $this->config->basePath();
        if ($m->restricted()) {
            return $base . '/_ap/arquivo/' . $m->publicId . '/' . rawurlencode(basename($path ?? $m->path));
        }

        return $base . '/media/' . implode('/', array_map(rawurlencode(...), explode('/', $path ?? $m->path)));
    }

    /** @return array{rows: list<Media>, total: int} */
    public function search(string $query, string $kind, int $limit, int $offset): array
    {
        $where = ['trashed_at IS NULL'];
        $args = [];
        if ($query !== '') {
            $like = '%' . addcslashes($query, '%_\\') . '%';
            $where[] = '(file_name LIKE ? OR alt LIKE ? OR caption LIKE ?)';
            array_push($args, $like, $like, $like);
        }
        if ($kind !== '') {
            $where[] = match ($kind) {
                'image' => "mime LIKE 'image/%'",
                'font' => "mime LIKE 'font/%'",
                default => "mime NOT LIKE 'image/%'",
            };
        }
        $w = implode(' AND ', $where);

        return [
            'rows' => array_map(Media::from(...), $this->db->rows("SELECT * FROM {media} WHERE $w ORDER BY created_at DESC, id DESC LIMIT $limit OFFSET $offset", $args)),
            'total' => $this->db->int("SELECT COUNT(*) FROM {media} WHERE $w", $args),
        ];
    }

    /** @return array<string, mixed> resumo que sai para o agente */
    public function describe(Media $m): array
    {
        return array_filter([
            'id' => $m->publicId, 'file_name' => $m->fileName, 'mime' => $m->mime, 'bytes' => $m->bytes, 'width' => $m->width, 'height' => $m->height, 'alt' => $m->alt, 'caption' => $m->caption,
            'focal_point' => $m->focal === [] ? null : $m->focal, 'visibility' => $m->visibility, 'groups' => $m->groups === [] ? null : $m->groups, 'url' => $this->url($m, null, true), 'created_at' => Clock::iso($m->createdAt),
            'original' => $m->original ? true : null, 'reused' => $m->reused ? true : null,
        ], static fn (mixed $v): bool => $v !== null && $v !== '') + ($m->isImage() && $m->alt === '' ? ['warning' => 'no alt text: set it with media_update'] : []);
    }
}
