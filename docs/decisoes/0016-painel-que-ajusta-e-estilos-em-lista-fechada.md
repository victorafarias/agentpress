# 0016. O painel ajusta a aparência, e os estilos vêm de uma lista fechada

**Situação:** em vigor, menos o item 1. Desde 28/12/2026, a [decisão 0022](0022-painel-edita-textos-dos-blocos-com-campos.md) deixa a tela mudar também os textos dos blocos que têm campos.

**Contexto.** O painel nasceu para ver, e não para editar: quem monta o site é o agente. O dono do projeto pediu que cores e moldura de uma página, fontes, layouts, ícones, formulários e título exato também se mudem pela tela. Junto veio o pedido de estilos por bloco, com degradê, sombra e posição presa à tela, sem perder a proteção do `HtmlCleaner` e do `CssScope`.

**Decisão.**

1. O painel passa a ajustar aparência, estrutura, formulários e arquivos. Os textos dos blocos continuam com o agente. Isso troca a linha "Painel: somente leitura" do plano.
2. Não há um segundo caminho de gravação. A tela chama os mesmos serviços das ferramentas, em um pacote próprio que é publicado na hora. Por isso cada ajuste aparece no histórico com o nome da pessoa e se desfaz como qualquer outro. Conteúdo em preparo não se ajusta pela tela, para não misturar o pacote de um agente com o de uma pessoa.
3. Um estilo é uma escolha em lista fechada (`BlockStyle`), gravada como dado. O CSS é escrito pelo sistema, em uma classe com o resumo do estilo. Ninguém envia CSS, classe ou `style`, e por isso o `HtmlCleaner` e o `CssScope` não mudaram.
4. `position: fixed` continua proibido no CSS de componentes. Só o sistema o escreve, para um bloco por página, com no máximo 24rem de largura e um terço da altura, abaixo do aviso de cookies e do menu. A cor do texto é calculada a partir do fundo, inclusive no meio do degradê.
5. Uma fonte pode vir da biblioteca de mídia ou do Google Fonts. O segundo vem desligado e só o proprietário liga, porque o endereço IP de cada visitante passa a chegar ao Google. O mesmo vale para o Turnstile. A política de conteúdo libera cada domínio só na página que o usa.
6. Um ícone do site é um objeto com versões, como um componente. O SVG é limpo ao gravar e entra no HTML com ids próprios.
7. `core/redirect` leva só ao endereço escrito na página. Os parâmetros da visita são acrescentados por uma lista de nomes e nunca trocam o destino. Assim ele não vira um redirecionamento aberto.
8. A biblioteca compara os bytes recebidos, e não só os do resultado. Antes, dois SVGs que diferiam só na folha de estilo ficavam iguais depois da limpeza, e o segundo envio devolvia o primeiro. Com `keep_original`, o arquivo fica como veio, fora os dados da câmera.

**Custo.** O painel cresceu em cinco telas, e cada propriedade nova precisa aparecer em dois lugares. A lista fechada não cobre todo desenho possível: o que falta nela pede um componente. Sem JavaScript, `core/redirect` não repassa parâmetros, porque a página vem do cache e é igual para todos, e um formulário com Turnstile não envia. O `.htaccess` de um site já instalado não é trocado na atualização: os tipos das fontes novas e a trava extra dos SVGs valem nele só depois de uma cópia manual, e o resto funciona sem isso.
