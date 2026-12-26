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
| Conexões com o banco | Um processo que abre umas 20 seguidas passa a ter as novas recusadas ([detalhe](#limite-de-conexões-com-o-banco)) |

## O que funcionou

- Instalação completa. Na primeira tentativa o instalador parou por falta da extensão `sodium`, e desde então ele diz o que falta ligar.
- Um agente por token e outro por OAuth.
- 12 páginas publicadas e 11 imagens enviadas por agente.

## O que pede atenção

- **E-mail:** a hospedagem recusou a função `mail()`. Use SMTP: `smtp.hostinger.com`, porta 465, com uma caixa do próprio domínio ([limites do envio, segundo a Hostinger](https://www.hostinger.com/support/how-to-fix-smtp-email-sending-errors-on-hostinger/)).
- **Agendador:** ainda não deu sinal neste site.

## Limite de conexões com o banco

**Observado pela pessoa responsável em 26/12/2026, pela linha de comando:** abrindo e fechando uma conexão por vez, e conferindo no banco que a anterior tinha fechado, a 20ª falhou com `SQLSTATE[HY000] [2002] Operation not permitted`. Os limites que a Hostinger documenta, por [hora](https://www.hostinger.com/support/4274567-how-to-fix-the-max_connections_per_hour-mysql-error-at-hostinger/) e simultâneos, dão outra mensagem.

**O que ainda não se sabe:** se a conta é pela vida do processo ou por um intervalo curto. A segunda hipótese combina melhor com o que houve. A medição daquele dia abria uma conexão para cada um dos 120 passos de preparo, no mesmo processo, e só foi recusada nas telas, que abrem muitas por segundo. Aqui, um limite de 20 por segundo a fez parar no mesmo ponto; um limite de 20 na vida do processo a parou bem antes.

**No uso normal do AgentPress,** contado aqui ou lido no código, em cada processo:

| Processo | Conexões |
| --- | --- |
| Uma página do site ou do painel, ou uma chamada de agente | 1 |
| Página em cache | 0, ou 1 quando há tarefa na fila |
| Agendador | 1, mais 1 para cada cópia de segurança |
| Instalação | 1 ao conferir o banco e 2 ao criar o site |
| Restauração | 1 ou 2 por requisição |

Nenhum chega perto do limite. O caso a observar é um servidor web que atende muitas requisições seguidas no mesmo processo: um pico de mais de 20 páginas por segundo, fora do cache, em um processo só, poderia ser recusado. Isso não foi visto.

## Falta verificar

- Relatório da sonda e da medição, com o limite de arquivos do OPcache.
- As mesmas medidas com a CDN da Hostinger ligada.
- Formulário com envio, e-mail por SMTP e agendador.
- Um plugin escrito por agente.
- Perda de acesso depois de revogar um agente.
