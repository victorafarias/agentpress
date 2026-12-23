# Revisão de segurança 1: acesso

Feita em 23/12/2026, ao fim da fase 4. Cobre login, sessões, tokens, OAuth e painel. É uma revisão interna, feita por um agente de IA sobre o próprio código. **Não substitui um teste de invasão independente**, que o plano prevê antes da abertura.

**Resultado:** nenhuma falha alta ou crítica aberta.

## Corrigido nesta revisão

| Gravidade | Problema | Correção | Teste |
| --- | --- | --- | --- |
| Média | O login de um e-mail inexistente demorava o dobro, e isso revelava quem tem conta | O hash de comparação já vem pronto | `testUnknownAccountTakesAsLongAsAKnownOne` |
| Média | Quem errasse a senha de fora trancava o dono do site por 15 minutos | Navegador que já entrou naquela conta tem contagem própria | `testWrongPasswordsFromOutsideDoNotLockTheOwnersBrowser` |
| Média | Dois acessos do mesmo agente podiam somar código com mensagens de visitantes | A regra agora soma todos os acessos válidos do agente | `testForbiddenCombinationIsImpossibleByAnyPath` |
| Média | O agente continuava valendo depois que o responsável deixava de ser administrador | O papel do responsável é conferido a cada chamada | `testDemotedOwnerLosesTheAgents` |
| Baixa | A troca de senha não limitava tentativas da senha atual | Mesma contagem da confirmação de senha | `testChangingThePasswordInsideASessionIsAlsoLimited` |
| Baixa | Um terceiro podia encher a caixa do dono com pedidos de nova senha | Limite por conta, além do limite por origem | — |
| Baixa | Encerrar as outras sessões não ia para o histórico | Agora é registrado | — |

## O que foi conferido

| Ameaça | Defesa | Onde se prova |
| --- | --- | --- |
| Adivinhar senha ou código | Limites por conta e por origem, Argon2id, segundo fator com uso único | `PanelAccessTest` |
| Roubo de cookie | `__Host-`, `HttpOnly`, `Secure`, `SameSite=Strict`, só o hash no banco, identificador novo após o login | `PanelAccessTest` |
| Formulário enviado por outro site | Token por sessão em toda ação e conferência da origem (`Sec-Fetch-*`) | `testFormsNeedTheirToken`, `RoutesTest` |
| Script do site público agindo no painel, que fica no mesmo domínio | Painel só aceita navegação (nunca `fetch` nem quadro), COOP isola a janela, CSP sem script embutido | `testPanelRefusesFramesScriptsAndPlainHttp` |
| Rota nova sem controle de acesso | Teste reprova rota do painel sem papel mínimo, sem token ou sem confirmação de senha onde ela é exigida | `RoutesTest` |
| Vazamento do banco | Tokens, códigos e sessões só como hash; segredo do segundo fator e senha do SMTP cifrados | `testAppConnects…`, `SettingsAndMailTest` |
| Vazamento por log ou histórico | Mascaramento por valor registrado e por nome de campo | `AuditTest` |
| Código de autorização interceptado | PKCE S256 obrigatório para todos, código de 5 minutos e uso único | `testExchangeRefusesWrongVerifierAddressClientAndTarget` |
| Código ou token de renovação copiado | O segundo uso derruba a conexão inteira, mesmo com pedidos simultâneos | `testReusingARefreshToken…`, `testTwoRequestsWithTheSame…`, `testACodeWorksOnce…` |
| Retorno para endereço de terceiros | Comparação exata; porta livre só em endereço local; esquemas perigosos recusados | `testBadAuthorizationRequests…`, `testRegistrationValidates…` |
| Troca de servidor de autorização (mix-up) | Parâmetro `iss` em toda resposta | `testAppConnects…` |
| Token de outro site apresentado aqui | Token guarda o recurso para o qual vale; `resource` errado é recusado | `testExchangeRefuses…` |
| Endereço de metadados apontando para a rede interna | Só HTTPS na porta 443, IP público conferido e fixado, sem redirecionamento, 16 KB | `testMetadataAddressInsideTheNetworkIsRefused` |
| Registro em massa de aplicativos | Limite por origem e por dia, limpeza em 24 horas do que nunca foi autorizado | `testUnusedClientsDisappear…` |
| Tela de autorização enganosa | O nome vem com aviso de que não foi conferido, o domínio de destino aparece, código nunca vem marcado | `testAppConnects…`, `acesso.spec.ts` |

## Riscos aceitos

- **Nome do aplicativo é declarado por ele mesmo** no registro dinâmico. A tela avisa, mas a decisão é da pessoa.
- **Token pessoal copiado vale até ser revogado ou vencer.** Por isso o prazo padrão é de 90 dias, há restrição opcional por IP, e o uso aparece na tela do agente.
- **Quem controla os arquivos da hospedagem controla o site.** A recuperação por arquivo parte disso.
- **O limite por origem usa o IP da conexão.** Atrás de um CDN, várias pessoas dividem o mesmo IP, e o limite por conta continua valendo.
