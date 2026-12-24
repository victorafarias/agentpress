// As ferramentas de escrita atrás de um firewall de verdade: ModSecurity com as regras da OWASP, como em muitas hospedagens.
// Mostra o que passa em texto simples, o que passa pelo link temporário e o que o firewall recusa.
//
//   node tools/firewall.mjs [--rigor 1,2] [--guardar]
//
// Precisa do ambiente local no ar (docker compose up) e da imagem owasp/modsecurity-crs:nginx-alpine.
import { spawnSync } from 'node:child_process';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const raiz = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const args = process.argv.slice(2);
const rigores = (args.includes('--rigor') ? args[args.indexOf('--rigor') + 1] : '1,2').split(',').map(Number);
const env = { ...process.env, MSYS_NO_PATHCONV: '1' };
const docker = (...a) => { const r = spawnSync('docker', a, { env, encoding: 'utf8', maxBuffer: 1 << 26 }); return { ok: r.status === 0, texto: (r.stdout ?? '') + (r.stderr ?? '') }; };
const montagem = ['-v', `${raiz}:/app`, '-v', 'agentpress_vendor:/app/vendor', '--network', 'agentpress_default', '-e', 'AP_TEST_DB=mysql:3306', '-e', 'AGENTPRESS_ENV=dev'];
const nome = `firewall_${Date.now().toString(36)}`;
const porta = 8600 + Math.floor(Math.random() * 300);
const url = `http://localhost:${porta}`;
const [site, muro] = [`agentpress-${nome}`, `agentpress-muro-${nome}`];
const php = (...a) => docker('run', '--rm', '-i', '--init', ...montagem, 'agentpress-cli:8.3', 'php', 'tools/avaliacao/site.php', ...a).texto;

// Os arquivos do plugin que está no guia: é o que um agente escreveria.
const guia = readFileSync(join(raiz, 'docs/manual/en/agentes/plugins.md'), 'utf8');
const arquivos = [...guia.matchAll(/^```[a-z]+ ([a-zA-Z0-9_/-]+\.[a-z]+)\n([\s\S]*?)^```$/gm)].map(([, path, text]) => ({ path, text }));
const comMarca = arquivos.map((f) => (f.path.endsWith('.php') ? { ...f, text: `<?php\n\n${f.text}` } : f));

const { token } = JSON.parse(php('preparar', nome, 'criar-plugin', url).match(/\{.*\}/s)?.[0] ?? '{}');
if (!token) throw new Error('o site de teste não foi criado');
docker('run', '-d', '--rm', '--name', site, ...montagem, '-e', `AGENTPRESS_DATA=/app/var/avaliacao/agentpress-testes/${nome}/dados`, '-e', 'AGENTPRESS_LOOPBACK=127.0.0.1:8000', '-e', 'PHP_CLI_SERVER_WORKERS=4', 'agentpress-cli:8.3', 'php', '-S', '0.0.0.0:8000', '-t', 'public', 'tools/avaliacao/roteador.php');

const chamar = async (tool, argumentos) => {
  const r = await fetch(`${url}/mcp`, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json, text/event-stream', 'MCP-Protocol-Version': '2025-11-25', Authorization: `Bearer ${token}`, 'User-Agent': 'claude-code/2.1' }, body: JSON.stringify({ jsonrpc: '2.0', id: 1, method: 'tools/call', params: { name: tool, arguments: argumentos } }) });
  const t = await r.text();
  const j = (() => { try { return JSON.parse(t.match(/^data: (.+)$/m)?.[1] ?? t); } catch { return null; } })();
  return { http: r.status, dados: j?.result?.structuredContent ?? null, erro: j?.result?.isError ? JSON.stringify(j.result.structuredContent ?? j.result.content).slice(0, 300) : (j?.error?.message ?? '') };
};

/** .zip sem compressão, escrito à mão para não depender de nada instalado. */
const zip = (lista) => {
  const crc = (b) => { let c = ~0; for (const x of b) { c ^= x; for (let k = 0; k < 8; k++) c = (c >>> 1) ^ (0xedb88320 & -(c & 1)); } return ~c >>> 0; };
  const [partes, indice] = [[], []];
  let em = 0;
  for (const { path, text } of lista) {
    const [n, d] = [Buffer.from(path), Buffer.from(text)];
    const cab = Buffer.alloc(26);
    cab.writeUInt16LE(20, 0); cab.writeUInt32LE(0x21 << 16, 6); cab.writeUInt32LE(crc(d), 10); cab.writeUInt32LE(d.length, 14); cab.writeUInt32LE(d.length, 18); cab.writeUInt16LE(n.length, 22);
    partes.push(Buffer.from('PK\x03\x04', 'latin1'), cab, n, d);
    const pos = Buffer.alloc(16);
    pos.writeUInt32LE(em, 12);
    indice.push(Buffer.concat([Buffer.from('PK\x01\x02\x14\x00', 'latin1'), cab, pos.subarray(0, 2), pos.subarray(0, 2), pos.subarray(0, 2), pos.subarray(0, 4), pos.subarray(12), n]));
    em += 30 + n.length + d.length;
  }
  const dir = Buffer.concat(indice);
  const fim = Buffer.alloc(18);
  fim.writeUInt16LE(lista.length, 4); fim.writeUInt16LE(lista.length, 6); fim.writeUInt32LE(dir.length, 8); fim.writeUInt32LE(em, 12);
  return Buffer.concat([...partes, dir, Buffer.from('PK\x05\x06', 'latin1'), fim]);
};

const tudo = [];
const regras = {};
try {
  // A última rodada repete o nível mais alto com a exceção que o manual ensina ao responsável.
  for (const [rigor, livre] of [...rigores.map((n) => [n, false]), [Math.max(...rigores), true]]) {
    docker('run', '-d', '--rm', '--name', muro, ...(livre ? ['-v', `${join(raiz, 'tools/firewall-excecao.conf')}:/etc/modsecurity.d/owasp-crs/rules/REQUEST-900-EXCLUSION-RULES-BEFORE-CRS.conf:ro`] : []), '--network', 'agentpress_default', '-p', `127.0.0.1:${porta}:8080`, '-e', `BACKEND=http://${site}:8000`, '-e', 'PORT=8080', '-e', `BLOCKING_PARANOIA=${rigor}`, '-e', 'PROXY_PRESERVE_HOST=on', '-e', 'ACCESSLOG=/dev/null', 'owasp/modsecurity-crs:nginx-alpine');
    for (let i = 0; i < 60; i++) { if (await fetch(url).then((x) => x.status > 0 && x.status < 500, () => false)) break; await new Promise((ok) => setTimeout(ok, 500)); }
    const r = (caso, http, ok, nota = '') => { tudo.push({ rigor, excecao: livre, caso, http, passou: ok, nota }); };
    const marca = `${rigor}${livre ? 'x' : ''}`;
    const ataque = await fetch(`${url}/?id=1%27%20OR%20%271%27=%271%27--%20&x=<script>alert(1)</script>`);
    r('ataque comum na URL (deve ser recusado)', ataque.status, ataque.status === 403);
    const caso = async (rotulo, tool, a) => { const x = await chamar(tool, a); r(rotulo, x.http, x.http === 200 && x.erro === '', x.erro); return x; };
    await caso('site_overview', 'site_overview', {});
    const cs = (await caso('changeset_open', 'changeset_open', { title: `Firewall ${rigor}` })).dados?.changeset_id;
    await caso('content_create com HTML', 'content_create', { changeset_id: cs, type: 'page', title: `Página ${marca}`, blocks: [{ component: 'core/text', props: { html: '<h2>Horários</h2><p>Aberto das 8h às 20h. <a href="/contato">Fale com a gente</a>.</p><ul><li>Café</li></ul>' } }] });
    await caso('component_save com template e CSS', 'component_save', { changeset_id: cs, handle: `site/horas-${marca}`, label: 'Horas', description: 'Tabela.', schema: { type: 'object', properties: { days: { type: 'array', items: { type: 'object', properties: { day: { type: 'string' } } } } } }, template: '<dl class="h">{% for d in props.days %}<div>{{ d.day }}</div>{% endfor %}</dl>', css: '.h { display: grid; }', example: { days: [{ day: 'Seg' }] } });
    await caso('plugin_write sem a marca de abertura', 'plugin_write', { plugin: `texto-${marca}`, files: arquivos.map((f) => ({ ...f, text: f.text.replaceAll('Plugin\\Callback', `Plugin\\Texto${marca}`) })) });
    await caso('plugin_write com <?php', 'plugin_write', { plugin: `marca-${marca}`, files: comMarca.map((f) => ({ ...f, text: f.text.replaceAll('Plugin\\Callback', `Plugin\\Marca${marca}`) })) });
    await caso('plugin_write em base64', 'plugin_write', { plugin: `base-${marca}`, files: arquivos.map((f) => ({ path: f.path, base64: Buffer.from(f.text.replaceAll('Plugin\\Callback', `Plugin\\Base${marca}`)).toString('base64') })) });
    const link = await chamar('plugin_write', { plugin: `link-${marca}`, upload: true });
    if (link.dados?.upload_url) {
      const f = new FormData();
      f.append('file', new Blob([zip(comMarca.map((x) => ({ ...x, text: x.text.replaceAll('Plugin\\Callback', `Plugin\\Link${marca}`) })))], { type: 'application/zip' }), 'plugin.zip');
      const e = await fetch(link.dados.upload_url, { method: 'POST', body: f });
      const t = await e.text();
      r('plugin_write pelo link temporário', e.status, e.status === 201, e.status === 201 ? '' : t.slice(0, 200));
    } else r('plugin_write pelo link temporário', link.http, false, link.erro);
    await caso('plugin_write em edits, depois do link', 'plugin_write', { plugin: `link-${marca}`, edits: [{ path: 'src/Requests.php', find: 'We will call you today.', replace: 'We will call you soon.' }] });
    const vistas = new Map();
    for (const l of docker('logs', muro).texto.split('\n').filter((x) => x.startsWith('{"transaction"'))) {
      for (const m of JSON.parse(l).transaction.messages) if (!/^9(49|59|80)/.test(m.details.ruleId)) vistas.set(m.details.ruleId, m.message);
    }
    if (!livre) regras[rigor] = Object.fromEntries([...vistas].sort());
    docker('stop', '-t', '1', muro);
    for (let i = 0; i < 30 && docker('inspect', muro).ok; i++) await new Promise((ok) => setTimeout(ok, 300));
  }
} finally {
  docker('stop', '-t', '1', muro);
  docker('stop', '-t', '1', site);
  php('apagar', nome);
}
console.table(tudo.map((x) => ({ ...x, nota: x.nota.slice(0, 160) })));
if (args.includes('--guardar')) {
  mkdirSync(join(raiz, 'docs/seguranca'), { recursive: true });
  writeFileSync(join(raiz, 'docs/seguranca/firewall.json'), JSON.stringify({ dia: new Date().toISOString().slice(0, 10), resultados: tudo, regras }, null, 2) + '\n');
}
const entra = rigores.every((n) => tudo.some((x) => x.rigor === n && !x.excecao && x.passou && x.caso.startsWith('plugin_write'))) && tudo.every((x) => !x.excecao || x.passou);
console.log(entra ? 'Há um caminho para enviar código em todos os níveis, e a exceção libera o resto.' : 'Falta um caminho para enviar código.');
process.exitCode = entra ? 0 : 1;
