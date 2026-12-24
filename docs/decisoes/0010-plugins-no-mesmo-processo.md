# 0010. Plugins rodam no mesmo processo, com um vigia em volta

**Contexto.** Hospedagem compartilhada não oferece contêiner, segundo usuário nem `exec()`. Um plugin escrito por agente roda onde o site roda. Então a escolha não é entre isolar ou não: é o que acontece quando ele falha.

**Decisão.**

1. A API pública é só o namespace `AgentPress\Plugin`. O resto do sistema pode mudar sem quebrar plugins. O contrato é gerado do código, guardado em `docs/contratos`, e um teste reprova quebra.
2. Toda entrada no código de um plugin passa por `Host::run`, que deixa uma marca em disco antes e tira depois. Erro, memória esgotada e tempo excedido trocam a versão na mesma requisição. Se o processo morre em silêncio, a marca que sobrou denuncia o plugin na requisição seguinte.
3. Cada versão é uma pasta que não muda mais. Voltar é trocar um ponteiro no banco.
4. O ensaio é uma chamada do site a si mesmo com a versão nova valendo só ali, sobre cópias das tabelas. E-mail, chamada externa e tarefa são anotados em vez de acontecer.
5. Eventos chegam pela fila, nunca no meio da requisição de quem os causou. Um plugin quebrado não impede ninguém de enviar um formulário.
6. O painel e as tarefas dele não carregam plugins. A tela Plugins lê só o banco e os arquivos.
7. Ativar, desativar e voltar são pacotes de mudanças, com o mesmo histórico e o mesmo desfazer do conteúdo.
8. A ferramenta de plugin tem permissão própria, dada por pessoa, e é marcada como texto de visitante até o plugin dizer o contrário.

**Custo.** Não há barreira contra má-fé: quem escreve código controla o servidor, e a [revisão de segurança 3](../seguranca/revisao-3.md) diz isso com todas as letras. A marca em disco custa uma escrita pequena por requisição que usa um plugin. E o ensaio depende de a hospedagem deixar o site chamar a si mesmo; quando não deixa, a observação dura 72 horas em vez de 24.
