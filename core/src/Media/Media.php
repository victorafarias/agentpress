<?php

declare(strict_types=1);

namespace AgentPress\Media;

use AgentPress\Support\Data;
use AgentPress\Support\Json;

final readonly class Media
{
    /**
     * @param list<array{path: string, width: int, height: int}> $variants
     * @param array<string, mixed> $focal { x, y } de 0 a 100
     * @param list<string> $groups grupos que podem abrir; vazio = qualquer membro
     */
    public function __construct(
        public int $id,
        public string $publicId,
        public string $path,
        public string $fileName,
        public string $mime,
        public int $bytes,
        public ?int $width,
        public ?int $height,
        public string $alt,
        public string $caption,
        public array $focal,
        public array $variants,
        public string $visibility,
        public string $createdAt,
        public bool $trashed,
        public array $groups = [],
        /** Guardado sem recompressão, a pedido ou porque regravar estragaria a animação. */
        public bool $original = false,
        /** O arquivo enviado já estava na biblioteca, e este é ele. */
        public bool $reused = false,
    ) {
    }

    /** @param array<string, mixed> $r */
    public static function from(array $r, bool $reused = false): self
    {
        $variants = [];
        foreach (Json::list($r['variants'] ?? null) as $v) {
            $v = Data::toMap($v);
            $variants[] = ['path' => Data::str($v, 'path'), 'width' => Data::int($v, 'width'), 'height' => Data::int($v, 'height')];
        }

        return new self(
            Data::int($r, 'id'),
            Data::str($r, 'public_id'),
            Data::str($r, 'storage_path'),
            Data::str($r, 'file_name'),
            Data::str($r, 'mime'),
            Data::int($r, 'bytes'),
            Data::intOrNull($r, 'width'),
            Data::intOrNull($r, 'height'),
            Data::str($r, 'alt'),
            Data::str($r, 'caption'),
            Json::map($r['focal_point'] ?? null),
            $variants,
            Data::str($r, 'visibility'),
            Data::str($r, 'created_at'),
            ($r['trashed_at'] ?? null) !== null,
            Json::strings($r['member_groups'] ?? null),
            Data::int($r, 'is_original') === 1,
            $reused,
        );
    }

    /**
     * A mesma mídia com os textos e o recorte que um pacote prepara. Quem pode abrir o arquivo não muda na prévia: ele só troca de lugar ao publicar.
     *
     * @param array<string, mixed> $value
     */
    public function with(array $value): self
    {
        return new self($this->id, $this->publicId, $this->path, $this->fileName, $this->mime, $this->bytes, $this->width, $this->height, Data::str($value, 'alt'), Data::str($value, 'caption'), Data::map($value, 'focal_point'), $this->variants, $this->visibility, $this->createdAt, $this->trashed, $this->groups, $this->original, $this->reused);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function restricted(): bool
    {
        return $this->visibility === 'members';
    }
}
