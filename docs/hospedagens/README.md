# Hospedagens verificadas

**Quer testar a sua?** O roteiro curto, em português e inglês, está em [participar](participar.md).

O que funciona e o que não funciona em cada provedor. Uma linha só entra aqui com um relatório da sonda e um site completo instalado, na versão indicada.

| Hospedagem | Plano | Versão | Site completo | Agentes por token | Agentes por OAuth | Plugins com ensaio | Observações |
| --- | --- | --- | --- | --- | --- | --- | --- |
| [Hostinger](hostinger.md) | Compartilhado | 0.9.0 | Páginas, imagens, formulário e e-mail | Sim | Sim | Não testado | Funciona com a CDN ligada e dentro das metas de velocidade. E-mail só por SMTP. Falta testar um plugin |

Servidores locais em que cada mudança é testada: Apache 2.4, nginx 1.28 com PHP-FPM e OpenLiteSpeed, com MySQL 8.4 e MariaDB 10.11.

## Como verificar uma hospedagem

Você precisa de três arquivos: o ZIP do AgentPress, `agentpress-sonda.php` e `agentpress-medir.php`. A partir da 0.9.2, os três estão na [página de publicações](https://github.com/victorafarias/agentpress/releases/latest). Os de uma versão que ainda não saiu estão na [integração contínua](https://github.com/victorafarias/agentpress/actions/workflows/ci.yml), no fim da página da execução, em **Artifacts**. Na sua máquina, `php tools/sonda/gerar.php` cria os dois últimos em `build/`.

Leva uns 20 minutos e não mexe em outros sites da conta, desde que você use um subdomínio com pasta própria.

1. Crie um subdomínio de teste, com HTTPS. Se o provedor deixar escolher, crie-o como um site próprio, e não dentro da pasta do site principal: ali os dados do teste ficam na pasta pública do outro site, protegidos só pelo `.htaccess`.
2. Envie `agentpress-sonda.php` para a pasta dele e abra no navegador. Guarde o relatório em JSON e apague o arquivo. No OpenLiteSpeed, `enderecos` e `vazamento` podem sair reprovados, porque ele guarda as regras antigas até ser reiniciado; vale o que o instalador medir.
3. Instale o AgentPress a partir do ZIP, seguindo só o [manual](../manual/pt-BR/install.md). Anote onde você parou para pensar.
4. Conecte um agente por token e outro por OAuth. Peça uma página com imagem e um formulário, e envie uma mensagem por ele.
5. Com um acesso de código, peça um plugin pequeno.
6. Agende o cron e veja, em **Sistema**, se o sinal chega.
7. Envie `agentpress-medir.php` para a pasta do site, ao lado do `index.php`, entre no painel e abra `/agentpress-medir.php`. Ele mede o painel, a página pública e a leitura pelos agentes com 100 mil visualizações por mês, compara com as metas do plano e apaga o que criou. Por linha de comando, `php agentpress-medir.php` faz o mesmo, e `php agentpress-medir.php limpar` só apaga o que uma medição interrompida deixou. Guarde o relatório e apague o arquivo.
8. Repita os passos 2 e 4 com a rede de distribuição (CDN) do provedor ligada, se houver.
9. Crie `docs/hospedagens/<nome>.md` com o relatório, os resultados e a data, e acrescente a linha na tabela.

Tire do relatório o domínio, o caminho das pastas e o usuário antes de publicar.
