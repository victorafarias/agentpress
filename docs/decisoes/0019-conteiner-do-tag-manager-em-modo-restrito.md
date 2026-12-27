# 0019. Um contêiner do Tag Manager entra em modo restrito: só roda o que foi declarado

**Contexto.** A [decisão 0018](0018-servicos-de-fora-por-configuracao.md) recusava contêineres `GTM-`. O dono do projeto pediu que eles funcionem sem enfraquecer a segurança das páginas. Um contêiner muda no Google, a qualquer hora, sem passar pelo AgentPress: não há como conferir o que ele traz.

**Decisão.**

1. O serviço `google_tag_manager` entra na mesma lista `integrations.tracking`, com a mesma permissão, conferência e auditoria. A política de conteúdo continua sem `unsafe-inline`, `unsafe-eval` e nonce, e as páginas continuam em cache.
2. Quem barra é a página, não o contêiner. HTML e JavaScript personalizados precisam de `unsafe-inline` e `unsafe-eval`, que ela não dá. `gtm.blocklist` com `customScripts` só evita que o Tag Manager tente e que marcação sem script entre por engano.
3. Bloquear uma classe bloqueia também os modelos da galeria, a não ser que `sandboxedScripts` esteja em `gtm.allowlist`. A documentação não deixa claro se uma lista só com esse nome pararia as tags do Google. A nossa traz todas as classes, menos `customScripts`, e os itens sem classe (`flc`, `fls`, `fsl`, `lcl`), e serve nas duas leituras. As zonas (`zone`), que trazem outros contêineres, ficam fora.
4. O contêiner só pode trazer o que foi declarado: serviços conhecidos em `services` e outras empresas em `others`. A mesma declaração libera os endereços na política de conteúdo, escreve o nome no aviso, lista os cookies e pergunta de novo a todos. Uma empresa posta no contêiner sem ser declarada aqui é barrada.
5. A categoria sai do que foi declarado. O contêiner carrega só com o aceite de todas as categorias dele, porque um modelo da galeria não é obrigado a respeitar o Consent Mode. Quem aceita só uma das duas não é medido por um contêiner misto.
6. Em `others` não entram endereços em que qualquer pessoa publica um script (`cdn.jsdelivr.net`, `unpkg.com`, `storage.googleapis.com` e parecidos), curingas de domínios de muitos donos ou de nuvem, nem o próprio site como origem de script. Um deles bastaria para um modelo carregar código qualquer. A lista é curta e não prova que os outros endereços são seguros.
7. Um serviço ligado direto e declarado no contêiner, nas mesmas páginas, gera um aviso, e não uma recusa: só quem conhece o contêiner sabe se a conta é a mesma.
8. O modo de visualização do Tag Manager fica de fora: pede outras origens do Google em toda página.

**O que quem edita o contêiner pode fazer.** Criar, mudar e tirar tags do Google e modelos, e enviar às empresas declaradas o que a página mostra e o que se digita nela, inclusive em formulários. Também pode criar um modelo que carregue outro contêiner do Google fora da lista de bloqueio. Esse outro contêiner conseguiria pôr marcação na página, sem script. Não pode rodar código escrito por ele, enviar a um endereço não declarado, nem agir no painel, na prévia ou nas telas de login e senha. É menos do que pode um script `custom`, e ainda é confiança: o acesso ao contêiner vale como acesso à medição do site.

**Custo.** Mudar o contêiner pode pedir uma mudança aqui. Tags de HTML personalizado precisam virar modelos da galeria. O comportamento das listas foi lido na documentação do Google e testado com um contêiner simulado. Falta a prova com um contêiner de verdade.
