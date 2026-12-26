# 0015. Formulários enviam a uma API de fora, só para onde o proprietário deixou

**Contexto.** Um cadastro ou uma página de campanha precisa criar a conta no sistema do dono do site e mostrar, no próprio formulário, o que esse sistema respondeu. Isso traz para o site três coisas que ele não tinha: a senha de um visitante, uma chave de outro sistema e uma chamada de rede enquanto a pessoa espera. Quem monta o formulário é um agente, que lê textos de terceiros e pode ser enganado.

**Decisão.**

1. O servidor faz a chamada (`remote_action`), por HTTPS, com o mesmo cliente das outras chamadas de saída: endereço público fixado, sem redirecionamentos, resposta limitada e no máximo 15 segundos de espera.
2. O domínio de destino precisa estar na lista que o proprietário faz no painel, como já acontece com os endereços de aviso. Sem isso, um agente enganado poderia trocar o destino e receber as senhas. A conferência acontece ao gravar e de novo a cada envio.
3. Uma chave aparece no formulário só pelo nome, `{secret:NOME}`. O valor é guardado no painel, cifrado, ou vem da variável de ambiente `AGENTPRESS_SECRET_NOME`. Uma chave escrita direto na definição é recusada, porque ela ficaria no histórico e na leitura dos agentes.
4. O campo `password` só existe em formulário com `remote_action` e precisa ir para algum lugar. O valor não entra na mensagem guardada, no e-mail, no log, no evento de plugins, na página de erro nem na chave que evita envio repetido.
5. Guardar é padrão. Com `store_submissions: false`, nada fica no site, nenhum e-mail sai e nenhum plugin é avisado. Quando guarda, guarda depois do sim da API.
6. O que a API escreve é texto de terceiro: sem marcação, até 300 caracteres, sem as senhas e as chaves que ela possa ter repetido, e escapado como qualquer valor.
7. Uma falha da API responde 422 ao visitante, e não 5xx: hospedagens e CDNs trocam a página de um 5xx pela delas, e a pessoa perderia o que digitou.
8. Os limites de envio são maiores que os de um formulário comum e contados à parte. Em uma campanha, muitas pessoas chegam pela mesma rede de celular, com o mesmo IP. Quem limita tentativas por pessoa é a API.
9. O mesmo envio não vai duas vezes. O segundo espera o primeiro terminar, e um igual ao que deu certo há até dois minutos recebe o mesmo resultado, sem nova chamada.

Nos redirecionamentos por aparelho e nas cores por página, a regra é a mesma do cache de páginas: o que depende de quem visita não pode estar em um arquivo pronto. Uma página com regra por aparelho sai do cache e responde com `no-store`. Já a variante de cor é igual para todos, vai no HTML e continua em cache.

**Custo.** O proprietário dá um passo no painel antes do primeiro cadastro. Enquanto a API não responde, um processo do PHP fica ocupado, por até 15 segundos. A API vê o endereço do servidor, não o do visitante, e não pode limitar por ele. Quando a resposta se perde no caminho, o site não sabe se a conta foi criada: ele diz que não conseguiu confirmar, e cabe à API recusar o e-mail repetido.
