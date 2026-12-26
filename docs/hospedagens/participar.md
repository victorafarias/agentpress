# Testar o AgentPress na sua hospedagem

*English below.*

Leva uns 20 minutos e ajuda a montar a [lista do que funciona](README.md). O AgentPress ainda é beta: use um subdomínio de teste, com pasta própria e HTTPS, e nunca um site em produção.

## Só ver se a hospedagem serve (5 minutos)

1. Baixe `agentpress-sonda.php` na [página de publicações](https://github.com/victorafarias/agentpress/releases/latest) e envie para a pasta do subdomínio.
2. Abra o endereço dele no navegador e copie o relatório.
3. Apague o arquivo.

## Teste completo (mais 15 minutos)

1. Baixe o ZIP da mesma página e instale só com o [manual](../manual/pt-BR/install.md). Anote onde você parou para pensar.
2. Conecte um agente e peça uma página com um formulário. Envie uma mensagem por ele.
3. Agende o comando que aparece em **Sistema** e veja, uma hora depois, se o agendador está funcionando.
4. Se quiser medir a velocidade, envie `agentpress-medir.php` para a pasta do site, entre no painel e abra o endereço dele. Guarde o relatório e apague o arquivo.

Não peça plugins em uma conta que tenha outros sites: em muitas hospedagens, o código de um alcança os outros.

## Contar o resultado

Use [Testei em uma hospedagem](https://github.com/victorafarias/agentpress/issues/new?template=hospedagem.yml), mesmo que nada tenha funcionado. O relato é público: tire do relatório o domínio, os caminhos e o usuário. Falha de segurança não vai ali, veja [SECURITY.md](../../SECURITY.md).

---

# Test AgentPress on your hosting

It takes about 20 minutes and helps build the [list of what works](README.md). AgentPress is still in beta: use a test subdomain, with its own folder and HTTPS, never a live site.

## Just check whether the hosting is suitable (5 minutes)

1. Download `agentpress-sonda.php` from the [releases page](https://github.com/victorafarias/agentpress/releases/latest) and upload it to the subdomain's folder.
2. Open its address in the browser and copy the report.
3. Delete the file.

## Full test (15 more minutes)

1. Download the ZIP from the same page and install it using only the [manual](../manual/en/install.md). Note where you had to stop and think.
2. Connect an agent and ask for a page with a form. Send a message through it.
3. Schedule the command shown in **System** and check, an hour later, that the scheduler is working.
4. To measure speed, upload `agentpress-medir.php` to the site's folder, sign in to the panel and open its address. Keep the report and delete the file.

Do not ask for plugins in an account that has other sites: on many hostings, code in one can reach the others.

## Tell us the result

Use [I tested on a hosting](https://github.com/victorafarias/agentpress/issues/new?template=hospedagem.yml), even if nothing worked. The report is public: remove the domain, paths and user from it. Security flaws do not go there, see [SECURITY.md](../../SECURITY.md).
