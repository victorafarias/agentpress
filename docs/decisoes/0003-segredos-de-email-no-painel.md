# 0003. E-mail se configura no painel, não por agente

**Contexto.** O painel é somente leitura, exceto acesso e emergência. A senha do SMTP, porém, precisa entrar por algum lugar. Pelo `settings_update`, ela passaria pelo contexto do agente e pelo provedor do modelo.

**Decisão.** Uma tela "Sistema" no painel configura e testa o envio de e-mail, mostra a situação do sistema e as tarefas que falharam. `settings_get` informa só se a senha está definida, e `settings_update` recusa segredos.

**Custo.** Uma exceção a mais na regra do painel somente leitura.
