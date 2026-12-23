# 0009. Formulários e conteúdo restrito convivem com páginas em cache

**Contexto.** As páginas públicas ficam em cache e são iguais para todos. Um token por visitante, comum contra envios de outros sites, obrigaria a refazer a página a cada visita. E conteúdo restrito nunca pode parar nesse cache.

**Decisão.**

1. O formulário público não leva token. O envio confere a origem que o próprio navegador informa (`Sec-Fetch-Site` ou `Origin`) e recusa outro site.
2. A página leva o código da versão do formulário. A mensagem guarda o texto de aceite daquela versão, e uma página aberta antes de uma mudança ainda vale por um dia.
3. O spam é pontuado no servidor (armadilha, tempo de preenchimento, links, repetição) e vai para uma caixa separada. Quem envia não fica sabendo.
4. Só `Site\Access` decide quem abre conteúdo e arquivo restritos, a cada pedido. O prazo do grupo é comparado com o relógio na leitura, sem tarefa agendada.
5. Resposta com membro conectado, página restrita e arquivo restrito saem com `no-store` e nunca entram no cache. Listas, busca, RSS e mapa do site mostram o mesmo para todos: o restrito não aparece nem para quem pode abrir.
6. A prévia mostra o pedido de login no lugar do conteúdo restrito, mesmo que o pacote seja o que o restringe.

**Custo.** Navegador muito antigo, que não informa a origem, passa sem essa conferência no formulário público; os limites por origem seguram o abuso. Uma lista de páginas restritas precisa ser montada com links.
