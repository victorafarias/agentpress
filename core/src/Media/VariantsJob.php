<?php

declare(strict_types=1);

namespace AgentPress\Media;

use AgentPress\Queue\JobContext;
use AgentPress\Queue\JobHandler;
use AgentPress\Site\PageCache;
use AgentPress\Support\Data;

/** Gera os tamanhos menores de uma imagem, para celulares não baixarem o arquivo inteiro. */
final readonly class VariantsJob implements JobHandler
{
    public function __construct(private MediaLibrary $media, private PageCache $cache)
    {
    }

    public static function type(): string
    {
        return 'media.variants';
    }

    public function transactional(): bool
    {
        return false;
    }

    public function handle(array $payload, JobContext $job): array
    {
        $m = $this->media->find(Data::str($payload, 'media'));
        $bytes = $m === null ? null : $this->media->read($m);
        if ($m === null || $bytes === null) {
            return ['skipped' => 'media_not_found'];
        }
        $out = [];
        foreach (ImageTools::WIDTHS as $i => $w) {
            $v = ImageTools::variant($bytes, $w);
            if ($v === null) {
                continue;
            }
            $path = preg_replace('/\.\w+$/', '', $m->path) . '-' . $w . '.' . $v['ext'];
            $this->media->write($m->restricted(), $path, $v['bytes']);
            $out[] = ['path' => $path, 'width' => $v['width'], 'height' => $v['height']];
            $job->progress(30 * ($i + 1));
        }
        $this->media->setVariants($m, $out);
        $this->cache->purge(['media:' . $m->publicId]);

        return ['sizes' => array_column($out, 'width')];
    }
}
