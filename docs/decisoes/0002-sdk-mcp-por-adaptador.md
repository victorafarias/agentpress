# 0002. O SDK do MCP cuida só do protocolo

**Contexto.** O `mcp/sdk` ainda é anterior à 1.0 e quebra compatibilidade com frequência. Ele também oferece registro de ferramentas, sessão e validação próprios, que se misturariam às nossas regras de permissão, repetição e auditoria.

**Decisão.** A versão fica fixa. Só `core/src/Mcp/Sdk` importa classes do SDK, e `tools/licencas.php` reprova qualquer outro uso. O adaptador registra três tratadores: listar ferramentas, chamar ferramenta e recusar o que não oferecemos (prompts, recursos, registros). Tudo o mais é do `Mcp\Pipeline`.

**Detalhes que importam.**

- Sem sessão nas duas versões do protocolo: nenhum estado entre chamadas, como hospedagem compartilhada exige.
- O SDK responde a `prompts/list` mesmo sem anunciar prompts. O tratador `NotOffered` devolve "método não encontrado", como a especificação pede.
- Na suíte de conformidade, `tools/conformidade.mjs` separa o que não se aplica a um servidor que só oferece ferramentas em JSON comum: as verificações que pedem ferramentas de diagnóstico de amostragem, SSE e registros, e as de cache de prompts e recursos.
- Com os agentes pausados, `/mcp` responde 503 com um erro JSON-RPC antes de qualquer consulta ao banco. Assim a pausa funciona mesmo com o banco fora do ar.
