<?php

declare(strict_types=1);

namespace AgentPress\Theme\Twig;

use Twig\Extension\AbstractExtension;

final class SiteExtension extends AbstractExtension
{
    public function getNodeVisitors(): array
    {
        return [new LimitsVisitor()];
    }
}
