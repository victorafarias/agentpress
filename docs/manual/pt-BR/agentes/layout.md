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
- No celular os filhos se empilham na mesma ordem. Ponha primeiro o que se lê primeiro.
- `core/nav` faz o menu da barra, a partir de `menu` ou de `items`, e marca a página aberta.

## Estilo de um bloco

Qualquer bloco aceita `style`, ao lado de `props`. Envie só o que é diferente do tema.

| Opção | Valores |
| --- | --- |
| `background` | Uma cor, ou `{"from", "to", "angle"}` ou `{"from", "to", "shape": "radial"}` |
| `text` | Uma cor. Deixe de fora: o site escolhe uma que dá para ler |
| `border`, `border_sides`, `border_color` | `none`, `thin`, `medium`, `thick`; `all` ou um lado; uma cor |
| `radius`, `shadow` | `none`, `small`, `medium`, `large` |
| `padding`, `margin_top`, `margin_bottom` | `none`, `xsmall`, `small`, `medium`, `large`, `xlarge` |
| `width` | A faixa da página: `text`, `wide` ou `full`, de ponta a ponta. Só fora de outros blocos |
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

## Blocos presos à tela

| `position` | O que faz |
| --- | --- |
| `sticky` | Fica na tela dentro da coluna dele. Só para filho direto de `core/layout` ou `core/columns`, em telas grandes |
| `top_bar` | Fica no topo da tela. Um por página, fora de qualquer outro bloco |
| `floating` | Fica em um canto, dito em `corner`: `bottom_right`, `bottom_left` ou `bottom`. Um por página, fora de qualquer outro bloco |

- Um bloco flutuante ocupa no máximo um terço da altura e nunca cobre o que está com o foco do teclado. Deixe nele uma frase e um botão.
- Em telas muito baixas e no papel, os três voltam para o lugar deles.
- Para soltar em uma tela só, use `"phone": {"position": "normal"}`.

## Estilo da página

`page_style` muda `background`, `text`, `width` (`narrow`, `normal`, `wide`) e `spacing` (`compact`, `normal`, `airy`) de uma página. Ele troca o objeto inteiro, e `{}` limpa. Use junto com `theme_variant`, `hide_header` e `hide_footer`, explicados no guia `theme`.

## Regras

- Nada aqui aceita CSS, classes ou endereços. Se a lista não tem o que você precisa, crie um componente.
- Dois ou três blocos com estilo dão ritmo. Se todos tiverem, nenhum se destaca.
- O proprietário pode mudar estas mesmas opções no painel. Leia a página com `content_get` antes de editar, e mantenha o que está lá.
