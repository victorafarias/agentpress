# 0007. OAuth com a biblioteca e tokens opacos

**Situação:** aceita em 23/12/2026.

## Contexto

O plano pede `league/oauth2-server`, tokens guardados só como hash e revogação com efeito na chamada seguinte. A biblioteca, por padrão, assina tokens (JWT) com um par de chaves RSA e devolve o token de renovação como um conteúdo cifrado. Um token assinado vale até vencer, mesmo depois de revogado, a menos que se consulte o banco.

O cookie do painel é `SameSite=Strict`. Quando o aplicativo manda a pessoa para o site, o navegador não envia esse cookie.

## Decisão

- A biblioteca conduz o protocolo (código, PKCE, autenticação do aplicativo). Emitir, trocar e conferir token fica em `OAuth\Grants` e `Agents`, com o mesmo formato opaco dos tokens pessoais.
- Não há chave RSA. O código de autorização é cifrado com a chave da instalação.
- O identificador do código carrega a família de tokens que nascerá dele. Assim, usar o código duas vezes derruba a conexão, e não só a segunda tentativa.
- Reusar um token de renovação derruba a família sem tolerância, inclusive em pedidos simultâneos.
- `/oauth/authorize` só confere o pedido e abre a tela do painel a partir do próprio site. O pedido segue cifrado na URL por até uma hora. Nada é gravado antes da decisão da pessoa.
- Depois da decisão, a volta ao aplicativo é por uma página com link e atualização automática, porque a política de formulários do painel impede redirecionar para fora.
- O mesmo aplicativo, com o mesmo responsável, reaproveita o agente. A combinação proibida é conferida somando os acessos válidos dele.

## Consequências

- Cada chamada consulta o banco, como já acontecia com o token pessoal. Em troca, revogar vale na chamada seguinte.
- Um aplicativo que repete a renovação por falha de rede perde a conexão e precisa autorizar de novo.
- Aplicativo identificado por documento de metadados precisa usar PKCE sem segredo. `private_key_jwt` é recusado com explicação.
- Em subpasta não há OAuth, porque os endereços de descoberta ficam na raiz do domínio.
