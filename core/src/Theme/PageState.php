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
    /** Usa algo que só o script dos blocos interativos faz: janela, troca de tema, texto por parâmetro. */
    public bool $interactive = false;
    /** @var array{light?: string, dark?: string}|null esquemas entre os quais a pessoa escolhe; null até alguém perguntar */
    public ?array $schemes = null;
    /** @var array<string, array{url: string, small: string, focus: string}> fotos de fundo já achadas */
    public array $photos = [];
    /** Esquema de cor escolhido pela página, entre as variantes do tema. Vazio: as cores do site. */
    public string $variant = '';
    /** @var array<string, mixed> fundo, medidas e cabeçalho só desta página */
    public array $style = [];
    /** @var list<string> os nomes de modelo que servem a esta página, do mais específico ao mais geral */
    public array $templates = [];
    /** @var array<string, array<string, mixed>> classe => estilo escolhido em um bloco */
    public array $blockStyles = [];
    /** @var array<string, true> folhas de estilo de fora, do provedor de fontes */
    public array $sheets = [];
    /** @var array<string, string> arquivos de fonte que o navegador deve pedir já no começo: endereço => tipo */
    public array $preloads = [];
    /** @var array<string, true> scripts de fora que a própria página pediu, como a verificação antirrobô */
    public array $scripts = [];
    /** Para onde a página leva sozinha, para quem está sem script. */
    public string $refresh = '';
    /** Quantos desenhos já entraram: cada um precisa de nomes internos só dele. */
    public int $drawings = 0;
    public bool $header = true;
    public bool $footer = true;
    /** Sem moldura e sem margens: a página é toda dos blocos dela. */
    public bool $canvas = false;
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
        $this->style = Data::map($payload, 'page_style');
        $this->canvas = Data::bool($payload, 'canvas_mode');
        $this->header = !$this->canvas && !Data::bool($payload, 'hide_header');
        $this->footer = !$this->canvas && !Data::bool($payload, 'hide_footer');
    }

    /** Libera um endereço de fora na política de conteúdo, só nesta página. */
    public function allow(string $origin, string ...$directives): void
    {
        foreach ($directives as $d) {
            $this->origins[$d][$origin] = true;
        }
    }

    public function tag(string ...$tags): void
    {
        foreach ($tags as $t) {
            $this->tags[$t] = true;
        }
    }
}
