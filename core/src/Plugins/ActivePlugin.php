<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Support\Data;

/** Uma versão de plugin pronta para carregar nesta requisição. */
final readonly class ActivePlugin
{
    /** Nome público dos arquivos conferidos só quando são entregues ao navegador. */
    public const ASSETS = 'assets/';

    /**
     * @param array<string, mixed> $manifest
     * @param array<string, string> $files caminho => SHA-256
     * @param bool $probation em observação: qualquer falha reverte
     * @param bool $strict sem ensaio antes de ativar: até aviso do PHP reverte
     * @param bool $trial candidata em ensaio ou prévia: usa as tabelas de ensaio e não causa efeitos fora do servidor
     */
    public function __construct(
        public int $id,
        public string $slug,
        public string $name,
        public int $versionId,
        public string $version,
        public array $manifest,
        public array $files,
        public string $treeHash,
        public string $dir,
        public bool $probation = false,
        public bool $strict = false,
        public bool $trial = false,
    ) {
    }

    public function namespace(): string
    {
        return self::namespaceOf($this->slug);
    }

    public static function namespaceOf(string $slug): string
    {
        return 'Plugin\\' . str_replace(' ', '', ucwords(str_replace('-', ' ', $slug)));
    }

    /** @return list<string> */
    public function tables(): array
    {
        return Data::strings($this->manifest, 'tables');
    }

    public function table(string $name, string $prefix): string
    {
        return self::tablePrefix($this->slug, $prefix, $this->trial ? 'y' : 'x') . $name;
    }

    /** x: em uso; y: ensaio; z: cópia de antes da última migração. */
    public static function tablePrefix(string $slug, string $prefix, string $kind): string
    {
        return $prefix . $kind . '_' . str_replace('-', '_', $slug) . '__';
    }

    /** @return list<string> domínios que o plugin declarou usar no servidor */
    public function hosts(): array
    {
        return array_map(strtolower(...), Data::strings($this->manifest, 'external_hosts'));
    }

    /** @return list<string> pastas de components/ com component.json */
    public function componentNames(): array
    {
        $out = [];
        foreach (array_keys($this->files) as $f) {
            if (preg_match('#^components/([a-z][a-z0-9-]{1,40})/component\.json$#D', $f, $m) === 1) {
                $out[] = $m[1];
            }
        }

        return $out;
    }

    public function mcpName(string $tool): string
    {
        return str_replace('-', '_', $this->slug) . '_' . $tool;
    }
}
