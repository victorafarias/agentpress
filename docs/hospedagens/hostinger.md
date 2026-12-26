# Hostinger

Hospedagem compartilhada, com o AgentPress 0.9.0. **Verificação incompleta:** falta o que está no fim desta página.

Os dados foram relatados pela pessoa responsável em 26/12/2026, a partir de um site instalado nesse dia. O relatório da sonda não foi guardado; os valores do ambiente são os que o instalador registrou.

## Ambiente

| O quê | Resultado |
| --- | --- |
| Servidor | LiteSpeed, com HTTPS |
| PHP | 8.3.38, `memory_limit` de 3072 MB, tempo de 480 s, OPcache ligado, Argon2id |
| Banco | MariaDB 12.3.4 |
| Escrita na pasta pública e fora dela | Sim |
| Arquivos internos protegidos | Sim (403) |
| Cabeçalho `Authorization`, `.well-known` e chamada do site a si mesmo | Funcionam |
| Texto com código em uma requisição | Passa |
| Trabalho depois da resposta | Funciona |
| Conexões com o banco | No máximo 20 ao mesmo tempo, por processo |

## O que funcionou

- Instalação completa. Na primeira tentativa o instalador parou por falta da extensão `sodium`, e desde então ele diz o que falta ligar.
- Um agente por token e outro por OAuth.
- 12 páginas publicadas e 11 imagens enviadas por agente.

## O que pede atenção

- **E-mail:** a hospedagem recusou a função `mail()`. Use SMTP: `smtp.hostinger.com`, porta 465, com uma caixa do próprio domínio ([limites do envio, segundo a Hostinger](https://www.hostinger.com/support/how-to-fix-smtp-email-sending-errors-on-hostinger/)).
- **Agendador:** ainda não deu sinal neste site.

## Falta verificar

- Relatório da sonda e da medição, com o limite de arquivos do OPcache.
- As mesmas medidas com a CDN da Hostinger ligada.
- Formulário com envio, e-mail por SMTP e agendador.
- Um plugin escrito por agente.
- Perda de acesso depois de revogar um agente.
