# Cuidar do site

O que fazer no dia a dia: acompanhar, desfazer, pausar e convidar pessoas.

Você pede ao agente e acompanha pelo painel. O painel mostra tudo, mas não edita páginas.

## Acompanhar o que os agentes fazem

**Histórico** lista cada pacote de mudanças: quem fez, quando e por quê. Abra um para ver o antes e o depois.

- **Desfazer** traz o site de volta ao que era antes da mudança. Vale para a última. Para desfazer uma antiga, peça ao agente: ele sabe conferir o que mudou depois.
- **Agendada** é uma mudança pronta, esperando a data.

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
| **Administrador** | O mesmo, mais agentes, mensagens, membros, plugins e cópias |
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

## Pedidos sobre dados pessoais

Quando alguém pedir os próprios dados, ou pedir para apagá-los, abra **Pessoas**, **Membros** e procure **Pedido sobre dados pessoais**. **Baixar os dados** gera o arquivo. **Apagar os dados** remove a conta e as mensagens, e diz se o e-mail ainda aparece em alguma página. Cópias de segurança antigas continuam com os dados até você apagá-las.

## Uma vez por mês

1. Abra **Sistema** e veja se há algo em atenção em **Situação**.
2. Faça uma [cópia de segurança](backup.md) e guarde fora da hospedagem.
3. Em **Agentes**, revogue os acessos que ninguém usa.
4. Peça ao agente: "faça um diagnóstico do site". Ele procura links quebrados, páginas sem descrição e imagens sem texto alternativo.
