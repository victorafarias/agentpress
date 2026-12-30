# Decisões

Um registro curto para cada escolha que muda a arquitetura: o contexto, o que foi decidido e o que isso custa.

| Nº | Decisão |
| --- | --- |
| [0001](0001-roteador-proprio.md) | Roteador próprio no lugar do symfony/routing |
| [0002](0002-sdk-mcp-por-adaptador.md) | O SDK do MCP cuida só do protocolo |
| [0003](0003-segredos-de-email-no-painel.md) | E-mail se configura no painel, não por agente |
| [0004](0004-registro-em-svg.md) | O Registro é SVG próprio, sem uPlot |
| [0005](0005-gravacoes-imediatas.md) | Algumas ferramentas gravam na hora, fora de pacote |
| [0006](0006-previa-de-componente.md) | A prévia de componente fica fora do painel |
| [0007](0007-oauth-com-tokens-opacos.md) | OAuth com a biblioteca e tokens opacos |
| [0008](0008-indicadores-por-resumo-diario.md) | Indicadores lidos de resumos diários refeitos por inteiro |
| [0009](0009-formularios-em-paginas-em-cache.md) | Formulários e conteúdo restrito convivem com páginas em cache |
| [0010](0010-plugins-no-mesmo-processo.md) | Plugins rodam no mesmo processo, com um vigia em volta |
| [0011](0011-pacote-prefixado.md) | O pacote leva as dependências com outro nome |
| [0012](0012-copia-de-seguranca.md) | A cópia é um arquivo só, com a chave dentro |
| [0013](0013-atualizacao-que-volta.md) | A atualização troca a pasta inteira, e a versão anterior vigia a nova |
| [0014](0014-pasta-de-dados-por-site.md) | Cada site aponta a própria pasta de dados |
| [0015](0015-formularios-que-enviam-a-uma-api.md) | Formulários enviam a uma API de fora, só para onde o proprietário deixou |
| [0016](0016-painel-que-ajusta-e-estilos-em-lista-fechada.md) | O painel ajusta a aparência, e os estilos vêm de uma lista fechada |
| [0017](0017-interatividade-e-atribuicao-no-navegador.md) | Interatividade nativa, e a origem da visita só vai para onde o proprietário deixou |
| [0018](0018-servicos-de-fora-por-configuracao.md) | Medição e anúncios entram por configuração, e o que um agente pode ligar tem limite |
| [0019](0019-conteiner-do-tag-manager-em-modo-restrito.md) | Um contêiner do Tag Manager entra em modo restrito: só roda o que foi declarado |
| [0020](0020-aviso-configuravel-e-eventos-por-interacao.md) | O formato do aviso é do dono, com aviso nas cores desiguais, e os eventos por interação saem de uma lista fechada |
| [0021](0021-aceite-registrado-e-limites-da-medicao.md) | O aceite só vale registrado, retirar vale na hora, e a medição fica longe de senhas e de quem lê mensagens |
| [0022](0022-painel-edita-textos-dos-blocos-com-campos.md) | O painel edita os textos dos blocos que têm campos, do núcleo, do site ou de plugin |
| [0023](0023-endereco-das-paginas-com-barra-no-fim.md) | O endereço público das páginas termina com barra, e o caminho gravado não |
| [0024](0024-css-do-site-e-moldura-no-tema.md) | O tema tem um CSS do site inteiro, e decide o cabeçalho, o topo e o botão que reabre o aviso |
| [0025](0025-o-que-nao-foi-publicado-nao-sai.md) | O que não foi publicado não chega a quem visita, o CSS do site tem duas camadas, e cada tipo de página pode ter a própria moldura |
| [0026](0026-configuracoes-em-pacote.md) | Configurações, medição, redirecionamentos, termos e mídia podem esperar em um pacote |
| [0027](0027-o-que-um-componente-diz-de-si.md) | O que um componente declara sobre si, como campos, link para pular ao conteúdo e eventos, é conferido no código |
