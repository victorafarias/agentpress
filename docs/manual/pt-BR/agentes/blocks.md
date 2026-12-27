# Blocos

Como montar e editar o corpo de uma página.

O corpo é uma lista de blocos. Cada bloco tem um `component`, os seus `props` e um `id`. Pode ter também um `style`, explicado no guia `layout`, e `by_param` e `keep_campaign`, no guia `interactive`.

- `component_list` mostra o que existe. `component_get` mostra os campos e um exemplo que funciona.
- `core/group`, `core/columns`, `core/layout` e `core/dialog` guardam outros blocos em `children`. Em `core/columns`, cada filho é uma coluna da mesma largura. `core/layout` faz barras laterais e grades desiguais.
- `core/nav` lista links com ícones, e `core/icon` mostra um ícone. `icon_list` traz os nomes. Para acrescentar um ícone ao site, veja o guia `media`.
- `core/dialog` é uma janela que abre por um link, `core/theme-toggle` troca claro e escuro, e `core/chat-demo` mostra uma conversa de demonstração. Veja o guia `interactive`.
- Um item de `core/pricing` ou de `core/cards` aceita `badge`, um selo curto como "Recomendado" ou "Em breve". Um item de `core/testimonials` aceita `rating`, de 0,5 a 5 estrelas. Use só a nota que a pessoa deu de verdade.
- `core/redirect` leva a pessoa a outra página depois de alguns segundos. Veja o guia `redirects`.
- `core/listing` lista as entradas de um tipo e se atualiza sozinho. Use para quartos, posts e produtos. Use `core/cards` só para itens que não são entradas.

```json changeset_open
{"title": "Exemplo de blocos"}
```

```json content_create
{
  "changeset_id": "CHANGESET_ID", "type": "page", "title": "Nossa casa", "path": "/nossa-casa",
  "blocks": [
    {"id": "abertura", "component": "core/hero", "props": {"title": "Uma casa de 1948", "layout": "plain"}},
    {"id": "historia", "component": "core/group", "props": {"background": "surface"}, "children": [
      {"id": "texto", "component": "core/text", "props": {"html": "<p>Refeita com madeira de paióis antigos.</p>"}}
    ]},
    {"id": "novidades", "component": "core/listing", "props": {"type": "post", "title": "Novidades", "limit": 3}}
  ]
}
```

Edite partes pelo id do bloco. Ou todas as operações valem, ou nenhuma.

```json content_patch_blocks
{
  "changeset_id": "CHANGESET_ID", "entry_id": "ENTRY_ID",
  "ops": [
    {"op": "set", "block": "abertura", "path": "props.title", "value": "A casa"},
    {"op": "insert", "block": {"component": "core/text", "props": {"html": "<p>Aberta o ano todo.</p>"}}, "after": "texto"},
    {"op": "move", "block": "novidades", "before": "historia"}
  ]
}
```

## Operações

| Operação | Campos |
| --- | --- |
| `set` | `block`, `path` (começa com `props.`, `style.` ou `by_param.`, ou é `keep_campaign`; posição de lista é número: `props.items.0.title`), `value` |
| `unset` | `block`, `path` |
| `insert` | `block` (o novo) e `after`, `before` ou `into` com um id. Sem posição, vai para o fim; `"at": "start"` põe no começo |
| `move` | `block` e uma posição |
| `replace` | `block`, `with` (o bloco novo; o id continua) |
| `remove` | `block` |

Campos de texto aceitam HTML básico: `p`, `h2` a `h4`, listas, links, `strong`, `em`, `blockquote` e tabelas. O resto é removido.
