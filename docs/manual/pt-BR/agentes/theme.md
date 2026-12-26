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
| `primary`, `on_primary` | links e botões, e o texto sobre eles |
| `accent`, `on_accent` | realces, e o texto sobre eles |

Os pares de texto precisam de contraste 4,5. Quando uma cor não passa, nada é gravado e a resposta traz a mais próxima que passa.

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
- Tipos e formas são do site inteiro: a variante troca só cores.
- `hide_header` e `hide_footer` são para páginas de campanha. Sem o rodapé, somem os links de privacidade: leve o link para o texto ou para o `consent` do formulário.

## Escolher bem

- Comece pelo assunto: as cores do lugar, do produto ou do logotipo. Evite a primeira ideia, que serviria para qualquer site.
- Uma cor forte basta. Mantenha o fundo perto do branco ou perto do preto.
- Fontes de título e de texto devem ter papéis diferentes, sem competir.
- Veja o resultado com `changeset_preview` antes de publicar.
