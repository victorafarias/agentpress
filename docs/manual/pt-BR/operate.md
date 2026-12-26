# Cuidar do site

O que fazer no dia a dia: acompanhar, desfazer, pausar e convidar pessoas.

Você pede ao agente e acompanha pelo painel. O painel mostra tudo e deixa ajustar a aparência, os formulários e os arquivos. Os textos continuam com o agente.

## Acompanhar o que os agentes fazem

**Histórico** lista cada pacote de mudanças: quem fez, quando e por quê. Abra um para ver o antes e o depois.

- **Desfazer** traz o site de volta ao que era antes da mudança. Vale para a última. Para desfazer uma antiga, peça ao agente: ele sabe conferir o que mudou depois.
- **Agendada** é uma mudança pronta, esperando a data.

## Ajustar pela tela

Quem é **Administrador** ou **Proprietário** muda estas coisas sem o agente. Cada **Salvar e publicar** vai ao ar na hora, aparece em **Histórico** e dá para **Desfazer**.

- Uma página: em **Conteúdo**, abra a página e use **Ajustar a página**. Ali ficam as cores, **Esconder o cabeçalho do site**, **Esconder o rodapé do site**, o fundo e **Título exato, sem o nome do site no fim**.
- Um bloco: na mesma página, use **Ajustar** ao lado do bloco. Dá para mudar fundo, borda, sombra, largura e posição, também só no celular.
- Um bloco novo: em **Acrescentar um bloco** entram navegação, ícone, formulário e redirecionamento.
- O site inteiro: em **Aparência**, use **Ajustar cores, letras e ícones** para criar uma variante de cor, uma fonte ou um ícone em SVG.
- Arquivos: em **Conteúdo**, abra **Arquivos** para enviar imagens, fontes e outros arquivos. **Manter a imagem original, sem recomprimir** serve para ícones e logotipos.
- Formulários: em **Pessoas**, abra **Formulários** para criar um formulário, dizer para onde vão as respostas e o que aparece depois.

Uma página em preparo não aparece ali: ela muda pelo agente até ir ao ar.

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

A senha que o visitante digita vai para esse sistema e não fica no site, nem nas mensagens.

### Verificação contra robôs

Se chegar muito spam, crie as chaves do Turnstile na Cloudflare e salve em **Verificação antirrobô**, na mesma tela. Depois, marque **Pedir a verificação antirrobô do Cloudflare Turnstile** no formulário. A partir daí a Cloudflare recebe o endereço IP de quem abre aquela página: conte isso na sua política de privacidade.

## Fontes de letra de fora

As fontes que vêm com o sistema e as que você envia ficam no seu site. O Google Fonts fica desligado. Para ligar, abra **Pessoas**, **Mensagens**, **Integrações dos formulários** e mude **De onde as fontes podem vir**. Com ele ligado, o Google recebe o endereço IP de cada visitante, e a sua política de privacidade precisa dizer isso.

## Pedidos sobre dados pessoais

Quando alguém pedir os próprios dados, ou pedir para apagá-los, abra **Pessoas**, **Membros** e procure **Pedido sobre dados pessoais**. **Baixar os dados** gera o arquivo. **Apagar os dados** remove a conta e as mensagens, e diz se o e-mail ainda aparece em alguma página. Cópias de segurança antigas continuam com os dados até você apagá-las.

## Uma vez por mês

1. Abra **Sistema** e veja se há algo em atenção em **Situação**.
2. Faça uma [cópia de segurança](backup.md) e guarde fora da hospedagem.
3. Em **Agentes**, revogue os acessos que ninguém usa.
4. Peça ao agente: "faça um diagnóstico do site". Ele procura links quebrados, páginas sem descrição e imagens sem texto alternativo.
