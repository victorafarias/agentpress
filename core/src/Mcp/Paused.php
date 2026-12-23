<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

use AgentPress\Support\Json;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/** Resposta de /mcp enquanto o responsável mantém os agentes pausados. */
final class Paused
{
    public static function response(Request $r): JsonResponse
    {
        $id = Json::map($r->getContent())['id'] ?? null;

        return new JsonResponse(['jsonrpc' => '2.0', 'id' => is_int($id) || is_string($id) ? $id : null, 'error' => [
            'code' => -32000,
            'message' => 'agents_paused: the site owner paused all agents. Nothing was changed. Ask the owner to resume agents in the panel (Agentes / Agents) and try again.',
        ]], 503, ['Retry-After' => '300']);
    }
}
