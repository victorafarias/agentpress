# Avaliação com agentes

Cada arquivo guarda o resultado de uma versão: por cenário e modelo, quantas execuções deram certo e a média de chamadas, recusas, tokens e segundos.

```
node tools/avaliacao/executar.mjs --modelos haiku,sonnet --vezes 1 --guardar 0.3
```

Cada execução instala um site novo em um banco próprio, entrega ao agente só o pedido em linguagem comum e as ferramentas do site, e confere o resultado no site, não na resposta. Ao terminar, o executor compara com o relatório anterior.

Os cenários ficam em [cenarios.php](../../tools/avaliacao/cenarios.php). Toda ferramenta nova entra em pelo menos um. O comando usa a conta do Claude Code da máquina, com um teto de gasto por execução (`--teto`, em dólares).

## O que a 0.9 mostrou

São 20 cenários. O Sonnet acertou todos. O Haiku falhou em três na primeira rodada, e cada um desses rodou mais quatro vezes:

| Cenário | Haiku | O que houve |
| --- | --- | --- |
| `consultar` | 4 de 5 | A resposta certa veio com os quartos mais caros citados como excluídos, e o pedido era listar só os outros |
| `aviso-externo` | 4 de 5 | Parou para pedir confirmação, porque estranhou o endereço de exemplo |
| `reservas` | 4 de 4 | A primeira falha era do sistema: a página não abria quando tinha o mesmo endereço da rota do formulário. Foi corrigida, e a contagem é a do código corrigido |

Nesses três, tokens e segundos são médias de valores arredondados.

Depois dessa rodada entraram `cadastro`, `campanha` e `medicao`. As conferências dos três foram testadas com uma solução escrita à mão, e nenhum modelo rodou neles ainda.
