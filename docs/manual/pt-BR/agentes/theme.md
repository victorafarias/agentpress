# Tema

Cores, tipos e formas do site inteiro, sem tocar no conteúdo.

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
- O sistema escreve o `@font-face` e manda o navegador pedir, já no começo da página, o arquivo do título e o do texto. No CSS de um componente ou modelo, `@font-face` é recusado.
- Para usar uma fonte só em um componente ou modelo, declare em `fonts` sem chamá-la em `type` e escreva a família no CSS dele: `font-family: "Marca Sans", sans-serif`. Ela só carrega nas páginas que a usam.
- `fallback` é `sans`, `serif` ou `mono`: o que aparece até a fonte chegar, ou se ela falhar.
- Com o Google Fonts, o navegador de cada visitante chama o Google, que recebe o endereço IP. Conte isso ao proprietário. Prefira os arquivos quando a licença deixar.
- `null` no lugar de uma fonte a remove. `site_diagnose` avisa quando uma fonte em uso deixou de carregar.
- Use só fontes cuja licença permite o uso em site.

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
- Tipos e formas são do site inteiro: a variante troca só cores. Para o fundo, a largura e o espaço de uma página, veja `page_style` no guia `layout`.
- `hide_header` e `hide_footer` são para páginas de campanha. Sem o rodapé, somem os links de privacidade: leve o link para o texto ou para o `consent` do formulário.
- `canvas_mode: true` é a tela cheia: sem cabeçalho, rodapé, título à vista nem margens. O primeiro bloco começa no topo da tela e o último termina no fim. Cada bloco vai de ponta a ponta, a não ser que tenha outra `width`. O espaço entre eles é você quem dá, com `padding` e `margin_top` no `style`. Com `hide_header` e `hide_footer`, as margens do site continuam.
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
