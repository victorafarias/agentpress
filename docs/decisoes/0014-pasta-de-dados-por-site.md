# 0014. Cada site aponta a própria pasta de dados

**Contexto.** Cada instalação serve um site, e a pasta `agentpress-dados` fica um nível acima da pasta pública. Dois sites em pastas vizinhas, como `public_html/um` e `public_html/dois`, têm o mesmo nível acima. O segundo encontrava ali a configuração do primeiro e abria com ela, sem mostrar o instalador.

**Decisão.**

1. O instalador sempre grava `agentpress-data.php` na pasta pública, com o caminho relativo dos dados. Antes, só gravava quando a pasta não era a padrão. O arquivo vai junto se a conta mudar de lugar, e a atualização não mexe nele.
2. `config.php` guarda em `dono` um resumo do caminho da pasta pública. Só é consultado quando falta o arquivo do item 1: se o dono é outro, o site usa `agentpress-dados-` com um final próprio e, se ainda não foi instalado, abre o instalador.
3. Uma configuração sem `dono` é de antes desta decisão e continua valendo para quem a encontra.
4. O instalador nunca escolhe uma pasta que já tem `config.php`, a não ser a do próprio site.

**Custo.** Um arquivo a mais, lido a cada visita. Perder esse arquivo e mudar a pasta pública de lugar ao mesmo tempo faz o site abrir no instalador, até o arquivo voltar. E duas coisas continuam como eram: ao lado de uma instalação de antes desta decisão, um site novo ainda encontra a configuração dela; e uma cópia manual da pasta pública de um site aponta para os mesmos dados do original.

Isto separa os dados de cada site, não o alcance do código: um plugin continua podendo ler outras pastas da conta, como diz a [decisão 0010](0010-plugins-no-mesmo-processo.md).
