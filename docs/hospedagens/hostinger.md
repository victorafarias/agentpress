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
- O agendador: a medição encontrou o sinal dele na última hora.
- Com a [CDN](#cdn) ligada, o agente por token e o por OAuth.
- A revogação: o agente por OAuth perdeu o acesso.
- E-mail por SMTP e formulário com envio.
- A atualização à mão para a 0.9.0 publicada. O site reconhece a assinatura e diz que está na versão mais nova.
- As [metas de velocidade](#medição), com 100 mil páginas vistas no mês.

## O que pede atenção

- **E-mail:** a hospedagem recusou a função `mail()`. Use SMTP: `smtp.hostinger.com`, porta 465, com uma caixa do próprio domínio ([limites do envio, segundo a Hostinger](https://www.hostinger.com/support/how-to-fix-smtp-email-sending-errors-on-hostinger/)).
- **Agendador:** a 0.9.0 sugere o PHP 8.2 com o site no 8.3. Use `/opt/alt/php83/usr/bin/php`. A 0.9.1 corrige isso; falta ver nela.

## Medição

Relatada pela pessoa responsável em 26/12/2026, com `agentpress-medir.php` pela linha de comando, em duas rodadas: 100.080 páginas vistas e 33.360 sessões em 30 dias. Tempos em milissegundos.

| O quê | Meta | Rodada 1 | Rodada 2 |
| --- | --- | --- | --- |
| Visão geral, mediana (pior) | 500 | 85 (233) | 68 (163) |
| Audiência, mediana (pior) | 500 | 86 (116) | 60 (82) |
| Velocidade, mediana (pior) | 500 | 59 (66) | 29 (40) |
| Pior tela ao refazer os resumos do dia | 1.500 | 206 | 260 |
| Página em cache, mediana | 100 | 2 | 2 |
| Leitura por agente, percentil 95 de 40 chamadas | 500 | 51 | 20 |
| Pico de memória | 64 MB | 10 MB | 10 MB |
| Abrir a conexão com o banco, já somada acima | | 44,8 | 13,4 |

São os tempos do sistema no servidor, sem a rede. A CDN estava desligada na primeira rodada e ligada na segunda, mas a linha de comando não passa por ela: a diferença entre as duas é variação do servidor.

**OPcache:** limite de 32.531 arquivos e 384 MB, com 297 arquivos em uso. É o valor visto pela linha de comando.

## CDN

Com a CDN da Hostinger ligada, o site respondeu 200 com `server: hcdn` e `x-hcdn-cache-status: DYNAMIC`: a CDN repassou a página, sem guardá-la, e quem respondeu foi o cache do AgentPress (`x-agentpress-cache: sim`). Os agentes por token e por OAuth também funcionaram com ela ligada, então o cabeçalho `Authorization` e o `/mcp` passam por ela.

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

- Um plugin escrito por agente, em uma conta sem outros sites.
