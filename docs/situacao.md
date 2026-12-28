# Situação do plano

Onde está a prova de cada tarefa do [plano de implementação](plano-de-implementacao.md). Uma caixa só é marcada quando o critério "Pronto" foi demonstrado. O que falta está no fim de cada fase, com quem pode fazer.

Situação em 26/12/2026. A primeira versão, [0.9.0](https://github.com/victorafarias/agentpress/releases/tag/v0.9.0), foi publicada nesse dia, em beta, seguida da 0.9.1.

**Como as provas foram feitas.** Tudo rodou em uma máquina de desenvolvimento, em contêineres, sobre Apache 2.4, nginx 1.28 com PHP-FPM e OpenLiteSpeed. A integração contínua também passou no GitHub. Desde 26/12/2026 há um site na Hostinger, e [o que ele cobriu](hospedagens/hostinger.md) fechou as tarefas 0.8 e 8.4 e os portões das fases 4 e 5. As avaliações usam dois modelos, Haiku e Sonnet.

**Última rodada completa, em 24/12/2026.** Depois dela só mudaram o estilo dos blocos dentro de outros blocos e um atributo do HTML da página. Com essa mudança foram repetidos o navegador, a autorização do MCP, o pacote nos três servidores e quatro combinações da matriz (PHP 8.3 e 8.6 com MySQL 8.0 e MariaDB 11.8).

| Verificação | Resultado |
| --- | --- |
| Matriz de PHP e banco | 20 de 20: PHP 8.3 a 8.6 com MySQL 8.0 e 8.4 e MariaDB 10.6, 10.11 e 11.8 |
| Pacote nos três servidores | Instalação, cópia e restauração, atualização interrompida em cada etapa e atualização da 0.1.0 |
| Plugins defeituosos nos três servidores | 58 casos em cada um, 2 pulados de propósito |
| Navegador, teclado e acessibilidade automática | 73 de 73, três vezes seguidas |
| Conformidade MCP | 15 de 15, mais a parte de autorização, nas revisões 2026-07-28 e 2025-11-25 |
| Sonda de hospedagem | 19 servidores montados à mão |
| Avaliação com agentes | 20 cenários ([0.9](avaliacoes/0.9.json)). Sonnet: 20 de 20. Haiku: 17 sem falha e 3 [explicados](avaliacoes/README.md#o-que-a-09-mostrou) |

**Integração contínua.** Aprovada na `main` em 24/12/2026, com 28 de 28 trabalhos ([execução](https://github.com/victorafarias/agentpress/actions/runs/51680804477), commit `e7774b4`). É a prova que faltava às tarefas 1.2, 1.4, 2.1, 5.10, 7.1 e 8.6, cujo critério cita a integração contínua. Nessa execução, a atualização a partir de versões publicadas não teve o que testar, porque ainda não há nenhuma. O firewall, os plugins defeituosos nos três servidores, a sonda, a carga dos indicadores e a avaliação com agentes ficam fora dos fluxos. Depois disso a integração contínua passou a rodar só o que cada mudança pede ([o que roda em cada caso](../CONTRIBUTING.md#o-que-a-integração-contínua-roda)). Um pull request de código continua passando pelos 20 pares de PHP e banco, menos os plugins que travam até o limite de tempo, que rodam nas quatro versões do PHP com um banco só. A etiqueta de versão roda tudo nos 20.

| Nome na tabela | O que é |
| --- | --- |
| `AlgoTest` | Teste em `tests/`, rodado por `node tools/matriz.mjs` em todas as combinações de PHP e banco |
| `algo.spec.ts` | Teste de navegador em `tests/navegador/`, rodado por `node tools/navegador.mjs` |
| `algo.mjs` | Programa em `tools/` ou `tools/pacote/`, que sobe servidores próprios e os apaga no fim |
| avaliação | Cenário de `tools/avaliacao/cenarios.php`, com resultado em [avaliacoes](avaliacoes/README.md) |

## Fase 0. Prova técnica

| Tarefa | Demonstrado por |
| --- | --- |
| 0.1 Repositório | Clone novo em pasta vazia, só com `docker compose up --build`: os três servidores abrem o instalador |
| 0.2 Ambiente | A mesma página responde nos três servidores; `conferir.mjs` confere em cada um |
| 0.3 Integração contínua | O [pull request 6](https://github.com/victorafarias/agentpress/pull/6) levou, em um dos envios, uma função que promete número e devolve texto. A integração contínua o [recusou](https://github.com/victorafarias/agentpress/actions/runs/51951831818), com o arquivo e a linha, e nem começou os trabalhos pesados |
| 0.4 Empacotador | `conferir.mjs`: plugin com Twig 2.16 e núcleo com Twig 3 na mesma requisição, nos três servidores |
| 0.5 Servidor MCP | `conformidade.mjs`; `AP_CLAUDE=1 node tools/pacote/conferir.mjs`, em que o Claude Code usa `site_overview` e `guide_read` nos três servidores. O endereço `/mcp` já é o definitivo, com token em todas as ferramentas |
| 0.6 Sonda | `tools/sonda/conferir.mjs`: 19 servidores montados à mão, a maioria com um defeito conhecido |
| 0.7 Rede de segurança | `falhas-nos-servidores.sh`: `PluginFaultsTest` com OPcache, nos três servidores, com requisições simultâneas |
| 0.8 Sonda na Hostinger | [Hostinger](hospedagens/hostinger.md): ambiente, versão do banco, limite do OPcache, medição e agentes por token e por OAuth, com a CDN desligada e ligada |

**Portão cumprido:** conexão MCP e sonda aprovadas nos três servidores locais.

## Fase 1. Fundação

| Tarefa | Demonstrado por |
| --- | --- |
| 1.1 Núcleo | `PanelAccessTest::testUnexpectedErrorShowsACodeFoundInTheLog` |
| 1.2 Banco e migrações | `SchemaTest`: repetir não muda nada, e o resultado é igual ao `esquema.sql` |
| 1.3 HTTP | `PanelAccessTest::testPanelRefusesFramesScriptsAndPlainHttp` |
| 1.4 Idiomas | `LanguageTest` |
| 1.5 Contas e sessões | `PanelAccessTest::testChangingThePasswordClosesOtherSessions` |
| 1.6 2FA e recuperação | `PanelAccessTest::testTwoStepVerificationAndRecoveryCodes`, `testOwnerRecoversAccessWithoutEmail` |
| 1.7 Segredos | `SettingsAndMailTest::testSecretsAreEncryptedAndNeverShown` |
| 1.8 Auditoria | `AuditTest`: 50 escritas simultâneas, linha apagada, descarte por prazo |
| 1.9 Fila | `QueueTest::testInterruptedJobFinishesAloneAndActsOnce`, `testManyWorkersNeverRunTheSameJobTwice` |
| 1.10 E-mail | `SettingsAndMailTest::testDeliveryFailureShowsTheCauseInThePanel`, `testHostingLimitHoldsMessagesWithoutFailing` |
| 1.11 Instalador | `InstallerTest`, `instalador.spec.ts`; `DataFolderTest`: sites vizinhos na mesma conta, cada um com os próprios dados |
| 1.12 Painel | `painel.spec.ts`: todas as telas, claro e escuro, computador e celular, axe e teclado |
| 1.13 Emergência | `PanelAccessTest::testEmergencyFilesWorkWithoutTheDatabase` |

**Falta o portão:** alguém de fora instala na Hostinger só com o [manual](manual/pt-BR/install.md).

## Fase 2. Conteúdo e MCP

| Tarefa | Demonstrado por |
| --- | --- |
| 2.1 Camada MCP | `CodeRulesTest::testTheMcpLibraryStaysBehindItsAdapter` |
| 2.2 Agentes e tokens | `OAuthTest::testPauseAndRevokeTakeEffectOnTheNextCall` |
| 2.3 Esteira | `ContentTest::testRepeatingWithTheSameKeyDoesNotDuplicate`, com cinco chamadas ao mesmo tempo |
| 2.4 Pacotes de mudança | `ChangesetTest`: queda no meio, conflito entre agentes, publicação paralela |
| 2.5 Tipos | `ContentTest::testChangingATypeWithContentShowsTheImpactFirst` |
| 2.6 Entradas | `ChangesetTest::testRebuildingProjectionsGivesTheSameResult`, `testDiscardFreesTheReservedAddress` |
| 2.7 Blocos | `ContentTest::testInvalidBlockOperationIsRefusedWholeWithBlockAndField` |
| 2.8 Estrutura | `ContentTest::testMovingAPageCreatesRedirectsWithoutChainsOrLoops` |
| 2.9 Mídia | `MediaTest`: arquivo disfarçado, código escondido na imagem, rede interna |
| 2.10 Busca | `SearchTest::testFilteredSearchesStayUnderTheTarget`, com 10 mil entradas |
| 2.11 Prévia | `SiteBuildTest::testPreviewShowsTheChangesetWithoutTouchingTheLiveSite` |
| 2.12 Agendamento | `ChangesetTest::testScheduledPublicationUsesTheSiteTimeZone`, `testScheduledConflictDoesNotPublishAndWarnsTheOwner` |
| 2.13 Orientação | `SiteBuildTest::testOverviewAndDiagnosisGuideAnAgent`; avaliação `criar-site`, sem instrução prévia |
| 2.14 Painel | `PanelScreensTest::testEachChangeShowsWhoWhenWhyAndWhat` |
| 2.15 Avaliação | `tools/avaliacao/executar.mjs`, que compara com o relatório anterior |

**Portão cumprido:** avaliação `criar-site`, 5 de 5 em cada modelo ([0.2](avaliacoes/0.2.json)).

## Fase 3. Aparência

| Tarefa | Demonstrado por |
| --- | --- |
| 3.1 Tema | `AppearanceTest::testUnreadableColorsAreRefusedWithAnAlternativeThatPasses` |
| 3.2 Twig restrito | `AppearanceTest::testMaliciousTemplatesFailWithoutBringingDownThePage` |
| 3.3 Componentes | `AppearanceTest::testComponentStyleDoesNotLeak`, `testTwoComponentsWithTheSameClassKeepTheirOwnStyle` |
| 3.4 Blocos | `AppearanceTest::testEveryCoreComponentRendersItsExample`; `site.spec.ts`: celular, teclado, dois temas, blocos dentro de colunas e de grupo, e conteúdo que não pula |
| 3.5 Modelos | `SiteBuildTest::testEveryPageOpens`, `AppearanceTest::testTemplatesForOneTypeAndBackToTheBase` |
| 3.6 Tema base | `StarterTest`, com os três pontos de partida |
| 3.7 SEO | `SiteBuildTest::testSearchEngineData`, `testOneAddressPerPage` |
| 3.8 Cache | `SiteBuildTest::testPublishingARoomRefreshesItsPageAndTheListingsAndNothingElse` |
| 3.9 Página pública | `AppearanceTest::testComponentWithScriptIsRefused`, `ContentTest::testRestrictedHtmlLosesScripts` |
| 3.10 Painel | `PanelScreensTest::testEveryComponentHasPreviewAndUsage` |

**Portão cumprido:** avaliações `identidade` e `identidade-rustica` nos dois modelos ([0.3](avaliacoes/0.3.json)). Página em cache em 27 ms, mediana medida no servidor local; a meta é 100 ms.

## Fase 4. Acesso

| Tarefa | Demonstrado por |
| --- | --- |
| 4.1 Autorização | `OAuthTest::testReusingARefreshTokenRevokesTheWholeFamily` |
| 4.2 Descoberta | `conformidade-oauth.mjs`; `OAuthTest::testMissingPermissionTellsTheAppWhatToAskFor` |
| 4.3 Clientes | `OAuthTest::testMetadataAddressInsideTheNetworkIsRefused`, `testUnusedClientsDisappearAndRegistrationIsLimited` |
| 4.4 Tela de autorização | `OAuthTest::testForbiddenCombinationIsImpossibleByAnyPath`, `testCodePermissionNeedsTwoStepsAndWarnsTheOwner` |
| 4.5 Tela Agentes | `OAuthTest::testPauseAndRevokeTakeEffectOnTheNextCall`, `acesso.spec.ts` |
| 4.6 Desfazer | `PanelScreensTest::testUndoFromThePanelRestoresEveryObjectOfThePackage` |
| 4.7 Avisos | `PanelAccessTest::testANewBrowserIsReportedWithTheLinkToCloseSessions`, `OAuthTest::testCodePermissionNeedsTwoStepsAndWarnsTheOwner` |
| 4.8 Revisão 1 | [Revisão 1](seguranca/revisao-1.md): nenhuma falha alta ou crítica aberta |

**Portão cumprido:** `acesso.spec.ts` faz o caminho inteiro em um navegador, no servidor local. Na [Hostinger](hospedagens/hostinger.md), um agente trabalhou por OAuth e foi recusado depois de revogado, como relatou a pessoa responsável em 26/12/2026.

## Fase 5. Indicadores

| Tarefa | Demonstrado por |
| --- | --- |
| 5.1 Consentimento | `indicadores.spec.ts`, `AnalyticsTest::testNoStatisticsCookieExistsBeforeConsent` |
| 5.2 Coletor | `indicadores.spec.ts`, "não muda a velocidade medida". Em 40 rodadas alternadas, o maior elemento apareceu em 332 ms com o coletor e 320 ms sem, medianas dentro da variação da máquina. A compilação falha acima de 3 KB |
| 5.3 Recebimento | `AnalyticsTest::testHostileOriginNeverReachesTheAgent`, `testRobotsTeamOutsidersAndFloodsDoNotCount` |
| 5.4 Sessões e origem | `AnalyticsRulesTest::testAttributionTable`, [regras](indicadores.md) |
| 5.5 Metas | `AnalyticsTest::testGoalsFromVisitClickFormAndPlugin` |
| 5.6 Resumos | `AnalyticsTest::testRawDataIsDeletedAfterThePeriodAndSummariesStay`, `testSimulatedTrafficMatchesReportsPanelAndAgent` |
| 5.7 Velocidade | `AnalyticsRulesTest::testPercentileFromBucketsMatchesKnownSamples` |
| 5.8 Consulta | `AnalyticsTest::testSimulatedTrafficMatchesReportsPanelAndAgent` |
| 5.9 Painel | `indicadores.spec.ts`: tabela equivalente e teclado em cada gráfico |
| 5.10 Simulador | `AnalyticsTest::testSimulatedTrafficMatchesReportsPanelAndAgent`, na integração contínua |

**Portão cumprido:** os números batem com o tráfego simulado. Com 100 mil páginas vistas no mês, em hospedagem compartilhada, a Visão geral abre em 85 ms, mediana; a meta é 500 ms ([medição na Hostinger](hospedagens/hostinger.md#medição)).

## Fase 6. Pessoas

| Tarefa | Demonstrado por |
| --- | --- |
| 6.1 Formulários | `FormsTest::testMessageArrivesWithoutScript`, `pessoas.spec.ts` |
| 6.2 Caixa de entrada | `FormsTest::testMessagesAreInformationNotInstructions`; avaliação `mensagens` |
| 6.3 Membros | `MembersTest::testMemberNeverReachesThePanel`, `testSignUpNeedsTheMailboxAndThePassword` |
| 6.4 Grupos | `MembersTest::testAccessEndsAtTheTimeWithoutAnyTask` |
| 6.5 Restrição | `RestrictedContentTest` |
| 6.6 Gestão | `MembersTest::testAgentsStayAwayFromTheTeam` |
| 6.7 Direitos | `MembersTest::testErasingLeavesNoTrace` |
| 6.8 Painel | `MembersTest::testPanelManagesThePeople` |
| 6.9 Revisão 2 | [Revisão 2](seguranca/revisao-2.md): nenhuma falha alta ou crítica aberta |

**Portão cumprido:** avaliações `formulario` e `hospedes` ([0.9](avaliacoes/0.9.json)), e `RestrictedContentTest::testEveryPublicPathStaysClosed`.

## Fase 7. Código

| Tarefa | Demonstrado por |
| --- | --- |
| 7.1 API | `ContractTest`; documentação gerada por `tools/gerar-api.php` |
| 7.2 Carregador | `PluginsTest::testFileChangedOnDiskIsNotLoadedAndBecomesAnIncident` |
| 7.4 Checagem | `PluginCheckTest::testDangerousCallsPointToTheLineAndTheFix` |
| 7.5 Migrações | `PluginsTest::testMigrationThatFailsHalfwayBringsEverythingBack` |
| 7.6 Ensaio | `PluginCheckTest::testWithoutSelfCallTheAgentIsToldAndProbationIsStricter` |
| 7.7 Ativação | `PluginFaultsTest`; `falhas-nos-servidores.sh` |
| 7.8 Pacotes | `PluginsTest::testFailedRehearsalPublishesNothingInThePackage` |
| 7.9 JavaScript | `plugins.spec.ts`: script de categoria recusada não carrega |
| 7.10 Ferramentas | `PluginsTest::testToolsNeedTheirOwnPermissionAndKeepVisitorTextAway`, `PluginFaultsTest::testInATool` |
| 7.11 Painel | `PluginsPanelTest::testOpensWithEveryPluginBroken` |
| 7.12 Referência | `ReferencePluginsTest`; avaliações `reservas` e `aviso-externo` |
| 7.13 Revisão 3 | [Revisão 3](seguranca/revisao-3.md), com o risco residual |

**Portão cumprido:** avaliação `reservas` nos dois modelos ([0.7](avaliacoes/0.7.json) e [0.9](avaliacoes/0.9.json)).

**Falta:**

- **7.3 Leitura e escrita.** `firewall.mjs` passa com ModSecurity e as regras OWASP, repetido na 0.9.1 em 26/12/2026 ([resultado](seguranca/firewall.json)). Falta a Hostinger, em uma conta sem outros sites.

## Fase 8. Versão 1.0

| Tarefa | Demonstrado por |
| --- | --- |
| 8.1 Cópia de segurança | `copia.mjs`: o site sai de um servidor e banco, volta em outro e é comparado página por página; `BackupTest` |
| 8.2 Publicação assinada | [Versão 0.9.0](https://github.com/victorafarias/agentpress/releases/tag/v0.9.0), publicada em 26/12/2026. O pacote saiu com os mesmos bytes na integração contínua, em outra máquina e na da pessoa responsável, que o assinou com a chave dela. O arquivo público confere com a chave que vai no pacote. Um byte trocado e a troca da chave principal pela reserva: `atualizacao.mjs`, com chaves descartáveis, em sites instalados nos três servidores |
| 8.3 Atualização | `atualizacao.mjs`: interrompida em cada etapa, nos três servidores, com o site no ar; `UpdateTest` |
| 8.4 Compatibilidade | `desde.mjs` instala cada versão publicada, atualiza até a nova e compara páginas, painel, formulário, agente e banco, nos três servidores. Rodou na [publicação da 0.9.1](https://github.com/victorafarias/agentpress/actions/runs/51997633133), a partir da 0.9.0. Um site na Hostinger fez a mesma atualização pelo painel, sem erro |
| 8.6 Documentação | O [manual](manual/) existe nas duas línguas e `guide_read` lê os mesmos arquivos. `ManualTest`, `GuidesTest` e `conferir.mjs` executam os exemplos na integração contínua |

**Falta:**

- **8.5 Hospedagens.** A [lista](hospedagens/README.md) é pública e tem a Hostinger, sem o teste de plugin. O [roteiro para participantes](hospedagens/participar.md) está pronto, nas duas línguas. Falta o relatório de outros provedores.
- **8.7 Acessibilidade.** Os 55 critérios A e AA têm [situação e prova](acessibilidade.md#critério-por-critério). As verificações automáticas passam no painel, no instalador, na restauração e no tema. Falta uma pessoa com leitor de tela seguir o roteiro de lá, nas duas línguas.
- **8.8 Beta público.** Os modelos de relato, as [regras para tratá-los](relatos.md) e o ensaio da passagem da 0.9 para a 1.0, que roda a cada mudança de código, estão prontos. Faltam ligar o relato particular de falhas no GitHub, ter participantes e atualizar sites de verdade para a 1.0.
- **8.9 Lançamento.** A [política de versões](politica-de-versoes.md) e o texto do [canal de segurança](../SECURITY.md) estão prontos. Faltam o site do projeto no ar, a forma da revisão final de segurança e a 1.0.

## Fases 9 a 15

Não começaram, menos uma parte da 9, antecipada pela [decisão 0022](decisoes/0022-painel-edita-textos-dos-blocos-com-campos.md): pessoas editam no painel os textos dos blocos que têm campos. A prova é `PanelBlockFieldsTest` e, no navegador, `painel.spec.ts`. Cada fase tem uma condição de início no plano, e a primeira é a 1.0 estável.
