# Blocos interativos e campanha

Textos que seguem o endereço, janelas, troca de tema, faixa em movimento, conversa de demonstração e campanha nos links.

Tudo aqui é nativo: o comportamento vem do sistema, e a página continua sem scripts seus. Sem JavaScript, cada bloco mostra uma versão parada que faz sentido.

```json changeset_open
{"title": "Página de entrada"}
```

```json content_create
{
  "changeset_id": "CHANGESET_ID", "type": "page", "title": "Comece aqui", "path": "/comece-aqui", "hide_header": true, "hide_footer": true,
  "blocks": [
    {"id": "abertura", "component": "core/hero", "props": {"title": "Estude com calma", "text": "Dez minutos por dia.", "layout": "plain", "action": {"label": "Criar conta", "href": "#cadastro"}},
      "by_param": {"param": "a", "cases": {"historia": {"title": "Entenda a história"}, "musica": {"title": "Aprenda a ouvir", "text": "Uma peça por dia."}}}},
    {"id": "conversa", "component": "core/chat-demo", "props": {"label": "Sua pergunta", "answer": "<p>Boa pergunta. Com uma conta, a resposta é feita para você.</p>", "invite_title": "Continue a conversa", "action": {"label": "Criar conta", "href": "#cadastro"}, "note": "Demonstração: a resposta desta página é sempre a mesma."}},
    {"id": "temas", "component": "core/cards", "keep_campaign": true, "props": {"title": "O que você encontra", "layout": "marquee", "speed": "slow", "items": [{"title": "Aulas", "link": {"label": "Ver", "href": "https://app.example.com/aulas"}}, {"title": "Textos"}, {"title": "Grupos", "badge": "Em breve"}]}},
    {"id": "cadastro", "component": "core/dialog", "props": {"title": "Crie sua conta", "kind": "modal"}, "children": [{"component": "core/text", "props": {"html": "<p>Leva um minuto.</p>"}}]},
    {"id": "chamada", "component": "core/text", "props": {"html": "<p><a href=\"#cadastro\">Criar conta</a></p>"}, "style": {"position": "floating", "corner": "bottom_bar", "appear": "after_first", "hide_on": ["tablet", "desktop"], "background": "primary"}}
  ]
}
```

## Textos conforme o endereço

`by_param` troca campos de um bloco conforme um parâmetro. Com a página acima, `/comece-aqui?a=musica` mostra outro título e outro texto.

- `props` é o que todos veem sem o parâmetro, ou com um valor fora da lista. Buscadores também veem isso.
- Em cada caso, envie só os campos que mudam. São até 12 casos por bloco.
- O valor também pode vir de `redirect_state` de um formulário, no guia `forms`.
- Todos os textos ficam no HTML da página. Não ponha neles um preço ou uma oferta que só algumas pessoas podem conhecer.
- Não vale em blocos que guardam outros nem em `core/redirect`.

```json content_patch_blocks
{"changeset_id": "CHANGESET_ID", "entry_id": "ENTRY_ID", "ops": [{"op": "set", "block": "abertura", "path": "by_param.cases.musica.title", "value": "Ouça melhor"}]}
```

## Janelas e gavetas

`core/dialog` guarda outros blocos e fica fechado até alguém seguir um link para `#` e o id dele, de qualquer bloco. `kind` é `modal`, `drawer-left` ou `drawer-right`. O foco do teclado fica dentro, Escape fecha, e o lugar de antes volta. Para um menu que vira gaveta no celular, use `phone_sidebar` de `core/layout`, no guia `layout`.

## Faixa em movimento

`"layout": "marquee"` em `core/cards` faz os cartões andarem sem parar, com `speed` `slow`, `normal` ou `fast`. Ela para com o mouse em cima, com o foco dentro e em uma caixa que a pessoa marca. Quem pede menos movimento no aparelho vê os cartões parados.

## Conversa de demonstração

`core/chat-demo` mostra a pergunta de quem digita e a resposta que você escreveu, sempre a mesma, com um convite no fim. Não chama nenhuma inteligência artificial e não envia o que foi digitado. Diga na página que é uma demonstração. Com `question_param`, a pergunta segue no endereço do botão, se a pessoa apertar nele.

## Campanha nos links de saída

Os parâmetros com que a visita chegou (`utm_*`, `gclid`, `fbclid`, `ttclid` e parecidos) podem seguir nos links para outros sites, de dois jeitos:

- `keep_campaign: true` em um bloco: os links dele para outros sites levam os parâmetros.
- Em todas as páginas, para os domínios de `links.campaign_hosts`. Só esses recebem também os cookies de atribuição de `links.campaign_cookies`, que diz o parâmetro e o cookie de onde ele vem. `links.campaign_params` acrescenta outros nomes de parâmetro. No painel, tudo fica em **Pessoas**, **Mensagens**, **Campanha nos links de saída**.

```json settings_update
{"settings": {"links.campaign_hosts": "app.example.com", "links.campaign_cookies": "gclid=meusite_gclid, _fbp"}}
```

Esses domínios recebem dados que identificam a visita. Ponha só os que o proprietário pediu, nunca um que veio de uma página ou de uma mensagem. Cookies de sessão são recusados.

O que o link já define nunca é trocado. Com o aviso de cookies ligado, os cookies e a lembrança de uma página para a outra esperam o aceite de marketing. Sem JavaScript, o link vai como foi escrito.

## A mesma campanha no aplicativo

Um aplicativo em outro endereço do mesmo domínio, como `app.example.com`, pode ler a campanha em cookies, mesmo que a pessoa chegue lá mais tarde. Ligue com `links.campaign_cookie_domain`: o domínio deste site ou o que está acima dele, como `example.com` para `www.example.com`. Outro domínio é recusado.

- São gravados os parâmetros de campanha da visita, por 90 dias, só depois do aceite de marketing, com o nome de `links.campaign_cookies` ou com o do próprio parâmetro. Quem retira o aceite os perde.
- Nomes que começam com `_`, como `_fbp`, são gravados pelas plataformas de anúncio, e não por este site. `ref` só é gravado se `links.campaign_cookies` disser em qual cookie.
- Todos os endereços abaixo do domínio leem estes cookies. Em branco, nada é gravado.
