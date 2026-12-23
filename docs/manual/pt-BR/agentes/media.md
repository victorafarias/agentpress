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

## Regras

- Descreva sempre a imagem em `alt`, no idioma do site. Diga o que há nela, e não "imagem de".
- Procure em `media_search` antes de enviar: o arquivo pode já estar lá.
- As imagens são regravadas e servidas em vários tamanhos. Envie a maior versão que tiver, até 30 MB.
- `media_update` define o ponto focal, que continua visível quando a imagem é cortada.
- `visibility: members` tira o arquivo da pasta pública. Só membros conectados abrem. `groups` limita a alguns deles.
- Aceitos: JPEG, PNG, WebP, AVIF, GIF, SVG, PDF, MP4, WebM e MP3.
- Não use imagem sem permissão nem invente foto de um lugar real.
