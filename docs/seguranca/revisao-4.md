# Revisão de segurança 4: cópia, restauração e atualização

Feita em 24/12/2026, durante a fase 8. É uma revisão interna, feita por um agente de IA sobre o próprio código. **Não substitui um teste de invasão independente.** A forma da revisão final, antes da 1.0, é decisão da pessoa responsável pelo projeto.

**Resultado:** nenhuma falha alta ou crítica aberta. Os riscos que ficam estão no fim.

## Corrigido nesta revisão

| Gravidade | Problema | Correção |
| --- | --- | --- |
| Baixa | Nomes de coluna vindos da cópia entravam no SQL sem conferência. Uma cópia adulterada já traz código, então não dava acesso novo, mas um arquivo danificado podia virar um comando estranho | Só nomes comuns passam; o resto é cópia danificada |
| Baixa | O manual não dizia que restaurar a cópia de outra pessoa entrega o servidor a ela | Está escrito no manual e na tela de restauração |

## O que foi conferido

| Ameaça | Defesa | Onde se prova |
| --- | --- | --- |
| Pacote adulterado no caminho ou na página de publicações | Assinatura Ed25519 sobre versão, endereço, tamanho e SHA-256, conferida antes de abrir o ZIP | `UpdateTest`; `atualizacao.mjs`, com um byte trocado |
| Chave principal vazada | A reserva autoriza outra. O site guarda a troca e recusa o que a antiga assinar | `atualizacao.mjs`, em site instalado |
| Assinatura de um uso reaproveitada em outro | Um texto próprio antes do conteúdo separa versão e troca de chave | `UpdateTest` |
| Voltar o site a uma versão antiga e vulnerável | Só versões maiores que a instalada são aceitas, mesmo assinadas | `UpdateTest` |
| Publicação que esconde a correção em uma versão de novidades | `secure_since` marca o que é seguro, não o que mudou | `UpdateTest` |
| Agente que instala uma versão qualquer | A ferramenta só aceita o número que o canal assinado anunciou | `Updates::start` |
| Chave privada ao alcance de um agente | O programa de assinatura recusa pasta dentro do repositório e só lê a senha de um terminal | `tools/assinar.mjs` |
| Integração contínua invadida | Ela não assina nada. O pacote é reproduzível: quem assina compara com o que gerou na própria máquina | [publicar.md](../publicar.md) |
| Ação de terceiros que contamina o pacote | O fluxo que o gera usa só imagens oficiais, dependências travadas em `composer.lock` e `package-lock.json`, e ações do próprio GitHub | `.github/workflows/pacote.yml` |
| Baixar a cópia pela internet | Fora da pasta pública ou em pasta bloqueada, com nome sorteado. Pelo painel, só o proprietário, com a senha confirmada | `BackupTest`; `conferir.mjs` tenta abrir os arquivos |
| Agente que leva o site inteiro embora | `backup_create` não devolve conteúdo nem endereço | `BackupTest` |
| Cópia com caminho para fora das pastas | Só as pastas conhecidas, sem `..`. Na mídia, nenhum arquivo executável | `BackupTest` |
| Restauração que abre a porta a quem chegar primeiro | Vale a prova de posse do instalador: a senha do banco ou o código gravado nos arquivos | `InstallerTest` |
| Token que passa a valer em uma cópia do site | O token está preso ao endereço que o emitiu | `copia.mjs` |
| Arquivo da cópia esquecido na pasta pública | Ao terminar, o sistema o guarda na pasta de dados | `copia.mjs` |
| Encher o disco com cópias | Limite por origem e conferência de espaço antes de começar | `BackupTest` |

## Riscos que ficam

- **Quem controla a página de publicações pode esconder versões novas.** Não consegue instalar nada, mas os sites ficam sem saber da correção. O painel não avisa que faz tempo que não há versão, porque isso é normal.
- **A cópia não tem senha.** O arquivo vale tanto quanto o site. O motivo está na [decisão 0012](../decisoes/0012-copia-de-seguranca.md).
- **Quem tem as duas chaves privadas controla todos os sites com atualização automática.** É a razão de ficarem com uma pessoa, em lugares diferentes e fora de servidores.
