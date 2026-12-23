# Avaliação com agentes

Cada arquivo guarda o resultado de uma versão: por cenário e modelo, quantas execuções deram certo e a média de chamadas, recusas, tokens e segundos.

```
node tools/avaliacao/executar.mjs --modelos haiku,sonnet --vezes 1 --guardar 0.3
```

Cada execução instala um site novo em um banco próprio, entrega ao agente só o pedido em linguagem comum e as ferramentas do site, e confere o resultado no site, não na resposta. Ao terminar, o executor compara com o relatório anterior.

Os cenários ficam em [cenarios.php](../../tools/avaliacao/cenarios.php). Toda ferramenta nova entra em pelo menos um. O comando usa a conta do Claude Code da máquina, com um teto de gasto por execução (`--teto`, em dólares).
