# Regras do projeto para agentes de código

Leia antes: [plano de concepção](docs/plano-de-concepcao.md) (o quê e por quê) e [plano de implementação](docs/plano-de-implementacao.md) (tarefas e critérios).

## Onde fica cada coisa

| Pasta | Conteúdo |
| --- | --- |
| `core/src` | Núcleo, um módulo por pasta. Namespace `AgentPress\` |
| `core/lang/{pt-BR,en}` | Todos os textos visíveis |
| `core/migrations` | SQL por fase. Migração publicada não muda: crie outra |
| `panel/` | Telas, controladores e a interface do painel |
| `installer/` | Instalador e sonda de hospedagem |
| `themes/base` | Blocos, modelos e tema padrão dos sites |
| `tests/` | PHPUnit (`Unit`, `Integration`), conformidade MCP e testes de navegador |
| `tools/` | Ambiente, empacotador, matriz de testes, avaliação com agentes |
| `docs/manual/{pt-BR,en}` | Manual de quem usa. `guide_read` entrega estas mesmas páginas, e um teste as compara com o sistema |
| `docs/situacao.md` | A prova de cada tarefa do plano e o que falta |

## Regras

1. **Site, MCP e painel são só entradas.** A regra de negócio fica nos serviços de `core/src`.
2. **O SDK do MCP só aparece em `core/src/Mcp/Sdk`.** O resto usa `Tool`, `Catalog` e `Outcome`.
3. **Toda ferramenta passa pela esteira** (`Mcp\Pipeline`): permissão, validação, limite, repetição segura, execução e auditoria.
4. **O painel não carrega plugins.**
5. **SQL sempre com parâmetros.** Tabelas entre chaves (`{entries}`); o prefixo é aplicado por `Db`.
6. **Nenhum texto visível no código.** Use `t('chave')` e escreva as duas línguas. Um teste reprova o contrário.
7. **Para fora só vai `public_id`.** O `id` numérico nunca sai do banco.
8. **Datas em UTC.** O fuso do site só entra na exibição.
9. **Sem script nem estilo embutido no HTML.** A política de conteúdo bloqueia.
10. **Segredo nunca em log, erro ou resposta.** Registre com `Redactor::register`.
11. **Erro de ferramenta ensina:** `ToolError('codigo')` com texto em `core/lang/*/ferramentas.php`, dizendo o que houve e o próximo passo.
12. Identificadores do código em inglês. Comentários, documentação e classes de CSS em português.
13. Comentário explica o motivo, não repete o código.

## Verificar

Não há PHP na máquina: tudo roda em contêiner. `tools/verificar.sh` executa estilo, PHPStan no nível máximo e os testes. As demais verificações, por tipo de mudança, estão em [CONTRIBUTING](CONTRIBUTING.md).
