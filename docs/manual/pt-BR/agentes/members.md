# Membros e páginas restritas

Como reservar páginas e arquivos para quem entrou no site.

Membros são visitantes com conta no site. Não têm relação com a equipe do painel. Um grupo limita uma página a alguns deles, com data de término se for preciso.

```json member_group_save
{"group": "hospedes", "name": "Hóspedes"}
```

```json member_save
{"email": "paulo@example.com", "name": "Paulo", "groups": [{"group": "hospedes", "until": "2030-01-05"}]}
```

A pessoa recebe um e-mail para escolher a senha. O acesso termina sozinho no fim daquele dia.

```json changeset_open
{"title": "Área de hóspedes"}
```

```json content_create
{"changeset_id": "CHANGESET_ID", "type": "page", "title": "Guia do hóspede", "path": "/hospedes", "visibility": "members", "groups": ["hospedes"], "blocks": [{"component": "core/text", "props": {"html": "<p>O código do portão está na sua reserva.</p>"}}]}
```

```json content_create
{"changeset_id": "CHANGESET_ID", "type": "page", "title": "Entrar", "path": "/entrar", "blocks": [{"component": "core/login", "props": {}}]}
```

## Regras

- `visibility: members` sem `groups` abre para qualquer membro. Com `groups`, basta estar em um deles.
- O título e o endereço de uma página restrita são públicos: aparecem no pedido de login. Deixe o que é segredo nos blocos.
- Páginas restritas ficam fora de listas, busca, RSS e mapa do site, mesmo para quem pode abri-las. Crie um link em um menu ou em uma página.
- Restrinja também os arquivos: `media_update` com `visibility: members` e os mesmos `groups`. Uma imagem pública continua pública dentro de uma página restrita. `content_create` e `content_update` avisam disso em `warnings`.
- As pessoas só se cadastram sozinhas se `members.registration` estiver ligado. Elas entram nos grupos com `default`.
- A prévia nunca mostra conteúdo restrito.
- `member_save`, `member_group_save` e `member_erase` valem na hora, sem pacote de mudanças.

## Dados pessoais

- `member_search` e `member_export` pedem `inbox:read`. Repita ao proprietário só o que foi pedido.
- `member_erase` não tem volta. Use só quando o proprietário pedir por aquela pessoa. Para impedir o acesso, use `status: suspended`.
- Agentes convidam só visualizadores para o painel, com `user_invite`. De administradores, quem cuida são pessoas.
