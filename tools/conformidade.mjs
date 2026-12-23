// Roda a suíte oficial de conformidade do MCP contra um endereço. Uso: node tools/conformidade.mjs <url> [token] [--real]
// Com token, um intermediário local acrescenta o cabeçalho Authorization, que a suíte não sabe enviar.
import { spawn } from 'node:child_process';
import { mkdtempSync, readFileSync, readdirSync, statSync } from 'node:fs';
import http from 'node:http';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const [url, token = '', real = ''] = process.argv.slice(2);
const alvo = new URL(url);
// Só o que vale para um servidor que oferece ferramentas em JSON comum: sem recursos, prompts, amostragem nem SSE.
const comuns = ['tools-list', 'dns-rebinding-protection'];
const ficticias = ['tools-call-simple-text', 'tools-call-error', 'json-schema-2020-12'];
const versoes = {
  '2026-07-28': ['server-stateless', 'caching', 'http-header-validation', ...comuns, ...(real ? [] : ficticias)],
  '2025-11-25': ['server-initialize', 'ping', ...comuns, ...(real ? [] : ficticias)],
};

let base = url;
let proxy;
if (token) {
  proxy = http.createServer((q, r) => {
    const headers = { ...q.headers, authorization: `Bearer ${token}` };
    if (/^(localhost|127\.0\.0\.1)(:\d+)?$/.test(headers.host ?? '')) headers.host = alvo.host;
    const s = http.request({ host: alvo.hostname, port: alvo.port || 80, path: alvo.pathname, method: q.method, headers }, (x) => { r.writeHead(x.statusCode ?? 502, x.headers); x.pipe(r); });
    s.on('error', () => { r.writeHead(502); r.end(); });
    q.pipe(s);
  }).listen(0, '127.0.0.1');
  await new Promise((ok) => proxy.once('listening', ok));
  base = `http://localhost:${proxy.address().port}/mcp`;
}

const achar = (dir) => readdirSync(dir).flatMap((n) => (statSync(join(dir, n)).isDirectory() ? achar(join(dir, n)) : n === 'checks.json' ? [join(dir, n)] : []));
const rodar = (versao, cenario) => new Promise((ok) => {
  const saidaEm = mkdtempSync(join(tmpdir(), 'conformidade-'));
  const p = spawn(process.execPath, ['node_modules/@modelcontextprotocol/conformance/dist/index.js', 'server', '--url', base, '--scenario', cenario, '--spec-version', versao, '-o', saidaEm], { stdio: ['ignore', 'pipe', 'pipe'] });
  let saida = '';
  p.stdout.on('data', (d) => { saida += d; });
  p.stderr.on('data', (d) => { saida += d; });
  p.on('close', () => {
    const itens = achar(saidaEm).flatMap((f) => JSON.parse(readFileSync(f, 'utf8')));
    // Fora do escopo: a suíte pede uma ferramenta de diagnóstico de algo que o AgentPress não oferece (amostragem, SSE,
    // registros), ou chama prompts e recursos, que respondem corretamente "método não encontrado".
    const fora = (c) => c.details?.untestable || (/^sep-2549-(prompts|resources)/.test(c.id) && (c.errorMessage ?? '').includes('-32601'));
    ok({ versao, cenario, itens, ruins: itens.filter((c) => c.status === 'FAILURE' && !fora(c)), forade: itens.filter(fora), saida });
  });
});

const tarefas = Object.entries(versoes).flatMap(([v, cs]) => cs.map((c) => [v, c]));
const resultados = [];
while (tarefas.length) resultados.push(...await Promise.all(tarefas.splice(0, 4).map(([v, c]) => rodar(v, c))));
proxy?.close();
let falhas = 0;
for (const r of resultados) {
  const bem = r.itens.length > 0 && r.ruins.length === 0;
  if (!bem) falhas++;
  console.log(`${bem ? 'ok   ' : 'FALHA'} ${r.versao} ${r.cenario} (${r.itens.filter((c) => c.status === 'SUCCESS').length} verificações${r.forade.length ? `, ${r.forade.length} sobre recursos não oferecidos` : ''})`);
  for (const c of r.ruins) console.log(`      ${c.id}: ${c.errorMessage ?? ''}`);
  if (!r.itens.length) console.log(r.saida.slice(-600));
}
console.log(`${resultados.length - falhas} de ${resultados.length} cenários`);
process.exit(falhas ? 1 : 0);
