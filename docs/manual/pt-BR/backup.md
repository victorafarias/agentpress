# Cópia de segurança

Copiar o site inteiro em um arquivo, restaurar e mudar de hospedagem.

## Fazer

Em **Sistema**, **Cópias de segurança**, use **Fazer uma cópia agora**. Ela roda em segundo plano, com o site no ar. Quando terminar, use **Baixar** e guarde o arquivo fora da hospedagem.

Um agente com a permissão de cuidar do sistema também pode fazer, com a ferramenta `backup_create`. Ele não consegue baixar o arquivo.

O arquivo `.tar` tem o banco, as imagens, os plugins com os dados deles e a chave que abre os segredos do site. Quem tem esse arquivo tem o site: contas, mensagens e senhas de outros sistemas. Guarde como guardaria uma senha.

O sistema também copia o banco e os plugins antes de cada atualização. Elas ficam em `agentpress-dados/storage/copias`. As pedidas no painel ficam até você apagar, no máximo 10. As dos agentes e as feitas antes de atualizar são trocadas pelas mais novas.

## Restaurar em outra hospedagem

Restaure só cópias feitas por você. Uma cópia traz os plugins, que são código: quem a montou passa a controlar o servidor.

1. Envie o pacote do AgentPress para a hospedagem nova, da mesma versão ou de uma mais nova, como em [Instalar](install.md).
2. Envie o arquivo da cópia para a pasta acima da pasta do site, pelo gerenciador de arquivos.
3. Abra o endereço. Passe por **Idioma**, **Servidor** e **Banco**, com um banco vazio.
4. No passo seguinte, siga **Já tenho um site: restaurar uma cópia de segurança**.
5. Escolha a cópia e use **Restaurar**. A página avança sozinha. Se parar, ela continua de onde estava.
6. Entre com a conta de sempre.

As páginas, as imagens, as contas e o histórico ficam iguais. Três coisas mudam de propósito:

- O endereço. Os links passam a usar o domínio novo.
- Os agentes. O token vale só para o endereço que o criou. Se o domínio mudou, crie acessos novos. Se é o mesmo, eles continuam funcionando.
- O agendador. Ele fica na hospedagem, não no site. Agende de novo, como em [Instalar](install.md).

## Restaurar no mesmo lugar

Para quando o site quebrou e a volta automática não resolveu. Nada é apagado neste caminho, então você pode desistir no meio.

1. Baixe a cópia, se ainda conseguir, para ter uma fora da hospedagem.
2. Crie um banco novo e vazio no painel da hospedagem.
3. Na pasta `agentpress-dados`, mude o nome de `config.php` para `config-antigo.php`. O site passa a mostrar o instalador, então siga logo para o próximo passo.
4. Abra o endereço e faça os passos 3 a 6 acima, com o banco novo. A cópia já aparece na lista, porque o instalador procura também em `agentpress-dados/storage/copias`.

Para desistir, dê a `config-antigo.php` o nome de antes.

Quando tudo estiver certo, apague o banco antigo e o arquivo `config-antigo.php`.

## Conferir que a cópia presta

Uma cópia que nunca foi restaurada é uma esperança. Uma vez, restaure em um endereço de teste, com outro banco, e compare. O sistema confere cada arquivo e recusa uma cópia incompleta ou alterada, mas só o ensaio mostra que você sabe o caminho.
