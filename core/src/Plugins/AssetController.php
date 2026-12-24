<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Http\Context;
use AgentPress\Http\HttpError;
use AgentPress\Http\Route;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use Symfony\Component\HttpFoundation\Response;

/** Entrega os arquivos de assets/ de cada versão. Cada versão tem endereço próprio, então o navegador pode guardar para sempre. */
final readonly class AssetController
{
    private const TYPES = [
        'js' => 'text/javascript; charset=utf-8', 'css' => 'text/css; charset=utf-8', 'json' => 'application/json', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'woff2' => 'font/woff2',
    ];

    public function __construct(private Context $ctx, private Versions $versions)
    {
    }

    #[Route('GET', '/_ap/plugin/{slug}/{version}/assets/{file}')]
    public function top(string $slug, string $version, string $file): Response
    {
        return $this->file($slug, $version, $file);
    }

    #[Route('GET', '/_ap/plugin/{slug}/{version}/assets/{folder}/{file}')]
    public function nested(string $slug, string $version, string $folder, string $file): Response
    {
        return $this->file($slug, $version, $folder . '/' . $file);
    }

    private function file(string $slug, string $version, string $name): Response
    {
        if ($this->ctx->request->headers->get('Service-Worker') !== null) {
            // Um service worker continuaria no navegador do visitante depois de o plugin sair do ar.
            throw new HttpError(403, 'error.forbidden');
        }
        $v = $this->versions->find($slug, $version);
        $path = ActivePlugin::ASSETS . $name;
        $hash = $v === null ? '' : Data::toStr(Json::map($v['files'])[$path] ?? '');
        $type = self::TYPES[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? null;
        if ($v === null || $hash === '' || $type === null) {
            throw new HttpError(404, 'error.not_found');
        }
        $file = $this->versions->dir($slug, Data::str($v, 'version')) . '/' . $path;
        if (!Versions::same($file, $hash)) {
            throw new HttpError(404, 'error.not_found');
        }

        return new Response((string) file_get_contents($file), 200, ['Content-Type' => $type, 'Cache-Control' => 'public, max-age=31536000, immutable', 'Content-Security-Policy' => "default-src 'none'"]);
    }
}
