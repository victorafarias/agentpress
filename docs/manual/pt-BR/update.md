# Atualizar

Instalar uma versão nova sem tirar o site do ar, e voltar se algo falhar.

## Pelo painel

Em **Sistema**, **Versão** mostra a versão instalada e se há outra. O botão de atualizar pede a sua senha e começa em instantes. O site continua no ar.

Um agente com a permissão de cuidar do sistema pode fazer o mesmo com a ferramenta `system_update`.

## Correções de segurança

**Instalar correções de segurança sozinho** vem ligado. Só entram versões marcadas como correção de segurança. Você recebe um e-mail quando acontece.

## O que o sistema faz

1. Confere a assinatura do pacote. Um arquivo com um byte diferente é recusado.
2. Faz uma cópia do banco.
3. Prepara a versão nova ao lado da atual e troca as duas de uma vez.
4. Observa. Se a versão nova falhar, a anterior volta sozinha, na mesma visita ou na seguinte.

Se a troca for interrompida em qualquer ponto, até por queda do servidor, o site continua no ar com uma das duas versões inteiras. O motivo de uma volta aparece em **Sistema** e chega por e-mail.

## Se o servidor não acessa a internet

1. Baixe os dois arquivos da versão na página de publicações do projeto: o ZIP e `agentpress-atualizacao.json`.
2. Crie a pasta `agentpress-dados/atualizacao` e envie os dois para lá, sem mudar os nomes.
3. Em **Sistema**, use **Procurar agora**.

A assinatura é conferida do mesmo jeito.

## À mão

Se a atualização pelo painel não for possível, extraia o ZIP e envie de novo as pastas `agentpress` e `assets` e o arquivo `index.php`, substituindo os que existem. Não toque em `agentpress-dados` nem em `media`. A primeira visita atualiza o banco. Faça uma [cópia de segurança](backup.md) antes: por este caminho não há volta automática.

Confira o arquivo baixado comparando o resultado deste comando com o que está na página da publicação:

```sh
sha256sum agentpress-0.9.0.zip
```

## Plugins

Se um plugin não funciona com a versão nova, a atualização não começa e a tela diz por quê. Peça ao agente uma versão compatível.
