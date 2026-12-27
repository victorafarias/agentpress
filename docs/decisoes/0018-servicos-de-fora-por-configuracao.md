# 0018. Medição e anúncios entram por configuração, e o que um agente pode ligar tem limite

**Contexto.** O dono do projeto usou a 0.9.3 em um site de verdade e trouxe seis limites. Dois deles davam ao agente algo que era só do proprietário: ligar scripts de outras empresas e escolher para quais sites vai a campanha da visita. Até aqui, um script de fora só entrava por plugin, que o proprietário ativa.

**Decisão.**

1. `integrations.tracking` é uma lista de dados: serviço, número da conta, domínios, páginas e eventos. Quem inicia cada serviço é um arquivo do tema base, servido por este site. A página leva os dados em um bloco `application/json`, que o navegador não executa. A política de conteúdo continua sem `unsafe-inline`, e os endereços de cada serviço entram só nas páginas em que ele vale.
2. Nada carrega sem o aceite da categoria, na prévia ou em tela do sistema. Google Ads, Meta e TikTok só aceitam `marketing`. O aviso diz os nomes das empresas, e uma empresa nova pergunta de novo a todos. Um contêiner do Tag Manager era recusado, e a [decisão 0019](0019-conteiner-do-tag-manager-em-modo-restrito.md) passou a aceitá-lo em modo restrito.
3. Sem `hosts`, um item vale só no domínio configurado do site. Não existe "qualquer domínio": uma cópia de teste mandaria visitas falsas às empresas.
4. `integrations.tracking`, `links.campaign_hosts` e `links.campaign_cookies` podem ser mudados por um agente com `settings:write`, como o dono pediu. O valor passa pela mesma conferência do painel, e a mudança fica no registro de auditoria com o nome do agente. Isto muda o item 6 da decisão 0017, em que a lista era só do proprietário.
5. `links.campaign_cookie_domain` aceita só o domínio do site ou um acima dele, e recusa os que são de muitos donos, como `com.br` e `github.io`. Este site só grava os parâmetros de campanha, nunca nomes de sessão nem os das plataformas de anúncio, que começam com `_`.
6. O texto do aviso, os botões e as cores são do dono. O peso igual dos três botões e as categorias desmarcadas não são configuráveis, porque sem eles o aceite não vale como aceite.
7. `position: fixed` só vale no componente de um plugin que declara `fixed-overlay`, com `z-index` escrito por extenso e de até 40. O componente que o agente cria direto no site continua sem.
8. `canvas_mode` é uma opção à parte. Dar a tela cheia a toda página com `hide_header` e `hide_footer` mudaria páginas que já estão no ar.
9. A marca de cada componente virou um resumo de oito letras, e o limite de 40 KB é medido antes de ela entrar.

**O que um agente enganado pode fazer.** Um texto malicioso que convença o agente pode ligar um script `custom` ou pôr um domínio na lista de campanha. O script roda nas páginas públicas de quem aceitar os cookies: lê o que a página mostra e o que se digita nela, inclusive em formulários. Não roda no painel, na prévia nem nas telas de login e senha, e o painel recusa pedidos que vêm de uma página pública. O domínio da lista recebe os parâmetros de campanha e os cookies de atribuição, nunca os de sessão. As barreiras são a permissão `settings:write`, a conferência do valor, o aviso que mostra a empresa e pergunta de novo a todos, a tela **Cookies e medição** e a auditoria. Nenhuma delas impede a mudança antes de valer: configurações não passam por pacote. Quem não quer correr esse risco não dá `settings:write` ao agente.

**Custo.** Cada serviço novo que mudar de endereço pede uma versão nova do sistema, ou o uso de `custom`. O Google usa um endereço por país, e a lista traz o do Brasil: em outro país, parte da medição de anúncios pode ser barrada. Quem retira o aceite vê a página recarregar.
