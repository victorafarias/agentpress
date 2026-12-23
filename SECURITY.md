# Segurança

**Não abra uma issue pública para relatar uma falha.** Use o botão "Report a vulnerability" na aba Security do repositório. Inclua a versão, os passos e o efeito.

O AgentPress ainda não tem versão publicada, então não há versões com suporte. A política de prazos e versões atendidas será definida antes da 1.0.

## O que não é falha

Quem tem um token com a permissão `code:write` controla o servidor: pode ler a senha do banco e, em muitas hospedagens, chegar aos outros sites da mesma conta. Isso é inerente a permitir PHP livre. A rede de segurança dos plugins protege contra erro, não contra má-fé. Os detalhes estão na seção 8 do [plano de concepção](docs/plano-de-concepcao.md).
