<?php

declare(strict_types=1);

namespace AgentPress\Agents;

use AgentPress\Http\HttpError;
use AgentPress\Http\Route;
use AgentPress\Security\Crypto;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Diz se a primeira conexão de um agente já chegou. Fica fora de /painel porque o painel
 * não aceita chamadas por script; o endereço é assinado e só responde sim ou não.
 */
final readonly class WaitController
{
    public function __construct(private Agents $agents, private Crypto $crypto)
    {
    }

    public static function path(string $agentId, Crypto $crypto): string
    {
        return '/_ap/espera/' . $agentId . '/' . $crypto->sign($agentId, 'espera');
    }

    #[Route('GET', '/_ap/espera/{id}/{assinatura}')]
    public function status(string $id, string $assinatura): Response
    {
        if (!$this->crypto->verify($id, $assinatura, 'espera')) {
            throw new HttpError(404, 'error.not_found');
        }

        return new JsonResponse(['conectado' => $this->agents->connected($id)], 200, ['Cache-Control' => 'no-store']);
    }
}
