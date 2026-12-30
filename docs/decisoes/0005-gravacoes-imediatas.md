# 0005. Algumas ferramentas gravam na hora, fora de pacote

**Situação:** mudada em parte pela [0026](0026-configuracoes-em-pacote.md). `settings_update`, `tracking_save`, `redirect_save`, `term_save` e `media_update` continuam valendo na hora, mas aceitam `changeset_id` para esperar a publicação. As de pessoas ficam como estão aqui.

**Contexto.** Páginas, tipos, menus, tema, componentes e modelos passam por pacote de mudança. Estas não: `term_save`, `redirect_save`, `settings_update`, `tracking_save`, `media_update` e, na fase 6, `member_save`, `member_group_save`, `member_erase` e `user_invite`.

**Decisão.** Elas valem na hora. Um termo ou um texto alternativo não quebra página, um redirecionamento só atende endereço que não existe mais, e configuração não tem rascunho útil. Pessoas não são conteúdo: suspender alguém ou apagar seus dados precisa valer agora, e desfazer um pacote não pode trazer de volta dados apagados. Cada chamada fica na auditoria com o valor anterior quando ele importa, e a descrição da ferramenta avisa o agente.

**Custo.** Não entram em "desfazer a última mudança". Para voltar, o agente grava o valor antigo.
