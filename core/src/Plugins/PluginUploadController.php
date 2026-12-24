<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Agents\Agents;
use AgentPress\Audit\AuditLog;
use AgentPress\Content\Changesets;
use AgentPress\Http\Context;
use AgentPress\Http\Https;
use AgentPress\Http\Route;
use AgentPress\I18n\Translator;
use AgentPress\Mcp\ToolError;
use AgentPress\Security\RateLimiter;
use AgentPress\Support\Data;
use AgentPress\Users\OneTimeTokens;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Recebe uma versão de plugin em .zip, para quando o firewall da hospedagem recusa código no corpo da chamada.
 * O endereço vale uma vez e só enquanto o token que o pediu puder escrever código.
 */
final readonly class PluginUploadController
{
    public const KIND = 'plugin';

    public function __construct(private Context $ctx, private OneTimeTokens $tokens, private Agents $agents, private Writer $writer, private Changesets $changesets, private AuditLog $audit, private RateLimiter $limits, private Translator $t)
    {
    }

    #[Route('POST', '/_ap/plugin-envio/{token}')]
    public function upload(string $token): Response
    {
        $r = $this->ctx->request;
        if ($this->limits->hit('upload', Https::ip($r), 60, 60) > 0) {
            return new JsonResponse(['error' => 'rate_limited'], 429);
        }
        $file = $r->files->all()['file'] ?? null;
        $found = $this->tokens->find('upload', 'panel', $token);
        if ($found === null || Data::str($found['payload'], 'kind') !== self::KIND) {
            return $this->fail(new ToolError('plugin_upload_expired'), 410);
        }
        $p = $found['payload'];
        $agent = $this->agents->still(Data::int($p, 'token'));
        if ($agent === null || !$agent->can('code:write')) {
            return $this->fail(new ToolError('plugin_upload_expired'), 410);
        }
        if (!$file instanceof UploadedFile || !$file->isValid() || $file->getSize() > Checker::MAX_TOTAL) {
            return $this->fail(new ToolError('plugin_bad_files', ['plugin' => Data::str($p, 'plugin'), 'n' => 1], ['problems' => [['path' => '', 'problem' => 'send one .zip in the form field "file", up to ' . Checker::MAX_TOTAL . ' bytes']]]), 422);
        }
        if ($this->tokens->consume('upload', 'panel', $token) === null) {
            return $this->fail(new ToolError('plugin_upload_expired'), 410);
        }
        try {
            $c = Data::str($p, 'changeset') === '' ? null : $this->changesets->find(Data::str($p, 'changeset'));
            if ($c !== null && $c->status !== 'open') {
                throw new ToolError('changeset_closed', ['status' => $c->status]);
            }
            $w = $this->writer->zip(Data::str($p, 'plugin'), $file->getPathname(), $c);
        } catch (ToolError $e) {
            $this->audit->write($agent->actor(), 'plugin.written', 'error', ['plugin' => Data::str($p, 'plugin'), 'error' => $e->error]);

            return $this->fail($e, 422);
        }
        $this->audit->write($agent->actor(), 'plugin.written', 'ok', ['plugin' => Data::str($p, 'plugin'), 'version' => $w['version']['version'], 'files' => $w['files']], 'plugin_version', Data::str($w['version'], 'public_id'), $c?->id);

        return new JsonResponse(['plugin' => Data::str($p, 'plugin'), 'version' => $w['version']['version'], 'files' => $w['files'], 'check' => ['ok' => $w['report']['errors'] === []] + $w['report']], 201);
    }

    private function fail(ToolError $e, int $status): Response
    {
        return new JsonResponse(['error' => array_filter(['code' => $e->error, 'message' => $this->t->t('tool.' . $e->error, $e->params), 'next' => $this->t->t("tool.{$e->error}.next", $e->params), 'details' => $e->details])], $status);
    }
}
