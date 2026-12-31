<?php

declare(strict_types=1);

namespace AgentPress\Tools;

use AgentPress\Content\Changeset;
use AgentPress\Content\Changesets;
use AgentPress\Mcp\S;
use AgentPress\Support\Data;

/**
 * As ferramentas que valem na hora e, com changeset_id, esperam a publicação do pacote. A resposta sempre diz qual dos dois aconteceu:
 * quem pensa que preparou uma mudança precisa saber que ela já está no ar.
 */
final class Timing
{
    /** @return array<string, mixed> o parâmetro que todas aceitam */
    public static function param(): array
    {
        return S::id('Optional. An open changeset that receives this change: it shows in changeset_get and changeset_preview, goes live with changeset_publish and is undone by changeset_revert. Without it, the change is live right away.');
    }

    /** @return array<string, array<string, mixed>> o que todas respondem */
    public static function output(): array
    {
        return ['live' => S::bool('False: it waits for the changeset to be published.'), 'changeset_id' => S::str(), 'note' => S::str()];
    }

    /** @param array<string, mixed> $a os argumentos da ferramenta */
    public static function changeset(Changesets $changesets, array $a): ?Changeset
    {
        $id = Data::str($a, 'changeset_id');

        return $id === '' ? null : $changesets->editable($id);
    }

    /** @return array{live: bool, note: string, changeset_id?: string} */
    public static function answer(?Changeset $c): array
    {
        return $c === null
            ? ['live' => true, 'note' => 'This change is already live. changeset_revert does not undo it: to go back, send the old value. To prepare a change without publishing it, send changeset_id.']
            : ['live' => false, 'note' => 'Not live yet: it waits in the changeset. Check it with changeset_preview and put it live with changeset_publish.', 'changeset_id' => $c->publicId];
    }
}
