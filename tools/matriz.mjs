// A suíte completa em cada combinação de PHP e banco com suporte, a mesma da integração contínua, sem depender dela.
// Roda sobre uma foto do código em um volume do Docker: dá para continuar editando enquanto a matriz anda.
// Uso: node tools/matriz.mjs [--php 8.3,8.6] [--bancos mysql:8.4,mariadb:11.8] [--juntos 2] [--so tests/Unit]
import { spawn, spawnSync } from 'node:child_process';
import { mkdirSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const raiz = resolve(dirname(fileURLToPath(import.meta.url)), '..').replaceAll('\\', '/');
const opcoes = Object.fromEntries(process.argv.slice(2).join(' ').split('--').filter(Boolean).map((x) => { const [k, ...v] = x.trim().split(' '); return [k, v.join(' ')]; }));
const phps = (opcoes.php ?? '8.3,8.4,8.5,8.6').split(',');
const bancos = (opcoes.bancos ?? 'mysql:8.0,mysql:8.4,mariadb:10.6,mariadb:10.11,mariadb:11.8').split(',');
const juntos = Number(opcoes.juntos ?? 2);
const id = `ap-matriz-${process.pid}`;
const relatorios = join(raiz, 'var/matriz');
const env = { ...process.env, MSYS_NO_PATHCONV: '1' };

function docker(args, { aceitar = false, entrada } = {}) {
  return new Promise((ok, erro) => {
    const p = spawn('docker', args, { env, windowsHide: true, cwd: raiz });
    let s = '';
    p.stdout.on('data', (d) => { s += d; });
    p.stderr.on('data', (d) => { s += d; });
    p.on('close', (c) => (c === 0 || aceitar ? ok({ codigo: c, saida: s }) : erro(new Error(`docker ${args.slice(0, 5).join(' ')}: ${s.slice(-2000)}`))));
    if (entrada) p.stdin.write(entrada);
    p.stdin.end();
  });
}

mkdirSync(relatorios, { recursive: true });
for (const v of phps) await docker(['build', '-q', '-t', `agentpress-cli:${v}`, '--build-arg', `PHP_VERSION=${v}`, '--build-arg', 'VARIANTE=cli', '-f', 'tools/docker/php.Dockerfile', 'tools/docker']);
await docker(['network', 'create', id]);
await docker(['volume', 'create', id]);
let falhas = 0;
try {
  const arquivos = spawnSync('git', ['-C', raiz, 'ls-files', '-co', '--exclude-standard'], { encoding: 'utf8', maxBuffer: 1 << 26 }).stdout;
  await docker(['run', '--rm', '-i', '-v', `${raiz}:/de:ro`, '-v', `${id}:/app`, 'agentpress-cli:8.3', 'sh', '-c', 'cd /de && tar -cf - --ignore-failed-read -T - public/assets 2>/dev/null | tar -xf - -C /app; cd /app && composer install --no-interaction --no-progress --quiet && mkdir -p var && chmod -R a+rwX var public'], { entrada: arquivos });
  for (const banco of bancos) {
    const bd = `${id}-bd`;
    const maria = banco.startsWith('mariadb');
    await docker(['run', '-d', '--name', bd, '--network', id, '--tmpfs', '/var/lib/mysql', '-e', 'MYSQL_ROOT_PASSWORD=raiz', '-e', 'MARIADB_ROOT_PASSWORD=raiz', banco]);
    for (let i = 0; ; i++) {
      const r = await docker(['exec', bd, maria ? 'mariadb-admin' : 'mysqladmin', 'ping', '-h127.0.0.1', '-praiz'], { aceitar: true });
      if (r.codigo === 0) break;
      if (i > 90) throw new Error(`${banco} não subiu`);
      await new Promise((ok) => setTimeout(ok, 1000));
    }
    const fila = [...phps];
    await Promise.all(Array.from({ length: juntos }, async () => {
      for (let v = fila.shift(); v; v = fila.shift()) {
        const inicio = Date.now();
        const r = await docker(['run', '--rm', '--network', id, '-v', `${id}:/app`, '-e', `AP_TEST_DB=${bd}:3306`, `agentpress-cli:${v}`, 'php', '-d', 'memory_limit=512M', 'vendor/bin/phpunit', '--no-progress', '--colors=never', '--do-not-cache-result', ...(opcoes.so ? opcoes.so.split(' ') : [])], { aceitar: true });
        const nome = `php-${v}-${banco.replace(':', '-')}`;
        writeFileSync(join(relatorios, `${nome}.txt`), r.saida);
        const resumo = r.saida.split('\n').filter((l) => /^(OK|Tests:|No tests)/.test(l)).join(' ') || r.saida.slice(-300);
        if (r.codigo !== 0) falhas++;
        console.log(`${r.codigo === 0 ? 'ok    ' : 'FALHOU'} PHP ${v}, ${banco}: ${resumo} (${Math.round((Date.now() - inicio) / 1000)} s)`);
      }
    }));
    await docker(['rm', '-f', bd]);
  }
} finally {
  await docker(['rm', '-f', `${id}-bd`], { aceitar: true });
  await docker(['volume', 'rm', id], { aceitar: true });
  await docker(['network', 'rm', id], { aceitar: true });
}
console.log(falhas ? `${falhas} combinações com falha. Relatórios em var/matriz.` : `Todas as ${phps.length * bancos.length} combinações passaram.`);
process.exitCode = falhas ? 1 : 0;
