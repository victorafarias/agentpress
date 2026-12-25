# Instalar

Do arquivo ZIP ao painel, sem linha de comando.

## O que a hospedagem precisa ter

- PHP 8.3 ou mais novo, com as extensões `pdo_mysql`, `mbstring`, `openssl`, `sodium`, `curl`, `fileinfo`, `dom`, `zip` e `gd` (ou `imagick`).
- MySQL 8.0 ou MariaDB 10.6, ou mais novos.
- Certificado HTTPS. O painel e os agentes não funcionam sem ele.

Não precisa saber se a sua tem tudo isso. O instalador confere e diz como corrigir.

## Passo a passo

1. No painel da hospedagem, crie um banco de dados vazio. Anote o nome do banco, o usuário e a senha.
2. Envie o conteúdo do ZIP para a pasta do seu domínio, que quase sempre se chama `public_html`. Os gerenciadores de arquivos costumam ter a opção de extrair o ZIP lá mesmo.
3. Abra o endereço do site no navegador. O instalador aparece sozinho e passa por seis passos: **Idioma**, **Servidor**, **Banco**, **Site**, **Sua conta** e **Privacidade**.
4. No último passo, use **Instalar**. Você cai no painel, já como **Proprietário**.

Se o banco ficar em outro servidor, o instalador pede um código que ele gravou nos seus arquivos. É a prova de que a hospedagem é sua.

Depois de instalado, o instalador deixa de existir. Quem abrir o endereço dele recebe uma página não encontrada.

## Logo depois

Duas coisas em **Sistema** fazem diferença:

1. **Agendador**: agende o comando que aparece na tela a cada 5 minutos, no painel da hospedagem (procure por "Cron" ou "Tarefas agendadas"). Sem ele, publicações agendadas, e-mails e cópias só andam quando alguém visita o site. A tela mostra a linha inteira, com o horário no começo:

```text
*/5 * * * * php /home/usuario/public_html/agentpress/core/cron.php >/dev/null 2>&1
```

Se a hospedagem tiver um campo só, cole a linha inteira. Se o horário tiver campos próprios, escolha lá a cada 5 minutos e cole só o comando:

```sh
php /home/usuario/public_html/agentpress/core/cron.php
```

Algumas, como a Hostinger, já trazem escrito o começo do comando, até a pasta da sua conta. Nelas, complete só com o resto do caminho.

2. **Envio de e-mail**: preencha e use **Salvar e enviar teste**. Um servidor SMTP entrega melhor que o envio da hospedagem, que costuma ter limite por minuto e por dia.

Depois, [conecte um agente](connect.md) e peça a primeira página.

## Onde cada coisa fica

```text
public_html/
  index.php          a entrada do site
  assets/            estilos e scripts do sistema
  media/             suas imagens e arquivos públicos
  agentpress/        o sistema, trocado inteiro a cada atualização
  agentpress-data.php  diz onde está a pasta de dados deste site
agentpress-dados/    seu site: configuração, plugins, cópias e registros
```

Nunca apague `agentpress-dados` nem `media`. Se a hospedagem não deixar gravar acima da pasta pública, `agentpress-dados` fica dentro dela, com o acesso fechado, e o instalador só continua se confirmar que está fechado.

## Mais de um site na mesma conta

Cada site é uma instalação completa: repita os passos na pasta de cada domínio. Eles podem usar o mesmo banco, com um **Prefixo das tabelas** diferente em cada um.

Quando as pastas de dois sites ficam lado a lado, o segundo guarda os dados em uma pasta com um final próprio, como `agentpress-dados-4f21de`. O arquivo `agentpress-data.php` de cada site diz qual é a dele. Onde este manual fala em `agentpress-dados`, use essa.

## nginx

Apache e LiteSpeed usam o arquivo `.htaccess` que já vem no pacote. No OpenLiteSpeed, reinicie o servidor depois de enviar os arquivos, porque ele pode continuar com as regras antigas. O nginx ignora esse arquivo: copie a configuração do arquivo `nginx.conf.exemplo`, que está na pasta `agentpress`, trocando o domínio, os certificados e o endereço do PHP. Sem ela, os arquivos internos ficam expostos e o instalador se recusa a continuar.
