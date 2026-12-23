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

## Escolher bem

- Comece pelo assunto: as cores do lugar, do produto ou do logotipo. Evite a primeira ideia, que serviria para qualquer site.
- Uma cor forte basta. Mantenha o fundo perto do branco ou perto do preto.
- Fontes de título e de texto devem ter papéis diferentes, sem competir.
- Veja o resultado com `changeset_preview` antes de publicar.
