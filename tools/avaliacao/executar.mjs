// Avaliação com agentes: cada execução ganha um site novo, o agente recebe só um pedido em linguagem comum e as
// ferramentas do site, e uma conferência automática diz se deu certo. Precisa do comando `claude` conectado.
//
//   node tools/avaliacao/executar.mjs [--modelos haiku,sonnet] [--cenarios criar-site,desfazer] [--vezes 1] [--juntos 4] [--guardar 0.3]
//
// --guardar escreve docs/avaliacoes/<rótulo>.json e compara com o relatório anterior.
import { spawn } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const raiz = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const opt = Object.fromEntries(process.argv.slice(2).join(' ').split('--').filter(Boolean).map((x) => { const [k, ...v] = x.trim().split(/[ =]+/); return [k, v.join(' ') || '1']; }));
const modelos = (opt.modelos ?? 'haiku,sonnet').split(',');
const vezes = Number(opt.vezes ?? 1);
const juntos = Number(opt.juntos ?? 4);
const teto = Number(opt.teto ?? 1.5); // dólares por execução
const minutos = Number(opt.minutos ?? 12);
const banco = opt.banco ?? 'mysql';
const env = { ...process.env, MSYS_NO_PATHCONV: '1' };

const rodar = (cmd, args, { entrada = '', limite = 120000, cwd = raiz, ambiente = env } = {}) => new Promise((ok) => {
  const p = spawn(cmd, args, { cwd, env: ambiente, windowsHide: true });
  let saida = '';
  let erro = '';
  const t = setTimeout(() => p.kill(), limite);
  p.stdout.on('data', (d) => { saida += d; });
  p.stderr.on('data', (d) => { erro += d; });
  p.on('error', (e) => { clearTimeout(t); ok({ codigo: -1, saida, erro: String(e) }); });
  p.on('close', (codigo) => { clearTimeout(t); ok({ codigo, saida, erro }); });
  p.stdin.end(entrada);
});

const montagem = ['-v', `${raiz}:/app`, '-v', 'agentpress_vendor:/app/vendor', '--network', 'agentpress_default', '-e', `AP_TEST_DB=${banco}:3306`, '-e', 'AGENTPRESS_ENV=dev'];
const php = async (args, entrada = '') => {
  const r = await rodar('docker', ['run', '--rm', '-i', '--init', ...montagem, 'agentpress-cli:8.3', 'php', 'tools/avaliacao/site.php', ...args], { entrada, limite: 180000 });
  if (args[0] === 'apagar') return {};
  try { return JSON.parse(r.saida.slice(r.saida.indexOf('{'))); } catch { throw new Error(`site.php ${args.join(' ')}: ${(r.saida + r.erro).slice(0, 800)}`); }
};
const cenarios = JSON.parse((await rodar('docker', ['run', '--rm', ...montagem, 'agentpress-cli:8.3', 'php', '-r', 'require "vendor/autoload.php"; $s = require "tools/avaliacao/cenarios.php"; echo json_encode(array_map(fn ($x) => ["pedidos" => isset($x["etapas"]) ? array_column($x["etapas"], "pedido") : [$x["pedido"]], "limite" => $x["limite"] ?? 50], array_filter($s, fn ($x) => ($x["pedido"] ?? "-") !== "")));'])).saida);
const escolhidos = opt.cenarios ? opt.cenarios.split(',') : Object.keys(cenarios);

// O agente não herda nada da máquina: nem configurações, nem ferramentas locais, nem outras conexões.
const limpo = Object.fromEntries(Object.entries(process.env).filter(([k]) => !/^(CLAUDE|MCP_|ANTHROPIC_MODEL)/.test(k)));

let porta = 8300 + Math.floor(Math.random() * 300);
async function executar(modelo, cenario, n) {
  const nome = `${cenario.replace(/-/g, '')}_${modelo.replace(/\W/g, '')}_${n}_${Date.now().toString(36)}`.slice(0, 40);
  const p = porta++;
  const recipiente = `agentpress-aval-${nome}`;
  const pasta = mkdtempSync(join(tmpdir(), 'agentpress-aval-'));
  const r = { modelo, cenario, n, sucesso: false, falhas: [], chamadas: 0, recusadas: 0, tokens: 0, custo: 0, segundos: 0 };
  try {
    const { token } = await php(['preparar', nome, cenario, `http://localhost:${p}`]);
    await rodar('docker', ['run', '-d', '--rm', '--name', recipiente, '-p', `127.0.0.1:${p}:8000`, ...montagem, '-e', `AGENTPRESS_DATA=/app/var/avaliacao/agentpress-testes/${nome}/dados`, '-e', 'PHP_CLI_SERVER_WORKERS=4', '-e', 'AGENTPRESS_LOOPBACK=127.0.0.1:8000', 'agentpress-cli:8.3', 'php', '-S', '0.0.0.0:8000', '-t', 'public', 'tools/avaliacao/roteador.php']);
    for (let i = 0; i < 40; i++) { if (await fetch(`http://localhost:${p}/`).then((x) => x.status > 0, () => false)) break; await new Promise((ok) => setTimeout(ok, 250)); }
    writeFileSync(join(pasta, 'mcp.json'), JSON.stringify({ mcpServers: { site: { type: 'http', url: `http://localhost:${p}/mcp`, headers: { Authorization: `Bearer ${token}` } } } }));
    r.resposta = '';
    r.erros = [];
    for (const [i, pedido] of cenarios[cenario].pedidos.entries()) {
    if (i > 0) {
      // Só faz sentido seguir se a etapa anterior deu certo.
      if (r.falhas.length) break;
      const a = await php(['antes', nome, cenario, String(i)]);
      if (!a.ok) { r.falhas.push(`preparo da etapa ${i + 1}: ${a.erro}`); break; }
    }
    const inicio = Date.now();
    const s = await rodar('claude', ['-p', '--model', modelo, '--mcp-config', join(pasta, 'mcp.json'), '--strict-mcp-config', '--tools', '', '--setting-sources', '', '--disable-slash-commands', '--no-session-persistence',
      '--allowedTools', 'mcp__site', '--max-budget-usd', String(teto), '--output-format', 'stream-json', '--verbose',
      '--system-prompt', 'Você cuida do site de um cliente pelas ferramentas conectadas. Faça o que for pedido até o fim, sem pedir confirmação, e responda com um resumo curto.'], { entrada: pedido, limite: minutos * 60000, cwd: pasta, ambiente: limpo });
    r.segundos += Math.round((Date.now() - inicio) / 1000);
    const linhas = s.saida.split('\n').filter((l) => l.startsWith('{')).map((l) => { try { return JSON.parse(l); } catch { return {}; } });
    if (opt.registro) { mkdirSync(opt.registro, { recursive: true }); writeFileSync(join(opt.registro, `${nome}${i ? `_${i + 1}` : ''}.jsonl`), s.saida + s.erro); }
    const fim = linhas.find((l) => l.type === 'result') ?? {};
    const chamadas = linhas.filter((l) => l.type === 'assistant').flatMap((l) => l.message?.content ?? []).filter((c) => c.type === 'tool_use').length;
    for (const u of Object.values(fim.modelUsage ?? {})) r.tokens += (u.inputTokens ?? 0) + (u.outputTokens ?? 0) + (u.cacheCreationInputTokens ?? 0) + (u.cacheReadInputTokens ?? 0);
    r.chamadas += chamadas;
    r.saida = (r.saida ?? 0) + Object.values(fim.modelUsage ?? {}).reduce((a, u) => a + (u.outputTokens ?? 0), 0);
    r.custo = Number((r.custo + (fim.total_cost_usd ?? 0)).toFixed(4));
    const c = await php(['conferir', nome, cenario, String(i)], JSON.stringify({ resposta: fim.result ?? '' }));
    r.falhas.push(...c.falhas.map((f) => (cenarios[cenario].pedidos.length > 1 ? `etapa ${i + 1}: ${f}` : f)));
    r.erros = c.erros.map((e) => `${e.action.slice(5)}: ${(typeof e.details === 'string' ? JSON.parse(e.details) : e.details)?.error ?? ''}`);
    r.recusadas = r.erros.length;
    if (fim.is_error || !fim.type) r.falhas.push(`o agente parou: ${fim.subtype ?? s.erro.slice(0, 300) ?? ''}`);
    if (chamadas > cenarios[cenario].limite) r.falhas.push(`${chamadas} chamadas, acima do limite de ${cenarios[cenario].limite}`);
    r.resposta += String(fim.result ?? '').slice(0, 600);
    }
    r.sucesso = r.falhas.length === 0;
  } catch (e) {
    r.falhas.push(String(e.message ?? e));
  }
  if (!opt.manter) {
    await rodar('docker', ['stop', '-t', '1', recipiente]);
    await php(['apagar', nome]);
  }
  rmSync(pasta, { recursive: true, force: true });
  console.log(`${r.sucesso ? 'ok   ' : 'FALHA'} ${modelo} ${cenario} #${n}: ${r.chamadas} chamadas (${r.recusadas} recusadas), ${r.segundos}s, ${Math.round(r.tokens / 1000)} mil tokens, US$ ${r.custo}${r.falhas.map((f) => `\n        ${f}`).join('')}${r.erros?.length ? `\n        recusas: ${r.erros.join(', ')}` : ''}`);
  return r;
}

const fila = [];
for (let n = 1; n <= vezes; n++) for (const c of escolhidos) for (const m of modelos) fila.push([m, c, n]);
const feitos = [];
await Promise.all(Array.from({ length: Math.min(juntos, fila.length) }, async () => { while (fila.length) feitos.push(await executar(...fila.shift())); }));

const resumo = {};
for (const r of feitos) {
  const x = ((resumo[r.cenario] ??= {})[r.modelo] ??= { execucoes: 0, sucessos: 0, chamadas: 0, recusadas: 0, tokens: 0, segundos: 0 });
  x.execucoes++;
  x.sucessos += r.sucesso ? 1 : 0;
  for (const k of ['chamadas', 'recusadas', 'tokens', 'segundos']) x[k] += r[k];
}
for (const c of Object.values(resumo)) for (const x of Object.values(c)) for (const k of ['chamadas', 'recusadas', 'tokens', 'segundos']) x[k] = Math.round(x[k] / x.execucoes * 10) / 10;
console.log('\nMédias por execução:');
console.table(Object.entries(resumo).flatMap(([c, ms]) => Object.entries(ms).map(([m, x]) => ({ cenário: c, modelo: m, sucesso: `${x.sucessos}/${x.execucoes}`, chamadas: x.chamadas, recusadas: x.recusadas, 'mil tokens': Math.round(x.tokens / 1000), segundos: x.segundos }))));

if (opt.guardar) {
  const pasta = join(raiz, 'docs/avaliacoes');
  mkdirSync(pasta, { recursive: true });
  const arquivo = join(pasta, `${opt.guardar}.json`);
  // Rodar em partes completa o mesmo relatório.
  const antes = existsSync(arquivo) ? JSON.parse(readFileSync(arquivo, 'utf8')) : { resumo: {} };
  for (const [c, ms] of Object.entries(resumo)) antes.resumo[c] = { ...antes.resumo[c], ...ms };
  writeFileSync(arquivo, JSON.stringify({ versao: opt.guardar, dia: new Date().toISOString().slice(0, 10), resumo: antes.resumo }, null, 2) + '\n');
  const ordem = readdirSync(pasta).filter((f) => f.endsWith('.json')).sort((a, b) => a.localeCompare(b, undefined, { numeric: true }));
  const anterior = ordem[ordem.indexOf(`${opt.guardar}.json`) - 1];
  if (anterior) {
    const v = JSON.parse(readFileSync(join(pasta, anterior), 'utf8')).resumo;
    for (const [c, ms] of Object.entries(antes.resumo)) for (const [m, x] of Object.entries(ms)) { const y = v[c]?.[m]; if (y) console.log(`${c} / ${m}: sucesso ${y.sucessos}/${y.execucoes} → ${x.sucessos}/${x.execucoes}, chamadas ${y.chamadas} → ${x.chamadas}, tokens ${y.tokens} → ${x.tokens}`); }
  }
}
process.exitCode = feitos.every((r) => r.sucesso) ? 0 : 1;
