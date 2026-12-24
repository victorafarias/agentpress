<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Log\Redactor;
use AgentPress\Support\Json;

/**
 * Um ensaio ou uma prévia em andamento. O que a versão candidata faria fora do servidor é anotado aqui
 * em vez de acontecer.
 */
final class Trial
{
    private int $count = 0;

    /**
     * @param array<string, int> $versions slug => id da versão candidata; 0 = plugin desligado
     * @param string $file onde anotar; vazio na prévia, que descarta tudo
     */
    public function __construct(public readonly array $versions, public readonly ?int $changesetId, public readonly string $file, public readonly string $dir)
    {
    }

    /**
     * Sempre devolve true, para quem chama saber que o efeito não deve acontecer.
     *
     * @param array<array-key, mixed> $data
     */
    public function record(string $kind, array $data): bool
    {
        if ($this->file !== '' && ++$this->count <= 200) {
            if (isset($data['kind'])) {
                $data['kind_of'] = $data['kind'];
            }
            // O agente lê estas anotações: uma chave das configurações não pode aparecer no cabeçalho de uma chamada.
            array_walk_recursive($data, static function (mixed &$v): void {
                $v = is_string($v) ? Redactor::secrets($v) : $v;
            });
            @file_put_contents($this->file, Json::encode(['kind' => $kind] + $data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n", FILE_APPEND | LOCK_EX);
        }

        return true;
    }
}
