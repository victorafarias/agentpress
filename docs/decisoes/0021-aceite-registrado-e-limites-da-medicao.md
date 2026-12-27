# 0021. O aceite só vale registrado, retirar vale na hora, e a medição fica longe de senhas e de quem lê mensagens

**Contexto.** Antes de publicar a 0.9.5, uma revisão testou a medição com a rede falhando, com páginas de cadastro e com um agente enganado. Com o servidor fora do ar ou com o limite de pedidos atingido, aceitar ligava tudo sem deixar registro, e retirar o aceite recarregava a página com tudo ligado de novo. Os scripts de anúncio carregavam em páginas em que a pessoa digita uma senha. E um mesmo agente podia ler mensagens de visitantes e ligar o script de outra empresa.

**Decisão sobre o aceite.**

1. Aceitar só vale depois que o servidor responde que registrou. Sem isso, nada novo carrega, `consent()` continua com o que valia, e o aviso volta com uma mensagem para tentar de novo. Um aceite sem registro não teria como ser provado.
2. Tirar é o contrário: vale na hora, no cookie do próprio navegador, com ou sem rede. O registro que faltou é refeito na página seguinte. Os scripts opcionais dos plugins saem junto com os serviços.
3. Quem sai da página por um formulário espera, por até um segundo, a fila e o script da empresa que já recebeu um evento e ainda está a caminho. Um serviço barrado por um bloqueador não faz ninguém esperar.

**Decisão sobre o que o script de fora alcança.**

4. Nenhum serviço carrega em uma página com campo de senha. O dono pode liberar cada serviço, com `password_pages`, porque a página de cadastro costuma ser a que a campanha precisa medir. O painel e as ferramentas dizem quais serviços ficaram de fora de quais páginas.
5. Nas telas do sistema, como a de entrar, os scripts opcionais dos plugins também não carregam. Os necessários continuam.
6. `gtm.js` é recusado fora de `google_tag_manager`. Por outro caminho, o contêiner carregaria sem dizer quem recebe os dados e sem as travas da [decisão 0019](0019-conteiner-do-tag-manager-em-modo-restrito.md).
7. Um nome de dado pessoal ou de segredo, como `email` ou `token`, não entra em `links.campaign_params` nem em `{query:...}`, e um valor com formato de e-mail nunca vira parâmetro. O que já estava em `links.campaign_params` continua valendo nos links, mas não nos eventos.

**Decisão sobre os agentes.**

8. `settings:write` passa a ter a mesma restrição de `code:write`: não se combina com `inbox:read` nem `people:manage`, no mesmo acesso ou em acessos do mesmo agente, nem usa ferramentas de plugin que devolvem textos de visitantes. As duas permissões põem um script na página. Os acessos que já somavam as duas coisas ficam só com a leitura, por uma migração.
9. `tracking_save` muda um serviço por vez, com a linha da lista travada. Antes, um agente precisava reenviar a lista inteira, e o que ele esquecesse sumia. O painel usa o mesmo serviço.
10. Um evento que espera um bloco, um atributo ou um formulário que não está no ar gera um aviso, não um erro: um tema ou um plugin pode desenhá-lo.
11. Uma regra nova não derruba o que já estava ligado. Um serviço gravado antes dela continua igual, com um aviso, e só passa pela regra quando alguém o muda.

**O que ficou para depois.** Código próprio em uma moldura isolada, sem acesso à página, e uma permissão só para scripts. As duas coisas aumentam o que precisa ser mantido e protegido, e nenhum site pediu ainda. Voltam quando houver um caso real.

**O que isso não garante.** Um contêiner servido de outro endereço, com outro nome de arquivo, não dá para reconhecer. A conferência de nomes evita engano, não má-fé: um dado pessoal em um parâmetro chamado `x` passa, a não ser que seja um e-mail. O endereço da página vai inteiro para as empresas, então dado pessoal não deve ir nele. E o campo de senha é procurado no que o servidor entrega: um que um script cria depois não é visto.

**Custo.** Quem mede uma página de cadastro para de medir ao atualizar, até liberar o serviço. Quem usava um agente só para montar o site e ler mensagens precisa de dois.
