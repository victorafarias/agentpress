# Conectar um agente

Dê a um agente de IA o endereço do site e só as permissões que ele precisa.

## Pelo painel

1. Abra **Agentes** e use **Conectar agente**.
2. Escolha o **Perfil**.
3. Use **Criar acesso**. A tela mostra o endereço, o token e a configuração pronta para copiar. O token aparece uma vez só.
4. Cole a configuração no seu programa. A tela avisa quando o agente se conectar.

| Perfil | O que pode fazer |
| --- | --- |
| **Leitor** | Lê conteúdo e indicadores. Bom para relatórios |
| **Editor** | Escreve e publica páginas, posts, menus e imagens |
| **Construtor** | O mesmo, mais aparência, formulários e configurações. É o indicado para montar um site |
| **Desenvolvedor** | O mesmo, mais plugins em PHP. Exige verificação em duas etapas e vale no máximo 30 dias |
| **Escolher permissões** | Você marca uma a uma. É o caminho para dar acesso a mensagens, pessoas, cópias e atualizações. Mensagens e pessoas não podem ir no mesmo agente que código ou ajustes do site: use um agente para cada trabalho |

O endereço é sempre o do site com `/mcp` no fim.

## Se o programa abre uma janela de autorização

Claude, ChatGPT e outros programas pedem só o endereço. Informe `https://exemplo.com.br/mcp`: ele traz você ao painel, mostra o que está pedindo e espera o seu **Autorizar**. Não há token para copiar.

Confira o nome do programa e as permissões antes de autorizar. Se você não começou a conexão, recuse.

## Claude Code

```text
claude mcp add --transport http meu-site https://exemplo.com.br/mcp --header "Authorization: Bearer agp_SEU_TOKEN"
```

## Codex

No arquivo `config.toml`:

```toml
[mcp_servers.meu-site]
url = "https://exemplo.com.br/mcp"
http_headers = { Authorization = "Bearer agp_SEU_TOKEN" }
```

## Outros programas

```json
{ "mcpServers": { "meu-site": { "type": "http", "url": "https://exemplo.com.br/mcp", "headers": { "Authorization": "Bearer agp_SEU_TOKEN" } } } }
```

## Conferir sem um agente

Este comando mostra se o servidor aceita o token. A resposta certa traz `protocolVersion`:

```sh
curl -s https://exemplo.com.br/mcp \
  -H "Authorization: Bearer agp_SEU_TOKEN" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json, text/event-stream" \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"teste","version":"1"}}}'
```

Se vier `invalid_token`, o token está errado, vencido ou foi criado para outro endereço. Se vier uma página do servidor, veja [Resolver problemas](troubleshooting.md).

## O primeiro pedido

> Veja como o site está e crie a página inicial de uma pousada com quatro quartos.

O agente começa lendo o site. O que ele muda em páginas, posts, menus e aparência entra em um pacote, aparece em **Histórico** com o motivo e pode ser desfeito. Configurações, medição, categorias, redirecionamentos e dados de imagens também podem entrar no pacote, e aí você os vê na prévia e desfaz junto: peça isso ao agente. Fora de um pacote, eles mudam na hora, não aparecem em **Histórico** e não têm como desfazer por lá. Membros sempre mudam na hora.

## Bom saber

- Um acesso por programa ou por pessoa. Assim o histórico diz quem fez e você revoga um sem mexer nos outros.
- O token vale só para o endereço que o criou. Se o site mudar de domínio, crie acessos novos.
- Em **Agentes**, abra o agente para ver o uso recente, criar outro token ou **Revogar agente**.
