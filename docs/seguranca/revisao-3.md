# Revisão de segurança 3: código, permissões e manipulação do agente

Feita em 24/12/2026, ao fim da fase 7. É uma revisão interna, feita por um agente de IA sobre o próprio código. **Não substitui um teste de invasão independente**, que o plano prevê antes da abertura.

**Resultado:** nenhuma falha alta ou crítica aberta no que o sistema promete. O que ele não promete está escrito a seguir, porque é o ponto mais importante desta revisão.

## O risco que fica, sem suavizar

**Quem tem a permissão `code:write` controla o servidor.** Não é força de expressão. O código de um plugin roda no mesmo processo do sistema, com o mesmo usuário e o mesmo banco. Ele pode:

- ler a senha do banco, as chaves de e-mail e qualquer segredo guardado por qualquer plugin;
- ler, mudar e apagar dados de membros, mensagens e equipe;
- criar um administrador, ou agir como um;
- mudar arquivos do próprio sistema, inclusive a auditoria, os backups e as checagens descritas aqui;
- alcançar outros sites da mesma conta de hospedagem, quando a hospedagem não os separa.

**Nada do que vem abaixo impede isso de quem age de má-fé.** A checagem lê o código e recusa o que é perigoso ou descuidado, mas existe mais de um jeito de escrever PHP que ela não reconhece. O ensaio, a observação e a reversão protegem contra erro. A lista de domínios e a de tabelas servem para revisar e para apanhar enganos.

A defesa de verdade é não deixar a permissão cair na mão errada:

- ela vem desmarcada em toda parte, e só vale se quem responde pelo agente usa verificação em duas etapas;
- conceder pede senha e código na hora;
- o mesmo acesso não junta `code:write` com ler mensagens nem com cuidar de pessoas;
- cada ativação avisa o responsável por e-mail;
- `SAFE_MODE` e `PAUSE`, dois arquivos vazios criados por FTP, desligam os plugins e os agentes mesmo com o painel fora do ar.

**O que recomendamos ao responsável:** deixar o site que libera código em uma conta de hospedagem só dele, conceder `code:write` por prazo curto e tirar quando o trabalho acabar.

## Corrigido nesta revisão

| Gravidade | Problema | Correção | Teste |
| --- | --- | --- | --- |
| Alta | Uma rota de plugin podia trocar a política de conteúdo da própria página. Como a página fica no endereço do painel, um texto de visitante mal escapado ali viraria script com alcance do painel | Cabeçalhos de segurança e de cookie são do sistema e não podem ser trocados | `testPluginsStayOutOfTheTablesAndHeadersOfTheSystem` |
| Média | O ensaio roda sobre cópias das tabelas de verdade, e o resultado levava texto de visitantes ao agente que escreve código, sem aviso | Todo passo do ensaio vem em `untrusted_content` | `testWriteChecksAndActivateRehearses` |
| Média | As anotações do ensaio mostravam os cabeçalhos das chamadas externas, que levam chaves | Segredos saem como `[oculto]` | `testHandlersThatNobodyCouldCallAreFound…` |
| Média | SQL de plugin que citava uma tabela do sistema pelo nome completo funcionava, e lia dados pessoais sem ninguém notar | Só as tabelas do plugin, entre chaves, passam | `testPluginsStayOutOfTheTablesAndHeadersOfTheSystem` |
| Baixa | A checagem não via nome de função montado na hora nem passado como texto | Os dois são recusados | `testDangerousCallsPointToTheLineAndTheFix` |
| Baixa | 73 conferências de texto aceitavam uma quebra de linha no fim, como `"/caminho\n"` | Todas vão até o fim de verdade, e um teste reprova a próxima | `testChecksReachTheRealEndOfTheText` |
| Baixa | Um manipulador que ninguém conseguiria chamar só falhava quando o evento acontecia | O ensaio confere todos ao carregar | `testHandlersThatNobodyCouldCallAreFound…` |

## O que foi conferido

| Ameaça | Defesa | Onde se prova |
| --- | --- | --- |
| Plugin que derruba o site | Vigia que troca a versão na mesma requisição, ou na seguinte quando o processo morre em silêncio | `PluginFaultsTest`: 57 casos no servidor do PHP, no Apache, no nginx com FPM e no LiteSpeed |
| Plugin que tranca o responsável do lado de fora | O painel não carrega plugins nem roda tarefas deles | `testOpensWithEveryPluginBroken` |
| Plugin quebrado que deixa o agente sem ferramentas para consertar | As ferramentas do núcleo não dependem dos plugins | `testInATool`, `testWhileLoading` |
| Arquivo de plugin mudado no disco | Cada versão guarda o resumo de cada arquivo; se um não confere, ela não carrega e vira incidente | `testFileChangedOnDiskIsNotLoadedAndBecomesAnIncident` |
| Checagem que deixa passar | 35 trechos perigosos, com arquivo, linha e correção | `PluginCheckTest` |
| Migração que estraga dados | Só mexe nas tabelas do plugin, com cópia antes | `testMigrationsOnlyTouchTheirOwnTables`, `testMigrationThatFailsHalfway…` |
| Ferramenta de plugin que chega a quem não devia | Permissão própria, concedida por pessoa, plugin a plugin. Quem escreve código não usa ferramenta que devolve texto de visitante | `testToolsNeedTheirOwnPermission…`, `testToolsArePermittedOnePluginAtATime` |
| Visitante que escreve instruções para o agente | Mensagens de erro, endereços e passos de ensaio saem em `untrusted_content` | `testShowsIncidentsAndCodeAsText`, cenário `mensagens` da avaliação |
| Plugin que chama a rede interna | Só HTTPS, só domínios declarados, nunca endereço privado, sem redirecionamento | `testDangerousCalls…`, testes de `SafeHttp` |
| Formulário de plugin enviado por outro site | Origem conferida; a exceção precisa ser pedida rota a rota | `testLivePluginAnswersRoutesAndBlocks` |
| Plugin que lê a sessão de quem visita | O cookie não chega ao plugin; de quem entrou como membro, ele recebe nome, e-mail e grupos | `testLivePluginAnswersRoutesAndBlocks` |
| Script de rastreio sem aceite | Categoria declarada; só carrega depois do aceite, e a política de conteúdo bloqueia o que não foi declarado | `plugins.spec.ts` |
| Segredo de plugin à vista | Cifrado no banco; nem o painel nem o agente leem de volta | `testSettingsKeepSecretsUnreadable` |
| .zip com caminho para fora da pasta, ou que explode ao abrir | Caminhos, quantidade e tamanho conferidos antes de abrir; o link vale uma vez, por 30 minutos | `testZipUploadIsAnotherWayIn` |
| Dados pessoais que ficam nas tabelas do plugin | O plugin recebe o aviso de exclusão, e a busca de `member_erase` inclui as tabelas dele | `testPersonalDataInPluginTables` |

## Firewall da hospedagem

`node tools/firewall.mjs` sobe um site atrás do ModSecurity com as regras da OWASP. O resultado está em [firewall.json](firewall.json):

| | Nível 1 (o comum) | Nível 2 |
| --- | --- | --- |
| Ler, abrir pacote | passa | passa |
| Página com HTML | passa | recusada |
| Componente com template e CSS | passa | recusado |
| Código PHP em texto, com ou sem a marca de abertura | **recusado** | **recusado** |
| Código PHP pelo link temporário | passa | passa |
| Mudança pequena com `edits` | passa | passa |

Tirar a marca de abertura do PHP não basta: as regras reconhecem nomes de função e trechos de SQL. O caminho que funciona sempre é o link temporário. Um agente que não consegue enviar arquivos precisa que o responsável libere o endereço `/mcp` no firewall. A regra está em [firewall-excecao.conf](../../tools/firewall-excecao.conf), e com ela tudo passou no nível 2. O AgentPress confere cada chamada nesse endereço: token, permissão, formato e limite.

**Falta testar em uma hospedagem de verdade.** Cada uma tem as próprias regras.

## Riscos aceitos

- **Uma falha pode atingir mais de uma pessoa** se elas estiverem na página no mesmo instante. A troca de versão acontece na primeira que falha; as que já estavam em andamento podem falhar também.
- **O LiteSpeed repete sozinho uma requisição cujo processo morreu.** Um envio que grava e morre pode gravar duas vezes. Vale para qualquer PHP nesse servidor.
- **O ensaio não encontra tudo.** Ele cobre as páginas mais vistas, os blocos, as rotas simples e o que o plugin declara em `rehearse`. Um defeito fora disso aparece no ar, durante a observação.
- **Quando a hospedagem não deixa o site chamar a si mesmo**, não há ensaio. A observação sobe para 72 horas, e até um aviso do PHP faz voltar.
- **O tempo do ensaio é o do relógio.** Em um servidor muito lento, um plugin bom pode ser recusado. Tentar de novo resolve.
- **O agente que escreve código vê, no ensaio, dados que visitantes deixaram nas tabelas do plugin.** O texto vem marcado, mas vem.
- **Um plugin desligado por mais de dois dias perde avisos de exclusão de dados.** `member_erase` ainda procura o e-mail nas tabelas dele e mostra onde achou.
- **A descrição de uma ferramenta de plugin é lida por outros agentes.** Um plugin mal-intencionado poderia tentar instruí-los por ali. A permissão é dada por uma pessoa, e a tela do plugin mostra a descrição de cada ferramenta.
