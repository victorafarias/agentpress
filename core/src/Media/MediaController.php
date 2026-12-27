<?php

declare(strict_types=1);

namespace AgentPress\Media;

use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Http\Context;
use AgentPress\Http\HttpError;
use AgentPress\Http\Https;
use AgentPress\Http\Route;
use AgentPress\I18n\Translator;
use AgentPress\Mcp\ToolError;
use AgentPress\Security\RateLimiter;
use AgentPress\Site\Access;
use AgentPress\Support\Data;
use AgentPress\Users\OneTimeTokens;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/** Recebe arquivos por link temporário e entrega os restritos. */
final readonly class MediaController
{
    public function __construct(private Context $ctx, private MediaLibrary $media, private OneTimeTokens $tokens, private AuditLog $audit, private RateLimiter $limits, private Translator $t, private Access $access)
    {
    }

    #[Route('PUT', '/_ap/envio/{token}')]
    #[Route('POST', '/_ap/envio/{token}')]
    public function upload(string $token): Response
    {
        $r = $this->ctx->request;
        if ($this->limits->hit('upload', Https::ip($r), 60, 60) > 0) {
            return new JsonResponse(['error' => 'rate_limited'], 429);
        }
        $file = $r->files->all()['file'] ?? null;
        if ($r->isMethod('PUT')) {
            $in = $r->getContent(true);
            $bytes = (string) stream_get_contents($in, MediaLibrary::MAX_BYTES + 1);
        } elseif ($file instanceof UploadedFile && $file->isValid() && $file->getSize() <= MediaLibrary::MAX_BYTES) {
            $bytes = (string) file_get_contents($file->getPathname());
        } else {
            $bytes = '';
        }
        // O link só é gasto quando chega um arquivo: um envio vazio pode ser repetido. Link de plugin não serve para mídia.
        $found = $this->tokens->find('upload', 'panel', $token);
        if ($found === null || Data::str($found['payload'], 'kind') !== '' || ($bytes !== '' && $this->tokens->consume('upload', 'panel', $token) === null)) {
            return $this->fail(new ToolError('upload_expired'), 410);
        }
        $p = $found['payload'];
        $actor = new Actor('agent', Data::int($p, 'agent'), Data::int($p, 'token'));
        try {
            $name = Data::str($p, 'file_name');
            $m = $this->media->add($bytes, $name !== '' ? $name : ($file instanceof UploadedFile ? $file->getClientOriginalName() : ''), Data::str($p, 'alt'), Data::str($p, 'caption'), Data::bool($p, 'restricted') ? Data::strings($p, 'groups') : null, $actor, Data::bool($p, 'keep_original'));
        } catch (ToolError $e) {
            $this->audit->write($actor, 'media.uploaded', 'error', ['error' => $e->error]);

            return $this->fail($e, 422);
        }
        $this->audit->write($actor, 'media.uploaded', 'ok', ['file_name' => $m->fileName, 'bytes' => $m->bytes], 'media', $m->publicId);

        return new JsonResponse(['media' => $this->media->describe($m)], 201);
    }

    private function fail(ToolError $e, int $status): Response
    {
        return new JsonResponse(['error' => array_filter(['code' => $e->error, 'message' => $this->t->t('tool.' . $e->error, $e->params), 'next' => $this->t->has("tool.{$e->error}.next") ? $this->t->t("tool.{$e->error}.next", $e->params) : ''])], $status);
    }

    #[Route('GET', '/_ap/arquivo/{id}/{nome}')]
    public function file(string $id, string $nome): Response
    {
        $m = $this->media->find($id);
        // A mesma resposta para "não existe" e "sem acesso": o endereço não revela o que há.
        if ($m === null || ($m->restricted() && !$this->access->allows($this->access->viewer($this->ctx->request), $m->groups))) {
            throw new HttpError(404, 'error.not_found');
        }
        $path = $m->path;
        foreach ($m->variants as $v) {
            $path = basename($v['path']) === $nome ? $v['path'] : $path;
        }
        $f = $this->media->file($m, $path);
        if (basename($path) !== $nome || !is_file($f)) {
            throw new HttpError(404, 'error.not_found');
        }
        $res = new BinaryFileResponse($f, 200, ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex', 'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox"], false);
        $ext = pathinfo($f, PATHINFO_EXTENSION);
        $res->headers->set('Content-Type', ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'svg' => 'image/svg+xml', 'pdf' => 'application/pdf', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg', 'vtt' => 'text/vtt', 'gif' => 'image/gif', 'ico' => 'image/x-icon', 'woff2' => 'font/woff2', 'woff' => 'font/woff', 'ttf' => 'font/ttf', 'otf' => 'font/otf'][$ext] ?? 'application/octet-stream');

        return $res;
    }
}
