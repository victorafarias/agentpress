<?php

declare(strict_types=1);

namespace AgentPress\Site;

use AgentPress\Members\Members;
use AgentPress\Members\MemberUrls;
use AgentPress\Support\Data;
use Symfony\Component\HttpFoundation\Request;

/** Quem está vendo o site e o que essa pessoa pode abrir. A única regra de acesso a conteúdo e a arquivos restritos. */
final readonly class Access
{
    public function __construct(private Members $members, private MemberUrls $urls)
    {
    }

    /** @return array<string, mixed>|null membro conectado: id, name e os grupos que valem agora */
    public function viewer(Request $r): ?array
    {
        return $this->members->viewer($r);
    }

    /**
     * Sem grupos, basta ser membro. Com grupos, basta estar em um deles.
     *
     * @param array<string, mixed>|null $viewer
     * @param list<string> $groups
     */
    public function allows(?array $viewer, array $groups): bool
    {
        return $viewer !== null && ($groups === [] || array_intersect($groups, Data::strings($viewer, 'groups')) !== []);
    }

    public function loginUrl(string $path): string
    {
        return $this->urls->href('login') . '?para=' . rawurlencode($path);
    }
}
