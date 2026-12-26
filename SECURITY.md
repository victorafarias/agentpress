# Segurança

*English below.*

**Não abra uma issue pública para relatar uma falha.** Use o botão "Report a vulnerability" na aba Security do repositório. Inclua a versão, os passos e o efeito. Escreva em português ou inglês. O relato fica visível só para você e para quem cuida do projeto, e os prazos de resposta estão na [política de versões](docs/politica-de-versoes.md).

## Versões atendidas

| Versão | Correções de segurança |
| --- | --- |
| 0.9 (beta), a mais recente | Sim |
| Qualquer outra | Não. Atualize |

Os sites instalados recebem correções de segurança sozinhos, a não ser que alguém tenha desligado a opção. O que vale a partir da 1.0 está na [política de versões](docs/politica-de-versoes.md).

## O que não é falha

Quem tem um token com a permissão `code:write` controla o servidor: pode ler a senha do banco e, em muitas hospedagens, chegar aos outros sites da mesma conta. Isso é inerente a permitir PHP livre. A rede de segurança dos plugins protege contra erro, não contra má-fé. Os detalhes estão na seção 8 do [plano de concepção](docs/plano-de-concepcao.md) e nas [revisões de segurança](docs/seguranca/).

---

# Security

**Do not open a public issue to report a flaw.** Use the "Report a vulnerability" button in the repository's Security tab. Include the version, the steps and the effect. Write in Portuguese or English. Only you and the maintainers can see the report. We answer within 2 days when someone without access can get in, read data or change the site, 5 days when someone with access gains more than they should, and 10 days otherwise.

Only the most recent 0.9 (beta) version gets security fixes. Installed sites receive them by themselves unless someone turned the option off. What applies from 1.0 on is in the [version policy](docs/politica-de-versoes.md).

Whoever holds a token with the `code:write` permission controls the server: it can read the database password and, on many hostings, reach the other sites in the same account. That comes with allowing free PHP and is not a flaw. The plugin safety net protects against mistakes, not against bad faith.
