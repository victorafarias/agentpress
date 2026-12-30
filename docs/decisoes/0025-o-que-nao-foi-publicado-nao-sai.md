# 0025. O que não foi publicado não chega a quem visita, e a moldura tem camadas

**Situação:** pedida pela pessoa responsável em 30/12/2026. Completa a [0024](0024-css-do-site-e-moldura-no-tema.md), que continua valendo.

**Contexto.** Durante uma edição, a versão nova de um plugin foi servida nas páginas públicas por alguns minutos, sem os estilos. O ensaio faz o site chamar a si mesmo com a versão candidata, e a página dessa chamada era guardada no cache público como outra qualquer. Ela saía sem estilos porque o resto do pacote não era aplicado no ensaio. Na aparência, três limites levavam a repetir CSS em cada componente: a única folha do site vinha depois deles e desfazia as regras próprias, o botão do aviso só saía da frente de um bloco do sistema, e o cabeçalho era um só para todas as páginas.

**Decisão.**

1. Uma requisição é do público ou é de um rascunho. `Site\Isolation` responde qual, em um lugar só: há rascunho quando existe um pacote aplicado por cima do que está no ar, ou um ensaio aberto.
2. Em um rascunho, o cache de página recusa guardar, seja quem for que peça, e a resposta sai com `no-store` do `Kernel`, inclusive redirecionamentos e rotas de plugin. A fila não trabalha: um trabalho de verdade não pode rodar com o código em teste.
3. O ensaio de um pacote aplica o pacote inteiro. O que ele confere é o que vai ao ar.
4. O CSS do site são duas folhas. `base_css` vem antes dos componentes e `custom_css` continua depois. A proteção do aviso de cookies na base usa `:where()`, que não pesa: com o mesmo seletor, o componente ganha da base, e os ajustes ganham do componente.
5. `header_position` e `top_space` são resolvidos por `Frame::own`, uma opção de cada vez: a página, o modelo mais específico, o `data-topo` do layout e o site. O que um tipo de página tem de próprio fica no tema, em `templates`, e não no modelo. Assim muda sem reescrever Twig e é desfeito com o tema.
6. O botão do aviso pergunta à própria tela o que está no lugar dele, com `elementsFromPoint`. Vale para qualquer elemento, de um componente, de um plugin ou de um serviço de fora, sem marca nem CSS.
7. Com o botão em um canto, os outros elementos com `data-abrir-consentimento` saem da vista. `other_buttons: "keep"` mantém todos, e `data-abrir-consentimento="manter"`, um só.

**Consequências.**

- Um tema antigo sai igual, com uma exceção pedida: quem já tinha o botão em um canto deixa de ver também o link do rodapé.
- `custom_css` não mudou de lugar. Uma regra geral que hoje atrapalha um componente precisa ser passada para `base_css` por quem a escreveu.
- Na prévia, cada visita monta a página inteira. É mais lento, e só quem revisa paga por isso.
- O botão não sobe por algo que ocupa mais da metade da altura da tela: acima de uma janela aberta não há lugar para ele.
- A prova é `IsolationTest`, com um servidor de verdade, `SiteFrameTest`, `SiteStylesheetTest` e `PanelAdjustTest`. No navegador, `moldura.spec.ts`.

**Descartado.** `@layer` para as duas folhas: o que está fora de uma camada sempre ganha do que está dentro, então o CSS do tema e o dos componentes teriam de mudar de camada juntos, e uma regra já escrita em `custom_css` passaria a valer menos. Uma chave de cache separada para a prévia: guardaria uma página que quase ninguém pede de novo, e um erro na chave traria o vazamento de volta. Uma marca obrigatória nas barras do rodapé: um componente que a esquecesse cobriria o botão, e um serviço de fora nunca a teria.
