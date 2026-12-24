<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Audit\Actor;

/** O que entra em um pacote sem ser um objeto do banco: versões de plugins. */
interface ChangesetExtensions
{
    public function has(Changeset $c): bool;

    /** @return list<array<string, mixed>> kind, title, operation e, se houver, version */
    public function describe(Changeset $c): array;

    /** Antes da transação: o que demora ou não volta atrás com ela. Lança ToolError para impedir a publicação. */
    public function prepare(Changeset $c, Actor $by): void;

    /** Dentro da transação que publica o pacote. */
    public function commit(Changeset $c, Actor $by): void;

    /** A publicação falhou depois de prepare(). */
    public function abort(Changeset $c): void;

    /** Prepara em $back o inverso do que $c fez. */
    public function revert(Changeset $c, Changeset $back, Actor $by): void;

    public function discard(Changeset $c): void;

    /** Deixa pronto o necessário para mostrar o pacote em prévia. */
    public function preview(Changeset $c): void;
}
