# AgentPress

CMS em PHP instalado como o WordPress (copiar arquivos, abrir o domínio, seguir o instalador), mas operado por agentes de IA via MCP. As pessoas acompanham por um painel com os indicadores do site.

**Situação: beta.** As versões 0.9 são para testar, e ainda não para sites em produção. Baixe a mais recente na [página de publicações](https://github.com/victorafarias/agentpress/releases) e veja [o que mudou](CHANGELOG.md).

- [Plano de concepção](docs/plano-de-concepcao.md): o que é e por quê
- [Plano de implementação](docs/plano-de-implementacao.md): fases e tarefas
- [Situação](docs/situacao.md): a prova de cada tarefa e o que falta
- [Manual](docs/manual/pt-BR/README.md) ([English](docs/manual/en/README.md)): instalar, conectar agentes, operar, cópia, atualização e segurança
- [Acessibilidade](docs/acessibilidade.md): o que é conferido e o roteiro com leitor de tela
- [Decisões](docs/decisoes/): registros curtos das escolhas de arquitetura
- [Testar na sua hospedagem](docs/hospedagens/participar.md), em português e inglês
- [Publicar uma versão](docs/publicar.md): para quem cuida do projeto

## Rodar localmente

Precisa só do Docker.

```sh
docker compose up --build
```

| Endereço | Servidor |
| --- | --- |
| http://localhost:8181 | Apache |
| http://localhost:8182 | nginx com PHP-FPM |
| http://localhost:8183 | OpenLiteSpeed |
| http://localhost:8184 | Caixa de e-mails de teste (SMTP em `mailpit`, porta 1025) |

No instalador, use o servidor `mysql` ou `mariadb`, banco `agentpress`, usuário `root` e senha `raiz`. O código pedido fica no arquivo `agentpress-codigo.php`, na raiz do projeto. As portas mudam pelas variáveis `AP_PORTA_*` em um arquivo `.env`.

## Conectar um agente

Depois de instalar, abra **Agentes > Conectar agente** no painel. A tela mostra o endereço, o token e a configuração pronta para copiar.

## Licença

[GPL-3.0-or-later](LICENSE).
