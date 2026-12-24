<?php

declare(strict_types=1);

namespace AgentPress\Update;

/** Uma versão publicada, já com a assinatura conferida. */
final readonly class Release
{
    /** @param array<string, string> $notes idioma => texto */
    public function __construct(
        public string $version,
        public string $url,
        public string $sha256,
        public int $size,
        public string $publishedAt,
        /** Corrige uma falha de segurança que esta instalação tem. */
        public bool $security,
        public string $minPhp,
        public string $pluginApi,
        public array $notes,
        /** Arquivo assinado, como veio. É relido e conferido de novo na hora de instalar. */
        public string $signed,
        /** Pacote que a pessoa enviou à pasta de dados; vazio quando vem da internet. */
        public string $localFile = '',
    ) {
    }
}
