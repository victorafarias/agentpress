<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

/** Ferramenta MCP do plugin. O nome público é <plugin>_<nome>, e a permissão é plugin:<plugin>. */
final readonly class Tool
{
    /**
     * @param array<string, mixed> $input esquema JSON dos argumentos
     * @param \Closure|array{class-string, string} $handler
     * @param bool $visitorData a resposta pode trazer texto escrito por visitantes; se sim, quem escreve código ou muda os ajustes não pode usar
     */
    public function __construct(
        public string $name,
        public string $description,
        public array $input,
        public \Closure|array $handler,
        public bool $write = false,
        public bool $visitorData = true,
    ) {
        if (preg_match('/^[a-z][a-z0-9_]{1,30}$/D', $name) !== 1) {
            throw new \InvalidArgumentException("tool: \"$name\" is not a valid name. Use lowercase letters, numbers and _");
        }
        if (trim($description) === '') {
            throw new \InvalidArgumentException("tool: \"$name\" needs a description");
        }
    }
}
