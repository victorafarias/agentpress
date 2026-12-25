#!/bin/sh
# A suíte do PHP em várias versões ao mesmo tempo, contra o mesmo banco. Cada classe de teste cria o próprio site e o próprio
# banco de dados, então uma versão não vê a outra. É o que a integração contínua usa: boa parte da suíte é espera, e juntas
# as versões dividem a máquina, a instalação e o servidor de banco. Na máquina de quem desenvolve, use tools/matriz.mjs.
# Uso: AP_TEST_DB=127.0.0.1:3306 tools/suites.sh "8.3 8.4" <quantas juntas> [argumentos do PHPUnit]
# Precisa de php8.3, php8.4 etc. no PATH. Testes que ocupam o processador até um limite de tempo pedem uma versão por núcleo,
# e os que medem tempo (grupo relogio), uma por vez.
set -u
cd "$(dirname "$0")/.."
versoes="$1"
juntas="$2"
shift 2
pasta=$(mktemp -d)
trap 'rm -r "$pasta"' EXIT

for v in $versoes; do
  mkdir "$pasta/$v"
  # Os testes sobem servidores chamando "php": precisa ser o da mesma versão.
  ln -s "$(command -v "php$v" || { echo "Falta o php$v." >&2; exit 1; })" "$pasta/$v/php" || exit 1
done
n=0
for v in $versoes; do
  (
    inicio=$(date +%s)
    PATH="$pasta/$v:$PATH" php vendor/bin/phpunit --no-progress --colors=never --do-not-cache-result "$@" > "$pasta/$v/saida" 2>&1
    echo $? > "$pasta/$v/codigo"
    echo $(($(date +%s) - inicio)) > "$pasta/$v/segundos"
  ) &
  n=$((n + 1))
  [ $((n % juntas)) -ne 0 ] || wait
done
wait

falhas=0
for v in $versoes; do
  if [ "$(cat "$pasta/$v/codigo")" = 0 ] && grep -q "^Runtime: *PHP $v\." "$pasta/$v/saida"; then r=ok; else r=FALHOU; falhas=1; fi
  echo "::group::PHP $v: $r em $(cat "$pasta/$v/segundos") s. $(grep -E '^(OK \(|Tests:)' "$pasta/$v/saida")"
  cat "$pasta/$v/saida"
  echo "::endgroup::"
done
# O que falhou aparece de novo, fora dos grupos fechados.
for v in $versoes; do
  [ "$(cat "$pasta/$v/codigo")" = 0 ] || { echo "PHP $v falhou:"; sed -n '/^There w/,$p' "$pasta/$v/saida"; }
done
exit $falhas
