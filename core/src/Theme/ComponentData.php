<?php

declare(strict_types=1);

namespace AgentPress\Theme;

/** De onde vêm os dados dos componentes que não são só template. */
interface ComponentData
{
    /**
     * @param array<string, mixed> $props
     *
     * @return array<string, mixed>
     *
     * @throws TemplateError
     */
    public function data(string $handle, array $props, PageState $state): array;
}
