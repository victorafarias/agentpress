# Como contribuir

1. Escolha uma tarefa do [plano de implementação](docs/plano-de-implementacao.md). Cada tarefa é um pull request.
2. Suba o ambiente com `docker compose up --build`.
3. Rode as verificações antes de enviar:

```sh
tools/verificar.sh          # estilo, tipos, testes, idiomas e licenças
npm run types && npm run build
```

Uma tarefa está pronta quando:

- os testes passam em toda a matriz de PHP e banco;
- os textos visíveis existem em português e inglês;
- a ação que altera algo aparece na auditoria;
- a ferramenta MCP nova tem permissão, esquema de entrada, erro que ensina, resposta enxuta e um cenário na avaliação com agentes;
- a decisão que muda a arquitetura virou um registro em `docs/decisoes/`.

As regras de código estão em [AGENTS.md](AGENTS.md) e valem para pessoas e agentes. Ao contribuir, você concorda em licenciar o trabalho sob a GPL-3.0-or-later.
