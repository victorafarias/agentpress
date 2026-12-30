# 0024. O tema tem um CSS do site inteiro e decide a moldura das páginas

**Situação:** pedida pela pessoa responsável em 30/12/2026. Completa a [0016](0016-painel-que-ajusta-e-estilos-em-lista-fechada.md), que continua valendo para o estilo de um bloco e de uma página.

**Contexto.** O CSS de um componente ou de um modelo vale só dentro dele, para um não quebrar o outro. Faltava o caso contrário: uma regra que o site inteiro divide. Ela era copiada em cada componente, e não alcançava os blocos do sistema nem os de plugins. Três partes da moldura também tinham medida escrita no código: o botão que reabre o aviso de cookies, o espaço acima do conteúdo e o cabeçalho, que sempre saía da tela.

**Decisão.**

1. O tema ganha `custom_css`, uma folha só, guardada e versionada com ele. Passa pela mesma leitura do CSS de um componente, sem a marca que prende a regra a um lugar.
2. A ordem é fixa: tema base, variáveis do tema, componentes, modelos, `custom_css`, estilo de blocos e da página, aviso de cookies. Cada seletor de `custom_css` pesa o mesmo que o de um componente, então a ordem decide. O que alguém escolheu em uma lista fechada, para um bloco ou uma página, vale mais.
3. `custom_css` não alcança o aviso de cookies. Aceitar e recusar precisam ter o mesmo destaque ([0020](0020-aviso-configuravel-e-eventos-por-interacao.md)), e uma regra solta poderia esconder um dos dois. A mesma razão recusa `position: fixed`, camadas acima de 40 e, em `html` e `body`, o que solta da tela tudo que é preso a ela.
4. As cores do tema não mudam em `:root` por ali. Elas têm o lugar delas, em `color` e `variants`, onde o contraste é conferido.
5. O cabeçalho é escolhido em `shape.header_position`: `static`, `sticky` ou `fixed`. O sistema acha o elemento no que o layout escreveu, ou usa o que tem `data-topo`. A altura é medida no navegador e vira `--cabecalho-altura`.
6. A compensação é uma só, `scroll-padding-top` na página, e não `scroll-margin-top` em cada título. Vale para qualquer elemento que um link abra ou o teclado alcance, inclusive o que um plugin escreve.
7. O espaço do topo é `shape.top_space`, e `page_style.top_space` em uma página. Os dois escrevem `--miolo-topo`, que um modelo também pode definir.
8. O botão que reabre o aviso é `cookie_button`, no tema. Continua sendo um link no rodapé até alguém mudar. Preso a um canto, é escrito pelo sistema em toda página, sem depender do layout.
9. As classes e variáveis que um CSS de fora pode usar estão listadas no guia `theme`. Mudar uma delas quebra sites, e passa a seguir a [política de versões](../politica-de-versoes.md).

**Consequências.**

- Um tema antigo continua igual: nenhuma opção nova é gravada nem muda a página enquanto ninguém a escolhe.
- `custom_css` pode tirar o contraste de um texto em uma parte do site. O sistema confere as cores do tema, e não o resultado de um CSS livre. O guia avisa.
- Um cabeçalho que não cabe se solta: em tela com menos de 26rem de altura, no papel, ou quando tomaria mais de 40% da tela. Sem script, `fixed` se comporta como `sticky`, porque a altura não pode ser medida.
- Um cabeçalho `sticky` dentro de outro elemento sai junto com ele. O guia diz para deixá-lo direto na página.
- A prova é `SiteFrameTest`, `SiteStylesheetTest`, `PanelAdjustTest` e `PluginsTest`. No navegador, `moldura.spec.ts`, e o tema Litoral, que usa as opções novas em todos os testes dele.

**Descartado.** Vários arquivos de CSS com ordem escolhida: seria mais uma lista para manter, e um texto com comentários resolve o mesmo. Deixar o CSS de um componente sair dele com uma palavra especial: a regra global ficaria escondida em um lugar que ninguém abriria para procurar. Pôr o botão do aviso nos ajustes de `consent.`: ele é aparência, precisa aparecer na prévia e ser desfeito com o tema.
