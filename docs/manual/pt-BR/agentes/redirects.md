# Redirecionamentos

Levar quem abre um endereço para outro, igual para todos ou conforme o aparelho.

Vale na hora, sem pacote de mudanças. Quando `content_update` muda o endereço de uma página, o redirecionamento do antigo já é criado.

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

## Conferir

```json redirect_list
{"from": "/baixar"}
```

`problems` diz o que há de errado: destino que não existe mais, volta em círculo ou aparelho que ficou sem página. `site_diagnose` traz a mesma lista para o site inteiro.

## Regras

- Um redirecionamento por aparelho é sempre temporário (302). Um permanente ficaria guardado no navegador mesmo depois de mudar.
- `redirect_save` troca o redirecionamento inteiro daquele endereço, com as regras. Leia com `redirect_list` antes de mudar.
- `to` vazio e sem `rules` apaga.
- Aponte direto para o endereço final. Um que leva a outro atrasa a visita.
