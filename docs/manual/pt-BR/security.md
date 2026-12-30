# Segurança

O que o sistema protege, o que ele não protege e o que depende de você.

## O que ele faz

- O instalador some depois de usado, e o núcleo e os dados não abrem pela internet.
- Cada agente tem o próprio acesso, com permissões, prazo e, se você quiser, só de certos endereços IP.
- Toda ação de agente ou pessoa entra em um registro encadeado: apagar ou mudar uma linha por fora aparece em **Sistema**.
- Senhas e chaves de outros sistemas ficam cifradas e nunca aparecem em resposta, erro ou registro.
- Um formulário só envia respostas a outro sistema se o domínio estiver na lista que você faz no painel. A senha de um cadastro passa pelo site e não é guardada.
- Cores, bordas e posições de um bloco vêm de uma lista fechada, sem CSS livre. Um bloco que flutua não consegue cobrir a página.
- Um SVG enviado perde scripts, eventos e endereços de fora, e abre sem poder executar nada.
- Nenhum serviço de fora recebe dados do visitante até o proprietário ligar: Google Fonts e a verificação antirrobô vêm desligados.
- Textos escritos por visitantes chegam aos agentes marcados como não confiáveis, e quem lê mensagens não pode instalar código nem mudar os ajustes do site, que ligam scripts de outras empresas.
- Atualizações são assinadas. A chave que assina não fica em servidor nenhum.

## O que ele não faz

- Não contém um agente com permissão de código. Ele controla o servidor: pode ler a senha do banco e, em muitas hospedagens, chegar aos outros sites da mesma conta. O ensaio e a volta automática protegem contra erro, não contra má-fé.
- Não protege a conta da hospedagem. Quem entra nela tem os arquivos e o banco.
- Não julga o que o agente escreve. Preço errado e promessa indevida são publicados do mesmo jeito. Leia o **Histórico**.

## O que depende de você

1. Ligue a **Verificação em duas etapas** em **Sua conta** e guarde os **Códigos de recuperação** fora do celular.
2. Dê o menor perfil que resolve. **Construtor** monta um site inteiro sem código.
3. Um acesso por agente, com prazo. Revogue o que não usa.
4. Tenha uma [cópia de segurança](backup.md) fora da hospedagem. Ela contém a chave do site: guarde como uma senha.
5. Deixe ligado **Instalar correções de segurança sozinho**.
6. Se for usar plugins, prefira uma conta de hospedagem só para o site.

## Se um token vazou

1. **Pausar agentes**, no alto da tela.
2. Em **Agentes**, abra o agente e use **Revogar agente**.
3. Em **Histórico**, veja o que ele publicou e use **Desfazer** no que não deveria estar lá. Membros, e as configurações e os redirecionamentos gravados fora de um pacote, mudam na hora e não aparecem ali: peça a um agente de confiança para conferi-los. Em **Pessoas**, veja você se conhece todos os serviços de **Cookies e medição** e os **Sites que recebem a campanha**.
4. Se ele tinha permissão de código, trate o servidor como invadido: troque a senha do banco e da hospedagem, instale em uma conta limpa e restaure uma cópia anterior ao vazamento.

## Se alguém entrou na sua conta

Troque a senha em **Sua conta**: as outras sessões caem na hora. Gere códigos novos e confira **Equipe** em **Pessoas**.

## Dados pessoais

As visitas só são medidas com cookie depois do aceite, e o endereço IP não é guardado junto delas. As mensagens têm prazo para sumir. O texto do aviso de privacidade é um modelo: peça a alguém da área para validar.

## Relatar uma falha do sistema

Não abra um relato público. O caminho está no arquivo `SECURITY.md` do projeto.
