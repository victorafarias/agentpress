<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Support\Data;

/** O que uma página usou enquanto era montada: base do cache, do CSS e da política de conteúdo. */
final class PageState
{
    /** @var array<string, true> objetos de que a página depende */
    public array $tags = [];
    /** @var array<string, true> componentes usados, na ordem */
    public array $components = [];
    /** @var array<string, true> origens de quadros externos (vídeo, mapa) */
    public array $frames = [];
    /** @var array<string, array<string, true>> diretiva => origens externas que os scripts de plugins declararam */
    public array $origins = [];
    /** @var array<string, true> regras de ponto focal usadas */
    public array $focal = [];
    /** Não pode ir para o cache: depende de quem está vendo. */
    public bool $private = false;
    public bool $needsScript = false;
    /** Esquema de cor escolhido pela página, entre as variantes do tema. Vazio: as cores do site. */
    public string $variant = '';
    public bool $header = true;
    public bool $footer = true;
    /** @var list<string> erros de template, para a prévia */
    public array $errors = [];

    /**
     * @param array<string, mixed>|null $entry entrada em exibição
     * @param array<string, mixed>|null $member membro conectado
     */
    public function __construct(
        public readonly ?array $entry = null,
        public readonly ?array $member = null,
        public readonly bool $preview = false,
    ) {
    }

    /** @param array<string, mixed> $payload entrada que decide a aparência desta página */
    public function look(array $payload): void
    {
        $this->variant = Data::str($payload, 'theme_variant');
        $this->header = !Data::bool($payload, 'hide_header');
        $this->footer = !Data::bool($payload, 'hide_footer');
    }

    public function tag(string ...$tags): void
    {
        foreach ($tags as $t) {
            $this->tags[$t] = true;
        }
    }
}
