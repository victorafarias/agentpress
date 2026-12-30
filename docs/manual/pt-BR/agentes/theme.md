# Tema

Cores, tipos, formas, cabeçalho e CSS do site inteiro, sem tocar no conteúdo.

Leia a identidade atual e as opções com `theme_get`. Envie só o que muda.

```json changeset_open
{"title": "Nova identidade"}
```

```json theme_update
{
  "changeset_id": "CHANGESET_ID",
  "name": "Serra",
  "color": {"background": "#ffffff", "surface": "#eef1ea", "text": "#1c241d", "text_soft": "#4d574e", "line": "#cfd6cc", "primary": "#285a41", "on_primary": "#ffffff", "accent": "#e8b44c", "on_accent": "#241a05"},
  "type": {"heading": "fraunces", "body": "figtree", "size": 17, "ratio": 1.28, "heading_weight": 500},
  "shape": {"radius": "small", "spacing": "airy", "image": "rounded", "header": "side"}
}
```

## Cores

| Nome | Onde |
| --- | --- |
| `background`, `surface` | página e faixas destacadas |
| `text`, `text_soft` | texto principal e secundário |
| `line` | fios |
| `primary`, `on_primary` | botões, e o texto sobre eles |
| `link` | links e textos de destaque. Opcional: sem ela, vale a cor de `primary` |
| `accent`, `on_accent` | realces, e o texto sobre eles |

Os pares de texto precisam de contraste 4,5: `text`, `text_soft` e `link` sobre `background` e `surface`, `on_primary` sobre `primary` e `on_accent` sobre `accent`. Quando uma cor não passa, nada é gravado e a resposta traz a mais próxima que passa.

Um botão pode ter uma cor viva demais para ser texto em fundo claro. Envie `link` com um tom mais escuro dela:

```json theme_update
{"changeset_id": "CHANGESET_ID", "color": {"background": "#ffffff", "surface": "#f4f7f4", "primary": "#23f91f", "on_primary": "#052b04", "link": "#0d7a12"}}
```

`"link": null` volta a usar `primary`, que então precisa ser legível como texto.

## Fontes

`theme_get` lista as que vêm com o sistema, entre elas `inter`. Todas são servidas pelo próprio site. Para usar outra, declare em `fonts` e chame pelo nome em `type`.

De arquivos da biblioteca, com o `id` que `media_upload` devolveu (woff2, woff, ttf ou otf):

`{"fonts": {"marca": {"source": "media", "family": "Marca Sans", "fallback": "sans", "files": [{"media": "MEDIA_ID", "weight": "100 900"}]}}, "type": {"heading": "marca"}}`

Do Google Fonts, só se o proprietário ligou isso no painel:

```json theme_update
{"changeset_id": "CHANGESET_ID", "fonts": {"playfair": {"source": "google", "family": "Playfair Display", "weights": [400, 700], "fallback": "serif"}}, "type": {"heading": "playfair"}}
```

- `weight` é um número, ou uma faixa como `100 900` em fonte variável. Para o itálico, acrescente um arquivo com `"style": "italic"`.
- O sistema escreve o `@font-face` e manda o navegador pedir, já no começo da página, o arquivo do título e o do texto. No CSS de um componente, de um modelo ou do site, `@font-face` é recusado.
- Para usar uma fonte só em um componente ou modelo, declare em `fonts` sem chamá-la em `type` e escreva a família no CSS dele: `font-family: "Marca Sans", sans-serif`. Ela só carrega nas páginas que a usam. Para o aviso de cookies aparecer nela, veja `consent.fonts` no guia `tracking`.
- `fallback` é `sans`, `serif` ou `mono`: o que aparece até a fonte chegar, ou se ela falhar.
- Com o Google Fonts, o navegador de cada visitante chama o Google, que recebe o endereço IP. Conte isso ao proprietário. Prefira os arquivos quando a licença deixar.
- `null` no lugar de uma fonte a remove. `site_diagnose` avisa quando uma fonte em uso deixou de carregar.
- Use só fontes cuja licença permite o uso em site.

## Cabeçalho e topo das páginas

`shape` também diz como toda página começa, inclusive as que um plugin responde, a área de membros e a página não encontrada:

```json theme_update
{"changeset_id": "CHANGESET_ID", "shape": {"header_position": "sticky", "top_space": "small"}}
```

- `header_position`: `static` sai da tela com a página. `sticky` gruda no alto. `fixed` flutua por cima da página, fora do fluxo.
- A página abre espaço para a altura de verdade do cabeçalho, em qualquer tela e quando o menu quebra em duas linhas. Um link para uma parte da página e o foco do teclado param abaixo dele, então nenhum título precisa de `scroll-margin-top`.
- Em telas muito baixas e no papel, ou se fosse tomar quase metade da tela, o cabeçalho volta para o lugar dele. Com `"header": "overlay"`, ele é transparente sobre a foto de abertura e ganha o fundo quando a página rola.
- `top_space` é o espaço entre o cabeçalho e o título ou o primeiro bloco: `none`, `small`, `normal`, `large` ou `xlarge`. Uma abertura, uma chamada ou um bloco de tela inteira que venha primeiro encosta no cabeçalho de qualquer jeito.

Um tipo de página pode ter os dois diferentes do site. Use em `templates` os nomes de `template_save`, menos `layout`. O modelo em si não precisa mudar:

```json theme_update
{"changeset_id": "CHANGESET_ID", "templates": {"archive": {"header_position": "fixed", "top_space": "none"}, "entry:post": {"top_space": "small"}}}
```

Uma página decide por si com `"page_style": {"header_position": "static", "top_space": "none"}` em `content_update`. Cada opção é resolvida sozinha, e vale a primeira que existir nesta ordem:

1. `page_style` da página.
2. `templates`, do nome mais específico ao mais geral: `custom-<nome>`, `entry:<tipo>`, e então `page`, `post` ou `entry`. Em uma listagem, `archive:<tipo>` e `archive`.
3. Só para o cabeçalho, `data-topo="..."` no layout.
4. `shape`, do site inteiro.

Envie só o que muda. `null` tira uma opção, um nome ou tudo. Na página com `canvas_mode`, `templates` não abre espaço no topo.

## O botão que reabre o aviso de cookies

Quem já escolheu precisa poder mudar de ideia. Por padrão, isso é um link no rodapé. `cookie_button` prende um botão a um canto, em todas as páginas, também sem o rodapé:

```json theme_update
{"changeset_id": "CHANGESET_ID", "cookie_button": {"position": "bottom_left", "show": "icon", "size": "medium", "background": "primary", "shadow": "small", "offset_bottom": 24, "offset_side": 16}}
```

- `position` é `footer`, `bottom_left` ou `bottom_right`. `show` é `icon` ou `text`. Envie só o que muda, e `null` volta ao link no rodapé.
- `label` é o texto dele, com até 60 caracteres. Com `icon`, é o que o leitor de tela diz. Vale também para o link do rodapé, e `""` volta ao texto do sistema.
- `background` é uma cor do tema, que acompanha a variante da página, `#rrggbb` ou `transparent`. A cor do ícone é o site quem escolhe. Sem fundo, ele usa a cor do texto com um contorno na cor da página, e `shadow` não aparece.
- `with_bottom_bar` diz o que ele faz quando algo ocupa o lugar dele no pé da tela: `rise` sobe, `other_side` vai para o outro canto se ele estiver livre, e `stay` fica. O sistema percebe sozinho uma barra, um bloco `floating`, um componente de plugin ou a conversa de um serviço de fora, e desfaz quando isso some. Nenhum componente precisa de CSS para isso.
- `offset_bottom` vai até 200 pixels e vale quando nada ocupa o lugar dele.
- `other_buttons` é o destino dos outros que reabrem o aviso, como o link do rodapé e os que um layout ou um componente antigo escreveu com `data-abrir-consentimento`. `hide` os tira da vista enquanto o botão está em um canto, e `keep` os deixa. Para manter só um, como o do texto da política de cookies, escreva `data-abrir-consentimento="manter"` nele.
- Ele só aparece com o aviso ligado e depois que a pessoa escolheu. Os textos e as cores do próprio aviso ficam nos ajustes `consent.`, em `settings_update`.

## CSS do site inteiro

O site tem duas folhas de estilo. As duas alcançam o layout, os modelos, os blocos do sistema, os componentes do site e os de plugins. Uma regra que se repetiria em vários componentes entra em uma delas, uma vez:

```json theme_update
{"changeset_id": "CHANGESET_ID", "base_css": ":root { --vao-dos-cartoes: 1.25rem; }\nh2 { letter-spacing: -0.01em; }\n.botao { letter-spacing: 0.02em; }", "custom_css": ".site-topo { box-shadow: 0 1px 0 var(--linha); }\n@media (max-width: 48rem) { .k-core-hero h1 { font-size: var(--t3); } }"}
```

- `base_css` vem antes dos componentes. É o lugar das regras gerais: títulos, links, espaços, variáveis e classes suas. Um componente que tenha a própria regra continua com ela.
- `custom_css` vem depois dos componentes. É o lugar das exceções, porque ganha deles. Uma regra geral aqui, como `h2 { ... }`, muda também o `h2` de um componente que já tinha a dele: passe-a para `base_css`.

A ordem de carga é sempre esta, e com o mesmo seletor ganha quem vem depois:

1. O tema base, com os blocos do sistema, e as variáveis do tema e da variante.
2. `base_css`.
3. O CSS dos componentes usados na página.
4. O CSS dos modelos.
5. `custom_css`.
6. `templates`, `page_style` e o `style` dos blocos.
7. O aviso de cookies, que nenhuma das duas alcança.

Os componentes do site e os de plugins entram juntos, na ordem em que aparecem na página. Nenhum alcança o outro, então a ordem entre eles não importa.

As folhas não são camadas (`@layer`): o navegador compara os seletores pela especificidade e, no empate, vale a ordem acima. Só que o sistema completa cada seletor, para isolar o componente e para proteger o aviso de cookies, e isso entra na conta:

| Onde a regra está | Quanto ela pesa |
| --- | --- |
| `base_css` | o que você escreveu |
| componentes, modelos e `custom_css` | o que você escreveu, mais uma classe. Em um seletor que termina em `:scope`, nada a mais |

- Entre componentes, modelos e `custom_css`, e dentro de uma mesma folha, vale a especificidade de sempre.
- Uma regra de `base_css` só ganha de uma das outras com pelo menos duas classes a mais do que ela. `.fone.fone--dia { width: 20rem; }` em `base_css` perde de `.fone { width: 18rem; }` em `custom_css`: as duas pesam duas classes, e a de `custom_css` vem depois.
- Para uma variação valer sempre, escreva a regra geral e a da variação na mesma folha. Não precisa de `!important`.

- `base_css` e `custom_css` trocam o texto inteiro da folha, e a outra não muda. `null` apaga, e o proprietário pode editar as duas no painel.
- Para mudar um trecho, use `css_edits`, com a `revision` que `theme_get` devolveu em `base_revision`. O resto da folha fica igual, byte a byte:

```json theme_get
{"changeset_id": "CHANGESET_ID"}
```

```json theme_update
{"changeset_id": "CHANGESET_ID", "base_revision": "REVISION", "css_edits": [{"sheet": "base_css", "old_text": "letter-spacing: 0.02em", "new_text": "letter-spacing: 0.04em"}]}
```

- Cada `old_text` precisa aparecer uma vez só na folha. Se aparece mais de uma ou nenhuma, nada é gravado, e o erro diz quantas vezes e em que linhas. Copie o trecho como está, com espaços e quebras de linha.
- As edições valem em ordem, e entram todas ou nenhuma. Se o tema mudou no site depois da sua leitura, a resposta é `revision_conflict`.
- O sistema tira os comentários e os espaços que sobram. O que está entre aspas e dentro de `url()` sai como você escreveu: `content: ", "` mostra a vírgula e o espaço.
- Uma variável criada aqui, como `--vao-dos-cartoes`, e uma animação de `@keyframes` podem ser usadas no CSS de qualquer componente ou modelo.
- As cores vêm de `color` e das variantes, onde o contraste é conferido, então as variáveis de cor não mudam em `:root`, `html`, `body` nem `*`. Em uma parte do site, sim: `.site-rodape { --superficie: #111111; --texto: #ffffff; }`. Ali o contraste é com você.
- Nas duas, não são aceitos `position: fixed`, `z-index` acima de 40, `@import`, `@font-face`, endereços de fora, nada sobre o aviso de cookies, nem `transform` ou `filter` em `html` e `body`. A resposta diz a folha e a linha. O limite é de 60 KB em cada uma.

Estes nomes continuam os mesmos entre versões. O resto do HTML do tema base pode mudar:

| Classe ou atributo | O que é |
| --- | --- |
| `.site-topo`, `.site-marca`, `.site-menu`, `.site-menu-abrir` | cabeçalho do tema base, nome ou logotipo, menu e o botão que o abre no celular |
| `[data-topo]` | o cabeçalho que fica na tela, também em um layout seu |
| `.miolo`, `.artigo-topo` | conteúdo da página, e o título com o resumo |
| `.site-rodape` | rodapé do tema base |
| `.botao`, `.botao-leve`, `.prosa` | botões e texto corrido |
| `.reabrir-cookies` | o botão que reabre o aviso de cookies, em um canto |
| `.k-core-hero`, `.k-site-price-list` | elemento de fora de cada bloco: `k-`, a origem e o nome do componente |
| `.tipo-page`, `.tipo-post`, `.tipo-system` | no `body`, o tipo da página. `system` é uma página de plugin, uma resposta de formulário ou a área de membros |

| Variável | O que guarda |
| --- | --- |
| `--fundo`, `--texto`, `--destaque` e as outras do guia `components` | cores, fontes, tamanhos e formas do tema |
| `--miolo-topo` | espaço acima do conteúdo |
| `--cabecalho-altura` | altura do cabeçalho, só enquanto ele fica na tela |
| `--preso` | altura de tudo que está preso no alto: o cabeçalho e um bloco `top_bar`. Use no `top` de algo `sticky` |
| `--reabrir-fundo`, `--reabrir-texto`, `--reabrir-tamanho`, `--reabrir-raio`, `--reabrir-sombra`, `--reabrir-baixo`, `--reabrir-lado` | o botão que reabre o aviso: fundo, ícone, tamanho, cantos, sombra e distâncias |

## Outras cores em uma página só

`variants` guarda outros esquemas de cor. O site continua com as cores principais, e só a página que pede a variante muda. Envie apenas as cores que são diferentes. Valem as mesmas regras de contraste.

```json theme_update
{"changeset_id": "CHANGESET_ID", "variants": {"dark": {"color": {"background": "#111111", "surface": "#1c1c1c", "text": "#f5f5f5", "text_soft": "#b8b8b8", "line": "#333333", "primary": "#d4af37", "on_primary": "#111111"}}}}
```

```json content_create
{"changeset_id": "CHANGESET_ID", "type": "page", "title": "Baixe o aplicativo", "path": "/baixe-o-aplicativo", "theme_variant": "dark", "hide_header": true, "hide_footer": true, "blocks": [{"component": "core/text", "props": {"html": "<p>Uma página de campanha, sem menu nem rodapé.</p>"}}]}
```

- A página leva `data-theme` com o nome da variante no elemento `html`. Use no CSS de um componente só se as cores do tema não bastarem.
- `null` no lugar de uma variante a apaga, se nenhuma página no ar a usa.
- Tipos e formas são do site inteiro: a variante troca só cores. Para o fundo, a largura, os espaços e o topo de uma página, veja `page_style` no guia `layout`.
- `hide_header` e `hide_footer` são para páginas de campanha. Sem o rodapé, somem os links de privacidade: leve o link para o texto ou para o `consent` do formulário.
- `canvas_mode: true` é a tela cheia: sem cabeçalho, rodapé, título à vista nem margens. O primeiro bloco começa no topo da tela e o último termina no fim. Cada bloco vai de ponta a ponta, a não ser que tenha outra `width`. O espaço entre eles é você quem dá, com `padding` e `margin_top` no `style`. Com `hide_header` e `hide_footer`, as margens do site continuam. Se o primeiro bloco traz o próprio link para pular ao conteúdo, veja `skip-link` no guia `components`.
- A aba do navegador e os buscadores mostram o título com o nome do site no fim. `"seo": {"title": "Baixe o aplicativo", "title_exact": true}` mostra só esse título.

## A pessoa escolhe: claro ou escuro

`switch` deixa quem visita trocar entre dois esquemas. `default` são as cores do site, e os outros nomes vêm de `variants`.

```json theme_update
{"changeset_id": "CHANGESET_ID", "switch": {"between": ["default", "dark"], "start": "system"}}
```

- O botão é o bloco `core/theme-toggle`. A escolha fica no navegador e vale em todas as páginas.
- `start: "page"` começa com as cores da página. `system` segue a preferência do aparelho na primeira visita.
- Uma página em um terceiro esquema não troca, e nela o botão não aparece.
- `core/image`, `core/hero`, `core/cards` e `core/icon` aceitam `image_dark` ou `icon_dark`, para o fundo escuro. O logotipo escuro é o ajuste `site.logo_dark`, em `settings_update`.
- `null` desliga a troca. Uma variante usada em `switch` só sai depois disso.

## Escolher bem

- Comece pelo assunto: as cores do lugar, do produto ou do logotipo. Evite a primeira ideia, que serviria para qualquer site.
- Uma cor forte basta. Mantenha o fundo perto do branco ou perto do preto.
- Fontes de título e de texto devem ter papéis diferentes, sem competir.
- Veja o resultado com `changeset_preview` antes de publicar.
