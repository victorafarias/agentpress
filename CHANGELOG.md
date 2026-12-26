# Registro de mudanças

O que muda para quem usa o AgentPress. A primeira parte de cada versão é em português, a segunda em inglês.

## 0.9.2

- Cada página pode ter as próprias cores, fundo, largura e espaço, e esconder o cabeçalho, o rodapé ou os dois.
- O tema aceita a fonte Inter, arquivos de fonte da biblioteca e, se o proprietário ligar, o Google Fonts.
- Novos blocos: layout com barra lateral ou colunas desiguais, navegação, ícone e redirecionamento com contagem e botão.
- Qualquer bloco aceita degradê, borda, sombra e largura, e pode ficar preso ao topo ou flutuar em um canto, com ajustes para tablet e celular.
- O site pode ter os próprios ícones em SVG.
- Um formulário envia em JSON ou como formulário comum, pode pedir a verificação do Cloudflare Turnstile e leva a pessoa a outra página ou a outro site, com os parâmetros escolhidos.
- O título de uma página pode aparecer nos buscadores sem o nome do site no fim.
- O painel ajusta tudo isso, sem o agente. Cada ajuste aparece no Histórico e se desfaz.
- Dois ícones que só diferiam nas cores não são mais trocados um pelo outro, e uma imagem pode ser guardada como foi enviada, sem recompressão.
- Um vídeo da biblioteca aceita legenda: envie um arquivo WebVTT e ligue-o ao bloco de vídeo.
- O contorno dos campos do painel ficou mais escuro, e a linha do período anterior, no gráfico, é pontilhada.

- Each page can have its own colors, background, width and spacing, and hide the header, the footer or both.
- The theme accepts the Inter font, font files from the library and, if the owner turns it on, Google Fonts.
- New blocks: layout with a sidebar or uneven columns, navigation, icon and redirect with a countdown and a button.
- Any block accepts a gradient, border, shadow and width, and can stay at the top or float in a corner, with adjustments for tablets and phones.
- The site can have its own SVG icons.
- A form sends JSON or a common web form, can ask for the Cloudflare Turnstile check and takes the person to another page or site, with the chosen parameters.
- The title of a page can appear in search engines without the site name at the end.
- The panel adjusts all of this without the agent. Each adjustment appears in History and can be undone.
- Two icons that differed only in color are no longer swapped, and a picture can be kept as it was sent, with no recompression.
- A library video can carry captions: send a WebVTT file and set it in the video block.
- The outline of the panel fields is darker, and the previous period in the chart is a dotted line.

## 0.9.1

- O comando do agendador, em Sistema, usa o PHP da versão do site. Em algumas hospedagens, como a Hostinger, ele indicava o de outra versão.
- Um e-mail que não saiu pode ser reenviado ou dispensado em Sistema. Antes, o aviso ficava aceso por sete dias mesmo com o problema resolvido.

- The scheduler command, in System, uses the PHP version the site runs on. On some hostings, such as Hostinger, it pointed to another version.
- An e-mail that was not sent can be sent again or dismissed in System. Before, the warning stayed on for seven days even with the problem solved.

## 0.9.0

Primeira versão pública, em beta: para testar, ainda não para sites em produção. Baixe `agentpress-0.9.0.zip` e siga o [manual](https://github.com/victorafarias/agentpress/blob/main/docs/manual/pt-BR/install.md).

- Instalador em seis passos, com verificação da hospedagem e restauração de cópia.
- Agentes de IA montam o site por MCP: páginas, tipos de conteúdo, aparência, formulários, membros, busca e SEO. Cada pedido é um pacote que vai ao ar junto e se desfaz junto.
- Conexão por token ou por OAuth, com permissões, prazo e pausa geral.
- Painel de acompanhamento em português e inglês: indicadores próprios, velocidade, histórico, pessoas e mensagens.
- Plugins em PHP escritos por agentes, com ensaio, observação e volta automática.
- Cópia de segurança em um arquivo e restauração em outra hospedagem.
- Atualização assinada que volta sozinha se falhar, com correções de segurança automáticas.
- Formulários que enviam a uma API de fora, com campo de senha, regras por campo e chaves guardadas no painel.
- Redirecionamentos por aparelho, que levam junto os parâmetros de campanha.
- Outras cores em uma página só, e páginas de campanha sem topo nem rodapé.

First public version, in beta: for testing, not for production sites yet. Download `agentpress-0.9.0.zip` and follow the [manual](https://github.com/victorafarias/agentpress/blob/main/docs/manual/en/install.md).

- Six-step installer, with a hosting check and restore from a backup.
- AI agents build the site over MCP: pages, content types, design, forms, members, search and SEO. Each request is a package that goes live together and is undone together.
- Connection by token or OAuth, with permissions, a deadline and a general pause.
- Panel in Portuguese and English to follow the site: its own metrics, speed, history, people and messages.
- PHP plugins written by agents, with rehearsal, probation and automatic return.
- Backup in one file and restore on another hosting.
- Signed update that goes back by itself if it fails, with automatic security fixes.
- Forms that send to an outside API, with a password field, rules per field and keys kept in the panel.
- Redirects by device, which take the campaign parameters along.
- Other colors on a single page, and campaign pages with no header and no footer.
