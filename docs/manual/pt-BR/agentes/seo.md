# Buscadores e ícone da aba

O que uma página diz aos buscadores, e a imagem que aparece na aba do navegador.

Título, descrição, imagem e endereço oficial saem sozinhos. Use `seo` quando a página precisa de outra coisa. Em `content_update`, envie só as partes que mudam.

```json changeset_open
{"title": "Página do aplicativo"}
```

```json content_create
{
  "changeset_id": "CHANGESET_ID", "type": "page", "title": "Aplicativo", "path": "/aplicativo",
  "seo": {
    "title": "Aplicativo de estudo", "description": "Dez minutos por dia, no seu ritmo.",
    "structured_data": [{"@type": "SoftwareApplication", "name": "Estudo", "applicationCategory": "EducationalApplication", "operatingSystem": "Android, iOS", "offers": {"@type": "Offer", "price": 0, "priceCurrency": "BRL"}}]
  },
  "blocks": [{"component": "core/text", "props": {"html": "<p>Dez minutos por dia.</p>"}}]
}
```

- O endereço público de uma página termina com barra: `path` `/aplicativo` fica em `https://exemplo.com.br/aplicativo/`. Escreva `path` e links com ou sem ela: o sistema grava sem, publica com e leva ao certo quem abrir de outra forma. Em anúncios e fora do site, use a forma com a barra. Um caminho com cara de arquivo, como `/tabela.html`, fica sem.
- `noindex` tira a página dos buscadores e do mapa do site. `nofollow` pede que os links dela não sejam seguidos. Juntos, servem a páginas de anúncio.
- `canonical` diz o endereço principal quando o mesmo conteúdo está em dois lugares: um caminho deste site ou um endereço `https://`. A página sai do mapa do site.
- `structured_data` é uma lista de itens do schema.org. Tipos aceitos: `SoftwareApplication`, `WebApplication`, `FAQPage`, `Product`, `Event`, `Course`, `HowTo` e `LocalBusiness`. O sistema acrescenta o `@context` e continua descrevendo a página e o caminho até ela. Escreva só o que a página mostra: uma nota ou um preço que não está nela pode tirar o site dos resultados.
- `social_title` e `social_description` são o título e o texto do cartão que aparece quando alguém compartilha a página, em redes sociais e conversas. Use quando o convite para quem vê o cartão for diferente do resultado da busca. Em branco, valem `title` e `description`.
- Um `FAQPage` seu substitui o que o bloco de perguntas gera.
- Em página com `noindex`, os dados estruturados não saem. `emit_schema_on_noindex: true` os mantém, para uma ferramenta que lê a página sem ser um buscador.

Para mudar um valor dos dados estruturados sem reenviar a lista, use `structured_data_edits`, com a `revision` que `content_get` devolveu em `base_revision`:

```json content_get
{"entry_id": "ENTRY_ID", "changeset_id": "CHANGESET_ID"}
```

```json content_update
{"changeset_id": "CHANGESET_ID", "entry_id": "ENTRY_ID", "base_revision": "REVISION", "structured_data_edits": [{"path": "offers.price", "value": "19.90"}]}
```

- O caminho separa os nomes com ponto, e um número escolhe o item de uma lista: `offers.0.price`. Se a página tem mais de um item em `structured_data`, comece pelo número dele: `1.offers.0.price`.
- `null` tira a propriedade ou o item. O número depois do último acrescenta um item à lista.
- Se a página mudou no site depois da sua leitura, a resposta é `revision_conflict`, e nada é gravado.

## Ícone da aba

Envie uma imagem quadrada com `media_upload` e use o `id` dela em `site.favicon`. Um PNG de 512 por 512 serve em qualquer aparelho, e é o único que o iPhone usa na tela de início. SVG, WebP e ICO também valem. Sem ícone, vale o logotipo, e sem logotipo, a letra inicial do site.

```json settings_get
{"prefix": "site."}
```
