<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

/** Permissões dos agentes, perfis prontos e combinações proibidas. */
final class Scopes
{
    public const ALL = [
        'content:read', 'content:write', 'content:publish', 'design:write', 'analytics:read',
        'people:manage', 'inbox:read', 'settings:write', 'code:write', 'system:manage',
    ];

    public const PROFILES = [
        'reader' => ['content:read', 'analytics:read'],
        'editor' => ['content:read', 'content:write', 'content:publish', 'analytics:read'],
        'builder' => ['content:read', 'content:write', 'content:publish', 'design:write', 'analytics:read', 'settings:write'],
        'developer' => ['content:read', 'content:write', 'content:publish', 'design:write', 'analytics:read', 'settings:write', 'code:write'],
    ];

    /** O que dá acesso a textos escritos por visitantes. */
    public const VISITOR_TEXTS = ['inbox:read', 'people:manage'];

    /**
     * O que põe um script na página: o código, por plugin, e os ajustes, que ligam o script de outra empresa em integrations.tracking.
     * Quem tem um destes não pode ler textos de visitantes: uma mensagem maliciosa no formulário viraria instrução para o agente.
     */
    public const PUT_SCRIPTS = ['code:write', 'settings:write'];

    /**
     * Normaliza e recusa combinação proibida. Todo caminho que grava permissões passa por aqui.
     *
     * @param array<array-key, mixed> $scopes
     *
     * @return list<string>
     */
    public static function check(array $scopes): array
    {
        $scopes = array_values(array_filter(self::ALL, static fn (string $s): bool => in_array($s, $scopes, true)));
        if (self::clash($scopes)) {
            throw new ForbiddenScopes();
        }

        return $scopes;
    }

    /** @param array<array-key, mixed> $scopes */
    public static function clash(array $scopes): bool
    {
        $any = static fn (string ...$which): bool => count(array_filter($which, static fn (string $s): bool => in_array($s, $scopes, true))) > 0;

        return $any(...self::PUT_SCRIPTS) && $any(...self::VISITOR_TEXTS);
    }

    /** Permissões de ferramentas de plugin têm a forma plugin:<slug>. */
    public static function isPlugin(string $scope): bool
    {
        return preg_match('/^plugin:[a-z][a-z0-9-]{1,62}$/D', $scope) === 1;
    }

    /**
     * @param array<array-key, mixed> $scopes
     *
     * @return list<string>
     */
    public static function withPlugins(array $scopes): array
    {
        return [...self::check($scopes), ...array_values(array_filter($scopes, static fn (mixed $s): bool => is_string($s) && self::isPlugin($s)))];
    }
}
