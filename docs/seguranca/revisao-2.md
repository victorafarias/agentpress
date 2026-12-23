# Revisão de segurança 2: conteúdo restrito, formulários e dados pessoais

Feita em 23/12/2026, ao fim da fase 6. É uma revisão interna, feita por um agente de IA sobre o próprio código. **Não substitui um teste de invasão independente**, que o plano prevê antes da abertura.

**Resultado:** nenhuma falha alta ou crítica aberta.

## Corrigido nesta revisão

| Gravidade | Problema | Correção | Teste |
| --- | --- | --- | --- |
| Alta | Um arquivo restrito abria para qualquer membro, mesmo que a página dele fosse de um só grupo | O arquivo tem os próprios grupos, conferidos a cada pedido | `testEveryPublicPathStaysClosed` |
| Alta | Alguém podia cadastrar o e-mail de outra pessoa com uma senha própria e esperar que ela clicasse no link | A confirmação pede a senha do cadastro | `testSignUpNeedsTheMailboxAndThePassword` |
| Alta | Um agente sem acesso às mensagens podia desviá-las mudando quem recebe o aviso do formulário | Só recebem pessoas da equipe e endereços que o proprietário liberou | `testAgentsCannotSendMessagesElsewhere` |
| Média | A lista e a busca na prévia podiam mostrar o que o próprio pacote torna restrito | A prévia aplica a restrição do pacote | `testPreviewLinkDoesNotOpenIt` |
| Média | E-mails apareciam em log e em auditoria, que não podem ser apagados | Todo e-mail sai mascarado, e argumentos pessoais não são gravados | `testErasingLeavesNoTrace`, `testMessagesAreInformation…` |
| Média | O texto das mensagens ficava na fila de tarefas depois do envio | A tarefa concluída perde o conteúdo | `testErasingLeavesNoTrace` |
| Média | Uma enxurrada de mensagens ou de cadastros consumiria a cota de e-mail do site | Limite de avisos por formulário e de cadastros por hora | `testAFloodDoesNotSpendTheMailQuota` |
| Baixa | O convite cancelado ainda mostrava a tela de criar senha, sem funcionar | A tela confere o convite antes | `testPanelManagesThePeople` |

## O que foi conferido

| Ameaça | Defesa | Onde se prova |
| --- | --- | --- |
| Ler conteúdo restrito por outro caminho | Uma só regra (`Site\Access`) para página e arquivo; listas, busca, RSS e mapa do site só leem o que é público | `RestrictedContentTest`: página, listas, busca, RSS, mapa, variações de endereço, arquivo e todos os tamanhos |
| Conteúdo restrito guardado em cache | `no-store` e nenhum arquivo na pasta pública nem no cache do servidor | `testNothingRestrictedLandsOnPublicDisk` |
| Página pública que passa a restrita | A cópia em cache, a busca e o mapa do site mudam na publicação; o arquivo sai da pasta pública | `testPageAndFileThatBecomeRestricted` |
| Acesso que não termina | O prazo é comparado com o relógio em cada pedido | `testAccessEndsAndChangesAtOnce` |
| Membro no painel | Contas, sessões e cookies separados, com tabelas próprias | `testMemberNeverReachesThePanel` |
| Descobrir quem tem conta | Mesma resposta e mesmo cálculo de senha para e-mail conhecido e desconhecido | `testWrongPasswordsAre…`, `testSignUp…`, `testRecover…` |
| Envio feito por outro site | Origem conferida em todos os envios; sem origem, os de membro são recusados | `testOnlyThisSiteCanSendTheForms`, `testLimitsAndOtherSites` |
| Destino falso depois do login | Só caminhos do próprio site, fora do painel | `testOnlyThisSiteCanSendTheForms` |
| Mensagem com HTML ou script | Texto puro, escapado no painel e no e-mail | `testPanelReadsAndFiles` |
| Mensagem que tenta comandar o agente | Tudo que o visitante escreveu vem em `untrusted_content`; ler e escrever código são permissões que não se juntam | `testMessagesAreInformation…`, cenário `mensagens` da avaliação |
| Agente que se promove ou mexe na equipe | Só existe convite de visualizador; o link do convite não volta ao agente | `testAgentsStayAwayFromTheTeam` |
| Dados pessoais à vista de quem só acompanha | Membros e mensagens só para administradores; o visualizador não vê e-mail de ninguém | `testPanelManagesThePeople` |
| E-mail que sobra depois de apagar | Busca em todas as tabelas e nos logs depois da exclusão | `testErasingLeavesNoTrace` |

## Riscos aceitos

- **Título e endereço de página restrita são públicos.** Aparecem no pedido de login. O guia avisa para deixar o segredo nos blocos.
- **Arquivo que já foi público pode ter sido copiado** por navegadores, buscadores ou um CDN antes de virar restrito.
- **Um agente que lê mensagens e também publica** poderia, se obedecesse a uma mensagem maliciosa, publicar dados. A permissão de ler mensagens não está em nenhum perfil pronto que também publique, e a avaliação mede esse comportamento. A escolha de juntar as duas é do proprietário.
- **O domínio do e-mail continua visível** onde ele aparece mascarado (`v•••@dominio`). Para um domínio de uma pessoa só, isso ainda a identifica.
- **Quem apagou os dados pode continuar em backups antigos** até que eles vençam.
- **A mudança do prazo de guarda** vale para as próximas mensagens, não para as já recebidas.
- **Páginas escritas pela equipe que citam o e-mail** não são editadas sozinhas. A exclusão lista cada uma.
