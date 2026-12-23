# Começo rápido

De um pedido a uma página publicada, em cinco chamadas.

1. Leia o site. `site_overview` mostra tipos, menus, pacotes abertos e o que o seu acesso permite.
2. Abra um pacote de mudança. Toda edição entra nele, e nada é público até você publicar.

```json changeset_open
{"title": "Página do café da manhã", "reason": "Quem cuida do site pediu uma página sobre o café."}
```

3. Crie a página. Escreva no idioma do conteúdo do site. Envie sempre `seo.description`.

```json content_create
{
  "changeset_id": "CHANGESET_ID",
  "type": "page",
  "title": "Café da manhã",
  "path": "/cafe-da-manha",
  "seo": {"description": "O que é servido, em que horário e como pedir algo diferente."},
  "blocks": [
    {"component": "core/text", "props": {"html": "<p>Servido na varanda, das 8h às 11h.</p><h2>Restrições alimentares</h2><p>Avise na véspera.</p>"}},
    {"component": "core/cta", "props": {"title": "Vem neste fim de semana?", "action": {"label": "Falar com a gente", "href": "/contato"}}}
  ]
}
```

4. Confira. O link vale por 24 horas e não muda o que está no ar.

```json changeset_preview
{"changeset_id": "CHANGESET_ID"}
```

5. Publique.

```json changeset_publish
{"changeset_id": "CHANGESET_ID"}
```

## Bom saber

- Um pacote por pedido. Ponha nele tudo que faz parte do mesmo pedido: vai ao ar junto e se desfaz junto.
- A página inicial é a entrada com `path` `/`.
- A página mostra o próprio título, a não ser que um bloco como `core/hero` já traga o título principal.
- Para pôr uma página no cabeçalho, use `menu_save` com o identificador que está em `site.header_menu` (em geral `principal`). A chamada troca o menu inteiro, então envie todos os itens.
- Para mudar parte de uma página, leia com `content_get` e use `content_patch_blocks`.
- Deu errado depois de publicar? `changeset_revert` traz de volta a versão anterior.
- Não invente fatos como preço, endereço ou telefone. Deixe de fora e avise o que falta.
