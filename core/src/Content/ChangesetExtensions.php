<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Audit\Actor;

/** O que entra em um pacote sem ser um objeto com versões: plugins, configurações, redirecionamentos, termos e dados de mídia. */
interface ChangesetExtensions
{
    public function has(Changeset $c): bool;

    /** @return list<string> as permissões de agente que publicar ou desfazer pede, além da de publicar */
    public function scopes(Changeset $c): array;

    /**
     * @param bool $full valores inteiros em changes, em vez do resumo
     *
     * @return list<array<string, mixed>> kind, title, operation e, se houver, version ou changes
     */
    public function describe(Changeset $c, bool $full = false): array;

    /** @return list<array<string, mixed>> o que mudou no site depois que o pacote partiu dele: kind, handle, title */
    public function conflicts(Changeset $c): array;

    /** Antes da transação: o que demora ou não volta atrás com ela. Lança ToolError para impedir a publicação. */
    public function prepare(Changeset $c, Actor $by): void;

    /** Dentro da transação, antes de as páginas mudarem: entra aqui o que elas citam. Lança ToolError para impedir a publicação. */
    public function begin(Changeset $c, Actor $by): void;

    /** Dentro da transação, depois que as páginas mudaram. */
    public function commit(Changeset $c, Actor $by): void;

    /** A publicação falhou depois de prepare(). */
    public function abort(Changeset $c): void;

    /** Prepara em $back o inverso do que $c fez. */
    public function revert(Changeset $c, Changeset $back, Actor $by): void;

    public function discard(Changeset $c): void;

    /** Deixa pronto o necessário para mostrar o pacote em prévia. */
    public function preview(Changeset $c): void;
}
