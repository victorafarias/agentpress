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

## O que não precisa de pacote

`settings_update`, `tracking_save`, `term_save`, `redirect_save` e `media_update` valem na hora.
