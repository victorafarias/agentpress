# Registro de mudanças

O que muda para quem usa o AgentPress. A primeira parte de cada versão é em português, a segunda em inglês.

## 0.9.11

- **Confira ao atualizar:** se a medição do Google usa um número que começa com `GT-`, os eventos que você configurou nunca chegaram ao Google Analytics, só as visitas. O sistema agora avisa em **Pessoas**, **Cookies e medição**, e no diagnóstico do site. Troque pelo número que começa com `G-`, que está no Google Analytics em **Administrador**, **Fluxos de dados**. Um serviço novo com `GT-` e eventos é recusado, com a explicação.
- Ao abrir um componente de plugin, o agente não vê mais como entregue um evento que o Google descarta.

- **Check when you update:** if the Google tracking uses a number that starts with `GT-`, the events you set up never reached Google Analytics, only the visits did. The system now says so in **People**, **Cookies and tracking**, and in the diagnosis of the site. Change it to the number that starts with `G-`, which is in Google Analytics under **Admin**, **Data streams**. A new service with `GT-` and events is refused, with the reason.
- When opening a plugin component, the agent no longer sees as delivered an event that Google drops.

## 0.9.10

- Configurações, medição, redirecionamentos, categorias e dados de imagens podem esperar em um pacote de mudanças. O agente mostra tudo em uma prévia, vai ao ar junto com as páginas e sai junto se você desfizer. Se alguém mudar o mesmo valor no meio do caminho, nada é publicado, e o agente é avisado.
- Publicar um pacote com configurações, medição ou redirecionamentos pede que o agente tenha permissão para mudar configurações.
- Um tipo de conteúdo pode não ter página própria, como depoimentos que só aparecem dentro de outras páginas. O endereço de cada item leva para onde você escolher, e ele sai da busca e do mapa do site.
- Um campo pode ser só para uso interno: aparece no painel e nunca na página. O painel passa a editar os campos próprios de cada item.
- Uma página pode ter título e descrição só para o cartão que aparece quando alguém a compartilha. Sem eles, valem os da busca, como antes.
- O aviso de cookies pode ter as próprias letras, também uma fonte sua. Escolha em **Pessoas**, **Cookies e medição**, **Letras do aviso**. Aceitar e recusar continuam com o mesmo tamanho e a mesma letra. Sem escolha, valem as do site.
- A prévia de um pacote que muda o aviso de cookies mostra também as cores e as medidas dele.
- **Muda ao atualizar:** no CSS, os espaços dentro de um texto entre aspas chegam inteiros ao navegador. Se um texto seu estava sem o espaço, como a vírgula entre itens de uma lista, o espaço aparece.
- Um componente com navegação própria pode trazer o link para pular ao conteúdo, sem que a página fique com dois. O sistema confere se o link é o primeiro e se leva ao lugar certo.
- O agente muda um trecho do CSS ou dos dados estruturados sem reenviar o resto. Se o trecho não existe, aparece mais de uma vez, ou se o site mudou depois que ele leu, nada é gravado.
- Ao rever um pacote, o agente vê onde cada coisa mudou, e pode pedir a diferença inteira de um CSS, um modelo ou um texto.
- O agente é avisado quando um campo de um componente não muda nada na página, e o diagnóstico do site lista esses campos.
- Ao abrir um componente de plugin, o agente vê os arquivos de JavaScript, os eventos de medição que eles enviam e quais serviços os recebem. Assim dá para saber se falta algum.
- Quem recusa uma categoria de cookies, ou retira o aceite, tem apagados também os cookies que os plugins declaram nela. Antes, só saíam os do próprio sistema.

- Settings, tracking, redirects, categories and image details can wait in a changeset. The agent shows everything in a preview, it goes live together with the pages, and leaves together if you undo it. If someone changes the same value in the meantime, nothing is published, and the agent is told.
- Publishing a changeset with settings, tracking or redirects needs an agent with permission to change settings.
- A content type can have no page of its own, such as testimonials that only show inside other pages. The address of each item leads where you choose, and it leaves the search and the sitemap.
- A field can be for internal use only: it shows in the panel and never on the page. The panel now edits the own fields of each item.
- A page can have a title and a description only for the card that shows when someone shares it. Without them, the ones for search apply, as before.
- The cookie notice can have its own fonts, also a font of yours. Choose them in **People**, **Cookies and tracking**, **Fonts of the notice**. Accept and refuse keep the same size and the same font. With no choice, the ones of the site apply.
- The preview of a changeset that changes the cookie notice also shows its colors and measures.
- **Changes when you update:** in the CSS, the spaces inside a text in quotes reach the browser whole. If a text of yours was missing its space, such as the comma between the items of a list, the space shows up.
- A component with its own navigation can bring the link to skip to the content, without the page having two. The system checks that the link comes first and leads to the right place.
- The agent changes a passage of the CSS or of the structured data without sending the rest again. If the passage does not exist, appears more than once, or if the site changed after it was read, nothing is saved.
- When reviewing a changeset, the agent sees where each thing changed, and can ask for the whole difference of a CSS, a template or a text.
- The agent is told when a field of a component changes nothing on the page, and the diagnosis of the site lists those fields.
- When opening a plugin component, the agent sees the JavaScript files, the tracking events they send and which services receive them. That shows if any is missing.
- When someone refuses a category of cookies, or withdraws consent, the cookies that plugins declare in it are erased too. Before, only the ones of the system itself went away.

## 0.9.9

- Uma versão nova de plugin que ainda estava em teste podia aparecer para quem visita o site por alguns minutos, sem os estilos. A página montada no ensaio era guardada no cache do site. Agora a prévia e o ensaio ficam separados: nada deles é guardado, e quem visita só recebe o que foi publicado.
- O ensaio de um plugin usa também as páginas, os modelos e o CSS do mesmo pacote de mudanças. Antes, ele conferia o plugin novo com o resto do site antigo.
- O CSS do site tem duas partes: a de base, que vem antes dos componentes, e a de ajustes, que vem depois e já existia. Uma regra geral na base não desfaz mais a regra própria de um componente. A tela e o manual mostram a ordem inteira.
- O botão que reabre o aviso de cookies pode ter o seu texto e não ter fundo. Ele percebe sozinho uma barra, um chat ou outro bloco preso embaixo: sobe, ou vai para o outro lado, e volta quando o lugar fica livre.
- **Muda ao atualizar:** com o botão em um canto da tela, os outros que reabrem o aviso, como o link do rodapé, somem, para não ficarem dois. Para manter os dois, escolha **Continuam na página** em **Outros botões que reabrem o aviso**.
- O cabeçalho que fica na tela e o espaço acima do conteúdo podem ser diferentes em um tipo de página, como as listagens ou o blog, e em uma página só. Escolha em **Aparência**, **Ajustar a aparência do site**, **Por tipo de página**, ou em **Ajustar a página**.
- O erro no botão do aviso, na tela de aparência, passa a falar do botão. Antes, falava do fundo de um bloco.

- A new version of a plugin that was still being tested could show up for visitors for a few minutes, without its styles. The page built in the rehearsal was kept in the cache of the site. Now the preview and the rehearsal are apart: nothing of theirs is kept, and visitors only get what was published.
- The rehearsal of a plugin also uses the pages, templates and CSS of the same changeset. Before, it checked the new plugin with the rest of the old site.
- The site CSS has two parts: the base, which comes before the components, and the adjustments, which come after and already existed. A general rule in the base no longer undoes the own rule of a component. The screen and the manual show the whole order.
- The button that reopens the cookie notice can have your own text and no background. It notices by itself a bar, a chat or another block held at the bottom: it goes up, or to the other side, and comes back when the place is free.
- **Changes when you update:** with the button in a corner of the screen, the others that reopen the notice, such as the link in the footer, go away, so there are not two. To keep both, choose **They stay on the page** in **Other buttons that reopen the notice**.
- The header that stays on the screen and the space above the content can be different on one kind of page, such as the lists or the blog, and on a single page. Choose it in **Design**, **Adjust the look of the site**, **By kind of page**, or in **Adjust the page**.
- A mistake in the button of the notice, on the design screen, now speaks of the button. Before, it spoke of the background of a block.

## 0.9.8

- O cabeçalho do site pode ficar na tela enquanto a página rola. Ele nunca cobre o título, nem o destino de um link para uma parte da página: o espaço é aberto pela altura de verdade dele. Escolha em **Aparência**, **Ajustar a aparência do site**, **Cabeçalho e topo das páginas**.
- O espaço entre o cabeçalho e o conteúdo é uma escolha do site, e cada página pode ter a dela.
- O botão que reabre o aviso de cookies pode ficar preso a um canto da tela, com o tamanho, a cor, a sombra e a distância que você quiser. Ele aparece em todas as páginas, também nas que não têm rodapé e nas de plugins.
- Um CSS do site inteiro: uma regra escrita uma vez alcança o cabeçalho, os blocos, os componentes criados pelo agente e os de plugins, sempre na mesma ordem. Você edita em **CSS do site**, e o agente, com `theme_update`.
- O manual dos agentes traz a lista de classes e variáveis que continuam as mesmas entre versões.
- Uma variável de CSS com letra maiúscula, em um componente criado pelo agente, passa a funcionar.
- Com o cabeçalho sobre a foto de abertura, o submenu abria com texto branco em fundo claro. Agora dá para ler.
- A tela **Ajustar cores, letras e ícones** passa a se chamar **Ajustar a aparência do site**. As opções novas só valem quando alguém as escolhe.

- The site header can stay on the screen while the page scrolls. It never covers the title, nor the target of a link to a part of the page: the room made for it is its real height. Choose it in **Design**, **Adjust the look of the site**, **Header and top of the pages**.
- The space between the header and the content is a choice of the site, and each page can have its own.
- The button that reopens the cookie notice can stay in a corner of the screen, with the size, color, shadow and distance you want. It shows on every page, also on the ones with no footer and the ones of plugins.
- CSS for the whole site: a rule written once reaches the header, the blocks, the components created by the agent and the ones of plugins, always in the same order. You edit it in **Site CSS**, and the agent, with `theme_update`.
- The manual for agents has the list of classes and variables that stay the same between versions.
- A CSS variable with a capital letter, in a component created by the agent, now works.
- With the header over the opening photo, the submenu opened with white text on a light background. Now it can be read.
- The screen **Adjust colors, fonts and icons** is now called **Adjust the look of the site**. The new options only apply when someone chooses them.

## 0.9.7

- A fonte que você envia para a biblioteca carrega mais cedo: a página já pede no começo o arquivo do título e o do texto.
- Uma fonte sua pode ser usada só em um bloco criado pelo agente ou em um modelo de página, sem mudar as letras do resto do site. Ela só carrega nas páginas que a usam.
- O agente que tenta usar uma fonte própria do jeito errado lê, na resposta, como fazer.
- O diagnóstico não acusa mais como quebrados os redirecionamentos e links para o mapa do site, o `robots.txt`, o RSS, a busca e o painel. Um redirecionamento para o endereço da busca no outro idioma, que não abre, passa a ser avisado.

- The font you send to the library loads earlier: the page asks for the file of the headings and the one of the text right at the start.
- A font of yours can be used only in a block created by the agent or in a page template, without changing the letters of the rest of the site. It loads only on the pages that use it.
- An agent that tries to use its own font the wrong way reads, in the answer, how to do it.
- The diagnosis no longer reports as broken the redirects and links to the sitemap, `robots.txt`, the RSS feed, the search and the panel. A redirect to the search address of the other language, which does not open, is now reported.

## 0.9.6

- Você muda pelo painel os textos dos blocos, sem o agente: frases, preços, perguntas e respostas, botões, links, imagens e listas. Vale para os blocos do sistema, os que o agente criou para o seu site e os de plugins. Abra a página em **Conteúdo** e use **Ajustar** ao lado do bloco.
- A mudança vai ao ar na hora, aparece em **Histórico** e dá para desfazer. O que a tela não mostra, ela diz, e continua como estava.
- Se um agente tem uma mudança da mesma página esperando para ir ao ar, a tela avisa antes de você salvar.
- Quando algo não pode ser salvo, a mensagem diz qual campo e por quê, mesmo que o problema esteja em outro bloco da página.
- Um bloco com os textos escritos no código não tem o que editar. A tela explica o que pedir ao agente.
- O agente é avisado quando cria um bloco com campos sem nome para as pessoas lerem.
- **Muda ao atualizar:** o endereço de cada página termina com barra, como `/contato/`. Quem abre o endereço sem ela é levado ao novo, com os parâmetros da campanha. Menus, links, mapa do site e buscadores já recebem a forma nova, e você não precisa mudar nada nas páginas.
- **Muda ao atualizar:** o Google Analytics e outros serviços de medição passam a mostrar `/contato/` onde mostravam `/contato`. Confira os relatórios e as metas criados neles por endereço. Os indicadores do AgentPress não mudam. Se o site usa uma CDN, limpe o cache dela depois de atualizar.
- Duas bibliotecas de outros autores foram atualizadas por falhas de segurança divulgadas em 28/12/2026: a que lê o HTML escrito por agentes e pessoas e a que confere endereços de e-mail. Nos testes, um visitante não conseguiu usar nenhuma delas contra um site.

- You change the texts of the blocks in the panel, without the agent: sentences, prices, questions and answers, buttons, links, images and lists. It works for the blocks of the system, those the agent created for your site and those of plugins. Open the page in **Content** and use **Adjust** beside the block.
- The change goes live at once, appears in **History** and can be undone. The screen says what it does not show, and that stays as it was.
- If an agent has a change to the same page waiting to go live, the screen warns you before you save.
- When something cannot be saved, the message says which field and why, even if the problem is in another block of the page.
- A block with its texts written in the code has nothing to edit. The screen explains what to ask the agent.
- The agent is warned when it creates a block with fields that have no name for people to read.
- **Changes when you update:** the address of each page ends with a slash, such as `/contact/`. Whoever opens the address without it is taken to the new one, with the campaign parameters. Menus, links, the sitemap and search engines already get the new form, and you do not need to change anything in the pages.
- **Changes when you update:** Google Analytics and other measurement services start to show `/contact/` where they showed `/contact`. Check the reports and goals you made there by address. The AgentPress statistics do not change. If the site uses a CDN, clear its cache after updating.
- Two libraries by other authors were updated because of security flaws published on 28 December 2026: the one that reads the HTML written by agents and people, and the one that checks e-mail addresses. In the tests, a visitor could not use any of them against a site.

## 0.9.5

- Um contêiner do Google Tag Manager entra por configuração, no painel ou pelo agente. As tags do Google e os modelos da galeria funcionam. HTML e JavaScript personalizados ficam bloqueados, e a proteção das páginas contra scripts continua a mesma.
- Você diz o que existe dentro do contêiner. O aviso de cookies cita cada empresa, e o que não foi dito a página barra, mesmo que alguém o acrescente no Google.
- O contêiner só carrega para quem aceitou todas as categorias do que ele traz.
- O painel e o agente avisam quando um serviço está ligado direto e também dentro do contêiner, porque as visitas contariam em dobro.
- O aviso de cookies tem mais formatos: largura e distância do cartão, largura toda no celular, título escondido, ordem e cores de cada botão, botão de fechar e página parada até a escolha. Fechar nunca aceita. Aceitar e recusar têm sempre o mesmo tamanho, e o painel avisa quando as cores dos dois são diferentes.
- O aviso pode perguntar também por preferências, para o que lembra idioma ou ajustes da tela. Quem já escolheu continua com a escolha até você ligar a categoria.
- Os serviços de medição contam cliques, rolagem e formulários, além de páginas abertas, com parâmetros como o botão clicado e a campanha. O AgentPress não põe em um evento o que a pessoa digita, e nada sai antes do aceite.
- **Muda ao atualizar:** nenhum serviço de medição carrega em página com campo de senha, porque o script da empresa vê o que se digita nela. Se você mede uma página de cadastro, abra **Pessoas**, **Cookies e medição**: o painel diz quais serviços ficaram de fora, e a opção **Carregar também em páginas com campo de senha** libera cada um.
- **Muda ao atualizar:** um agente que muda os ajustes do site não lê mais mensagens nem dados de membros, como já valia para quem escreve código. Um acesso que tinha as duas permissões fica só com a leitura. Use um agente para cada trabalho.
- Aceitar os cookies só vale depois de registrado: se o site não responder, nada carrega e o aviso pede outra tentativa. Retirar o aceite vale na hora, mesmo sem rede, e tira também os scripts opcionais dos plugins.
- O agente liga, muda ou tira um serviço de medição por vez, sem reenviar a lista, e é avisado quando um evento espera um botão ou um formulário que não existe.
- Dados pessoais, como e-mail, não entram nos parâmetros de campanha novos nem nos eventos. O script do Tag Manager só entra como contêiner.
- Um serviço barrado por um bloqueador não atrasa mais a página seguinte ao envio de um formulário.
- Os scripts opcionais dos plugins não carregam na tela de entrar e nas outras telas do sistema.
- A visita do Google pode continuar a mesma em outros domínios seus, como o da loja.
- Um plugin consulta o consentimento e dispara eventos que você declarou, sem falar direto com as empresas. A interface de plugins passa a ser a 1.1, e os plugins de antes continuam valendo.

- A Google Tag Manager container is turned on by configuration, in the panel or by the agent. Google tags and gallery templates work. Custom HTML and JavaScript stay blocked, and the protection of the pages against scripts stays the same.
- You say what is inside the container. The cookie notice names each company, and the page blocks what was not said, even if someone adds it in Google.
- The container only loads for people who accepted every category of what it brings.
- The panel and the agent warn you when a service is on by itself and also inside the container, because visits would count twice.
- The cookie notice has more shapes: width and distance of the card, whole width on phones, hidden title, order and colors of each button, close button and page stopped until the choice. Closing never accepts. Accept and refuse always have the same size, and the panel warns you when their colors differ.
- The notice can also ask about preferences, for what remembers language or screen settings. People who already chose keep their choice until you turn the category on.
- Tracking services count clicks, scrolling and forms, besides pages opened, with parameters such as the button clicked and the campaign. AgentPress does not put in an event what the person types, and nothing is sent before consent.
- **Changes when you update:** no measurement service loads on a page with a password field, because the script of the company sees what is typed there. If you measure a sign-up page, open **People**, **Cookies and tracking**: the panel says which services were left out, and the option **Also load on pages with a password field** allows each one.
- **Changes when you update:** an agent that changes the site settings no longer reads messages or member data, as was already the case for whoever writes code. An access that had both permissions keeps only the reading. Use one agent for each job.
- Accepting cookies only counts after it is recorded: if the site does not answer, nothing loads and the notice asks for another try. Withdrawing counts at once, even with no network, and also takes off the optional scripts of plugins.
- The agent turns on, changes or removes one measurement service at a time, without sending the list again, and is warned when an event waits for a button or a form that does not exist.
- Personal data, such as an e-mail, does not go in new campaign parameters nor in events. The script of Tag Manager only goes in as a container.
- A service stopped by a blocker no longer delays the page that follows a form.
- The optional scripts of plugins do not load on the sign-in screen nor on the other screens of the system.
- The Google visit can stay the same on other domains of yours, such as the store.
- A plugin checks the consent and sends events you declared, without talking to the companies directly. The plugin interface is now 1.1, and earlier plugins keep working.

## 0.9.4

- Uma página pode ser só os blocos, de ponta a ponta, sem margem no topo nem no fim.
- O aviso de cookies pode ser uma barra, um cartão no canto ou uma janela no meio, com os seus textos, botões e cores. As cores que não dão para ler são recusadas. A barra não deixa mais um espaço em dobro no fim da página.
- Google Analytics, Google Ads, Meta, TikTok, Plausible, Matomo e outros scripts de medição entram por configuração, no painel ou pelo agente. Nada carrega antes do aceite, e o aviso diz quais empresas recebem dados.
- O site tem ícone da aba. Sem ele, vale o logotipo, que antes só era usado quando era SVG.
- Uma página pode pedir que os links não sejam seguidos, dizer outro endereço principal e levar dados estruturados próprios. O endereço principal também sai em página fora dos buscadores.
- A campanha da visita pode ficar guardada no domínio, para um aplicativo em outro endereço dele também a ler. Agentes que mudam configurações passam a escolher os sites que recebem a campanha e os cookies, com a mesma conferência do painel.
- O componente de um plugin pode ficar preso à tela, se declarar isso, sempre abaixo do aviso de cookies.
- O limite de 40 KB de um componente conta só o que foi escrito, e as páginas com muitos blocos ficaram menores.

- A page can be only the blocks, edge to edge, with no margin at the top nor at the end.
- The cookie notice can be a bar, a card in the corner or a window in the middle, with your texts, buttons and colors. Colors that cannot be read are refused. The bar no longer leaves a double space at the end of the page.
- Google Analytics, Google Ads, Meta, TikTok, Plausible, Matomo and other tracking scripts are turned on by configuration, in the panel or by the agent. Nothing loads before consent, and the notice says which companies receive data.
- The site has a tab icon. Without it, the logo is used, which before was only used when it was an SVG.
- A page can ask search engines not to follow its links, give another main address and carry its own structured data. The main address also comes out on pages kept out of search engines.
- The campaign of the visit can be kept on the domain, so an app at another address of it can read it too. Agents that change settings can now choose the sites that receive the campaign and the cookies, with the same checks as the panel.
- The component of a plugin can be held to the screen, if it declares so, always below the cookie notice.
- The 40 KB limit of a component counts only what was written, and pages with many blocks got smaller.

## 0.9.3

- Um redirecionamento monta um parâmetro com os da visita, como o `referrer` da Google Play, com a codificação certa. O bloco de redirecionamento pode sair do histórico do navegador.
- Um formulário que envia a uma API leva o endereço da página e cookies de atribuição, mostra um texto e um link próprios para cada situação da resposta, deixa a API conferir o Turnstile e entrega à página seguinte o que ela precisa.
- O tema tem uma cor só para links e textos de destaque. O botão pode ter uma cor viva sem perder a leitura.
- Quem visita pode trocar entre claro e escuro, com imagens, ícones e logotipo para cada um.
- Novos blocos: troca de tema, janela ou gaveta, e demonstração de conversa. O layout ganha barra que recolhe, gaveta no celular e altura de tela cheia, e os cartões podem andar em uma faixa.
- Um bloco muda de texto conforme um parâmetro do endereço, e um bloco flutuante pode esperar a primeira faixa sair da tela.
- Links para outros sites levam a campanha da visita. O proprietário escolhe os sites que recebem também os cookies.
- Grupos e layouts aceitam foto de fundo com cor por cima, a barra do topo aceita desfoque, planos e cartões aceitam selo, e depoimentos, estrelas.
- O painel ajusta tudo isso e ganhou a tela de redirecionamentos.

- A redirect builds a parameter from the ones of the visit, such as the `referrer` of Google Play, with the right encoding. The redirect block can stay out of the browser history.
- A form that sends to an API takes the address of the page and attribution cookies, shows its own text and link for each status of the answer, lets the API check Turnstile and hands the next page what it needs.
- The theme has a color just for links and highlighted text. The button can be bright without hurting reading.
- Visitors can switch between light and dark, with pictures, icons and logo for each.
- New blocks: theme switch, window or drawer, and chat demo. The layout gets a sidebar that collapses, a drawer on phones and full screen height, and the cards can move in a band.
- A block changes its text according to a parameter of the address, and a floating block can wait for the first one to leave the screen.
- Links to other sites take the campaign of the visit. The owner chooses which sites also get the cookies.
- Groups and layouts accept a background photo with a color over it, the top bar accepts blur, plans and cards accept a badge, and testimonials, stars.
- The panel adjusts all of this and has a new screen for redirects.

## 0.9.2

- Cada página pode ter as próprias cores, fundo, largura e espaço, e esconder o cabeçalho, o rodapé ou os dois.
- O tema aceita a fonte Inter, arquivos de fonte da biblioteca e, se o proprietário ligar, o Google Fonts.
- Novos blocos: layout com barra lateral ou colunas desiguais, navegação, ícone e redirecionamento com contagem e botão.
- Qualquer bloco aceita degradê, borda, sombra e largura, e pode ficar preso ao topo ou flutuar em um canto, com ajustes para tablet e celular.
- O site pode ter os próprios ícones em SVG.
- Um formulário envia em JSON ou como formulário comum, pode pedir a verificação do Cloudflare Turnstile e leva a pessoa a outra página ou a outro site, com os parâmetros escolhidos.
- O título de uma página pode aparecer nos buscadores sem o nome do site no fim.
- O painel ajusta tudo isso, sem o agente. Cada ajuste aparece no Histórico e se desfaz.
- Dois ícones que só diferiam nas cores não são mais trocados um pelo outro, e uma imagem pode ser guardada como foi enviada, sem recompressão.
- Um vídeo da biblioteca aceita legenda: envie um arquivo WebVTT e ligue-o ao bloco de vídeo.
- O contorno dos campos do painel ficou mais escuro, e a linha do período anterior, no gráfico, é pontilhada.

- Each page can have its own colors, background, width and spacing, and hide the header, the footer or both.
- The theme accepts the Inter font, font files from the library and, if the owner turns it on, Google Fonts.
- New blocks: layout with a sidebar or uneven columns, navigation, icon and redirect with a countdown and a button.
- Any block accepts a gradient, border, shadow and width, and can stay at the top or float in a corner, with adjustments for tablets and phones.
- The site can have its own SVG icons.
- A form sends JSON or a common web form, can ask for the Cloudflare Turnstile check and takes the person to another page or site, with the chosen parameters.
- The title of a page can appear in search engines without the site name at the end.
- The panel adjusts all of this without the agent. Each adjustment appears in History and can be undone.
- Two icons that differed only in color are no longer swapped, and a picture can be kept as it was sent, with no recompression.
- A library video can carry captions: send a WebVTT file and set it in the video block.
- The outline of the panel fields is darker, and the previous period in the chart is a dotted line.

## 0.9.1

- O comando do agendador, em Sistema, usa o PHP da versão do site. Em algumas hospedagens, como a Hostinger, ele indicava o de outra versão.
- Um e-mail que não saiu pode ser reenviado ou dispensado em Sistema. Antes, o aviso ficava aceso por sete dias mesmo com o problema resolvido.

- The scheduler command, in System, uses the PHP version the site runs on. On some hostings, such as Hostinger, it pointed to another version.
- An e-mail that was not sent can be sent again or dismissed in System. Before, the warning stayed on for seven days even with the problem solved.

## 0.9.0

Primeira versão pública, em beta: para testar, ainda não para sites em produção. Baixe `agentpress-0.9.0.zip` e siga o [manual](https://github.com/victorafarias/agentpress/blob/main/docs/manual/pt-BR/install.md).

- Instalador em seis passos, com verificação da hospedagem e restauração de cópia.
- Agentes de IA montam o site por MCP: páginas, tipos de conteúdo, aparência, formulários, membros, busca e SEO. Cada pedido é um pacote que vai ao ar junto e se desfaz junto.
- Conexão por token ou por OAuth, com permissões, prazo e pausa geral.
- Painel de acompanhamento em português e inglês: indicadores próprios, velocidade, histórico, pessoas e mensagens.
- Plugins em PHP escritos por agentes, com ensaio, observação e volta automática.
- Cópia de segurança em um arquivo e restauração em outra hospedagem.
- Atualização assinada que volta sozinha se falhar, com correções de segurança automáticas.
- Formulários que enviam a uma API de fora, com campo de senha, regras por campo e chaves guardadas no painel.
- Redirecionamentos por aparelho, que levam junto os parâmetros de campanha.
- Outras cores em uma página só, e páginas de campanha sem topo nem rodapé.

First public version, in beta: for testing, not for production sites yet. Download `agentpress-0.9.0.zip` and follow the [manual](https://github.com/victorafarias/agentpress/blob/main/docs/manual/en/install.md).

- Six-step installer, with a hosting check and restore from a backup.
- AI agents build the site over MCP: pages, content types, design, forms, members, search and SEO. Each request is a package that goes live together and is undone together.
- Connection by token or OAuth, with permissions, a deadline and a general pause.
- Panel in Portuguese and English to follow the site: its own metrics, speed, history, people and messages.
- PHP plugins written by agents, with rehearsal, probation and automatic return.
- Backup in one file and restore on another hosting.
- Signed update that goes back by itself if it fails, with automatic security fixes.
- Forms that send to an outside API, with a password field, rules per field and keys kept in the panel.
- Redirects by device, which take the campaign parameters along.
- Other colors on a single page, and campaign pages with no header and no footer.
