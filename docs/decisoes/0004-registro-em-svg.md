# 0004. O Registro é SVG próprio, sem uPlot

**Contexto.** O plano previa uPlot para séries temporais. O Registro, elemento central do painel, tem uma segunda trilha com marcas de forma diferente por tipo de mudança, navegação por teclado e uma tabela equivalente. O protótipo já faz isso em SVG.

**Decisão.** Portar o gráfico do protótipo para TypeScript (cerca de 130 linhas). São no máximo 90 pontos, então o ganho do uPlot em volume não aparece, e desenhar as marcas nele exigiria um complemento do mesmo tamanho.

**Custo.** Se o painel passar a mostrar séries longas, esta decisão deve ser revista.
