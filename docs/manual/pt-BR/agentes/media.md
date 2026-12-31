# Imagens e arquivos

Como acrescentar imagens e usá-las.

Se o arquivo está em um endereço https público, o servidor busca:

`media_upload` com `{"url": "https://…/varanda.jpg", "file_name": "varanda-no-inverno.jpg", "alt": "Varanda com rede, no inverno"}`

Se o arquivo está no seu computador, chame sem `url` para receber um endereço temporário e envie o arquivo uma vez:

```json media_upload
{"file_name": "varanda-no-inverno.jpg", "alt": "Varanda com rede, no inverno"}
```

`curl -T varanda.jpg "<upload_url>"`

A resposta traz o `id`. Use nos campos `image` dos blocos e nos campos de imagem dos tipos.

## Manter o original

`keep_original: true` guarda um PNG, JPEG, WebP ou GIF como foi enviado, sem recomprimir e sem tamanhos menores. Use para ícones, logotipos e imagens que não podem mudar um ponto. A localização e outros dados da câmera saem do mesmo jeito. Não use em foto de celular: a página fica mais pesada.

O mesmo arquivo enviado duas vezes é guardado uma vez só, e a resposta traz `reused: true`. Dois arquivos que diferem em uma cor ou em um ponto são dois arquivos.

## Ícones do site

Os nomes de `icon_list` valem em `core/icon`, `core/nav`, `core/cards` e na função `icon()`. Para acrescentar um, envie o SVG:

```json changeset_open
{"title": "Ícone da cafeteria"}
```

```json icon_save
{
  "changeset_id": "CHANGESET_ID", "icon": "cafe", "label": "Xícara de café",
  "svg": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"1.5\"><path d=\"M4 8h12v6a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5zM16 9h2a2.5 2.5 0 0 1 0 5h-2\"/></svg>"
}
```

```json content_create
{"changeset_id": "CHANGESET_ID", "type": "page", "title": "Café", "path": "/cafe", "blocks": [{"component": "core/icon", "props": {"icon": "cafe", "text": "Servido das 8h às 11h", "size": "large"}}]}
```

- `color: current` pinta o ícone com a cor do texto em volta. `original` mantém as cores do desenho.
- O SVG é limpo: scripts, eventos, endereços de fora e páginas embutidas são removidos. As cores escritas em `style` ou em uma folha de estilo dentro dele ficam.
- `remove: true` apaga o ícone, se nada o usa.

## Regras

- Descreva sempre a imagem em `alt`, no idioma do site. Diga o que há nela, e não "imagem de".
- Procure em `media_search` antes de enviar: o arquivo pode já estar lá.
- Sem `keep_original`, as imagens são regravadas e servidas em vários tamanhos. Envie a maior versão que tiver, até 30 MB.
- `media_update` define o ponto focal, que continua visível quando a imagem é cortada. Com `changeset_id`, a mudança espera a publicação do pacote.
- `visibility: members` tira o arquivo da pasta pública. Só membros conectados abrem. `groups` limita a alguns deles.
- Aceitos: JPEG, PNG, WebP, AVIF, GIF, SVG, ICO, PDF, MP4, WebM, MP3, legendas (WebVTT) e fontes (woff2, woff, ttf e otf). O que conta é o conteúdo, não o nome.
- Um arquivo de fonte entra no site quando você o declara em `fonts`, com `theme_update`. Veja o guia `theme`.
- Não use imagem sem permissão nem invente foto de um lugar real.
