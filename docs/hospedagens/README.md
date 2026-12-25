# Hospedagens verificadas

O que funciona e o que não funciona em cada provedor. Uma linha só entra aqui com um relatório da sonda e um site completo instalado, na versão indicada.

| Hospedagem | Plano | Versão | Site completo | Agentes por token | Agentes por OAuth | Plugins com ensaio | Observações |
| --- | --- | --- | --- | --- | --- | --- | --- |
| | | | | | | | Nenhuma verificada ainda |

Servidores locais em que cada mudança é testada: Apache 2.4, nginx 1.28 com PHP-FPM e OpenLiteSpeed, com MySQL 8.4 e MariaDB 10.11.

## Como verificar uma hospedagem

Leva uns 20 minutos e não mexe em outros sites da conta, desde que você use um subdomínio com pasta própria.

1. Crie um subdomínio de teste, com HTTPS. Se o provedor deixar escolher, crie-o como um site próprio, e não dentro da pasta do site principal: ali os dados do teste ficam na pasta pública do outro site, protegidos só pelo `.htaccess`.
2. Envie `agentpress-sonda.php`, gerado por `php tools/sonda/gerar.php`, para a pasta dele e abra no navegador. Guarde o relatório em JSON e apague o arquivo. No OpenLiteSpeed, `enderecos` e `vazamento` podem sair reprovados, porque ele guarda as regras antigas até ser reiniciado; vale o que o instalador medir.
3. Instale o AgentPress a partir do ZIP, seguindo só o [manual](../manual/pt-BR/install.md). Anote onde você parou para pensar.
4. Conecte um agente por token e outro por OAuth. Peça uma página com imagem e um formulário, e envie uma mensagem por ele.
5. Com um acesso de código, peça um plugin pequeno.
6. Agende o cron e veja, em **Sistema**, se o sinal chega.
7. Repita os passos 2 e 4 com a rede de distribuição (CDN) do provedor ligada, se houver.
8. Crie `docs/hospedagens/<nome>.md` com o relatório, os resultados e a data, e acrescente a linha na tabela.

Tire do relatório o domínio, o caminho das pastas e o usuário antes de publicar.
