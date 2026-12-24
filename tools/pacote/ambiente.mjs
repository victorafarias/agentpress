// Sites descartáveis instalados a partir do pacote (o ZIP), em Apache, PHP-FPM com nginx e LiteSpeed, em modo de produção.
// Cada um ganha volume, banco e contêineres próprios, apagados no fim. Precisa do banco do ambiente local no ar.
import { spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { mkdtempSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

export const raiz = resolve(dirname(fileURLToPath(import.meta.url)), '../..').replaceAll('\\', '/');
export const SENHA = 'uma senha bem longa 9';
const env = { ...process.env, MSYS_NO_PATHCONV: '1' };
const REDE = process.env.AP_REDE ?? 'agentpress_default';
const BANCO = process.env.AP_BANCO ?? 'mysql';
const DONO = { apache: 33, nginx: 33, litespeed: 65534 };

export function docker(args, { entrada, aceitar = false } = {}) {
  return new Promise((ok, erro) => {
    const p = spawn('docker', args, { env, windowsHide: true });
    let saida = '';
    let falha = '';
    p.stdout.on('data', (d) => { saida += d; });
    p.stderr.on('data', (d) => { falha += d; });
    p.on('error', erro);
    p.on('close', (c) => (c === 0 || aceitar ? ok(saida) : erro(new Error(`docker ${args.slice(0, 6).join(' ')}: ${falha || saida}`))));
    if (entrada !== undefined) p.stdin.write(entrada);
    p.stdin.end();
  });
}
const portaLivre = () => new Promise((ok) => { const s = createServer().listen(0, '127.0.0.1', () => { const { port } = s.address(); s.close(() => ok(port)); }); });
export const espera = (ms) => new Promise((ok) => setTimeout(ok, ms));

/** Navegador mínimo: guarda cookies e lê os campos ocultos dos formulários. */
export class Visitante {
  constructor(base) { this.base = base; this.cookies = new Map(); this.html = ''; this.status = 0; this.url = base; }

  async pede(caminho, opcoes = {}) {
    let url = new URL(caminho, this.url).href;
    let o = { ...opcoes };
    for (let i = 0; i < 6; i++) {
      const r = await fetch(url, { ...o, redirect: 'manual', headers: { 'accept-language': 'pt-BR', 'sec-fetch-site': 'same-origin', origin: this.base, cookie: [...this.cookies].map(([k, v]) => `${k}=${v}`).join('; '), ...o.headers } });
      for (const c of r.headers.getSetCookie()) { const [par] = c.split(';'); const n = par.indexOf('='); this.cookies.set(par.slice(0, n), par.slice(n + 1)); }
      if (r.status >= 300 && r.status < 400 && r.headers.has('location')) { url = new URL(r.headers.get('location'), url).href; o = {}; continue; }
      [this.html, this.status, this.url, this.cabecalhos] = [await r.text(), r.status, url, r.headers];
      return this;
    }
    throw new Error(`Redirecionamentos demais em ${caminho}`);
  }

  /** Envia o formulário da página atual que tiver o campo pedido. */
  envia(campos, acao) {
    const f = [...this.html.matchAll(/<form\b[^>]*>[\s\S]*?<\/form>/g)].map((m) => m[0]).find((x) => acao === undefined ? Object.keys(campos).every((k) => x.includes(`name="${k}"`)) : x.includes(acao));
    if (!f) throw new Error(`Formulário não encontrado em ${this.url} (${this.status}): ${this.html.slice(0, 300)}`);
    const dados = new URLSearchParams();
    for (const [i] of f.matchAll(/<input\b[^>]*type="hidden"[^>]*>/g)) dados.set(/name="([^"]*)"/.exec(i)?.[1] ?? '', (/value="([^"]*)"/.exec(i)?.[1] ?? '').replaceAll('&amp;', '&'));
    for (const [k, v] of Object.entries(campos)) { if (Array.isArray(v)) v.forEach((x) => dados.append(k, x)); else dados.set(k, v); }
    return this.pede(/<form\b[^>]*action="([^"]*)"/.exec(f)?.[1] || this.url, { method: 'POST', body: dados });
  }
}

/** A configuração de nginx que o manual manda copiar, com só o que ele manda trocar. */
function configuracaoDoManual() {
  let c = readFileSync(`${raiz}/docs/nginx.conf.exemplo`, 'utf8').split('\n# Tudo por HTTPS')[0];
  for (const [de, para] of [[/listen 443 ssl;/, 'listen 80;'], [/ *http2 on;\n/, ''], [/( *ssl_certificate\w* .*\n)+/, ''], [/server_name .*;/, 'server_name _;'], [/root .*;/, 'root /app/public;'], [/fastcgi_pass .*;/, 'fastcgi_pass fpm:9000;']]) {
    if (!de.test(c)) throw new Error(`docs/nginx.conf.exemplo mudou: não encontrei ${de}`);
    c = c.replace(de, para);
  }
  return c;
}

export class Site {
  constructor(servidor, banco = BANCO) {
    this.banco = banco;
    this.servidor = servidor;
    this.id = `ap-pacote-${randomBytes(4).toString('hex')}`;
    this.db = this.id.replaceAll('-', '_');
    this.dono = DONO[servidor];
    this.nome = `${this.id}-${servidor}`;
  }

  /** Extrai o ZIP como a pessoa faria por FTP e sobe o servidor. */
  async sobe(zip, { opcache = 60, extra = '' } = {}) {
    this.porta = await portaLivre();
    this.url = `http://localhost:${this.porta}`;
    await docker(['volume', 'create', this.id]);
    await this.extrai(zip);
    // O OPcache confere os arquivos de minuto em minuto, como em muita hospedagem: a atualização precisa funcionar assim.
    const ini = `opcache.revalidate_freq = ${opcache}\nsendmail_path = "/bin/false"\n${extra}\n`;
    // Nome próprio: "nginx" também é o do ambiente de desenvolvimento, na outra rede deste contêiner.
    const laco = this.servidor === 'nginx' ? `${this.id}-web:80` : '127.0.0.1:80';
    const comum = ['--network', REDE, '-v', `${this.id}:/app`, '-e', `AGENTPRESS_LOOPBACK=${laco}`];
    if (this.servidor === 'apache') {
      await docker(['run', '-d', '--name', this.nome, '-p', `127.0.0.1:${this.porta}:80`, ...comum, 'agentpress-apache:8.3', 'sh', '-c', `printf '${ini.replaceAll('\n', '\\n')}' > /usr/local/etc/php/conf.d/zz.ini; exec apache2-foreground`]);
    } else if (this.servidor === 'nginx') {
      await docker(['network', 'create', this.id]);
      await docker(['run', '-d', '--name', `${this.nome}-fpm`, '--network-alias', `${this.id}-fpm`, ...comum, 'agentpress-fpm:8.3', 'sh', '-c', `printf '${ini.replaceAll('\n', '\\n')}' > /usr/local/etc/php/conf.d/zz.ini; exec php-fpm`]);
      await docker(['network', 'connect', '--alias', 'fpm', this.id, `${this.nome}-fpm`]);
      await docker(['run', '-d', '--name', this.nome, '-p', `127.0.0.1:${this.porta}:80`, '--network', this.id, '--network-alias', `${this.id}-web`, '-v', `${this.id}:/app:ro`, '-e', `CONF=${configuracaoDoManual()}`, 'nginx:1.28-alpine', 'sh', '-c', 'printf %s "$CONF" > /etc/nginx/conf.d/default.conf; exec nginx -g "daemon off;"']);
    } else {
      // A imagem de desenvolvimento fixa as variáveis na configuração; aqui o site roda como em uma hospedagem.
      const conf = '/usr/local/lsws/conf/httpd_config.conf /usr/local/lsws/.conf/httpd_config.conf';
      await docker(['run', '-d', '--name', this.nome, '-p', `127.0.0.1:${this.porta}:80`, ...comum, '--entrypoint', 'sh', 'agentpress-litespeed:8.3', '-c',
        `sed -i '/AGENTPRESS_ENV=/d;/AGENTPRESS_DATA=/d' ${conf} 2>/dev/null; printf '${ini.replaceAll('\n', '\\n')}' > /usr/local/lsws/lsphp83/etc/php/8.3/mods-available/zzz.ini; exec /entrypoint.sh`]);
    }
    await docker(['exec', `agentpress-${this.banco}-1`, this.banco === 'mysql' ? 'mysql' : 'mariadb', '-uroot', '-praiz', '-e', `CREATE DATABASE ${this.db} CHARACTER SET utf8mb4`]);
    for (let i = 0; i < 120; i++) { if (await fetch(this.url, { redirect: 'manual' }).then((r) => r.status < 500, () => false)) return this; await espera(250); }
    throw new Error(`${this.servidor} não respondeu: ${await docker(['logs', '--tail', '20', this.nome], { aceitar: true })}`);
  }

  /** Um banco novo e vazio passa a ser o deste site; o anterior continua existindo até a limpeza. */
  async outroBanco() {
    this.antigos = [...(this.antigos ?? []), this.db];
    this.db += '_b';
    await docker(['exec', `agentpress-${this.banco}-1`, this.banco === 'mysql' ? 'mysql' : 'mariadb', '-uroot', '-praiz', '-e', `CREATE DATABASE ${this.db} CHARACTER SET utf8mb4`]);
  }

  async extrai(zip) {
    await docker(['run', '--rm', '-v', `${this.id}:/app`, '-v', `${dirname(resolve(zip)).replaceAll('\\', '/')}:/zip:ro`, 'agentpress-cli:8.3', 'sh', '-c', `mkdir -p /app/public && cd /app/public && unzip -qo /zip/${zip.replaceAll('\\', '/').split('/').pop()} && chown -R ${this.dono}:${this.dono} /app`]);
  }

  /** Roda um comando com os arquivos do site, como o usuário do servidor. */
  executa(comando, { raiz: comoRaiz = false, entrada } = {}) {
    return docker(['run', '--rm', '-i', '--network', REDE, ...(comoRaiz ? [] : ['--user', `${this.dono}:${this.dono}`]), '-v', `${this.id}:/app`, '-v', `${raiz}:/projeto:ro`, '-w', '/app', 'agentpress-cli:8.3', 'sh', '-c', comando], { entrada });
  }

  /**
   * Executa os exemplos do manual: os comandos dos blocos sh e a configuração em JSON, com o endereço, o token e as pastas deste site.
   * Devolve quantos comandos rodou.
   */
  async segueOManual(token, zip) {
    let n = 0;
    const pacote = `/projeto/${resolve(zip).replaceAll('\\', '/').slice(raiz.length + 1)}`;
    const troca = (s) => s.replaceAll('https://exemplo.com.br', this.url).replaceAll('agp_SEU_TOKEN', token).replaceAll('/home/usuario/public_html', '/app/public').replace(/agentpress-[\d.]+\.zip/g, pacote);
    for (const l of ['pt-BR', 'en']) {
      for (const f of readdirSync(`${raiz}/docs/manual/${l}`).filter((x) => x.endsWith('.md'))) {
        const texto = readFileSync(`${raiz}/docs/manual/${l}/${f}`, 'utf8');
        for (const [, comando] of texto.matchAll(/^```sh\n([\s\S]*?)^```$/gm)) {
          // O curl roda na rede do servidor web, onde o endereço público do site leva à porta 80.
          const saida = comando.startsWith('curl')
            ? await docker(['run', '--rm', '--network', `container:${this.nome}`, '-e', 'CURL_HOME=/tmp', 'agentpress-cli:8.3', 'sh', '-c', `echo 'connect-to = "localhost:${this.porta}:127.0.0.1:80"' > /tmp/.curlrc; ${troca(comando)}`], { aceitar: true })
            : await this.executa(troca(comando));
          const certo = comando.includes('cron.php') ? /^\d+\n$/ : comando.startsWith('curl') ? /"protocolVersion"/ : /^[0-9a-f]{64} /;
          afirma(certo.test(saida), `${l}/${f}: "${comando.split('\n')[0]}" respondeu ${saida.slice(0, 300)}`);
          n++;
        }
        for (const [, json] of texto.matchAll(/^```json\n([\s\S]*?)^```$/gm)) {
          const [c] = Object.values(JSON.parse(troca(json)).mcpServers);
          const r = await fetch(c.url, { method: 'POST', headers: { ...c.headers, 'content-type': 'application/json', accept: 'application/json, text/event-stream' }, body: '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"teste","version":"1"}}}' });
          afirma(r.status === 200, `${l}/${f}: a configuração em JSON respondeu ${r.status}`);
          n++;
        }
      }
    }
    return n;
  }

  /** O Claude Code, com a configuração em JSON do manual, chama duas ferramentas de leitura. Usa a conta conectada na máquina. */
  async agenteDeLinhaDeComando(token) {
    const pasta = mkdtempSync(join(tmpdir(), 'agentpress-'));
    try {
      const json = /^```json\n([\s\S]*?)^```$/m.exec(readFileSync(`${raiz}/docs/manual/pt-BR/connect.md`, 'utf8'))[1];
      writeFileSync(join(pasta, 'mcp.json'), json.replaceAll('https://exemplo.com.br', this.url).replaceAll('agp_SEU_TOKEN', token));
      const saida = await new Promise((ok, erro) => {
        const p = spawn('claude', ['-p', '--model', 'haiku', '--mcp-config', join(pasta, 'mcp.json'), '--strict-mcp-config', '--tools', '""', '--setting-sources', '""', '--disable-slash-commands', '--no-session-persistence', '--allowedTools', 'mcp__meu-site', '--max-budget-usd', '0.2', '--output-format', 'stream-json', '--verbose'], { cwd: pasta, windowsHide: true, shell: true });
        let s = '';
        p.stdout.on('data', (d) => { s += d; });
        p.stderr.on('data', (d) => { s += d; });
        p.on('error', erro);
        p.on('close', () => ok(s));
        p.stdin.end('Use site_overview e depois guide_read com o assunto quick-start. Responda com o nome do site.');
      });
      const linhas = saida.split('\n').filter((l) => l.startsWith('{')).map((l) => JSON.parse(l));
      const usadas = linhas.filter((l) => l.type === 'assistant').flatMap((l) => l.message.content).filter((c) => c.type === 'tool_use').map((c) => c.name.replace('mcp__meu-site__', ''));
      const recusadas = linhas.filter((l) => l.type === 'user').flatMap((l) => l.message.content).filter((c) => c.type === 'tool_result' && c.is_error);
      const fim = linhas.find((l) => l.type === 'result')?.result ?? '';
      afirma(usadas.includes('site_overview') && usadas.includes('guide_read') && recusadas.length === 0, `o agente usou ${usadas.join(', ') || 'nada'}: ${(fim || saida).slice(0, 400)}`);
      return { usadas, fim };
    } finally {
      rmSync(pasta, { recursive: true, force: true });
    }
  }

  sql(q) {
    return docker(['exec', '-i', `agentpress-${this.banco}-1`, this.banco === 'mysql' ? 'mysql' : 'mariadb', '-uroot', '-praiz', '-N', this.db], { entrada: q });
  }

  /** Os primeiros passos do instalador, até o banco conferido. */
  async preparaInstalacao() {
    const v = new Visitante(this.url);
    await v.pede('/');
    await v.envia({ locale: 'pt-BR' });
    if (!v.html.includes('botao-principal')) throw new Error(`Verificação do servidor: ${[...v.html.matchAll(/<li>[\s\S]*?<\/li>/g)].map((m) => m[0].replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ')).filter((x) => !x.includes(' Tudo certo') && !x.trim().endsWith('Certo')).join(' | ')}`);
    await v.envia({}, 'botao-principal');
    const banco = { host: this.banco, port: '3306', name: this.db, user: 'root', password: 'raiz', prefix: 'ap_' };
    await v.envia(banco);
    const codigo = /code: ([0-9A-F]{8})/.exec(await this.executa('cat agentpress-codigo.php public/agentpress-codigo.php 2>/dev/null; true'))?.[1];
    await v.envia({ ...banco, proof: codigo ?? '' });
    return v;
  }

  /** Passa pelo instalador inteiro, como uma pessoa. Devolve a sessão já dentro do painel. */
  async instala(nome = 'Pousada do Pacote') {
    const v = await this.preparaInstalacao();
    await v.envia({ name: nome, locale: 'pt-BR', timezone: 'America/Sao_Paulo', starter: 'serra' });
    await v.envia({ name: 'Rita', email: 'rita@example.com', password: SENHA, password2: SENHA });
    await v.envia({ controller: nome, contact: 'rita@example.com', consent: '1' });
    if (!v.url.includes('/painel')) throw new Error(`Instalação parou em ${v.url}: ${v.html.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').slice(0, 400)}`);
    return v;
  }

  /** Cria um agente pelo painel (com perfil 'custom', informe as permissões) e devolve uma função que chama ferramentas por /mcp. */
  async agente(v, perfil = 'builder', permissoes = []) {
    await v.pede('/painel/agentes/novo');
    await v.envia({ name: 'Agente do pacote', profile: perfil, ...(permissoes.length ? { 'scopes[]': permissoes } : {}) });
    const token = /agp_[A-Za-z0-9_-]+/.exec(v.html)?.[0];
    if (!token) throw new Error(`Token não apareceu em ${v.url} (${v.status}): ${v.html.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').slice(0, 400)}`);
    return this.cliente(token);
  }

  cliente(token) {
    let n = 0;
    const chama = async (method, params, versao = '2026-07-28') => {
      const meta = { 'io.modelcontextprotocol/protocolVersion': versao, 'io.modelcontextprotocol/clientInfo': { name: 'pacote', version: '1' }, 'io.modelcontextprotocol/clientCapabilities': {} };
      const r = await fetch(`${this.url}/mcp`, {
        method: 'POST',
        headers: { authorization: `Bearer ${token}`, 'content-type': 'application/json', accept: 'application/json, text/event-stream', 'mcp-protocol-version': versao, 'mcp-method': method, ...(params.name ? { 'mcp-name': params.name } : {}) },
        body: JSON.stringify({ jsonrpc: '2.0', id: ++n, method, params: { ...params, _meta: meta } }),
      });
      const texto = await r.text();
      let j;
      try { j = JSON.parse(texto.startsWith('{') ? texto : (/^data: (.*)$/m.exec(texto)?.[1] ?? '')); } catch { throw new Error(`${method} respondeu ${r.status}: ${texto.slice(0, 300)}`); }
      if (j.error) throw new Error(`${method}: ${JSON.stringify(j.error).slice(0, 400)}`);
      return j.result;
    };
    return {
      token,
      lista: () => chama('tools/list', {}).then((r) => r.tools.map((t) => t.name)),
      usa: async (name, args = {}, { erro = false } = {}) => {
        const r = await chama('tools/call', { name, arguments: args });
        if (Boolean(r.isError) !== erro) throw new Error(`${name}: ${JSON.stringify(r.structuredContent ?? r.content).slice(0, 500)}`);
        return r.structuredContent ?? r;
      },
    };
  }

  async apaga() {
    const falhou = (e) => console.error(`limpeza: ${e.message}`);
    await docker(['rm', '-f', this.nome, `${this.nome}-fpm`], { aceitar: true });
    await docker(['volume', 'rm', this.id]).catch(falhou);
    if (this.servidor === 'nginx') await docker(['network', 'rm', this.id]).catch(falhou);
    await docker(['exec', `agentpress-${this.banco}-1`, this.banco === 'mysql' ? 'mysql' : 'mariadb', '-uroot', '-praiz', '-e', [...(this.antigos ?? []), this.db].map((d) => `DROP DATABASE IF EXISTS ${d}`).join('; ')]).catch(falhou);
  }
}

/** Roda uma função por servidor, em paralelo, e devolve o código de saída. */
export async function emCada(servidores, fn) {
  const r = await Promise.all(servidores.map(async (s) => {
    const site = new Site(s);
    const diz = (t) => console.log(`${s.padEnd(10)} ${t}`);
    const inicio = Date.now();
    try {
      await fn(site, diz);
      diz(`ok em ${Math.round((Date.now() - inicio) / 1000)} s`);
      return true;
    } catch (e) {
      diz(`FALHOU: ${e.stack ?? e}`);
      const log = await site.executa('for f in $(ls -t agentpress-dados/storage/logs/* 2>/dev/null | head -1); do tail -5 $f | cut -c1-1500; done; true').catch(() => '');
      if (log) diz(log);
      return false;
    } finally {
      if (!process.env.AP_MANTER) await site.apaga(); else diz(`mantido em ${site.url} (${site.nome})`);
    }
  }));
  return r.every(Boolean) ? 0 : 1;
}

export function afirma(condicao, texto) {
  if (!condicao) throw new Error(texto);
}
