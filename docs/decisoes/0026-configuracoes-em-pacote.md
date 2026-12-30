# 0026. Configurações, medição, redirecionamentos, termos e mídia podem esperar em um pacote

**Situação:** pedida pela pessoa responsável em 30/12/2026. Muda em parte a [0005](0005-gravacoes-imediatas.md).

**Contexto.** A 0005 deixou cinco ferramentas gravando na hora, porque "configuração não tem rascunho útil". O uso mostrou o contrário: trocar um evento de conversão ou o telefone da organização é parte do mesmo pedido que muda a página, e a pessoa quer ver antes. Sem isso, metade do pedido ia ao ar sozinha, e desfazer o pacote deixava essa metade no lugar.

**Decisão.**

1. `settings_update`, `tracking_save`, `redirect_save`, `term_save` e `media_update` aceitam `changeset_id`. Sem ele, tudo como antes, e a resposta diz que a mudança já está no ar (`live` e `note`).
2. O que espera fica em `ap_staged_writes`, com o valor de antes e o de depois. O valor de antes é o do site quando a mudança foi preparada. Se ele não for mais esse na publicação, ou no desfazer, nada entra (`live_value_changed`): quem gravou direto no site não perde o trabalho em silêncio.
3. Cada serviço continua dono da própria regra: `SettingsEditor`, `Redirects`, `Terms` e `MediaLibrary` conferem do mesmo jeito com e sem pacote, e só o último passo muda. Para ler, eles perguntam a `StagedWrites`, que só responde quando há um pacote por cima do que está no ar.
4. `ChangesetExtensions` passa a ter mais de uma peça (`ChangesetParts`), na ordem em que vão ao ar. Termos, mídia e configurações entram antes das páginas, que podem citá-los. Redirecionamentos entram depois, porque ocupam o endereço que uma página deixou.
5. Publicar ou desfazer pede a permissão de quem grava aquilo: `code:write` para plugins e `settings:write` para configurações, medição e redirecionamentos. Quem só publica conteúdo não muda o que é do site inteiro.
6. A versão do aviso de cookies é calculada ao publicar, e não ao preparar: só então se sabe se o texto mudou para quem visita.
7. Na prévia, a medição sai no HTML com uma marca que nenhum script lê, sem abrir a política de conteúdo. O aviso de cookies aparece quando o pacote muda algo que ele mostra, e a escolha feita ali não é registrada. A barra da prévia lista o que a página não mostra.

**Consequências.**

- Sites e agentes que não enviam `changeset_id` não percebem diferença, fora os campos novos na resposta.
- `visibility` e `groups` de um arquivo só mudam ao publicar, também na prévia: o arquivo troca de pasta, e isso não tem como valer para uma visita só.
- Um termo criado em um pacote não sai se outro conteúdo passou a usá-lo (`term_in_use`).
- Membros e grupos continuam valendo na hora, pelos motivos da 0005.
- A prova é `SettingsInChangesetTest`.

**Descartado.** Guardar cada configuração como objeto com versões, como páginas e tema: as gravações diretas do painel e das ferramentas teriam de virar pacotes, e o histórico das pessoas encheria de mudanças que elas não pediram. Fazer a prévia dentro de uma transação desfeita no fim: seguraria linhas de configuração a cada página aberta por quem revisa.
