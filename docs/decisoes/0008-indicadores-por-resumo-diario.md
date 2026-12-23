# 0008. Indicadores lidos de resumos diários refeitos por inteiro

**Contexto.** Hospedagem compartilhada não aguenta somar eventos brutos a cada abertura do painel, e o agente precisa ver o mesmo número que o dono.

**Decisão.**

1. Cada dia vira linhas em `ap_an_daily`, uma por valor de cada dimensão. O dia é apagado e refeito por inteiro: rodar de novo dá o mesmo número, e uma falha no meio não deixa conta pela metade.
2. O dia corrente é refeito na leitura, no máximo a cada cinco minutos, por uma requisição de cada vez.
3. Painel e `analytics_query` chamam `Reports`. Não há segunda conta em lugar nenhum.
4. Velocidade é histograma com faixas que crescem 5%, não lista de medições.
5. Valores que vêm do visitante são reduzidos a etiquetas antes de gravar, não na leitura.

**Custo.** Cruzar duas dimensões (campanha por página, por exemplo) não é possível depois que os eventos brutos saem. Mudar uma meta não refaz o passado: ela conta a partir da publicação.
