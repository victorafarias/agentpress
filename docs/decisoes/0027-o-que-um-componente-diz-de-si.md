# 0027. O que um componente declara sobre si é conferido

**Situação:** pedida pela pessoa responsável em 30/12/2026. Completa a [0010](0010-plugins-no-mesmo-processo.md) e a [0020](0020-aviso-configuravel-e-eventos-por-interacao.md), que continuam valendo.

**Contexto.** Três coisas só se sabiam abrindo o código de um componente. Um campo declarado que o modelo nunca lia aparecia no painel e não mudava nada. Um componente com o próprio link para pular ao conteúdo deixava a página com dois, porque o sistema não sabia dele. E quem cuidava da medição não tinha como saber quais eventos um componente de plugin envia.

**Decisão.**

1. Uma declaração só vale se o código a confirma, e o que o código mostra vale mesmo sem declaração. O sistema nunca repete ao agente uma frase que ele escreveu como se a tivesse conferido.
2. `Theme\FieldUse` lê o modelo como árvore, com o próprio Twig, para dizer que um campo não é usado. Na dúvida, não avisa: `props` usado por inteiro, ou com um nome calculado, conta como uso de todos. É um aviso, e não impede gravar.
3. `"capabilities": ["skip-link"]` diz que o componente traz o link. Ela só é aceita se ele for o primeiro ponto de parada da tecla Tab e o destino vier depois. A página confere de novo ao ser montada: o link do sistema só sai quando o do componente é mesmo o primeiro dela.
4. `events`, em cada item de `scripts` de `plugin.json`, diz os nomes passados a `window.agentpress.track()`. `component_get` junta a eles os nomes escritos direto na chamada, com `declared: false`, e diz quais serviços ligados recebem cada um.
5. `component_get` diz o nome, o tamanho e a versão de cada arquivo, com `content:read`. O conteúdo continua em `plugin_read`, com `code:write`.

**Consequências.**

- A API de plugins passa a 1.2, só com acréscimos. Um plugin de antes funciona igual e mostra os eventos que escreve por extenso.
- Um nome de evento montado na hora só aparece se for declarado. Um nome declarado e nunca enviado aparece como declarado: saber se ele sai mesmo pede abrir a página.
- Um componente que já existe com campos sem uso passa a ter o aviso em `component_get`, `plugin_check` e `site_diagnose`. Nada muda na página.
- A prova é `UnusedFieldsTest`, `SkipLinkTest` e `PluginScriptsTest`. No navegador, `site.spec.ts`.

**Descartado.** Procurar o nome do campo no texto do modelo: `props.titulo` em um comentário contaria como uso, e uma variável que recebe `props` não. Retirar o link do sistema em toda página com `canvas_mode`: as que não têm outro ficariam sem nenhum. Exigir `events` de todo plugin: os que já existem deixariam de poder ser ativados.
