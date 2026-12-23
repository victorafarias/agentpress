# 0005. Quatro ferramentas gravam na hora, fora de pacote

**Contexto.** Páginas, tipos, menus, tema, componentes e modelos passam por pacote de mudança. Quatro ferramentas não: `term_save`, `redirect_save`, `settings_update` e `media_update`.

**Decisão.** Elas valem na hora. Um termo ou um texto alternativo não quebra página, um redirecionamento só atende endereço que não existe mais, e configuração não tem rascunho útil. Cada chamada fica na auditoria com o valor anterior quando ele importa, e a descrição da ferramenta avisa o agente.

**Custo.** Não entram em "desfazer a última mudança". Para voltar, o agente grava o valor antigo.
