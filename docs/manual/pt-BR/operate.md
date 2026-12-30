# Cuidar do site

O que fazer no dia a dia: acompanhar, desfazer, pausar e convidar pessoas.

Você pede ao agente e acompanha pelo painel. O painel mostra tudo e deixa mudar os textos dos blocos, a aparência, os formulários e os arquivos.

## Acompanhar o que os agentes fazem

**Histórico** lista cada pacote de mudanças: quem fez, quando e por quê. Abra um para ver o antes e o depois.

- **Desfazer** traz o site de volta ao que era antes da mudança. Vale para a última. Para desfazer uma antiga, peça ao agente: ele sabe conferir o que mudou depois.
- **Agendada** é uma mudança pronta, esperando a data.

## Ajustar pela tela

Quem é **Administrador** ou **Proprietário** muda estas coisas sem o agente. Cada **Salvar e publicar** vai ao ar na hora, aparece em **Histórico** e dá para **Desfazer**.

- Uma página: em **Conteúdo**, abra a página e use **Ajustar a página**. Ali ficam as cores, **Esconder o cabeçalho do site**, **Esconder o rodapé do site**, o fundo e **Título exato, sem o nome do site no fim**. Um item, como um quarto ou um plano, tem ainda **Dados do item**, com os campos que o seu agente criou. O campo que diz ser interno não aparece no site.
- Os textos de um bloco: na mesma página, use **Ajustar** ao lado do bloco. Em **Conteúdo e comportamento** ficam os textos, preços, botões, links, imagens e listas dele. Para acrescentar uma pergunta ou um cartão, preencha um **Item novo**. Para tirar, apague os textos do item.
- A aparência de um bloco: na mesma tela, mais abaixo. Dá para mudar fundo, borda, sombra, largura e posição, também só no celular.
- Um bloco novo: em **Acrescentar um bloco** entram navegação, ícone, formulário, redirecionamento, troca de tema e demonstração de conversa.
- O texto que muda com o endereço: no ajuste de um bloco, preencha **Parâmetro que muda o texto** e **Textos por valor**. Quem abre a página com `?a=curso`, por exemplo, vê o texto desse valor.
- O site inteiro: em **Aparência**, use **Ajustar a aparência do site** para mudar **Cores do site**, criar uma variante de cor, uma fonte ou um ícone em SVG. Em **Troca de esquema de cor**, quem visita passa a escolher entre claro e escuro.
- O topo das páginas: na mesma tela, **Cabeçalho e topo das páginas** tem **Quando a página rola**, para manter o cabeçalho à vista, e **Espaço acima do conteúdo**. Em **Por tipo de página**, as listagens, o blog ou outro tipo têm os deles. Uma página decide por si em **Ajustar a página**.
- O aviso de cookies: em **Botão que reabre o aviso de cookies**, escolha entre um link no rodapé e um botão no canto da tela, com o texto, o tamanho, a cor, a sombra e a distância da borda. Ele pode não ter fundo. **Quando algo ocupa o lugar dele**, como uma barra embaixo, ele sobe sozinho ou vai para o outro lado. Com ele em um canto, **Outros botões que reabrem o aviso** somem, para não ficarem dois.
- **CSS do site** é para quem conhece CSS. O que você escreve ali vale no site inteiro de uma vez, inclusive nas páginas de plugins. As regras gerais vão em **CSS de base, antes dos componentes**. As exceções, que precisam ganhar de um componente, em **CSS de ajustes, depois dos componentes**. Se houver um erro, nada é gravado e a tela diz a linha.
- O endereço de cada página termina com barra, como `/contato/`. É ele que você põe em anúncios e em outros sites. Quem abre sem a barra é levado ao certo.
- Endereços que levam a outros: em **Conteúdo**, abra **Redirecionamentos**. A mudança vale na hora. Para voltar atrás, edite o endereço de novo.
- Arquivos: em **Conteúdo**, abra **Arquivos** para enviar imagens, fontes e outros arquivos. **Manter a imagem original, sem recomprimir** serve para ícones e logotipos.
- O ícone da aba do navegador: em **Aparência**, **Ajustar a aparência do site**, escolha a imagem em **Ícone da aba**. Sem ela, vale o logotipo.
- Uma página sem moldura nenhuma: no ajuste da página, marque **Tela cheia: só os blocos, de ponta a ponta**.
- Formulários: em **Pessoas**, abra **Formulários** para criar um formulário, dizer para onde vão as respostas e o que aparece depois.

Uma página em preparo não aparece ali: ela muda pelo agente até ir ao ar.

Sobre os textos:

- Um texto com link, lista ou negrito aparece com as marcas do HTML, como `<strong>`. Mude as palavras e deixe as marcas.
- A tela diz o que ela não mostra, como o HTML livre. Isso continua como está quando você salva.
- Se um bloco não mostra os textos, eles estão no código dele. Peça ao agente: "transforme os textos deste bloco em campos".
- Se um agente tem uma mudança da mesma página esperando para ir ao ar, a tela avisa. Salvar ali faz a mudança dele ser recusada depois, mesmo a agendada, e ele precisa refazê-la.

## Parar tudo

**Pausar agentes**, no alto de qualquer tela, bloqueia todos na próxima chamada. O site continua no ar. **Retomar agentes** libera de novo.

Se o painel não abrir, crie um arquivo vazio chamado `PAUSE` na pasta `agentpress-dados`. O efeito é o mesmo, e funciona até com o banco fora do ar.

## Entender os números

- **Visão geral** mostra as sessões por dia com as mudanças publicadas embaixo, para comparar o antes e o depois.
- Só entram em sessões as visitas de quem aceitou o aviso. **Aceitaram estatísticas** diz que parte é essa.
- **Sessões engajadas** são as que tiveram 10 segundos de atenção, duas páginas vistas ou uma meta.
- **Velocidade** mede o aparelho de quem visitou, não um teste de laboratório.
- Uma **Meta** é o que você quer que a pessoa faça, como enviar um pedido. Peça ao agente para criar.

## Pessoas

| Papel | O que pode fazer no painel |
| --- | --- |
| **Visualizador** | Ver indicadores, conteúdo e histórico |
| **Administrador** | O mesmo, mais ajustes, formulários, agentes, mensagens, membros, plugins e cópias |
| **Proprietário** | Tudo, inclusive baixar cópias e escolher administradores |

Para convidar, abra **Pessoas** e **Equipe**, e use **Convidar para a equipe**. O link vale 7 dias.

**Membros** são visitantes com conta para ver páginas restritas. Eles não entram no painel. Junte-os em **Grupos** e peça ao agente para restringir a página ao grupo.

## Mensagens dos formulários

Ficam em **Pessoas**, **Mensagens**. Em **Avisos e prazo** você diz por quantos dias guardar e que endereços de fora podem recebê-las. Passado o prazo, elas são apagadas.

### Formulário que envia a outro sistema

Um formulário pode criar a conta da pessoa no seu aplicativo, por exemplo. O agente monta o formulário, e você libera o destino em **Pessoas**, **Mensagens**, **Integrações dos formulários**:

1. Em **Domínios que podem receber respostas**, ponha o domínio do outro sistema, como `api.exemplo.com.br`. Só libere o que é seu ou em que você confia: ele pode receber até a senha que o visitante digitar.
2. Em **Nome do segredo** e **Valor**, guarde a chave que esse sistema deu. Diga ao agente só o nome.

No formulário, o administrador ainda escolhe **Respostas por situação da API**, como o aviso de que o e-mail já tem conta, **O que a página seguinte recebe** e **Quem confere a verificação antirrobô**. O corpo do envio pode levar cookies de atribuição, como os de anúncios: conte isso na sua política de privacidade.

A senha que o visitante digita vai para esse sistema e não fica no site, nem nas mensagens.

### Verificação contra robôs

Se chegar muito spam, crie as chaves do Turnstile na Cloudflare e salve em **Verificação antirrobô**, na mesma tela. Depois, marque **Pedir a verificação antirrobô do Cloudflare Turnstile** no formulário. A partir daí a Cloudflare recebe o endereço IP de quem abre aquela página: conte isso na sua política de privacidade.

### Campanha nos links

Para saber de que anúncio veio quem se cadastra em outro sistema seu, abra **Pessoas**, **Mensagens** e procure **Campanha nos links de saída**. Os links para os sites que você puser em **Sites que recebem a campanha** levam os parâmetros da visita, e os **Cookies de atribuição** que você escolher. Um agente com permissão para mudar configurações também altera essa lista: confira de vez em quando se só há sites seus ali.

Com o aviso de cookies ligado, os cookies só seguem depois que a pessoa aceita marketing. Eles identificam a visita para o outro sistema: a política de privacidade precisa dizer para quem vão.

Se o outro sistema fica no mesmo domínio, como `app.exemplo.com.br`, preencha **Domínio dos cookies de campanha** com `exemplo.com.br`. Ele passa a ler de que campanha a pessoa veio, mesmo que ela só abra o aplicativo dias depois.

### Google, Meta, TikTok e o aviso de cookies

Em **Pessoas**, abra **Cookies e medição**. Em **Novo serviço**, escolha o serviço e cole o número da conta que ele dá a você. Nada carrega antes de a pessoa aceitar, e o aviso diz o nome da empresa.

- Em **Domínios**, fica o endereço deste site. Uma cópia de teste em outro endereço não envia nada às empresas.
- Um script de fora lê tudo que a página mostra e o que se digita nela. Use **Outro serviço, pelo endereço do script** só com empresas em que você confia, e confira a lista depois que um agente mexer nela.
- Já usa o Google Tag Manager? Escolha **Contêiner do Google Tag Manager**, cole o número que começa com `GTM-` e marque **O que existe dentro do contêiner**. As tags do Google e os modelos da galeria funcionam. HTML personalizado e JavaScript personalizado ficam bloqueados.
- Quem edita o contêiner muda a medição do seu site sem passar pelo AgentPress: pode criar tags e enviar o que a página mostra, e o que se digita nela, às empresas que você marcou. Não consegue rodar código próprio nem enviar a outra empresa. Dê acesso ao contêiner só a quem você confia, e ligue cada serviço de um jeito só, ou as visitas contam em dobro.
- Em **Aviso de cookies**, você muda o lugar, os textos, os botões e as cores. Mudar um texto faz o aviso aparecer de novo para todos.
- Em **Formato do cartão** e **Comportamento**, você escolhe a largura, o que acontece no celular, se há um botão de fechar e se a página espera a escolha. Fechar nunca aceita: vale como recusar tudo.
- O aviso usa as letras do site. Para dar outras só a ele, há **Letras do aviso**.
- **Cores de cada botão** muda um botão só. Se aceitar e recusar ficarem diferentes, o painel avisa, porque um aceite empurrado pela cor pode não valer.
- **Perguntar também sobre preferências** acrescenta uma categoria para o que lembra idioma ou ajustes da tela, e pergunta de novo a todos.
- Em **Eventos**, cada serviço conta cliques, rolagem e formulários, além de páginas abertas. É mais fácil pedir ao agente: diga o que quer contar e com que nome. O AgentPress não põe em um evento o que a pessoa digita, mas o script da empresa está na página e enxerga o que se digita nela.
- Em uma página com campo de senha, como a de um cadastro, nenhum serviço carrega. Se você precisa medir ali e confia na empresa, abra o serviço e marque **Carregar também em páginas com campo de senha**. O painel diz quais páginas ficaram de fora.
- O número de envios que as empresas mostram pode ser maior que o de mensagens, porque inclui o que o filtro guardou como spam.
- **Cookies que este site pode gravar** é a lista para a sua política de privacidade.

## Fontes de letra de fora

As fontes que vêm com o sistema e as que você envia ficam no seu site. O Google Fonts fica desligado. Para ligar, abra **Pessoas**, **Mensagens**, **Integrações dos formulários** e mude **De onde as fontes podem vir**. Com ele ligado, o Google recebe o endereço IP de cada visitante, e a sua política de privacidade precisa dizer isso.

## Pedidos sobre dados pessoais

Quando alguém pedir os próprios dados, ou pedir para apagá-los, abra **Pessoas**, **Membros** e procure **Pedido sobre dados pessoais**. **Baixar os dados** gera o arquivo. **Apagar os dados** remove a conta e as mensagens, e diz se o e-mail ainda aparece em alguma página. Cópias de segurança antigas continuam com os dados até você apagá-las.

## Uma vez por mês

1. Abra **Sistema** e veja se há algo em atenção em **Situação**.
2. Faça uma [cópia de segurança](backup.md) e guarde fora da hospedagem.
3. Em **Agentes**, revogue os acessos que ninguém usa.
4. Peça ao agente: "faça um diagnóstico do site". Ele procura links quebrados, páginas sem descrição e imagens sem texto alternativo.
