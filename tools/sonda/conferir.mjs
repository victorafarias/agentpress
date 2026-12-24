// A sonda diz a verdade? Cada caso é um servidor configurado à mão com um defeito conhecido, e o relatório dela
// precisa apontar aquele defeito e só ele. Precisa das imagens do ambiente local (docker compose build).
// Uso: node tools/sonda/conferir.mjs [nome do caso]
import { spawn } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const raiz = resolve(dirname(fileURLToPath(import.meta.url)), '../..').replaceAll('\\', '/');
const rede = `ap-sonda-${process.pid}`;
const docker = (args, aceitar = false) => new Promise((ok, erro) => {
  const p = spawn('docker', args, { env: { ...process.env, MSYS_NO_PATHCONV: '1' }, windowsHide: true });
  let s = '';
  let f = '';
  p.stdout.on('data', (d) => { s += d; });
  p.stderr.on('data', (d) => { f += d; });
  p.on('close', (c) => (c === 0 || aceitar ? ok(s) : erro(new Error(`docker ${args.slice(0, 4).join(' ')}: ${f || s}`))));
});

const BOM = { php: true, extensoes: true, https: true, escrita_publica: true, escrita_fora: true, chamada_a_si: true, enderecos: true, vazamento: true, autorizacao: true, bem_conhecidos: true, texto_com_codigo: true, apos_resposta: true, limites: true, opcache: true, argon2id: true, email: true };
const nada = Object.fromEntries(['enderecos', 'vazamento', 'autorizacao', 'bem_conhecidos', 'texto_com_codigo', 'apos_resposta'].map((k) => [k, null]));
const ini = (t) => `printf '${t}\\n' > /usr/local/etc/php/conf.d/zz.ini`;
const vhost = (t) => `sed -i 's#</VirtualHost>#${t}\\n</VirtualHost>#' /etc/apache2/sites-available/000-default.conf`;

/** muda: o que difere de um servidor bom. valor: o que o relatório precisa dizer com todas as letras. */
const casos = {
  'Apache sem defeito': { imagem: 'agentpress-apache:8.3' },
  'LiteSpeed com as regras já lidas': { imagem: 'agentpress-litespeed:8.3', dono: 'nobody:nogroup', regras: true },
  'OpenLiteSpeed que ainda não leu o .htaccess': { imagem: 'agentpress-litespeed:8.3', dono: 'nobody:nogroup', visitado: true, muda: { enderecos: false, vazamento: false, bem_conhecidos: false }, valor: { 'enderecos.nota': 'o OpenLiteSpeed pode seguir com as regras antigas do .htaccess até reiniciar' } },
  'nginx com a configuração do manual': { imagem: 'agentpress-fpm:8.3', nginx: 'manual' },
  // O nginx comum não lê .htaccess: endereços e proteção dependem de quem configura.
  'nginx com a configuração mais simples': { imagem: 'agentpress-fpm:8.3', nginx: 'simples', muda: { enderecos: false, vazamento: false, bem_conhecidos: false }, valor: { enderecos: 404, vazamento: 200 } },
  'PHP antigo e sem extensões': { imagem: 'php:8.2-apache', antes: "sed -i 's#/var/www/html#/app/public#; s#AllowOverride None#AllowOverride All#' /etc/apache2/sites-available/000-default.conf /etc/apache2/apache2.conf; printf '<Directory /app/public>\\nAllowOverride All\\nRequire all granted\\n</Directory>\\n' >> /etc/apache2/apache2.conf; a2enmod rewrite >/dev/null", muda: { php: false, extensoes: false }, valor: { 'extensoes.faltam': ['pdo_mysql', 'zip', 'gd'] } },
  'pasta pública só de leitura': { imagem: 'agentpress-apache:8.3', depois: 'chown root:root /app/public && chmod 755 /app/public', muda: { escrita_publica: false, enderecos: false, bem_conhecidos: false, vazamento: null, autorizacao: false }, valor: { vazamento: 'sem_escrita' } },
  'sem gravar acima da pasta pública': { imagem: 'agentpress-apache:8.3', depois: 'chown root:root /app && chmod 755 /app', muda: { escrita_fora: false } },
  'sem mod_rewrite': { imagem: 'agentpress-apache:8.3', antes: 'a2dismod -f rewrite >/dev/null', muda: { enderecos: false, bem_conhecidos: false, vazamento: false, autorizacao: false }, valor: { enderecos: 404 } },
  'Apache que ignora o .htaccess': { imagem: 'agentpress-apache:8.3', antes: "sed -i 's/AllowOverride All/AllowOverride None/' /etc/apache2/sites-available/000-default.conf", muda: { enderecos: false, bem_conhecidos: false, vazamento: false, autorizacao: false } },
  'cabeçalho Authorization removido': { imagem: 'agentpress-apache:8.3', antes: `a2enmod headers >/dev/null; ${vhost('RequestHeader unset Authorization early')}`, muda: { autorizacao: false }, valor: { autorizacao: 'removido' } },
  '/.well-known reservado': { imagem: 'agentpress-apache:8.3', antes: `mkdir -p /var/reservado; ${vhost('Alias /.well-known /var/reservado\\n<Directory /var/reservado>\\nRequire all granted\\n</Directory>')}`, muda: { bem_conhecidos: false }, valor: { bem_conhecidos: 404 } },
  'firewall que bloqueia código': { imagem: 'agentpress-apache:8.3', muro: true, muda: { texto_com_codigo: false }, valor: { texto_com_codigo: 'bloqueado', 'texto_com_codigo.status': 403 } },
  'sem chamada a si mesmo': { imagem: 'agentpress-apache:8.3', laco: '127.0.0.1:9', muda: { chamada_a_si: false, ...nada }, valor: { chamada_a_si: 'bloqueada' } },
  'processo morto depois da resposta': { imagem: 'agentpress-fpm:8.3', nginx: 'curto', antes: "printf '[curto]\\nuser = www-data\\ngroup = www-data\\nlisten = 9001\\npm = static\\npm.max_children = 2\\nrequest_terminate_timeout = 1s\\nrequest_terminate_timeout_track_finished = yes\\n' > /usr/local/etc/php-fpm.d/zzz.conf", muda: { apos_resposta: false }, valor: { apos_resposta: 'interrompido' } },
  'proxy que segura a resposta': { imagem: 'agentpress-fpm:8.3', nginx: 'manual', antes: `${ini('disable_functions = fastcgi_finish_request\\nzlib.output_compression = On')}`, muda: { apos_resposta: false }, valor: { apos_resposta: 'segura_a_resposta' } },
  'pouca memória e pouco tempo': { imagem: 'agentpress-apache:8.3', antes: ini('memory_limit = 64M\\nmax_execution_time = 10'), muda: { limites: false }, valor: { 'limites.memoria': '64M', 'limites.segundos': 10 } },
  'funções desligadas e sem OPcache': { imagem: 'agentpress-apache:8.3', antes: ini('disable_functions = exec,mail\\nopcache.enable = 0'), muda: { email: false, opcache: false }, valor: { cron: 'painel_da_hospedagem' } },
  'sem HTTPS, atrás de rede de distribuição': { imagem: 'agentpress-apache:8.3', cabecalhos: { Host: 'pousada.example', 'CF-Ray': '8f1' }, muda: { https: false }, valor: { https: 'http', 'servidor.cdn': 'cloudflare' } },
};

const manual = readFileSync(`${raiz}/tools/docker/nginx.conf`, 'utf8').replaceAll('/index.php?$query_string', '/agentpress-sonda.php?$query_string');
const NGINX = {
  // O trabalho depois da resposta vai para um grupo de processos que a hospedagem encerra em um segundo.
  curto: `upstream longo { server fpm:9000; }\nupstream curto { server fpm:9001; }\nmap $arg_sonda $destino { default longo; depois curto; }\n${manual.replace('fastcgi_pass fpm:9000', 'fastcgi_pass $destino')}`,
  simples: 'server {\n listen 80;\n root /app/public;\n index index.php index.html;\n location / { try_files $uri $uri/ =404; }\n location ~ \\.php$ { include fastcgi_params; fastcgi_pass fpm:9000; fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name; }\n}\n',
};

async function confere(nome, c, i) {
  const id = `${rede}-${i}`;
  const web = c.nginx ? `${id}-web` : id;
  try {
    const dono = c.dono ?? 'www-data:www-data';
    const inicio = { 'agentpress-fpm:8.3': 'exec php-fpm', 'agentpress-litespeed:8.3': 'exec /entrypoint.sh' }[c.imagem] ?? 'exec apache2-foreground';
    const publica = c.nginx ? `${id}-web:80` : '127.0.0.1:80';
    await docker(['volume', 'create', id]);
    await docker(['network', 'create', id]);
    await docker(['run', '-d', '--name', id, '--network', id, '--network-alias', 'fpm', '-v', `${id}:/app`, '-v', `${raiz}/build:/build:ro`, '-e', `AGENTPRESS_LOOPBACK=${c.laco ?? (c.muro ? `${id}-muro:8080` : publica)}`, '-e', `REGRAS=${regras}`, '--entrypoint', 'sh', c.imagem, '-c',
      `mkdir -p /app/public && cp /build/agentpress-sonda.php /app/public/ && ${c.regras ? 'printf %s "$REGRAS" > /app/public/.htaccess &&' : ''} chown -R ${dono} /app; ${c.antes ?? 'true'}; ${c.depois ?? 'true'}; ${inicio}`]);
    if (c.nginx) {
      const conf = c.nginx === 'manual'
        // A do manual executa só index.php; a sonda avulsa precisa de uma exceção com o próprio nome.
        ? manual : NGINX[c.nginx];
      await docker(['run', '-d', '--name', web, '--network', id, '--network-alias', web, '-v', `${id}:/app:ro`, '-e', `CONF=${conf}`, 'nginx:1.28-alpine', 'sh', '-c', 'printf %s "$CONF" > /etc/nginx/conf.d/default.conf; exec nginx -g "daemon off;"']);
    }
    if (c.muro) await docker(['run', '-d', '--name', `${id}-muro`, '--network', id, '--network-alias', `${id}-muro`, '-e', `BACKEND=http://${id}:80`, 'owasp/modsecurity-crs:nginx-alpine']);
    const pede = `$c = stream_context_create(["http" => ["timeout" => 60, "ignore_errors" => true, "header" => ${JSON.stringify(Object.entries({ Host: 'localhost', ...c.cabecalhos }).map(([k, v]) => `${k}: ${v}`))}]]); echo @file_get_contents("http://${web}/agentpress-sonda.php", false, $c);`;
    // Só quem já atendeu visitas guarda as regras antigas, e são vários processos.
    if (c.visitado) await docker(['run', '--rm', '--network', id, 'agentpress-cli:8.3', 'php', '-r', `$c = stream_context_create(["http" => ["ignore_errors" => true]]); for ($n = 0, $t = time(); $n < 60 && time() < $t + 40;) { @file_get_contents("http://${web}/nao-existe-$n", false, $c) === false ? usleep(500000) : $n++; }`]);
    let r;
    for (let n = 0; n < 40 && !r; n++) {
      const s = await docker(['run', '--rm', '--network', id, 'agentpress-cli:8.3', 'php', '-r', pede], true);
      try { r = JSON.parse(s).resultado; } catch { await new Promise((ok) => setTimeout(ok, 1000)); }
      if (!r && n === 39) throw new Error(`não respondeu: ${s.slice(0, 300)} ${(await docker(['logs', '--tail', '10', id], true)).slice(-600)}`);
      // O muro demora mais que o Apache para subir; antes disso a sonda não alcança a si mesma.
      if (r && c.muro && r.chamada_a_si.ok !== true && n < 39) { r = undefined; await new Promise((ok) => setTimeout(ok, 1500)); }
    }
    const esperado = { ...BOM, ...c.muda };
    const erros = Object.entries(esperado).filter(([k, v]) => r[k].ok !== v).map(([k, v]) => `${k}: esperava ${v}, disse ${JSON.stringify(r[k])}`);
    for (const [k, v] of Object.entries(c.valor ?? {})) {
      const [a, b = 'valor'] = k.split('.');
      if (JSON.stringify(r[a][b]) !== JSON.stringify(v)) erros.push(`${k}: esperava ${JSON.stringify(v)}, disse ${JSON.stringify(r[a][b])}`);
    }
    console.log(erros.length ? `FALHOU ${nome}\n       ${erros.join('\n       ')}` : `ok     ${nome}`);
    return erros.length === 0;
  } catch (e) {
    console.log(`FALHOU ${nome}: ${e.message}`);
    return false;
  } finally {
    await docker(['rm', '-f', id, `${id}-web`, `${id}-muro`], true);
    await docker(['volume', 'rm', id], true);
    await docker(['network', 'rm', id], true);
  }
}

await docker(['run', '--rm', '-v', `${raiz}:/app`, '-w', '/app', 'agentpress-cli:8.3', 'php', 'tools/sonda/gerar.php']);
// As mesmas regras que a sonda grava, postas antes de o servidor iniciar.
const regras = JSON.parse(`"${/^\$regras = "(.*)";$/m.exec(readFileSync(`${raiz}/build/agentpress-sonda.php`, 'utf8'))[1].replace('$arquivo', 'agentpress-sonda.php')}"`);
const fila = Object.entries(casos).filter(([n]) => !process.argv[2] || n.includes(process.argv[2])).map((x, i) => [...x, i]);
let ruins = 0;
await Promise.all(Array.from({ length: 5 }, async () => { for (let c = fila.shift(); c; c = fila.shift()) if (!(await confere(...c))) ruins++; }));
process.exitCode = ruins ? 1 : 0;
