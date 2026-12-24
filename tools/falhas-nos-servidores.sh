#!/bin/sh
# A coleção de plugins defeituosos (tests/Integration/PluginFaultsTest.php) em Apache, PHP-FPM com nginx e LiteSpeed,
# com OPcache ligado e requisições simultâneas. Precisa do ambiente local no ar: docker compose up.
# Uso: tools/falhas-nos-servidores.sh [apache] [nginx] [litespeed]
set -u
export MSYS_NO_PATHCONV=1
RAIZ=$(cd "$(dirname "$0")/.." && (pwd -W 2>/dev/null || pwd))
REDE=agentpress-falhas
[ $# -gt 0 ] || set -- apache nginx litespeed
CODIGO=agentpress-falhas-codigo
docker network inspect $REDE >/dev/null 2>&1 || docker network create $REDE >/dev/null
# Uma foto do código em volume: pela pasta do Windows cada visita leva segundos, e o teste mede o que é simultâneo.
docker volume create $CODIGO >/dev/null
git -C "$RAIZ" ls-files -co --exclude-standard | docker run --rm -i -v "$RAIZ:/de:ro" -v $CODIGO:/app -v agentpress_vendor:/app/vendor agentpress-cli:8.3 sh -c \
  'cd /de && tar -cf - --ignore-failed-read -T - public/assets 2>/dev/null | tar -xf - -C /app && mkdir -p /app/var && chmod a+rwX /app/var'

sobe() {
  s=$1
  dados="-e AGENTPRESS_ENV=dev -e AGENTPRESS_DATA=/app/var/agentpress-testes/$s/dados -v $CODIGO:/app -v agentpress_vendor:/app/vendor"
  ini=/usr/local/etc/php/conf.d/zzz-falhas.ini
  [ "$s" = litespeed ] && ini=/usr/local/lsws/lsphp83/etc/php/8.3/mods-available/zzz-falhas.ini
  dados="$dados -v $RAIZ/tools/docker/falhas.ini:$ini:ro"
  case $s in
    nginx)
      # Mais espera que o comum: os casos de laço infinito de dois servidores dividem os mesmos processadores.
      # shellcheck disable=SC2086
      docker run -d --rm --name ap-falhas-fpm --network $REDE --network-alias fpm $dados agentpress-fpm:8.3 >/dev/null
      docker network connect agentpress_default ap-falhas-fpm
      docker run -d --rm --name ap-falhas-nginx --network $REDE -v "$CODIGO:/app:ro" -v "$RAIZ/tools/docker/nginx.conf:/nginx.conf:ro" nginx:1.28-alpine \
        sh -c "sed 's/fastcgi_read_timeout 60s/fastcgi_read_timeout 180s/' /nginx.conf > /etc/nginx/conf.d/default.conf; exec nginx -g 'daemon off;'" >/dev/null ;;
    *)
      # A pasta de dados do LiteSpeed está fixa na configuração dele, então a de teste entra por cima.
      [ "$s" = litespeed ] && dados="$dados -v $CODIGO-litespeed:/app/var/litespeed"
      # shellcheck disable=SC2086
      docker run -d --rm --name "ap-falhas-$s" --network $REDE $dados "agentpress-$s:8.3" >/dev/null
      docker network connect agentpress_default "ap-falhas-$s" ;;
  esac
}

roda() {
  s=$1
  # O teste grava como o servidor: os arquivos do sistema só abrem para o dono.
  dono=33 pasta=
  [ "$s" = litespeed ] && dono=65534 pasta="-v $CODIGO-litespeed:/app/var/agentpress-testes/litespeed/dados"
  # shellcheck disable=SC2086
  docker run --rm -v "$CODIGO:/app" $pasta agentpress-cli:8.3 sh -c "mkdir -p /app/var/agentpress-testes/$s/dados && chown -R $dono:$dono /app/var/agentpress-testes/$s"
  sobe "$s"
  # shellcheck disable=SC2086
  docker run --rm --init --user $dono:$dono -v "$CODIGO:/app" $pasta -v agentpress_vendor:/app/vendor --network agentpress_default --network $REDE \
    -e AP_TEST_DB=mysql:3306 -e AGENTPRESS_ENV=dev -e "AP_TEST_SERVER=http://ap-falhas-$s" -e "AP_TEST_SERVER_DATA=/app/var/agentpress-testes/$s" \
    agentpress-cli:8.3 php -d memory_limit=512M vendor/bin/phpunit --no-progress tests/Integration/PluginFaultsTest.php ${FILTRO:+--filter "$FILTRO"} > "$RAIZ/var/falhas-$s.txt" 2>&1
  r=$?
  docker stop -t 2 "ap-falhas-$s" >/dev/null
  [ "$s" = nginx ] && docker stop -t 2 ap-falhas-fpm >/dev/null
  echo "$s: $([ $r = 0 ] && echo ok || echo FALHOU) ($(sed 's/\x1b\[[0-9;]*m//g' "$RAIZ/var/falhas-$s.txt" | grep -E '^(OK|Tests:)'))"
  return $r
}

# Dois por vez: três servidores esgotando a memória juntos não cabem em uma máquina comum.
ruins=0
while [ $# -gt 0 ]; do
  roda "$1" & a=$!
  b=
  [ $# -gt 1 ] && { roda "$2" & b=$!; shift; }
  shift
  wait $a || ruins=$((ruins + 1))
  [ -z "$b" ] || wait $b || ruins=$((ruins + 1))
done
docker network rm $REDE >/dev/null 2>&1
docker volume rm $CODIGO $CODIGO-litespeed >/dev/null 2>&1
exit $ruins
