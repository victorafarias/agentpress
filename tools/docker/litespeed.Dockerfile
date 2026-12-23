FROM litespeedtech/openlitespeed:1.9.6-lsphp83
COPY php.ini /usr/local/lsws/lsphp83/etc/php/8.3/mods-available/99-agentpress.ini
COPY litespeed-vhost.conf /usr/local/lsws/conf/templates/docker.conf
# O PHP do OpenLiteSpeed só recebe as variáveis declaradas no processador externo.
RUN cp /usr/local/lsws/conf/templates/docker.conf /usr/local/lsws/.conf/templates/docker.conf 2>/dev/null; \
  for f in /usr/local/lsws/conf/httpd_config.conf /usr/local/lsws/.conf/httpd_config.conf; do \
    [ -f "$f" ] && sed -i 's|^    env  *PHP_LSAPI_CHILDREN=10|&\n    env                             AGENTPRESS_ENV=$AGENTPRESS_ENV\n    env                             AGENTPRESS_DATA=/app/var/litespeed\n    env                             AGENTPRESS_LOOPBACK=127.0.0.1:80|;s|AGENTPRESS_ENV=.AGENTPRESS_ENV|AGENTPRESS_ENV=dev|' "$f"; \
  done; ln -sf /usr/local/lsws/lsphp83/etc/php/8.3/mods-available/99-agentpress.ini /usr/local/lsws/lsphp83/etc/php/8.3/mods-available/zz-agentpress.ini; true
