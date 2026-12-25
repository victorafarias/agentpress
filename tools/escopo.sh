#!/bin/sh
# Diz o que a integração contínua precisa rodar, para não gastar minutos repetindo o que já foi provado:
#   completo      tudo
#   manual        só mudou o manual: uma combinação de PHP e banco e o pacote, que é quem executa os exemplos
#   documentacao  só mudou texto que nenhum teste lê e que não vai no pacote: basta o primeiro trabalho
#   nada          a main ficou idêntica ao pull request que acabou de passar
# Na dúvida, inclusive quando a consulta ao GitHub falha, a resposta é "completo".
# Uso: tools/escopo.sh <commit de antes> [commit que chegou à main]   Com o segundo, precisa de GH_TOKEN e GITHUB_REPOSITORY.
set -u
cd "$(dirname "$0")/.."
antes="${1:-}"
na_main="${2:-}"
diz() { echo "$2" >&2; echo "$1"; exit 0; }

git cat-file -e "$antes^{commit}" 2>/dev/null || diz completo "Sem o commit de antes para comparar."

# Passou no pull request e chegou igual à main? Vale só se o ramo já continha a main de antes: aí o que foi testado é
# exatamente o que ficou.
aprovado() {
  arvore=$(git rev-parse "$na_main^{tree}")
  for ramo in $(gh api "repos/$GITHUB_REPOSITORY/commits/$na_main/pulls" --jq '.[] | select(.merged_at != null and .base.ref == "main") | .head.sha'); do
    [ "$(gh api "repos/$GITHUB_REPOSITORY/git/commits/$ramo" --jq .tree.sha)" = "$arvore" ] || continue
    [ "$(gh api "repos/$GITHUB_REPOSITORY/compare/$antes...$ramo" --jq .behind_by)" = 0 ] || continue
    [ "$(gh api "repos/$GITHUB_REPOSITORY/actions/workflows/ci.yml/runs?event=pull_request&status=success&head_sha=$ramo" --jq .total_count)" -gt 0 ] || continue
    echo "$ramo"
    return 0
  done
  return 1
}
if [ -n "$na_main" ] && ramo=$(aprovado); then diz nada "Idêntico ao que passou no pull request, no commit $ramo."; fi

mudou=$(git diff --name-only --no-renames "$antes" "${na_main:-HEAD}") || diz completo "Não deu para comparar com $antes."
[ -n "$mudou" ] || diz completo "Nenhum arquivo mudou."

# O que é livre está escrito aqui, um a um: arquivo novo em outro lugar roda tudo. Ficam de fora, dentro de docs/, o que os
# testes leem (contratos/, esquema.sql), o que vai no pacote (nginx.conf.exemplo) e o que a interface usa (design/).
livre='^(README|CONTRIBUTING|SECURITY|AGENTS|CHANGELOG)\.md$|^docs/[^/]+\.md$|^docs/(avaliacoes|decisoes|hospedagens|seguranca)/|^\.github/ISSUE_TEMPLATE/'
resto=$(printf '%s\n' "$mudou" | grep -vE "$livre")
[ -n "$resto" ] || diz documentacao "Só documentação que nenhum teste lê."
resto=$(printf '%s\n' "$resto" | grep -vE '^docs/manual/')
[ -n "$resto" ] || diz manual "Só o manual."
diz completo "Mudou o que os testes cobrem: $(printf '%s\n' "$resto" | head -3 | tr '\n' ' ')"
