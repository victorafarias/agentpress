# 0022. O painel edita os textos dos blocos que têm campos

**Situação:** proposta e aceita em 28/12/2026. A etapa 1 está pronta. As etapas 2 e 3 esperam uma nova decisão de começar. Substitui o item 1 da [decisão 0016](0016-painel-que-ajusta-e-estilos-em-lista-fechada.md) e antecipa uma parte da fase 9 do [plano](../plano-de-implementacao.md).

**Contexto.** Quem administrava o site não conseguia corrigir um preço ou uma frase sem o agente. Faltava pouco: o painel já montava formulários a partir do esquema do componente, gravava pelo mesmo serviço das ferramentas, publicava na hora e desfazia. Só que oito componentes do núcleo passavam por esse caminho, por uma lista escrita em `AdjustFields`. Nos outros, inclusive os `site/…` e os de plugins, a tela mostrava a aparência e poucos detalhes. Um site migrado sentia mais, porque quase tudo nele é componente próprio.

**Decisão.**

1. O painel edita os campos de qualquer componente, do núcleo, do site ou de plugin. A lista fechada passa a dizer o que fica de fora: HTML livre, identificadores internos (`handle`) e objetos sem campos declarados, como os filtros de `core/listing`. A tela diz o que não mostra, e isso é gravado como estava.
2. Um componente sem campos continua sem edição. A tela explica que o texto está no código dele e que é preciso pedir ao agente para criar os campos.
3. O nome de cada campo vem das traduções, no núcleo, e de `title` no esquema, nos demais. Sem `title`, vale o nome do campo, e `plugin_check` e `component_save` avisam, sem recusar. O painel lê só `component.json`: continua sem executar código de plugin.
4. Abrir e salvar sem mexer não muda nada, em nenhum nível. Um campo que ainda usa o `default` do esquema mostra esse valor, e apagar o texto o deixa vazio, em vez de trazer o padrão de volta.
5. Só administradores e proprietários editam, como nos outros ajustes. Salvar publica na hora, com **Desfazer** no histórico. Conteúdo em preparo por um agente continua fora da tela.
6. Se um pacote aberto ou agendado mexe na mesma página, a tela avisa antes. Publicar pela tela faz esse pacote ser recusado depois, e um agendado deixa de sair na hora marcada.
7. O erro diz qual campo está errado e por quê, inclusive quando ele está em outro bloco: gravar um bloco confere a página inteira.

**O que o código anterior faria se a lista só fosse aberta.** Conferido em 28/12/2026, antes da mudança, chamando fora do painel as funções de `AdjustFields` e de `DirectChange` que tratam cada caso:

| Situação | Resultado antes |
| --- | --- |
| Salvar um plano de `core/pricing` sem mexer | O botão do plano some, porque um objeto dentro de um item não é lido |
| Campo de texto que só tem `default` | Aparece vazio, embora o site mostre o texto |
| Texto com link, título ou lista | Aparece como HTML |
| Texto maior que o limite | A mensagem fala de campo obrigatório ou, em um campo chamado `text`, de contraste com o fundo. Já acontece em `core/redirect` |

**Etapas.**

| Etapa | Entrega | Pronto quando |
| --- | --- | --- |
| 1 | Textos, números, escolhas, links, botões, imagens e itens de lista em todos os componentes, com as regras 1 a 7. Para acrescentar um item há linhas em branco, como hoje | Uma pessoa troca uma frase, um preço e uma resposta do FAQ em um componente de plugin e desfaz. Um teste abre e salva todos os componentes do núcleo e um de plugin, e nada muda |
| 2 | Título e descrição da página, e os campos dos tipos de conteúdo | Um preço guardado em um tipo muda pela tela e aparece em todas as páginas que o leem |
| 3 | Botões para pôr, tirar e reordenar itens, e um editor para negrito, título, lista e link | Tudo se faz só com o teclado. O que o editor não conhece, como uma tabela, não se perde |

Na etapa 1, texto com formatação ainda aparece como HTML. É aceitável para preços, chamadas e FAQ, e ruim para páginas longas, como as de termos.

**Como a etapa 1 ficou.** Os campos dos blocos têm classe própria, `BlockFields`, e o que é editável é uma regra do núcleo, `ComponentCheck::editable`, a mesma dos avisos ao agente. Um campo só é gravado quando o que chegou é diferente do que a tela mostrou: é isso que garante a regra 4. Três escolhas surgiram na implementação:

- O PHP corta em silêncio um formulário com mais de 1.000 campos, e o que faltasse pareceria apagado. A tela confere se ele chegou inteiro e, se não, não grava nada.
- Um item em que só um ícone ou uma opção foi escolhido, sem texto nem imagem, conta como linha em branco.
- Um botão que é um `default` do esquema e tem campos obrigatórios não pode ser apagado pela tela: ela diz qual campo falta.

**Quando.** Recomendo a etapa 1 antes da 1.0 e antes do roteiro com leitor de tela (tarefa 8.7), para que as telas novas entrem nele e ele não precise ser repetido. As etapas 2 e 3 podem vir depois. Aprovar pacotes antes de publicar e chaves de acesso continuam na fase 9.

**Alternativas descartadas.**

- *Esperar a fase 9 inteira.* Prende uma necessidade de agora, quase pronta, a duas que ainda não começaram.
- *Clicar no texto e editar na própria página.* É mais agradável, mas exige que um script nas páginas do site grave no painel. O painel recusa isso de propósito, porque nessas páginas também rodam scripts de plugins e de outras empresas.
- *Cada plugin dizer o que é editável.* Todo plugin existente ficaria fechado até ganhar uma versão nova, e o esquema já diz o bastante.

**Custo.** São cerca de 30 nomes de campo novos em cada língua. O esquema de um plugin passa a ser também uma tela, e quem o escreve precisa pensar nisso. Pessoa e agente vão disputar a mesma página com mais frequência. Um texto mais longo pode desarrumar um bloco com desenho próprio, e só `maxLength` no esquema evita isso.

**O que mudou com ela.** A decisão 0016, o plano de concepção e a fase 9 ganharam a nota da troca. O manual de uso e os guias `components` e `plugins` mudaram nas duas línguas. `PanelAdjustTest`, que garantia que o texto fica com o agente, deixou de fazê-lo, e `PanelBlockFieldsTest` garante as regras de 1 a 7.
