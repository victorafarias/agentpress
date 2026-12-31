# Redirecionamentos

Levar quem abre um endereço para outro, igual para todos ou conforme o aparelho.

Vale na hora ou, com `changeset_id`, quando o pacote é publicado. Quando `content_update` muda o endereço de uma página, o redirecionamento do antigo já é criado.

```json redirect_save
{"from": "/promocao-antiga", "to": "/promocoes"}
```

## Conforme o aparelho

As regras são lidas na ordem, e a primeira que serve vale. Quem não cair em nenhuma vai para `to`.

```json redirect_save
{
  "from": "/baixar", "to": "/aplicativo",
  "rules": [
    {"match": {"device": "android"}, "to": "https://play.google.com/store/apps/details?id=com.example.app"},
    {"match": {"device": "ios"}, "to": "https://apps.apple.com/app/id000000000"}
  ]
}
```

Sem `to`, quem não cair em nenhuma regra vê a página publicada no próprio `from`:

```json redirect_save
{"from": "/instalar", "rules": [{"match": {"device": "mobile"}, "to": "/aplicativo"}]}
```

| `device` | Quem |
| --- | --- |
| `android` | Telefone ou tablet com Android |
| `ios` | iPhone, iPod e iPad que se apresenta como iPad |
| `mobile` | Qualquer telefone ou tablet reconhecido, os dois acima inclusive |
| `desktop` | O resto. Um iPad recente se apresenta como Mac e cai aqui |

## Os parâmetros do endereço

`utm_source`, `gclid`, `fbclid` e os outros vão junto para o destino, com regra ou sem. Se o destino já traz um parâmetro com o mesmo nome, vale o do destino. `preserve_query: false` desliga. Os redirecionamentos criados antes de existir essa opção continuam sem levar os parâmetros, até serem gravados de novo.

## Um parâmetro dentro de outro

Alguns destinos só leem um parâmetro com nome próprio. O Google Play entrega ao aplicativo o que vem em `referrer`, com o conteúdo codificado. `param_map` monta esse texto com o que a visita trouxe:

```json redirect_save
{"from": "/instalar-android", "to": "https://play.google.com/store/apps/details?id=com.example.app", "param_map": {"referrer": "oppref={oppref}"}}
```

Quem abre `/instalar-android?oppref=XYZ` vai para o endereço da loja com `&referrer=oppref%3DXYZ` no fim. A codificação é automática. Se a visita não trouxe um dos valores, o parâmetro não vai. O bloco `core/redirect` aceita o mesmo `param_map`.

## Com uma página no meio

Quando a pessoa precisa ler algo antes de sair, use o bloco `core/redirect` em uma página. Ele conta os segundos, vai sozinho e mostra um botão para ir na hora e outro para ficar.

```json changeset_open
{"title": "Página depois do cadastro"}
```

```json content_create
{
  "changeset_id": "CHANGESET_ID", "type": "page", "title": "Conta criada", "path": "/conta-criada",
  "hide_header": true, "hide_footer": true, "seo": {"title": "Conta criada", "title_exact": true, "noindex": true},
  "blocks": [{"component": "core/redirect", "props": {"to": "https://app.example.com/inicio", "title": "Conta criada", "text": "Estamos abrindo o aplicativo para você.", "button": "Abrir o aplicativo", "delay": 5, "keep_campaign": true, "keep_params": ["oppref"]}}]
}
```

- `to` é escrito por você e nunca vem do endereço da visita, então ninguém consegue usar a página para mandar gente a outro lugar.
- `keep_campaign` leva `utm_*`, `gclid` e parecidos. `keep_params` leva só os nomes da lista. Se o destino já traz um parâmetro com o mesmo nome, vale o do destino.
- Parâmetros podem trazer dados pessoais. Repasse só o que o destino precisa.
- `automatic: false` deixa só o botão. `delay: 0` vai na hora. Sem JavaScript, o botão sempre funciona, mas não leva os parâmetros, e só `delay: 0` vai sozinho.
- `replace: true` tira a página do histórico: o botão de voltar leva a pessoa a quem a mandou para cá, e não de novo ao redirecionamento. Um redirecionamento de `redirect_save` nunca entra no histórico e não precisa disso.
- A prévia não sai da página, para o proprietário conseguir ler.

## Conferir

```json redirect_list
{"from": "/baixar"}
```

`problems` diz o que há de errado: destino que não existe mais, volta em círculo ou aparelho que ficou sem página. `site_diagnose` traz a mesma lista para o site inteiro. A busca, `/sitemap.xml`, `/robots.txt`, `/feed.xml` e o painel são do sistema e valem como destino.

## Regras

- Um redirecionamento por aparelho é sempre temporário (302). Um permanente ficaria guardado no navegador mesmo depois de mudar.
- `redirect_save` troca o redirecionamento inteiro daquele endereço, com as regras. Leia com `redirect_list` antes de mudar.
- `to` vazio e sem `rules` apaga.
- Aponte direto para o endereço final. Um que leva a outro atrasa a visita.
