# Pedir plugins

O que muda quando o agente escreve código, e o que conferir antes e depois.

Um plugin dá ao site um comportamento novo: receber reservas, calcular um preço, avisar outro sistema. Para páginas, visual e formulários, não é preciso plugin.

## Antes

1. Entenda o risco: quem usa um acesso com permissão de código controla o servidor inteiro, inclusive os outros sites da mesma conta. Dê só a um agente em que você confia, e prefira uma conta de hospedagem só para este site.
2. Ligue a **Verificação em duas etapas** em **Sua conta**.
3. Crie um acesso com o perfil **Desenvolvedor**. O sistema não deixa juntar código com mensagens ou pessoas no mesmo acesso: uma mensagem maliciosa no formulário poderia dar ordens ao agente que instala plugins.
4. Tenha uma [cópia de segurança](backup.md) recente.

## O pedido

Diga o que deve acontecer, para quem e o que não pode acontecer. Um exemplo:

> Quero receber pedidos de reserva: quarto, entrada, saída e e-mail. Não pode haver duas reservas confirmadas para o mesmo quarto nas mesmas datas. Quero confirmar cada uma por um link no e-mail.

O agente escreve, o sistema confere o código e ensaia a versão em cópias das tabelas, sem enviar e-mails. Só depois ela vai ao ar.

## O que o sistema faz sozinho

- Por 24 horas a versão fica **No ar, em observação**. Qualquer falha traz a anterior de volta. Se não houver anterior, o plugin é desligado.
- Se a hospedagem não deixa o site chamar a si mesmo, não há ensaio. A observação dura 72 horas e é mais rígida.
- O painel não carrega plugins: ele abre mesmo com um plugin quebrado.

Isso protege contra erros. Não protege contra um código feito de má-fé.

## O que conferir

Em **Plugins**, abra o plugin:

- **O que ele declara usar** lista tabelas, cookies e outros sistemas que ele chama. Estranhou algum, pergunte ao agente.
- **Configurações** guarda chaves e senhas de outros sistemas, cifradas. Nunca passe uma senha na conversa com o agente.
- **Incidentes** mostra o que falhou. O agente vê a mesma lista e pode corrigir.
- **Ver código** abre os arquivos, só para leitura.

## Voltar atrás

- **Desligar** tira o plugin do ar. Os dados dele continuam guardados.
- Para voltar a uma versão anterior, use o botão ao lado de **Versões**.
- **Desligar todos os plugins** serve para quando algo está errado e a causa não está clara. Sem painel, crie um arquivo vazio chamado `SAFE_MODE` na pasta `agentpress-dados`.

Os detalhes para quem escreve o código estão nos guias [plugins](agentes/plugins.md) e [plugin-api](agentes/plugin-api.md).
