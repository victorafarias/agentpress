# 0017. Interatividade nativa, e a origem da visita só vai para onde o proprietário deixou

**Contexto.** O dono do projeto pediu que um site com troca de tema, menu de aplicativo, janelas, textos por campanha e cadastro em uma API pudesse ser refeito só com blocos e tema, sem plugin. As páginas vêm do cache e são iguais para todos. O conteúdo editável não aceita script, e isso não pode mudar. A origem da visita (parâmetros e cookies de anúncios) precisa chegar ao cadastro e à loja de aplicativos, que ficam em outros domínios.

**Decisão.**

1. O comportamento fica em dois arquivos do tema base, `interativo.js` e `tema.js`, carregados só na página que usa um destes blocos. Quem edita escolhe opções e textos, que saem como atributos e HTML limpo. Nenhum texto vira HTML no navegador. `HtmlCleaner`, `CssScope` e `Sandbox` não mudaram.
2. O que depende da visita é decidido no navegador, sobre o HTML que o servidor já escreveu. As versões por parâmetro ficam em `<template>`, e a versão padrão é a que buscadores e quem está sem script veem. Assim o cache continua um só.
3. A troca de tema escreve as duas paletas na folha da página. `tema.js` roda antes do primeiro desenho, para a página não piscar.
4. `link` é uma cor à parte, e o contraste passa a ser exigido dela, e não mais de `primary` sobre o fundo. Sem `link` no tema, ela é a de `primary`: um tema de antes é conferido pela mesma regra e não muda de cor.
5. Sobre uma foto, o contraste é medido contra o branco, o preto e os cinzas que a cor por cima deixa passar. A opacidade que não garante a leitura em qualquer foto é recusada.
6. Um cookie de atribuição só sai por dois caminhos: no corpo ou no cabeçalho de um formulário que envia a um domínio liberado, ou em um link para um site da lista do proprietário. Nos dois, só depois do aceite de marketing, se o aviso de cookies está ligado. Cookies de sessão e os do próprio sistema são recusados pelo nome. No mapa de um redirecionamento entram só parâmetros do endereço, porque ele responde a qualquer um e sem aceite. A decisão 0018 deixou que um agente com `settings:write` também mude a lista.
7. O token do Turnstile vale uma conferência. No modo `forward`, a API confere, e o site só exige que o token exista. O modo só é aceito quando o corpo leva o token.
8. O que um formulário deixa para a página seguinte é uma lista de nomes escrita por quem edita. Senhas, tokens e sessões são recusados. O padrão é o `sessionStorage`, por meia hora. Um texto da página só mostra o que veio dali, e nunca do endereço: senão, um link poria palavras na página.

**Custo.** `replace` ficou só no bloco `core/redirect`: um redirecionamento de `redirect_save` é uma resposta do servidor, que nunca entra no histórico. Sem JavaScript não há troca de tema, texto por parâmetro nem campanha nos links, e a página mostra a versão padrão. Um componente do site que usa `--destaque` como cor de texto precisa passar a usar `--link` se o tema separar as duas. No modo `forward`, uma API que não confere o token deixa robôs passarem, e este site não tem como saber.
