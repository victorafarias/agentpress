// Testes de navegador: sobe três sites descartáveis (dois temas e um sem instalar) e roda o Playwright contra eles.
// Uso: node tools/navegador.mjs [argumentos do Playwright]. Sem PHP na máquina, usa os contêineres do projeto.
import { spawn, spawnSync } from 'node:child_process';
import { mkdirSync, rmSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const raiz = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const local = spawnSync('php', ['-v'], { stdio: 'ignore' }).status === 0;
const env = { ...process.env, MSYS_NO_PATHCONV: '1' };
const id = Date.now().toString(36);
const banco = process.env.AP_TEST_DB ?? (local ? '127.0.0.1:3306' : 'mysql:3306');
const app = local ? raiz : '/app';
const base = 8700 + Math.floor(Math.random() * 200);
const sites = [['serra', base], ['litoral', base + 1], ['vazio', base + 2]].map(([tema, porta]) => ({ tema, porta, url: `http://localhost:${porta}`, dir: `${app}/var/navegador/agentpress-testes/${id}-${tema}`, db: `ap_nav_${id}_${tema}`, nome: `agentpress-nav-${id}-${tema}` }));

const rodar = (cmd, args, extra = {}) => new Promise((ok) => { const p = spawn(cmd, args, { cwd: raiz, env, stdio: 'inherit', windowsHide: true, ...extra }); p.on('error', () => ok(-1)); p.on('close', ok); });
const docker = ['-v', `${raiz}:/app`, '-v', 'agentpress_vendor:/app/vendor', '--network', 'agentpress_default', '-e', `AP_TEST_DB=${banco}`, '-e', 'AGENTPRESS_ENV=dev'];
const php = (args) => (local ? rodar('php', args, { env: { ...env, AP_TEST_DB: banco, AGENTPRESS_ENV: 'dev' } }) : rodar('docker', ['run', '--rm', ...docker, 'agentpress-cli:8.3', 'php', ...args]));
const servidores = [];
const apagar = `require "vendor/autoload.php"; foreach (array_slice($argv, 1) as $x) { [$db, $dir] = explode("|", $x); AgentPress\\Tests\\Site::pdo()->exec("DROP DATABASE IF EXISTS \`$db\`"); AgentPress\\Tests\\Site::remove($dir); }`;

let codigo = 1;
try {
  mkdirSync(`${raiz}/var/navegador/agentpress-testes`, { recursive: true });
  const prontos = await Promise.all(sites.map(async (s) => {
    const r = await php(['tests/navegador/preparar.php', s.dir, s.db, s.url, s.tema]);
    const serve = ['-S', `${local ? '127.0.0.1' : '0.0.0.0'}:${local ? s.porta : 8000}`, '-t', 'public', 'tools/avaliacao/roteador.php'];
    if (local) servidores.push(spawn('php', serve, { cwd: raiz, stdio: 'ignore', env: { ...env, AGENTPRESS_ENV: 'dev', AGENTPRESS_DATA: s.dir, PHP_CLI_SERVER_WORKERS: '6' } }));
    else await rodar('docker', ['run', '-d', '--rm', '--name', s.nome, '-p', `127.0.0.1:${s.porta}:8000`, ...docker, '-e', `AGENTPRESS_DATA=${s.dir}`, '-e', 'PHP_CLI_SERVER_WORKERS=6', 'agentpress-cli:8.3', 'php', ...serve], { stdio: 'ignore' });
    for (let i = 0; i < 60; i++) { if (await fetch(s.url).then(() => true, () => false)) return r === 0; await new Promise((ok) => setTimeout(ok, 250)); }
    return false;
  }));
  if (prontos.every(Boolean)) {
    const playwright = (args) => rodar(process.execPath, ['node_modules/@playwright/test/cli.js', 'test', ...args], { env: { ...env, AP_SERRA: sites[0].url, AP_LITORAL: sites[1].url, AP_VAZIO: sites[2].url, AP_VAZIO_DB: sites[2].db, AP_TEST_DB: banco } });
    if (process.argv.length > 2) codigo = await playwright(process.argv.slice(2));
    else {
      // O que mede tempo vem antes, sem nada ao lado e com o site como foi criado. Cada parte guarda os registros na própria pasta.
      const medidas = await playwright(['--grep', '@sozinho', '--workers', '1', '--output', 'test-results/medidas']);
      const telas = await playwright(['--grep-invert', '@sozinho', '--output', 'test-results/telas']);
      codigo = medidas || telas;
    }
    // Sem argumentos roda tudo, inclusive a parte de autorização da suíte oficial do MCP.
    if (codigo === 0 && process.argv.length === 2) codigo = await rodar(process.execPath, ['tools/conformidade-oauth.mjs', sites[0].url, 'rita@example.com', 'uma senha de teste 9'], { env: { ...env, CANAL: process.env.CI ? '' : 'msedge' } });
  }
} finally {
  servidores.forEach((p) => p.kill());
  if (!local) await rodar('docker', ['stop', '-t', '1', ...sites.map((s) => s.nome)], { stdio: 'ignore' });
  await php(['-r', apagar, '--', ...sites.map((s) => `${s.db}|${s.dir}`)]);
}
process.exitCode = codigo === 0 ? 0 : 1;
