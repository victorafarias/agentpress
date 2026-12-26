# Resolver problemas

Procure pelo que você está vendo.

Comece por **Sistema**: a parte **Situação** diz o que está em atenção. Um agente faz o mesmo com `site_diagnose`.

## Não consigo entrar no painel

**Esqueci a senha** envia um link por e-mail. Se o site não envia e-mails:

1. Na pasta `agentpress-dados`, crie um arquivo chamado `RECUPERAR` com o e-mail da conta dentro.
2. Abra `/painel/esqueci` no navegador.
3. Abra o arquivo de novo: o conteúdo virou um link. Ele vale por uma hora e uma vez só.

Sem o celular da verificação em duas etapas, use um dos **Códigos de recuperação**. Sem os códigos também, siga os três passos acima: o link do arquivo desliga a verificação.

## O painel diz "Conexão segura obrigatória"

Ative o certificado gratuito no painel da hospedagem e abra o endereço com `https://`.

## Apareceu uma página com código do erro

O código localiza o registro em `agentpress-dados/storage/logs`, no arquivo do dia. Procure por ele e mostre o trecho ao seu agente ou a quem cuida da hospedagem. Senhas e tokens não aparecem ali.

## O agente não conecta

| O que ele recebe | O que é |
| --- | --- |
| `invalid_token` | Token errado, vencido, revogado ou criado para outro endereço. Crie outro em **Agentes** |
| `authorization_required` | O programa não mandou o token, ou o servidor removeu o cabeçalho `Authorization`. Peça à hospedagem para repassá-lo ao PHP. Enquanto isso, mande o token no cabeçalho `X-AgentPress-Token` |
| Uma página 403 do servidor | O firewall da hospedagem bloqueou. Veja abaixo |
| `agents_paused` | Os agentes estão pausados. Use **Retomar agentes** |
| Uma página 404 | O endereço precisa terminar em `/mcp`. No nginx, falta a configuração de [Instalar](install.md) |

### Firewall da hospedagem

Alguns firewalls confundem textos com código com um ataque. Peça à hospedagem uma exceção só para o endereço `/mcp`. Em servidores com ModSecurity, a regra é:

```apache
SecRule REQUEST_URI "@rx ^/mcp(?:$|\?)" "id:1000100,phase:1,pass,nolog,ctl:ruleEngine=Off"
```

O AgentPress confere cada chamada nesse endereço: token, permissão, formato e limite de uso.

## Publicações agendadas ou e-mails atrasam

**Agendador da hospedagem** em atenção quer dizer que o comando não rodou na última hora. Confira se o caminho do PHP é o da versão que aparece embaixo do comando. Em muitas hospedagens o comando `php` aponta para uma versão antiga, e a certa tem um nome como `/usr/bin/php8.3`.

## Os e-mails não chegam

Em **Sistema**, use **Salvar e enviar teste**. A causa aparece na tela e em **Tarefas que falharam**. Se o teste sai e não chega, veja a caixa de spam e use um servidor SMTP com um remetente do seu próprio domínio.

Se a causa diz que a hospedagem recusou a função mail(), só o SMTP resolve. Crie uma caixa de e-mail no painel da hospedagem e preencha em **Sistema** o servidor, a porta, o endereço e a senha dela. Na Hostinger, o servidor é `smtp.hostinger.com` e a porta, 465.

Resolvida a causa, volte a **Tarefas que falharam**: **Reenviar** põe o e-mail de novo na fila, e **Dispensar** desiste dele e apaga o aviso. Um link de senha antigo já pode ter vencido; nesse caso, dispense e peça outro.

## O site quebrou depois de uma mudança

- Conteúdo ou aparência: **Histórico**, **Desfazer**.
- Um plugin: **Plugins**, **Desligar todos os plugins**. Sem painel, crie um arquivo vazio chamado `SAFE_MODE` na pasta `agentpress-dados`, e apague-o quando resolver.
- Uma atualização: a versão anterior volta sozinha em até algumas visitas. O motivo fica em **Sistema**.
- Nada disso resolveu: [restaure no mesmo lugar](backup.md).

## "O site está em manutenção"

O sistema não conseguiu falar com o banco de dados. Quase sempre é passageiro. Se a senha do banco mudou, corrija-a em `agentpress-dados/config.php`.

## A atualização ou a cópia não anda

As duas rodam em segundo plano. Sem o agendador, só avançam a cada visita. Se ficaram em **Tarefas que falharam**, a causa está ao lado.
