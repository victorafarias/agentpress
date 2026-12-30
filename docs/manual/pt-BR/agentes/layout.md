# Layout e estilos

Barras laterais, grades desiguais, cores e efeitos de um bloco ou de uma página, sem CSS escrito à mão.

O tema base já põe os blocos em uma coluna com boas medidas. Use isto quando a página pede mais: um menu no estilo de aplicativo, uma chamada que acompanha a leitura, uma faixa com degradê.

```json changeset_open
{"title": "Página da conta"}
```

```json content_create
{
  "changeset_id": "CHANGESET_ID", "type": "page", "title": "Sua conta", "path": "/sua-conta",
  "hide_header": true, "hide_footer": true,
  "page_style": {"background": "surface", "width": "wide", "spacing": "compact"},
  "blocks": [
    {"id": "moldura", "component": "core/layout", "props": {"arrangement": "sidebar-left", "sidebar": "app"}, "children": [
      {"id": "secoes", "component": "core/nav", "props": {"label": "Seções da conta", "phone": "row", "items": [{"label": "Reservas", "href": "/sua-conta", "icon": "calendar"}, {"label": "Seus dados", "href": "/contato", "icon": "user"}]}},
      {"id": "conteudo", "component": "core/group", "props": {}, "children": [
        {"id": "ola", "component": "core/text", "props": {"html": "<h2>Reservas</h2><p>Nada reservado por enquanto.</p>"}},
        {"id": "oferta", "component": "core/cta", "props": {"title": "Fique mais uma noite", "action": {"label": "Ver datas", "href": "/contato"}}, "style": {"background": {"from": "#12351f", "to": "#285a41", "angle": 135}, "radius": "large", "shadow": "medium"}}
      ]}
    ]}
  ]
}
```

## Layouts compostos

`core/layout` guarda outros blocos em `children`, e cada filho ocupa um espaço. Para pôr vários blocos no mesmo espaço, junte-os em um `core/group`.

| `arrangement` | Resultado |
| --- | --- |
| `sidebar-left`, `sidebar-right` | Uma barra de largura fixa e o conteúdo. A barra é o primeiro ou o segundo filho |
| `1-2`, `2-1`, `1-3`, `3-1`, `2-3`, `3-2`, `1-1` | Duas colunas, nessas proporções |
| `1-2-1`, `2-1-1`, `1-1-2` | Três colunas |
| `feature` | O primeiro filho é grande e os outros se empilham ao lado |

- `sidebar`: `plain` rola com a página, `sticky` fica na tela, `app` tem a altura toda e encosta na borda.
- `gap`, `align` e `sidebar_width` ajustam as medidas. `stack_below` diz a partir de que tela, para baixo, tudo vira uma coluna.
- `collapsible` põe na barra um botão que a estreita: `icons` deixa só os ícones, `hidden` deixa só o botão.
- `phone_sidebar: "drawer"` esconde a barra no celular atrás de um botão, com o texto de `drawer_button`. Um link para `#` e o id do bloco também a abre.
- `height: "screen"` ocupa pelo menos a altura da tela.
- No celular os filhos se empilham na mesma ordem. Ponha primeiro o que se lê primeiro.
- `core/nav` faz o menu da barra, a partir de `menu` ou de `items`, e marca a página aberta.

## Estilo de um bloco

Qualquer bloco aceita `style`, ao lado de `props`. Envie só o que é diferente do tema.

| Opção | Valores |
| --- | --- |
| `background` | Uma cor, ou `{"from", "to", "angle"}` ou `{"from", "to", "shape": "radial"}` |
| `background_image` | Uma foto por trás, só em `core/layout` e `core/group`. Veja abaixo |
| `text` | Uma cor. Deixe de fora: o site escolhe uma que dá para ler |
| `border`, `border_sides`, `border_color` | `none`, `thin`, `medium`, `thick`; `all` ou um lado; uma cor |
| `radius`, `shadow` | `none`, `small`, `medium`, `large` |
| `padding`, `margin_top`, `margin_bottom` | `none`, `xsmall`, `small`, `medium`, `large`, `xlarge` |
| `width` | A faixa da página: `text`, `wide` ou `full`, de ponta a ponta. Só fora de outros blocos |
| `min_height` | `half` ou `screen`: metade da tela ou a tela toda, no mínimo |
| `max_width`, `content_width` | `xsmall` a `xlarge`: do bloco, ou do que está dentro de uma faixa inteira |
| `align`, `text_align` | `start`, `center`, `end` |
| `position` | `sticky`, `top_bar` ou `floating`. Veja abaixo |
| `hide_on` | Uma lista com `phone`, `tablet`, `desktop` |
| `tablet`, `phone` | As mesmas opções de tamanho, espaço e alinhamento, só para aquela tela |

As cores são os nomes do tema (`background`, `surface`, `primary`, `accent` e os outros) ou `#rrggbb`. Prefira os nomes: eles seguem o tema e as variantes. Texto sem contraste é recusado, com a cor mais próxima que serve.

```json content_patch_blocks
{
  "changeset_id": "CHANGESET_ID", "entry_id": "ENTRY_ID",
  "ops": [
    {"op": "set", "block": "oferta", "path": "style.phone.padding", "value": "small"},
    {"op": "unset", "block": "oferta", "path": "style.shadow"},
    {"op": "insert", "at": "start", "block": {"component": "core/text", "props": {"html": "<p>A recepção não abre no domingo.</p>"}, "style": {"position": "top_bar", "background": "accent"}}}
  ]
}
```

## Foto de fundo

`background_image` põe uma foto da biblioteca atrás de um grupo ou de um layout, com uma cor por cima. É como se faz uma abertura com texto de um lado e um formulário do outro:

`"style": {"width": "full", "min_height": "screen", "background_image": {"media": "MEDIA_ID", "overlay": {"color": {"from": "#0b3d24", "to": "#000000", "angle": 90}, "opacity": 70}, "position": "top"}}`

- `overlay.color` é uma cor ou um degradê, e `opacity` vai de 0 a 100. A foto pode ser clara ou escura em qualquer ponto, então a opacidade que deixa o texto ilegível é recusada, com a menor que serve.
- `position` é `center`, `top`, `bottom`, `left` ou `right`. Sem ela, vale o ponto focal da imagem.
- A foto é decoração, e leitores de tela não a anunciam. O que ela diz de importante precisa estar no texto.

## Blocos presos à tela

| `position` | O que faz |
| --- | --- |
| `sticky` | Fica na tela dentro da coluna dele. Só para filho direto de `core/layout` ou `core/columns`, em telas grandes |
| `top_bar` | Fica no topo da tela. Um por página, fora de qualquer outro bloco |
| `floating` | Fica em um canto, dito em `corner`: `bottom_right`, `bottom_left` ou `bottom`, ou em uma barra de ponta a ponta no pé, `bottom_bar`. Um por página, fora de qualquer outro bloco |

- Um bloco flutuante ocupa no máximo um terço da altura e nunca cobre o que está com o foco do teclado. Deixe nele uma frase e um botão.
- `appear: "after_first"` mostra o flutuante só depois que o primeiro bloco sai da tela. Com `"hide_on": ["tablet", "desktop"]`, vira a chamada fixa do celular.
- `backdrop_blur` desfoca o que passa por trás de uma `top_bar`: `small`, `medium` ou `large`. O fundo precisa ser uma cor só.
- Em telas muito baixas e no papel, os três voltam para o lugar deles.
- Para soltar em uma tela só, use `"phone": {"position": "normal"}`.

## Estilo da página

`page_style` muda `background`, `text`, `width` (`narrow`, `normal`, `wide`), `spacing` (`compact`, `normal`, `airy`), `top_space` (`none`, `small`, `normal`, `large`, `xlarge`), o espaço acima do conteúdo, e `header_position` (`static`, `sticky`, `fixed`), o cabeçalho quando a página rola, de uma página. O que não estiver nele segue o tipo da página e, depois, o site. Ele troca o objeto inteiro, e `{}` limpa. Use junto com `theme_variant`, `hide_header`, `hide_footer` e `canvas_mode` (tela cheia, sem margens), explicados no guia `theme`.

## Regras

- Nada aqui aceita CSS, classes ou endereços. Se a lista não tem o que você precisa, crie um componente, ou use o CSS do site, no guia `theme`, para o que deve valer no site inteiro.
- Dois ou três blocos com estilo dão ritmo. Se todos tiverem, nenhum se destaca.
- O proprietário pode mudar estas mesmas opções no painel. Leia a página com `content_get` antes de editar, e mantenha o que está lá.
