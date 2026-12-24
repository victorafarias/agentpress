<?php

declare(strict_types=1);

namespace AgentPress\Kernel;

/** Onde cada coisa fica no disco. O núcleo é substituído nas atualizações; os dados nunca. */
final readonly class Paths
{
    public function __construct(
        /** Pasta do núcleo (contém core/, panel/, themes/, vendor/). */
        public string $root,
        /** Pasta apontada para o domínio. */
        public string $public,
        /** agentpress-dados: configuração, plugins e armazenamento. */
        public string $data,
    ) {
    }

    public static function detect(string $root, string $public): self
    {
        $env = getenv('AGENTPRESS_DATA');
        if (is_string($env) && $env !== '') {
            return new self($root, $public, rtrim($env, '/'));
        }
        // Só existe quando a pasta padrão não pôde ser usada. Fica fora do núcleo, então sobrevive a atualizações.
        $pointer = $public . '/agentpress-data.php';
        if (is_file($pointer)) {
            $dir = require $pointer;
            if (is_string($dir) && $dir !== '') {
                return new self($root, $public, rtrim(str_starts_with($dir, '/') ? $dir : $public . '/' . $dir, '/'));
            }
        }

        return new self($root, $public, dirname($public) . '/agentpress-dados');
    }

    public function config(): string
    {
        return $this->data . '/config.php';
    }

    public function storage(string $sub = ''): string
    {
        $dir = $this->data . '/storage' . ($sub === '' ? '' : '/' . $sub);
        if (!is_dir($dir)) {
            @mkdir($dir, 0o750, true);
        }

        return $dir;
    }

    /** Guardados por versão: com o mesmo nome, o OPcache continuaria usando os da versão anterior depois de uma atualização. */
    public function compiled(string $what): string
    {
        return $this->storage('cache/' . Version::CURRENT . '/' . $what);
    }

    public function media(): string
    {
        return $this->public . '/media';
    }

    public function plugins(): string
    {
        return $this->data . '/plugins';
    }
}
