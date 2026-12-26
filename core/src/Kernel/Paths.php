<?php

declare(strict_types=1);

namespace AgentPress\Kernel;

/** Onde cada coisa fica no disco. O núcleo é substituído nas atualizações; os dados nunca. */
final readonly class Paths
{
    /** Na pasta pública: diz onde estão os dados deste site. O instalador o grava; sobrevive a atualizações e a mudanças de pasta. */
    public const POINTER = 'agentpress-data.php';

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
        $pointer = $public . '/' . self::POINTER;
        if (is_file($pointer)) {
            $dir = require $pointer;
            if (is_string($dir) && $dir !== '') {
                return new self($root, $public, rtrim(match (true) {
                    str_starts_with($dir, '/') => $dir,
                    str_starts_with($dir, '../') => dirname($public) . substr($dir, 2),
                    default => $public . '/' . $dir,
                }, '/'));
            }
        }
        $dir = dirname($public) . '/agentpress-dados';

        return new self($root, $public, self::belongsToAnother($dir, $public) ? self::ownName($dir, $public) : $dir);
    }

    /** Identifica o site dono de uma pasta de dados. Vai em config.php. */
    public static function owner(string $public): string
    {
        return hash('sha256', $public);
    }

    /** Dois sites em pastas vizinhas têm a mesma pasta acima deles: o segundo guarda os dados com um final só dele. */
    public static function ownName(string $dir, string $public): string
    {
        return $dir . '-' . substr(self::owner($public), 0, 6);
    }

    /**
     * Só chega aqui um site sem o arquivo que aponta os dados: ainda não instalado, ou instalado antes de esse arquivo
     * existir sempre. Uma configuração sem dono é deste segundo caso e continua valendo para quem a encontra.
     */
    private static function belongsToAnother(string $dir, string $public): bool
    {
        $config = is_file($dir . '/config.php') ? require $dir . '/config.php' : null;
        $owner = is_array($config) ? $config['dono'] ?? null : null;

        return is_string($owner) && $owner !== '' && $owner !== self::owner($public);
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

    /** Guardados por pacote instalado: com o mesmo nome, o OPcache continuaria usando os da versão anterior depois de uma atualização. */
    public function compiled(string $what): string
    {
        return $this->storage('cache/' . Version::stamp() . '/' . $what);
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
