# AgentPress: plano de implementação

Versão 1, 23 de dezembro de 2026. Executa o [plano de concepção](plano-de-concepcao.md).

São 9 fases até a versão 1.0 (fases 0 a 8) e 7 fases de evolução depois dela (9 a 15). As fases até a 1.0 estão detalhadas em tarefas. As posteriores têm objetivo, ordem e condição de início, porque os detalhes dependem do que o uso real mostrar.

## Como usar

- **Cada tarefa é um pull request.** Se não couber em um, divida antes de começar.
- **Marque a caixa só quando o critério "Pronto" for demonstrado**, por teste automatizado sempre que possível. A prova de cada uma está em [situação](situacao.md).
- **Uma fase só fecha com o portão cumprido.** O portão é uma demonstração, não uma lista de tarefas concluídas.
- **O site de referência é a "Casa Aroeira"**, uma pousada fictícia. Ele cresce a cada fase e serve de teste de ponta a ponta, sempre construído por um agente.

### Definição de pronto para toda tarefa

1. Testes passam em toda a matriz de PHP e banco.
2. Textos visíveis em português e inglês.
3. Ação que altera algo aparece na auditoria.
4. Ferramenta MCP nova tem permissão definida, esquema de entrada e saída, erro que ensina, resposta enxuta e um cenário na avaliação com agentes.
5. Decisão que muda a arquitetura vira um registro curto em `docs/decisoes/`.

### Ordem e dependências

```mermaid
flowchart LR
  F0[0. Prova técnica] --> F1[1. Fundação]
  F1 --> F2[2. Conteúdo e MCP]
  F2 --> F3[3. Aparência]
  F2 --> F4[4. Acesso]
  F3 --> F5[5. Indicadores]
  F3 --> F6[6. Pessoas]
  F4 --> F7[7. Código]
  F5 --> F7
  F6 --> F7
  F7 --> F8[8. Versão 1.0]
```

O caminho mais longo é 0, 1, 2, 3, 6, 7 e 8. As fases 4, 5 e 6 podem correr em paralelo se houver mais de uma pessoa ou agente trabalhando.

**Por que os plugins vêm depois de pessoas e indicadores.** A API de plugins é um contrato público, e mudá-la depois quebra o que outros escreveram. Ela só deve ser fechada quando os eventos de formulário, membro e meta já existirem.

### Versões

| Fase | Versão ao fechar | Uso recomendado |
| --- | --- | --- |
| 1 a 3 | 0.1 a 0.3 | Desenvolvimento |
| 4 a 6 | 0.4 a 0.6 | Alfa, em sites de teste |
| 7 | 0.7 | Beta fechado, com convidados |
| 8 | 0.9 (beta público), depois 1.0 | Produção a partir da 1.0 |

---

## Fase 0. Prova técnica

**Objetivo:** derrubar cedo os riscos que invalidariam a arquitetura. O código da sonda e do protótipo pode ser descartado.

- [x] **0.1 Repositório.** Pastas `core/`, `installer/`, `panel/`, `themes/base/`, `tests/`, `tools/`. Arquivos `LICENSE` (GPL-3.0-or-later), `README`, `CONTRIBUTING`, `SECURITY` e `AGENTS.md` com as regras do projeto para agentes de código. *Pronto:* um clone novo sobe com um comando.
- [x] **0.2 Ambiente local.** Docker Compose com Apache, nginx com PHP-FPM e OpenLiteSpeed, sobre MySQL 8.4 e MariaDB 10.11, mais captura de e-mail. Portas configuráveis, para não disputar com outros projetos. *Pronto:* a mesma página responde nos três servidores.
- [x] **0.3 Integração contínua.** Estilo, PHPStan no nível máximo, PHPUnit na matriz completa, auditoria de dependências e verificação de licenças. *Pronto:* um erro de tipo proposital reprova o pull request.
- [x] **0.4 Empacotador.** Gera o ZIP de instalação com dependências embutidas e prefixadas (PHP-Scoper) e com os arquivos de interface compilados. *Pronto:* um plugin de teste carrega outra versão do Twig sem conflito com a do núcleo.
- [x] **0.5 Servidor MCP mínimo.** `/mcp` com duas ferramentas de leitura, uma aberta e uma com token fixo, nas duas versões do protocolo. *Pronto:* a suíte de conformidade passa e um agente de linha de comando chama as duas nos três servidores.
- [x] **0.6 Sonda de hospedagem.** Um arquivo que mede e devolve um relatório JSON: versão e extensões do PHP, escrita fora da pasta pública, vazamento de arquivos, cabeçalho `Authorization`, caminhos `/.well-known/`, chamada do site a si mesmo, trabalho após a resposta, limites de tempo e memória, cron, Argon2id e bloqueio de textos com código. *Pronto:* os valores conferem com os de um servidor configurado à mão para cada caso.
- [x] **0.7 Rede de segurança em servidor real.** O teste já feito rodou em linha de comando. Repetir com OPcache ligado, em Apache, PHP-FPM e LiteSpeed, com requisições simultâneas. *Pronto:* erro fatal, `exit`, memória e laço infinito são recuperados nos três, sem colocar em quarentena um plugin saudável que só foi interrompido por outra requisição.
- [x] **0.8 Sonda na Hostinger.** Rodar 0.5 e 0.6 em um site de teste, na conta do responsável pelo projeto. Conferir também a rede de distribuição (CDN) da Hostinger ligada e desligada, o limite de arquivos do OPcache e a versão do banco. *Pronto:* relatório em `docs/hospedagens/hostinger.md`.

**Portão:** conexão MCP e sonda aprovadas nos três servidores locais libera a fase 1. A tarefa 0.8 pode terminar em paralelo, mas **a fase 1 não fecha sem ela**, porque o instalador é escrito a partir desses resultados.

**Se falhar:** se a Hostinger remover o cabeçalho de autorização ou bloquear o MCP sem alternativa, a conexão precisa ser redesenhada antes de continuar.

**O que esta fase não prova:** com um só provedor, a compatibilidade com outras hospedagens fica apoiada nos servidores locais. Ela só é confirmada na tarefa 8.5 e no beta público.

---

## Fase 1. Fundação

**Objetivo:** uma pessoa instala o sistema e entra no painel com segurança.
**Tabelas:** `ap_migrations`, `ap_settings`, `ap_jobs`, `ap_rate_limits`, `ap_users`, `ap_user_recovery_codes`, `ap_sessions`, `ap_one_time_tokens`, `ap_audit_log`.

- [x] **1.1 Núcleo.** Entrada única, contêiner de dependências compilado, configuração, erros e log com rotação. *Pronto:* um erro inesperado mostra página amigável com um código que localiza o registro no log.
- [x] **1.2 Banco e migrações.** Conexão, prefixo, ULID, transações e executor de migrações com trava. Cada fase cria só as suas tabelas. *Pronto:* reexecutar não altera nada, e a CI compara o resultado com `esquema.sql`.
- [x] **1.3 HTTP.** Rotas, cabeçalhos de segurança, proteção contra falsificação de requisição e exigência de HTTPS. *Pronto:* o painel recusa abrir em quadro, por script ou sem HTTPS.
- [x] **1.4 Idiomas.** Português e inglês, com datas e números no formato de cada um. *Pronto:* a CI reprova texto sem tradução.
- [x] **1.5 Contas e sessões.** Login, papéis, limite de tentativas e confirmação de senha para ações sensíveis. *Pronto:* trocar a senha encerra as outras sessões.
- [x] **1.6 2FA e recuperação.** TOTP, códigos de recuperação, redefinição por e-mail e por arquivo no servidor. *Pronto:* o dono recupera o acesso mesmo sem e-mail funcionando.
- [x] **1.7 Configurações e segredos.** Valores sensíveis cifrados com a chave da instalação. *Pronto:* nenhum segredo aparece em log, erro ou resposta.
- [x] **1.8 Auditoria encadeada.** Escrita serializada para que requisições simultâneas não quebrem a corrente. *Pronto:* com 50 escritas simultâneas a corrente fica íntegra, e apagar uma linha é detectado.
- [x] **1.9 Fila de tarefas.** Três gatilhos (cron, após a resposta, visita), repetição e retomada. *Pronto:* uma tarefa interrompida no meio termina sozinha, sem executar duas vezes.
- [x] **1.10 E-mail.** SMTP ou envio da hospedagem, pela fila, com teste de entrega. A fila respeita o limite da hospedagem (na Hostinger, 10 mensagens por minuto e 100 por dia sem SMTP). *Pronto:* falha de envio aparece no painel com a causa.
- [x] **1.11 Instalador, passos 1 a 6.** Idioma, servidor, banco, site, conta e privacidade, com as verificações da sonda. *Pronto:* cada falha simulada mostra a correção, e um segundo acesso ao instalador é recusado.
- [x] **1.12 Estrutura do painel.** Layout, navegação e componentes do design system, claro e escuro, com telas vazias que orientam. *Pronto:* uso completo por teclado e nenhuma falha automática de acessibilidade.
- [x] **1.13 Saída de emergência.** Arquivos `SAFE_MODE` e `PAUSE`. *Pronto:* funcionam com o banco fora do ar.

**Portão:** uma pessoa que não participou do projeto instala a partir do ZIP, só com a documentação, na Hostinger.

---

## Fase 2. Conteúdo e MCP

**Objetivo:** um agente cria, publica e desfaz conteúdo.
**Tabelas:** `ap_agents`, `ap_oauth_clients` (vazia até a fase 4, exigida por chave estrangeira), `ap_access_tokens`, `ap_idempotency_keys`, `ap_changesets`, `ap_objects`, `ap_revisions`, `ap_entries`, `ap_entry_index`, `ap_entry_search`, `ap_terms`, `ap_entry_terms`, `ap_redirects`, `ap_media`.

- [x] **2.1 Camada MCP.** Contrato próprio de ferramenta e um adaptador para o SDK. *Pronto:* a CI reprova qualquer uso do SDK fora do adaptador.
- [x] **2.2 Agentes e tokens.** Permissões, perfis, validade e lista de IPs. Passo 7 do instalador, com confirmação da primeira conexão. *Pronto:* token revogado para de funcionar na chamada seguinte.
- [x] **2.3 Esteira de chamadas.** Permissão, validação, limite, repetição segura, execução e auditoria, nessa ordem, para toda ferramenta. *Pronto:* repetir a mesma chamada com a mesma chave não duplica nada, inclusive ao mesmo tempo.
- [x] **2.4 Pacotes de mudança.** `changeset_open`, `changeset_get`, `changeset_list`, `changeset_publish`, `changeset_revert`, `changeset_discard`. *Pronto:* queda no meio da publicação não deixa nada pela metade, e dois agentes no mesmo objeto geram conflito explicado.
- [x] **2.5 Tipos de conteúdo.** `content_type_list`, `content_type_save`. Página, post e tipos próprios com campos validados. *Pronto:* mudar um tipo com conteúdo existente mostra o impacto antes de aplicar.
- [x] **2.6 Entradas e projeções.** `content_create`, `content_get`, `content_update`, `content_trash`. O endereço fica reservado desde o rascunho e é liberado se o pacote for descartado. *Pronto:* apagar e reconstruir as projeções dá o mesmo resultado.
- [x] **2.7 Blocos.** Esquema da árvore e `content_patch_blocks`. *Pronto:* operação inválida é recusada inteira, com o bloco e o campo que falharam.
- [x] **2.8 Estrutura do site.** `term_save`, `menu_save`, `redirect_save`. Trocar o endereço de uma página cria o redirecionamento. *Pronto:* sem laço nem corrente de redirecionamentos.
- [x] **2.9 Mídia.** `media_search`, `media_upload`, `media_update`. Envio por URL ou por link temporário, já que um agente não consegue escrever uma imagem na chamada. Inclui o cliente HTTP seguro, reutilizado na fase 4. *Pronto:* arquivo disfarçado de imagem é recusado, e URL que aponta para a rede interna também.
- [x] **2.10 Busca e listagem.** `content_search` com filtros por campo, ordenação e paginação. *Pronto:* 10 mil entradas filtradas dentro da meta de 500 ms.
- [x] **2.11 Site mínimo e prévia.** Blocos de texto e imagem em um modelo simples, e `changeset_preview` com link temporário. *Pronto:* a prévia mostra o pacote sem afetar o que está no ar.
- [x] **2.12 Publicação agendada.** *Pronto:* publica no horário do fuso do site e avisa se houver conflito.
- [x] **2.13 Orientação ao agente.** `site_overview` (com menus, tipos e formulários), `guide_read`, `site_diagnose`, `job_get`, `audit_query`, `settings_get`, `settings_update`. *Pronto:* um agente sem instrução prévia descobre sozinho como criar uma página.
- [x] **2.14 Painel.** Telas Conteúdo e Histórico, somente leitura. *Pronto:* cada mudança mostra quem, quando, por quê e o que mudou.
- [x] **2.15 Avaliação com agentes.** Executor de cenários com dois modelos diferentes, medindo sucesso, chamadas e tokens. *Pronto:* relatório comparável entre versões.

**Portão:** a partir de um pedido em uma frase, um agente cria a Casa Aroeira com cinco páginas e o tipo "quarto", publica, altera e desfaz. Meta: 4 de 5 execuções com sucesso em cada modelo.

---

## Fase 3. Aparência

**Objetivo:** o agente dá identidade ao site sem tocar no conteúdo.
**Tabelas:** nenhuma nova.

- [x] **3.1 Tema.** `theme_get`, `theme_update`, com medição de contraste e sugestão da cor mais próxima que passa. *Pronto:* combinação ilegível é recusada com alternativa.
- [x] **3.2 Twig restrito.** Lista fechada de recursos, limite de tempo, memória e saída. *Pronto:* uma coleção de templates maliciosos conhecidos falha sem derrubar a página.
- [x] **3.3 Componentes.** `component_list`, `component_get`, `component_save`, com CSS isolado por componente. *Pronto:* o estilo de um componente não altera outro.
- [x] **3.4 Blocos do núcleo.** Hero, texto, imagem, galeria, vídeo, colunas, cartões, listagem, perguntas frequentes, depoimentos, preços, mapa (como link), chamada e HTML livre sanitizado. Formulário e login entram na fase 6. *Pronto:* cada bloco funciona em celular, por teclado e nos dois temas de exemplo.
- [x] **3.5 Modelos.** `template_save` para página, post, listagem, busca e página não encontrada. *Pronto:* todo tipo próprio tem página de item e de lista sem configuração.
- [x] **3.6 Tema base.** Três pontos de partida oferecidos no instalador. *Pronto:* um site novo já nasce apresentável.
- [x] **3.7 SEO.** Títulos, descrições, Open Graph, dados estruturados, mapa do site, RSS e endereço canônico. *Pronto:* validação sem erro nas páginas da Casa Aroeira.
- [x] **3.8 Cache.** Página pronta em arquivo e registro de quais objetos cada página usa. *Pronto:* publicar um quarto atualiza a página dele e as listagens, e nada mais.
- [x] **3.9 Proteção da página pública.** Política de conteúdo sem script embutido e sanitização do HTML livre. *Pronto:* um agente sem permissão de código não consegue fazer um script rodar no site.
- [x] **3.10 Painel.** Tela Aparência com tema e catálogo de componentes. *Pronto:* cada componente tem prévia e lista de onde é usado.

**Portão:** o agente aplica duas identidades diferentes à Casa Aroeira, sem mudar conteúdo, e as páginas em cache cumprem a meta de 100 ms no servidor.

---

## Fase 4. Acesso

**Objetivo:** conectar e controlar agentes sem copiar token.
**Tabelas:** `ap_oauth_codes`.

- [x] **4.1 Servidor de autorização.** Código com PKCE, tokens opacos guardados como hash e renovação com troca a cada uso. *Pronto:* reusar um token de renovação antigo revoga a família inteira.
- [x] **4.2 Descoberta.** Metadados do recurso e do servidor, e pedido de permissão adicional quando faltar. *Pronto:* a suíte de conformidade passa na parte de autorização.
- [x] **4.3 Registro de clientes.** Documento de metadados e registro dinâmico, com limite e limpeza dos não usados. *Pronto:* endereço de metadados que aponta para a rede interna é recusado.
- [x] **4.4 Tela de autorização.** Permissões em linguagem comum, código desmarcado e com aviso de que alcança os outros sites da mesma conta, 2FA para liberá-lo e bloqueio da combinação com mensagens ou pessoas. *Pronto:* a combinação proibida é impossível por qualquer caminho.
- [x] **4.5 Tela Agentes.** Conexões, uso recente, criar e revogar token, **pausar todos**. *Pronto:* pausar tem efeito na chamada seguinte de todos os agentes.
- [x] **4.6 Desfazer pelo painel.** Botão na última mudança, com a mesma regra de conflito. *Pronto:* funciona com um pacote de vários objetos.
- [x] **4.7 Avisos de segurança.** E-mail para login novo, agente novo e permissão de código concedida. *Pronto:* cada aviso traz o link para revogar.
- [x] **4.8 Revisão de segurança 1.** Login, sessões, tokens, OAuth e painel. *Pronto:* nenhuma falha alta ou crítica aberta.

**Portão:** um app web conecta por OAuth em uma hospedagem real, trabalha com as permissões concedidas e perde o acesso ao ser revogado.

---

## Fase 5. Indicadores

**Objetivo:** o responsável vê o resultado do site e o efeito de cada mudança.
**Tabelas:** `ap_consents`, `ap_an_paths`, `ap_an_sessions`, `ap_an_events`, `ap_an_daily`, `ap_an_anonymous_daily`, `ap_an_vitals_daily`.

- [x] **5.1 Consentimento.** Aviso, categorias, registro, link para mudar de ideia e liberação do mapa interativo só após o aceite. *Pronto:* antes do aceite, o navegador não tem nenhum cookie de estatística.
- [x] **5.2 Coletor.** Script de até 3 KB, sem dependências, compatível com páginas em cache. *Pronto:* não altera a velocidade medida da página.
- [x] **5.3 Recebimento.** Validação, limite, descarte de robôs e limpeza de origem e campanha. *Pronto:* texto malicioso na origem não chega ao agente.
- [x] **5.4 Sessões e origem.** Regras de atribuição documentadas. *Pronto:* tabela de casos de teste para busca, rede social, campanha e acesso direto.
- [x] **5.5 Metas.** `goal_save` para página visitada, clique e evento. *Pronto:* envio de formulário e evento de plugin já têm ponto de entrada previsto.
- [x] **5.6 Resumos e descarte.** Consolidação diária que pode ser refeita, e remoção após 90 dias. *Pronto:* reprocessar um dia dá o mesmo número.
- [x] **5.7 Velocidade real.** LCP, INP, CLS e TTFB por página e dispositivo. *Pronto:* o percentil calculado confere com amostras conhecidas.
- [x] **5.8 Consulta.** `analytics_query`. Visitantes únicos não podem ser somados dia a dia, então períodos além de 90 dias mostram só sessões. *Pronto:* painel e agente devolvem o mesmo número.
- [x] **5.9 Painel.** Visão geral com o Registro, Audiência e Velocidade, conforme o protótipo. *Pronto:* todo gráfico tem tabela equivalente e uso por teclado.
- [x] **5.10 Simulador de tráfego.** Gera navegação com resultado conhecido, para testar e demonstrar. *Pronto:* roda na CI.

**Portão:** com tráfego simulado, os números do painel batem com o esperado. Com 100 mil páginas vistas no mês, o painel abre dentro da meta em hospedagem compartilhada.

---

## Fase 6. Pessoas

**Objetivo:** receber mensagens e oferecer conteúdo restrito sem vazar dados.
**Tabelas:** `ap_members`, `ap_member_groups`, `ap_member_group_members`, `ap_entry_groups`, `ap_form_submissions`.

- [x] **6.1 Formulários.** `form_save` e bloco de formulário, com proteção contra spam sem serviço externo e compatível com páginas em cache. *Pronto:* funciona sem JavaScript e registra o texto aceito.
- [x] **6.2 Caixa de entrada.** `inbox_read` com conteúdo marcado como não confiável, aviso por e-mail e prazo de guarda. *Pronto:* mensagens com instruções maliciosas entram na avaliação com agentes.
- [x] **6.3 Cadastro e login de membros.** Separados da equipe, com verificação de e-mail e bloco de login. *Pronto:* sessão de membro nunca abre o painel.
- [x] **6.4 Grupos e acesso.** `member_group_save` e restrição por grupo com prazo. *Pronto:* o acesso termina na data, sem depender de tarefa agendada.
- [x] **6.5 Conteúdo e mídia restritos.** Arquivos fora da pasta pública, entregues só após checar permissão. *Pronto:* nada restrito aparece em página, busca, RSS, mapa do site, cache, prévia ou link direto.
- [x] **6.6 Gestão de pessoas.** `member_search`, `member_save`, `user_list`, `user_invite`. *Pronto:* nenhum agente cria, promove ou altera proprietário e administrador.
- [x] **6.7 Direitos sobre os dados.** `member_export`, `member_erase`. *Pronto:* após apagar, uma busca no banco pelo e-mail não encontra nada fora do registro mínimo da própria exclusão.
- [x] **6.8 Painel.** Tela Pessoas com equipe, membros e grupos. *Pronto:* visualizador não vê dados pessoais de membros.
- [x] **6.9 Revisão de segurança 2.** Restrição de conteúdo, formulários e dados pessoais. *Pronto:* nenhuma falha alta ou crítica aberta.

**Portão:** a Casa Aroeira ganha pedido de contato e área de hóspedes. Um teste automatizado tenta ler o conteúdo restrito por todos os caminhos e falha em todos.

---

## Fase 7. Código

**Objetivo:** o agente escreve plugins PHP, e um plugin quebrado não derruba o site.
**Tabelas:** `ap_plugins`, `ap_plugin_versions`, `ap_plugin_incidents`.
**Antes de começar:** nome do produto confirmado, porque `AgentPress\` passa a fazer parte do código de terceiros. E uma conta de hospedagem de teste **sem outros sites**: nos planos Web e Cloud da Hostinger, os sites de uma conta compartilham os arquivos, então um plugin escrito por agente alcançaria todos [(fonte)](https://www.hostinger.com/support/6197555-how-to-use-the-malware-scanner-at-hostinger/).

- [x] **7.1 API de plugins.** Rotas, eventos, blocos, tarefas, configurações, tabelas próprias, metas e ferramentas MCP, com regra de compatibilidade entre versões. *Pronto:* documentação gerada do código, e a CI reprova quebra de contrato.
- [x] **7.2 Carregador.** Versões imutáveis, conferência de integridade e marca de execução. *Pronto:* arquivo alterado no disco impede o carregamento e gera incidente.
- [ ] **7.3 Leitura e escrita.** `plugin_list`, `plugin_read`, `plugin_write`. Envio em texto, sem a marca de abertura do PHP, ou por link temporário quando houver firewall. *Pronto:* funciona na Hostinger e em um servidor local com firewall de aplicação (ModSecurity com regras OWASP) ligado.
- [x] **7.4 Checagem.** `plugin_check` com sintaxe, manifesto, nomes duplicados e chamadas perigosas. *Pronto:* o relatório aponta arquivo, linha e correção.
- [x] **7.5 Migrações e cópia.** Cópia das tabelas envolvidas antes de cada migração. *Pronto:* migração que falha no meio volta ao estado anterior.
- [x] **7.6 Ensaio.** Chamada do site a si mesmo com a versão candidata. *Pronto:* quando a hospedagem bloqueia essa chamada, o agente é avisado e a observação fica mais rígida.
- [x] **7.7 Ativação e reversão.** `plugin_activate`, `plugin_deactivate`, `plugin_rollback`, 24 horas de observação e reversão automática. *Pronto:* a coleção de plugins defeituosos nunca derruba mais de uma requisição por defeito.
- [x] **7.8 Plugins dentro de pacotes.** Publicar e desfazer código junto com conteúdo. *Pronto:* se o plugin falha no ensaio, nada do pacote é publicado.
- [x] **7.9 JavaScript.** Scripts em arquivo, com origem externa declarada e categoria de consentimento. *Pronto:* script de categoria recusada não carrega.
- [x] **7.10 Ferramentas de plugins.** Permissão própria por plugin, concedida à parte. *Pronto:* plugin que falha não tira do ar as ferramentas do núcleo.
- [x] **7.11 Painel.** Tela Plugins com situação, incidentes e código. *Pronto:* a tela abre mesmo com todos os plugins quebrados.
- [x] **7.12 Plugins de referência.** Calendário de reservas e aviso para sistema externo. *Pronto:* os dois foram escritos por agente, só com a documentação.
- [x] **7.13 Revisão de segurança 3.** Código, permissões e manipulação do agente por conteúdo de terceiros. *Pronto:* o risco residual está escrito na documentação, sem suavizar.

**Portão:** a partir de um pedido em uma frase, um agente cria o plugin de reservas, ativa, recebe um defeito plantado, lê o incidente e corrige sozinho.

---

## Fase 8. Versão 1.0

**Objetivo:** pessoas desconhecidas instalam, atualizam e confiam.

- [x] **8.1 Cópia de segurança.** `backup_create` e restauração documentada. *Pronto:* um site restaurado em outra hospedagem fica idêntico.
- [x] **8.2 Publicação assinada.** Pacote com assinatura Ed25519. A CI gera o pacote, e o responsável pelo projeto confere e assina na própria máquina. Há uma chave principal e uma reserva, ambas com ele, protegidas por senha e em locais físicos diferentes. As duas chaves públicas já saem na primeira versão com atualização automática. Nenhuma chave privada entra no repositório, na CI ou no alcance de agentes de IA. *Pronto:* pacote com um byte alterado é recusado, e a troca da principal com autorização da reserva foi ensaiada em um site instalado.
- [x] **8.3 Atualização.** `system_update`, correções de segurança automáticas e volta automática em caso de falha. *Pronto:* interromper a atualização em qualquer etapa deixa o site no ar.
- [x] **8.4 Compatibilidade.** Atualização testada a partir de cada versão beta. *Pronto:* roda na CI a cada publicação.
- [ ] **8.5 Hospedagens verificadas.** Site completo na Hostinger e sonda em outros provedores, com ajuda dos participantes do beta. *Pronto:* lista pública com o que funciona e o que não funciona.
- [x] **8.6 Documentação.** Instalar, conectar, operar, criar plugins e segurança, em português e inglês. `guide_read` usa a mesma fonte. *Pronto:* os exemplos são executados na CI.
- [ ] **8.7 Acessibilidade e textos.** Revisão com leitor de tela, nos dois idiomas. *Pronto:* WCAG 2.2 AA no painel, no instalador e no tema base.
- [ ] **8.8 Beta público (0.9).** Canal de relatos e resposta a falhas. *Pronto:* as falhas graves relatadas estão corrigidas e a atualização 0.9 para 1.0 foi exercitada em sites reais.
- [ ] **8.9 Lançamento.** Site do projeto, canal de segurança e política de suporte de versões. *Pronto:* 1.0 publicada.

**Portão:** nenhuma falha grave aberta e atualização funcionando a partir do beta.

---

## Depois da 1.0

A ordem é uma recomendação. Cada fase começa quando a condição for atendida.

| Fase | Entrega | Começa quando |
| --- | --- | --- |
| **9. Painel com edição** | Pessoas editam textos e imagens, aprovam pacotes de agentes antes de publicar e usam chave de acesso (passkey) | 1.0 estável. É a continuação natural do painel de visualização. Os textos dos blocos vieram antes, pela [decisão 0022](decisoes/0022-painel-edita-textos-dos-blocos-com-campos.md) |
| **10. Importador do WordPress** | Conteúdo, mídia, autores, menus e endereços, com redirecionamentos e relatório do que não migrou | Houver pedidos de migração. É o caminho mais curto para adoção |
| **11. Idiomas e comentários** | Versões por idioma com `hreflang`, tradução feita por agente e comentários com moderação | Um site real precisar. O banco já está preparado para idiomas |
| **12. Catálogo de plugins e temas** | Publicação assinada, verificação automática, avaliações e retirada de emergência | Houver autores externos. Exige equipe para revisar e responder a abusos |
| **13. Integrações de medição** | Google Search Console, Google Analytics e exportação de dados | Os indicadores próprios estiverem consolidados |
| **14. Loja virtual** | Produtos, estoque, carrinho, pedidos e pagamento por provedores externos | A API de plugins estiver madura. Deve nascer como plugin oficial, não no núcleo |
| **15. Vários sites** | Um painel e um acesso MCP para vários sites, cada um na própria instalação | Agências pedirem. Manter instalações separadas limita o alcance de uma invasão |

---

## Trabalho contínuo

| Frente | O que fazer | Quando |
| --- | --- | --- |
| Avaliação com agentes | Rodar os cenários e comparar com a versão anterior | Ao fechar cada fase e ao mudar qualquer ferramenta |
| Dependências | Atualizar com a suíte completa, e o SDK do MCP em pull request separado | Mensal, ou na hora se for segurança |
| Protocolo MCP | Avaliar cada nova revisão e registrar a decisão | A cada revisão publicada |
| Versões de PHP | Subir o mínimo para 8.4 | Até 31/12/2027, fim das correções do 8.3 |
| Hospedagens | Repetir a sonda | A cada versão publicada |

## Decisões que dependem de você

| Decisão | Limite | Se atrasar |
| --- | --- | --- |
| Busca de marca para o nome AgentPress | Antes do lançamento | Trocar depois quebra todos os plugins já escritos |
| Conta de teste separada, sem outros sites | Início da fase 7 | Os outros sites da conta ficam ao alcance do código dos agentes |
| Como será a revisão final de segurança | Com o sistema pronto, antes de publicar a 1.0 | Nada trava até lá. As revisões 4.8, 6.9 e 7.13 continuam |

**Já decidido:** nome AgentPress, definitivo desde 26/12/2026, licença GPL-3.0-or-later, chaves de assinatura (principal e reserva) guardadas pelo responsável pelo projeto, e Hostinger como hospedagem de teste.

## Por onde começar

As tarefas 0.1, 0.2 e 0.3 não dependem de nenhuma decisão. Depois delas, 0.4 a 0.7 podem ser feitas em paralelo.
