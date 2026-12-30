# Tipos de conteúdo

Quando vários itens têm os mesmos campos, como quartos, projetos ou eventos.

Crie um tipo em vez de repetir páginas à mão. Cada item ganha uma página, e o tipo ganha uma página de lista, sem configurar mais nada.

```json changeset_open
{"title": "Quartos"}
```

```json content_type_save
{
  "changeset_id": "CHANGESET_ID",
  "handle": "quarto", "label": "Quarto", "label_plural": "Quartos", "path_prefix": "/quartos",
  "description": "Quatro quartos com varanda, todos com café da manhã.",
  "schema_org": "HotelRoom",
  "sort": {"by": "diaria", "direction": "asc"},
  "fields": [
    {"name": "resumo", "type": "text", "label": "Resumo"},
    {"name": "diaria", "type": "number", "label": "Diária", "unit": "R$", "required": true, "filterable": true},
    {"name": "hospedes", "type": "number", "label": "Hóspedes", "min": 1, "max": 8, "filterable": true},
    {"name": "vista", "type": "select", "label": "Vista", "options": ["vale", "jardim"], "filterable": true},
    {"name": "fotos", "type": "image", "label": "Fotos", "multiple": true}
  ]
}
```

```json content_create
{
  "changeset_id": "CHANGESET_ID", "type": "quarto", "title": "Quarto Araucária",
  "fields": {"resumo": "Varanda de frente para o vale.", "diaria": 420, "hospedes": 2, "vista": "vale"},
  "blocks": [{"component": "core/text", "props": {"html": "<p>Cama grande e lençóis de algodão.</p>"}}]
}
```

```json changeset_publish
{"changeset_id": "CHANGESET_ID"}
```

Agora `/quartos` lista os quartos por preço, e cada quarto tem a própria página.

```json content_search
{"type": "quarto", "filters": {"hospedes": {"min": 2}, "vista": "vale"}, "sort": {"by": "diaria"}}
```

## Tipos de campo

`text`, `long_text`, `rich_text`, `number`, `boolean`, `date`, `datetime`, `image`, `url`, `select` (com `options`) e `relation` (com `to`: outro tipo).

## Itens sem página

Alguns itens só existem dentro de outra página: planos de uma tabela de preços, depoimentos, perguntas. Crie o tipo com `public_page: false`.

```json changeset_open
{"title": "Planos"}
```

```json content_type_save
{
  "changeset_id": "CHANGESET_ID",
  "handle": "plano", "label": "Plano", "label_plural": "Planos",
  "public_page": false, "redirect_to": "/precos",
  "fields": [
    {"name": "preco", "type": "number", "label": "Preço", "unit": "R$", "filterable": true},
    {"name": "codigo", "type": "text", "label": "Código na loja", "show_on_page": false}
  ]
}
```

- O endereço do item leva a `redirect_to`. Sem `redirect_to`, ele responde 404. Um `redirect_save` no endereço de um item vale no lugar do destino do tipo.
- O item não aparece no mapa do site nem na busca, e o tipo não tem página de lista. O endereço da lista fica livre para uma página sua.
- `entries({ type: 'plano' })` e `entry(id)` continuam a trazer o item. `url` é o destino de `redirect_to`, ou vazio.
- O endereço do item continua reservado. Com `public_page: true`, as páginas e a lista voltam.

## Campos internos

`show_on_page: false` serve para um valor que é seu, e não de quem visita. O site não o mostra sozinho: nem na página do item, nem nas listas, na busca ou no cartão das redes sociais. Quem administra o edita no painel, em **Ajustar a página**. Um modelo ou componente o lê pelo nome, em `entry.fields.codigo`.

Não é um cofre. O que um modelo escreve na página, qualquer pessoa lê. Não guarde senhas ali.

## Regras

- Um campo chamado `resumo` ou `summary` aparece abaixo do título nas listas. O primeiro campo de imagem é a capa.
- `filterable` é necessário para filtrar ou ordenar pelo campo.
- `content_type_save` troca a lista de campos: envie todos. Se já há entradas e a mudança perde dados, a resposta explica o impacto e pede `accept_impact`.
- O tipo e os primeiros itens podem ir no mesmo pacote.
