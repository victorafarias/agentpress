<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

use AgentPress\Audit\AuditLog;
use AgentPress\Database\Db;
use AgentPress\Database\LockBusy;
use AgentPress\I18n\Translator;
use AgentPress\Security\RateLimiter;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use Psr\Log\LoggerInterface;

/**
 * Esteira de toda chamada: permissão, validação, limite, repetição segura, execução e auditoria.
 * Nenhuma ferramenta é executada por outro caminho.
 */
final readonly class Pipeline
{
    public const PER_MINUTE = 300;

    public function __construct(
        private ToolRegistry $registry,
        private RateLimiter $limits,
        private Idempotency $idempotency,
        private Db $db,
        private AuditLog $audit,
        private Translator $t,
        private LoggerInterface $log,
    ) {
    }

    /** @return list<Tool> só o que o token permite */
    public function visible(Principal $p): array
    {
        // Sem permissão para nenhum plugin, não há por que carregar o código deles.
        $tools = array_filter($p->scopes, Scopes::isPlugin(...)) === [] ? $this->registry->core() : $this->registry->all();

        return array_values(array_filter($tools, static fn (Tool $t): bool => $p->can($t->scope)));
    }

    /** @param array<string, mixed> $args */
    public function call(string $name, array $args, Principal $p): ?Outcome
    {
        $tool = $this->registry->get($name);
        if ($tool === null) {
            return null;
        }
        $start = microtime(true);
        $ctx = new ToolContext($p);
        $stamp = null;
        $key = Data::str($args, 'idempotency_key');
        $clean = $args;
        unset($clean['idempotency_key']);
        try {
            if (!$p->can($tool->scope)) {
                throw new ToolError('missing_scope', ['scope' => (string) $tool->scope, 'tool' => $name]);
            }
            $problems = Validator::errors($args, $tool->schema());
            if ($problems !== []) {
                throw new ToolError('invalid_arguments', ['tool' => $name], ['problems' => $problems]);
            }
            $wait = $this->limits->hit('mcp', (string) $p->tokenId, self::PER_MINUTE, 60);
            if ($wait > 0) {
                throw new ToolError('rate_limited', ['seconds' => $wait], ['retry_after_seconds' => $wait]);
            }
            if ($tool->write && $key !== '') {
                $claimed = $this->idempotency->claim($p->tokenId, $key, Json::hash([$name, $clean]));
                if (is_array($claimed)) {
                    return new Outcome($claimed);
                }
                $stamp = $claimed;
            }
            $run = function () use ($tool, $clean, $ctx, $key, $stamp, $p, $start, $name): array {
                $r = ($tool->handler)($clean, $ctx);
                if ($stamp !== null) {
                    $this->idempotency->store($p->tokenId, $key, $stamp, $r);
                }
                if ($tool->write || $tool->sensitive) {
                    $this->audit->write($p->actor(), 'tool.' . $name, 'ok', ['args' => self::discreet($clean, $tool)], $ctx->targetKind, $ctx->targetId, $ctx->changesetId, (int) ((microtime(true) - $start) * 1000));
                }

                return $r;
            };
            $result = $tool->write && $tool->transactional ? $this->db->tx($run) : $run();

            return new Outcome($result);
        } catch (\Throwable $e) {
            if ($stamp !== null) {
                $this->idempotency->release($p->tokenId, $key, $stamp);
            }

            return $this->failure($e, $name, $tool, $clean, $ctx, (int) ((microtime(true) - $start) * 1000));
        }
    }

    /**
     * O histórico não pode ser apagado, então dado pessoal nunca entra nele: fica só o nome do campo.
     *
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed>
     */
    private static function discreet(array $args, Tool $tool): array
    {
        foreach ($tool->personal as $k) {
            if (array_key_exists($k, $args)) {
                $args[$k] = '•••';
            }
        }

        return $args;
    }

    /** @param array<string, mixed> $args */
    private function failure(\Throwable $e, string $name, Tool $tool, array $args, ToolContext $ctx, int $ms): Outcome
    {
        if ($e instanceof LockBusy) {
            $e = new ToolError('busy');
        }
        $code = 'internal_error';
        $params = [];
        $details = [];
        if ($e instanceof ToolError) {
            [$code, $params, $details] = [$e->error, $e->params, $e->details];
        } else {
            $ref = strtoupper(bin2hex(random_bytes(4)));
            $params = ['ref' => $ref];
            $this->log->error('Ferramenta ' . $name . ' falhou ' . $ref, ['exception' => $e, 'codigo' => $ref]);
        }
        $denied = $code === 'missing_scope';
        if ($tool->write || $tool->sensitive || $denied) {
            try {
                $this->audit->write($ctx->actor(), 'tool.' . $name, $denied ? 'denied' : 'error', ['error' => $code, 'args' => self::discreet($args, $tool)], $ctx->targetKind, $ctx->targetId, $ctx->changesetId, $ms);
            } catch (\Throwable $x) {
                $this->log->error('Auditoria indisponível', ['exception' => $x]);
            }
        }
        $next = $this->t->has("tool.$code.next") ? $this->t->t("tool.$code.next", $params) : '';

        return new Outcome(['error' => array_filter(['code' => $code, 'message' => $this->t->t("tool.$code", $params), 'next' => $next, 'details' => $details], static fn (mixed $v): bool => $v !== '' && $v !== [])], true, $denied ? $tool->scope : null);
    }
}
