# Como contribuir

1. Escolha uma tarefa do [plano de implementação](docs/plano-de-implementacao.md). Cada tarefa é um pull request.
2. Suba o ambiente com `docker compose up --build`.
3. Rode as verificações antes de enviar:

```sh
tools/verificar.sh          # estilo, tipos, testes, idiomas e licenças
npm run types && npm run build
```

Conforme o que você mudou, rode também:

| Mudou | Rode |
| --- | --- |
| SQL ou algo que depende da versão do PHP | `node tools/matriz.mjs`: a suíte em todas as combinações de PHP e banco, uns 45 minutos |
| Tela, tema ou bloco | `node tools/navegador.mjs`: navegador, teclado e acessibilidade |
| Ferramenta MCP ou guia | `node tools/avaliacao/executar.mjs`: agentes de verdade, com a sua conta do Claude Code |
| Dependência, instalador ou `.htaccess` | `tools/empacotar.sh` e `node tools/pacote/conferir.mjs build/agentpress-<versão>.zip` |
| Cópia de segurança ou atualização | `copia.mjs`, `atualizacao.mjs` e `desde.mjs`, em `tools/pacote/` |
| Sonda de hospedagem | `node tools/sonda/conferir.mjs` |
| Carregador de plugins | `tools/falhas-nos-servidores.sh` |

### O que a integração contínua roda

Os minutos do GitHub são cobrados por trabalho, então cada mudança roda só o que ainda falta provar. Quem decide é `tools/escopo.sh`, e na dúvida ele escolhe tudo.

| Situação | Roda |
| --- | --- |
| Código, em um pull request | Tudo: os 20 pares de PHP e banco, navegador e pacote. Os plugins que travam até o limite de tempo rodam em todas as versões do PHP, com um banco só |
| Só `docs/manual` | Estilo e tipos, a suíte em um par de PHP e banco, e o pacote, que executa os exemplos |
| Só documentação que nenhum teste lê | Estilo, tipos, dependências e licenças |
| `main`, depois do merge | Nada de novo, se ela ficou idêntica ao pull request que passou. Se o ramo estava atrasado ou a CI dele não terminou bem, tudo |
| Etiqueta de versão ou pedido à mão (Actions, CI, Run workflow) | Tudo, sem exceção |

Se erro de estilo ou de tipo aparece no primeiro trabalho, os outros nem começam. Criou uma pasta de documentação que nenhum teste lê? Acrescente-a à lista de `tools/escopo.sh`; sem isso, ela roda tudo.

As quatro versões do PHP rodam juntas na mesma máquina. Teste que mede tempo leva `#[Group('relogio')]`, para rodar sem nada ao lado.

Uma tarefa está pronta quando:

- os testes passam em toda a matriz de PHP e banco;
- os textos visíveis existem em português e inglês;
- a ação que altera algo aparece na auditoria;
- a ferramenta MCP nova tem permissão, esquema de entrada, erro que ensina, resposta enxuta e um cenário na avaliação com agentes;
- a decisão que muda a arquitetura virou um registro em `docs/decisoes/`.

As regras de código estão em [AGENTS.md](AGENTS.md) e valem para pessoas e agentes. Ao contribuir, você concorda em licenciar o trabalho sob a GPL-3.0-or-later.
