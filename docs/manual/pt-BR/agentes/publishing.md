# Publicação

Pacotes de mudança, prévia, agendamento e desfazer.

Um pacote junta edições. Tudo que está nele vai ao ar de uma vez, ou nada vai.

```json changeset_open
{"title": "Horário de inverno", "reason": "O café começa mais tarde de junho a agosto."}
```

```json content_create
{"changeset_id": "CHANGESET_ID", "type": "post", "title": "Horário de inverno", "fields": {"summary": "Café a partir das 9h."}, "blocks": [{"component": "core/text", "props": {"html": "<p>De junho a agosto, o café começa às 9h.</p>"}}]}
```

Veja o que há nele:

```json changeset_get
{"changeset_id": "CHANGESET_ID"}
```

A resposta é um resumo: cada mudança traz um pedaço do texto em volta da primeira diferença. Em CSS e modelos, `line` diz a linha. `more_changes` conta as mudanças que não couberam. Para revisar um item por inteiro:

```json changeset_get
{"changeset_id": "CHANGESET_ID", "item": "ENTRY_ID", "full": true}
```

- `item` é o `entry_id`, a `revision` ou o `handle` que aparece no resumo. Um modelo e um componente podem ter o mesmo nome: use `template:page`.
- Com `full`, os valores vêm inteiros, também os de um item novo. CSS, modelos e textos longos vêm em `diff`, no formato de `patch`: aplicado ao texto de antes, ele dá o de depois.

`changeset_preview` dá um endereço para ver o pacote antes de publicar. Só quem o abre vê a mudança: a página da prévia não entra em cache nenhum, nem no do site, nem no do navegador, nem no de uma CDN. Quem visita continua recebendo o que está no ar.

Publicar mais tarde, no fuso do site:

```json changeset_publish
{"changeset_id": "CHANGESET_ID", "publish_at": "2099-06-01T08:00"}
```

`publish_at` vazio cancela o agendamento:

```json changeset_publish
{"changeset_id": "CHANGESET_ID", "publish_at": ""}
```

```json changeset_publish
{"changeset_id": "CHANGESET_ID"}
```

Desfazer:

```json changeset_revert
{"changeset_id": "CHANGESET_ID", "reason": "Data errada."}
```

## Quando outra pessoa mudou o mesmo item

`changeset_publish` responde `revision_conflict` e não publica nada. Leia a versão atual com `content_get`, abra um pacote novo e refaça a edição nele. Nunca publique por cima de uma versão mais nova sem ler.

## Configurações, medição, redirecionamentos, termos e mídia

`settings_update`, `tracking_save`, `redirect_save`, `term_save` e `media_update` aceitam `changeset_id`. Com ele, a mudança espera a publicação e se desfaz junto com o pacote. Sem ele, vale na hora. A resposta diz qual dos dois aconteceu, em `live` e `note`.

```json changeset_open
{"title": "Telefone novo", "reason": "O telefone da casa mudou."}
```

```json settings_update
{"changeset_id": "CHANGESET_ID", "settings": {"seo.organization": {"phone": "+55 54 3333-0000"}}}
```

```json redirect_save
{"changeset_id": "CHANGESET_ID", "from": "/contato-antigo", "to": "/"}
```

```json changeset_get
{"changeset_id": "CHANGESET_ID"}
```

- `changeset_get` mostra cada valor antes e depois.
- A prévia usa os valores do pacote e lista, na barra do pé, o que a página não mostra. A medição não envia nada nela: os serviços e os eventos ficam no HTML, em `data-ap-tracking-previa`. Se o pacote muda o aviso de cookies, ele aparece, e a escolha feita ali não é guardada.
- Quem pode abrir um arquivo (`visibility` e `groups`) só muda ao publicar.
- Um termo criado no pacote já serve para os itens do mesmo pacote.
- Se alguém mudar o mesmo valor direto no site antes da publicação, `changeset_publish` responde `live_value_changed` e nada entra. Leia o valor novo, abra outro pacote e refaça a mudança.
- Publicar ou desfazer um pacote com configurações, medição ou redirecionamentos pede também a permissão `settings:write`.
- Sem pacote, `changeset_revert` não desfaz: para voltar, envie o valor antigo.
- `member_save`, `member_group_save` e `member_erase` valem sempre na hora.
