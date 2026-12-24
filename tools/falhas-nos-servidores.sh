#!/bin/sh
# A coleção de plugins defeituosos (tests/Integration/PluginFaultsTest.php) em Apache, PHP-FPM com nginx e LiteSpeed,
# com OPcache ligado e requisições simultâneas. Precisa do ambiente local no ar: docker compose up.
# Uso: tools/falhas-nos-servidores.sh [apache] [nginx] [litespeed]
set -u
export MSYS_NO_PATHCONV=1
RAIZ=$(cd "$(dirname "$0")/.." && (pwd -W 2>/dev/null || pwd))
REDE=agentpress-falhas
[ $# -gt 0 ] || set -- apache nginx litespeed
docker network inspect $REDE >/dev/null 2>&1 || docker network create $REDE >/dev/null

sobe() {
  s=$1
  dados="-e AGENTPRESS_ENV=dev -e AGENTPRESS_DATA=/app/var/agentpress-testes/$s/dados -v $RAIZ:/app -v agentpress_vendor:/app/vendor"
  case $s in
    nginx)
      # shellcheck disable=SC2086
      docker run -d --rm --name ap-falhas-fpm --network $REDE --network-alias fpm $dados agentpress-fpm:8.3 >/dev/null
      docker network connect agentpress_default ap-falhas-fpm
      docker run -d --rm --name ap-falhas-nginx --network $REDE -v "$RAIZ:/app:ro" -v "$RAIZ/tools/docker/nginx.conf:/etc/nginx/conf.d/default.conf:ro" nginx:1.28-alpine >/dev/null ;;
    *)
      # A pasta de dados do LiteSpeed está fixa na configuração dele, então a de teste entra por cima.
      [ "$s" = litespeed ] && dados="$dados -v $RAIZ/var/agentpress-testes/litespeed/dados:/app/var/litespeed"
      # shellcheck disable=SC2086
      docker run -d --rm --name "ap-falhas-$s" --network $REDE $dados "agentpress-$s:8.3" >/dev/null
      docker network connect agentpress_default "ap-falhas-$s" ;;
  esac
}

roda() {
  s=$1
  # O teste grava como o servidor: os arquivos do sistema só abrem para o dono.
  dono=33
  [ "$s" = litespeed ] && dono=65534
  docker run --rm -v "$RAIZ:/app" agentpress-cli:8.3 sh -c "mkdir -p /app/var/agentpress-testes/$s/dados && chown -R $dono:$dono /app/var/agentpress-testes/$s"
  sobe "$s"
  docker run --rm --init --user $dono:$dono -v "$RAIZ:/app" -v agentpress_vendor:/app/vendor --network agentpress_default --network $REDE \
    -e AP_TEST_DB=mysql:3306 -e AGENTPRESS_ENV=dev -e "AP_TEST_SERVER=http://ap-falhas-$s" -e "AP_TEST_SERVER_DATA=/app/var/agentpress-testes/$s" \
    agentpress-cli:8.3 php -d memory_limit=512M vendor/bin/phpunit --no-progress tests/Integration/PluginFaultsTest.php ${FILTRO:+--filter "$FILTRO"} > "$RAIZ/var/falhas-$s.txt" 2>&1
  r=$?
  docker stop -t 2 "ap-falhas-$s" >/dev/null
  [ "$s" = nginx ] && docker stop -t 2 ap-falhas-fpm >/dev/null
  echo "$s: $([ $r = 0 ] && echo ok || echo FALHOU) ($(sed 's/\x1b\[[0-9;]*m//g' "$RAIZ/var/falhas-$s.txt" | grep -E '^(OK|Tests:)'))"
  return $r
}

for s in "$@"; do roda "$s" & done
wait
docker network rm $REDE >/dev/null 2>&1
