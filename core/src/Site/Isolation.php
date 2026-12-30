<?php

declare(strict_types=1);

namespace AgentPress\Site;

use AgentPress\Content\ObjectStore;
use AgentPress\Plugins\Trials;
use Symfony\Component\HttpFoundation\Response;

/**
 * Separa do público o que ainda não foi ao ar. Uma requisição de prévia ou de ensaio lê o pacote e a versão candidata,
 * e nada do que ela monta pode ficar guardado: nem aqui, nem no navegador, nem em um cache no caminho.
 */
final readonly class Isolation
{
    public function __construct(private Trials $trials, private ObjectStore $store)
    {
    }

    /** Se esta requisição enxerga algo que quem visita ainda não pode ver. */
    public function active(): bool
    {
        return $this->trials->current !== null || $this->store->overlayId() !== null;
    }

    /**
     * Vale para toda resposta, e não só para as páginas: a rota de um plugin escolhe os próprios cabeçalhos,
     * e um redirecionamento permanente ficaria no navegador de quem revisa mesmo com o pacote descartado.
     */
    public function seal(Response $r): void
    {
        foreach (['ETag', 'Expires', 'Last-Modified', 'Surrogate-Control', 'CDN-Cache-Control'] as $h) {
            $r->headers->remove($h);
        }
        $r->headers->set('Cache-Control', 'no-store, private');
        $r->headers->set('X-Robots-Tag', 'noindex');
    }
}
