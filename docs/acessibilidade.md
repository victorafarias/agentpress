# Acessibilidade

O alvo é a WCAG 2.2 AA no painel, no instalador e no tema base. Três coisas a sustentam:

1. **Verificação automática.** `tests/navegador/` passa o axe em todas as telas, no claro e no escuro, no celular e na mesa, e percorre tudo por teclado.
2. **Revisão do código.** O axe não enxerga ordem de foco, aviso falado, título repetido nem contraste sobre foto. O que a revisão achou está abaixo.
3. **Uma pessoa com leitor de tela.** É a única parte que falta (tarefa 8.7). O roteiro está no fim deste arquivo.

## O que a revisão de 26/12/2026 achou e corrigiu

| Critério | Onde | O que mudou |
| --- | --- | --- |
| 1.3.1 Informações e relações | Instalador | A escolha de idioma e a de cópia são grupos com nome |
| 1.3.1 | Campos do painel e dos formulários do site | Com erro, o campo continua ligado também à dica, e não só ao erro. Dicas soltas de Plugins e Pessoas passaram a ser lidas com o campo |
| 1.4.3 Contraste | Bloco de abertura com foto ao fundo | A sombra sobre a foto ficou mais forte: texto branco chega a 4,5:1 até sobre uma foto toda branca |
| 1.4.13 Conteúdo em foco ou sob o ponteiro | Submenu do site | Escape fecha sem tirar o foco do menu |
| 2.4.2 Título da página | Instalador e abas de Pessoas | Cada passo e cada aba têm o próprio título. Com erro, o título começa por "Erro" |
| 2.4.3 Ordem do foco | Aviso de cookies | Ao fechar, o foco volta para o botão que o abriu ou para o começo do conteúdo |
| 2.4.6 Cabeçalhos e rótulos | Botões iguais em várias linhas, em Pessoas e Agentes | Cada botão diz de quem é a linha |
| 2.4.11 Foco não encoberto | Aviso de cookies, preso ao pé da tela | A página reserva o espaço dele: nada em foco para atrás |
| 3.1.2 Idioma das partes | Instalador | "Português" e "English" são lidos cada um na sua língua |
| 4.1.3 Mensagens de estado | Copiar, gráfico da visão geral e chegada do primeiro agente | O que só aparecia na tela também é falado |

Nas confirmações que apagam ou param algo, o foco começa em Cancelar.

Uma segunda passada, no mesmo dia, mediu o que o axe não mede:

| Critério | Onde | O que mudou |
| --- | --- | --- |
| 1.2.2 Legendas | Vídeo da biblioteca | O bloco aceita um arquivo WebVTT. Antes, só YouTube e Vimeo tinham legenda |
| 1.4.1 Uso da cor | Gráfico da visão geral | A linha do período anterior é pontilhada. Antes, só a cor a separava da atual |
| 1.4.11 Contraste não textual | Contorno dos campos e linhas de comparação do painel | De 2,2:1 para 3,3:1 no claro, e de 2,9:1 para 3,3:1 no escuro, no pior fundo |

## Critério por critério

Os 55 critérios de nível A e AA da WCAG 2.2, no painel, no instalador e no tema base. **Máquina** quer dizer que um teste reprova a mudança que o quebrar. **Revisão** quer dizer que alguém leu o código e a tela, sem teste que o vigie. Os marcados com **pessoa** só ficam provados com o roteiro abaixo.

| Critérios | Situação | Prova |
| --- | --- | --- |
| 1.1.1 Texto alternativo | Cumpre; no conteúdo, depende de quem escreve | Máquina: axe. A ferramenta de mídia pede a descrição. **Pessoa** para a qualidade |
| 1.2.1 a 1.2.5 Áudio e vídeo | O sistema oferece os meios; o conteúdo depende de quem publica | Máquina: `MediaTest::testLibraryVideoCarriesCaptions`. Audiodescrição (1.2.5) e transcrição (1.2.1) vão no próprio vídeo ou no texto da página |
| 1.3.1, 1.3.2 Relações e sequência | Cumpre | Máquina: axe. **Pessoa** |
| 1.3.3 Características sensoriais | Cumpre | Revisão: nenhum texto manda procurar por cor, forma ou lugar |
| 1.3.4 Orientação | Cumpre | Revisão: nada trava a tela em pé ou deitada |
| 1.3.5 Finalidade da entrada | Cumpre | Revisão: conta, senha, código, nome, e-mail e telefone declaram `autocomplete` |
| 1.4.1 Uso da cor | Cumpre | Revisão: cada estado tem ícone e palavra; o gráfico usa linha cheia e pontilhada, e tem tabela |
| 1.4.2 Controle de áudio | Cumpre | Revisão: nada toca sozinho |
| 1.4.3 Contraste do texto | Cumpre | Máquina: axe; cores do tema com menos de 4,5:1 são recusadas (`Themes`) |
| 1.4.4, 1.4.10 Zoom e refluxo | Cumpre | Máquina: `cabeAmpliado`, em 320 px |
| 1.4.5 Imagens de texto | Cumpre; no conteúdo, depende de quem escreve | Revisão |
| 1.4.11 Contraste não textual | Cumpre | Máquina: `PanelColorsTest`. No site, contornos e foco usam cores conferidas contra o fundo |
| 1.4.12 Espaçamento do texto | Cumpre | Máquina: `cabeAmpliado` |
| 1.4.13 Conteúdo em foco ou sob o ponteiro | Cumpre | Máquina: submenu em `site.spec.ts` |
| 2.1.1, 2.1.2 Teclado, sem armadilha | Cumpre | Máquina: `percorrer`; o instalador é feito só com teclado |
| 2.1.4 Atalhos de uma tecla | Não se aplica | Não há atalhos |
| 2.2.1, 2.2.2 Tempo e movimento | Cumpre | Revisão: a sessão do painel fecha depois de 8 horas sem uso, por segurança. Nada se move sozinho |
| 2.3.1 Clarões | Cumpre | Revisão: nada pisca |
| 2.4.1, 2.4.2, 2.4.3 Pular, título, ordem do foco | Cumpre | Máquina: `painel.spec.ts` e `site.spec.ts` |
| 2.4.4, 2.4.6 Links, títulos e rótulos | Cumpre | Máquina: axe. **Pessoa** |
| 2.4.5 Mais de um caminho | Cumpre | Revisão: menu, busca e mapa do site |
| 2.4.7, 2.4.11 Foco visível e não encoberto | Cumpre | Máquina: `percorrer`, o teste do aviso de cookies e o do cabeçalho preso, em `moldura.spec.ts` |
| 2.5.1, 2.5.4, 2.5.7 Gestos, movimento e arrasto | Não se aplica | Nada pede arrasto, gesto ou movimento do aparelho |
| 2.5.2 Cancelar o toque | Cumpre | Revisão: só cliques comuns |
| 2.5.3 Rótulo no nome | Cumpre | Revisão: todo nome escrito para leitor de tela contém o texto visível do botão |
| 2.5.8 Tamanho do alvo | Cumpre | Máquina: axe, regra `target-size` |
| 3.1.1, 3.1.2 Idioma | Cumpre | Máquina: axe. **Pessoa** para a voz |
| 3.2.1 a 3.2.4 Previsível e consistente | Cumpre | Revisão: nada muda ao receber foco ou valor sem um botão |
| 3.2.6 Ajuda consistente | Não se aplica | Nenhuma tela traz contato de ajuda |
| 3.3.1 a 3.3.4 Erros | Cumpre | Máquina: `pessoas.spec.ts` e `instalador.spec.ts`. Apagar pede confirmação |
| 3.3.7 Entrada repetida | Cumpre | Revisão: o instalador guarda o que já foi escrito; só a senha se repete, por segurança |
| 3.3.8 Autenticação acessível | Cumpre | Revisão: a senha e o código podem ser colados e preenchidos pelo gerenciador; não há enigma |
| 4.1.2 Nome, função, valor | Cumpre | Máquina: axe. **Pessoa** |
| 4.1.3 Mensagens de estado | Cumpre | Máquina: `painel.spec.ts`. **Pessoa** |

## Roteiro com leitor de tela

Leva cerca de uma hora por língua. Quem revisa deve usar leitor de tela no dia a dia; quem só o ligou para testar não percebe o que cansa.

**Prepare:** um site instalado com páginas, um formulário e dois agentes. Combine NVDA com Firefox ou Chrome no Windows; se der, repita as partes 2 e 4 com VoiceOver no iPhone ou TalkBack no Android. Faça uma vez com a interface em português e outra em inglês, com a voz da mesma língua.

Para cada passo, anote: **passou**, **passou com esforço** ou **não passou**, e o que foi ouvido.

### 1. Instalador

| Faça | Deve ser possível perceber, em português | Em inglês |
| --- | --- | --- |
| Abra o endereço de um site ainda não instalado | "Em que idioma vamos conversar?", duas opções, cada uma lida na sua língua | "Which language should we use?" |
| Avance até o banco e envie com a senha errada | O título da página começa por "Erro", e a causa é lida sem procurar | "Error" |
| Em cada passo, leia o título da janela | O nome do passo, diferente do anterior | igual |
| Em "Sua conta", entre no campo da senha | "Pelo menos 10 caracteres. Uma frase curta funciona bem." | "At least 10 characters. A short sentence works well." |

### 2. Site público

| Faça | Deve ser possível perceber, em português | Em inglês |
| --- | --- | --- |
| Abra a página inicial e navegue por regiões | Cabeçalho, menu, conteúdo, rodapé e "Cookies neste site" | "Cookies on this site" |
| Aperte Tab até o fim antes de responder ao aviso | Nenhuma parada muda ou fora da tela | igual |
| Recuse os cookies e continue lendo | A leitura segue do começo do conteúdo, e não do topo do navegador | igual |
| Navegue por títulos | Um só de nível 1; os outros descrevem os blocos | igual |
| Envie o formulário de contato com o e-mail errado | O foco vai para o campo, com o erro lido junto | igual |
| Corrija e envie | A mensagem de recebido é lida sozinha | igual |
| Procure algo que não existe na busca | O resultado vazio é lido | igual |

### 3. Entrar no painel

| Faça | Deve ser possível perceber, em português | Em inglês |
| --- | --- | --- |
| Entre com a senha errada e depois com a certa | O motivo da recusa, sem dizer qual dos dois campos errou | igual |
| Ligue a verificação em duas etapas em Conta | O segredo pode ser copiado, sem depender da imagem | igual |

### 4. Usar o painel

| Faça | Deve ser possível perceber, em português | Em inglês |
| --- | --- | --- |
| Aperte Tab uma vez e depois Enter | "Ir para o conteúdo", e a leitura começa no título da tela | "Skip to content" |
| Vá ao gráfico da visão geral e use as setas | O dia, as sessões e as mudanças daquele dia | igual |
| Abra "Ver em tabela" | Os mesmos números, com dia e coluna em cada célula | "View as table" |
| Ache a última mudança em Histórico e desfaça | O que mudou, quem mudou, e depois "Mudança desfeita" | "Change undone" |
| Em Conteúdo, ajuste um bloco de perguntas, mude uma resposta e salve | O nome de cada item antes dos campos dele, como "Item 2: Tem estacionamento?", as dicas junto dos campos e, no fim, "Mudança no ar" | "The change is live" |
| Em Sistema, copie a linha do agendador | "Copiado" | "Copied" |
| Em Pessoas, navegue só pelos botões | De quem é cada "Suspender" | "Suspend" |
| Pare todos os agentes | A pergunta "Pausar todos os agentes?", com o foco em Cancelar. Escape devolve ao botão | "Pause all agents?" |

### 5. Fechamento

Três perguntas, com as palavras da pessoa:

1. O que fez você voltar ou repetir?
2. O que você só entendeu porque já conhecia sistemas parecidos?
3. Você conseguiria cuidar deste site sozinho?

**Passa** quando nenhum passo ficou em "não passou", nas duas línguas. O resultado entra em [situacao.md](situacao.md), com data, leitor, navegador e versão do AgentPress. Cada falha vira um conserto antes de marcar a 8.7.
