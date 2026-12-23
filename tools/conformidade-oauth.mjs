// Parte de autorização da suíte de conformidade do MCP, com um navegador de verdade fazendo login e consentindo.
// Uso: node tools/conformidade-oauth.mjs <endereço do site> <e-mail> <senha>   (CANAL=msedge usa o Edge instalado)
import { spawn } from 'node:child_process';
import { mkdtempSync, readFileSync, readdirSync, statSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { chromium } from '@playwright/test';

const [site, email, senha] = process.argv.slice(2);
const achar = (dir) => readdirSync(dir).flatMap((n) => (statSync(join(dir, n)).isDirectory() ? achar(join(dir, n)) : n === 'checks.json' ? [join(dir, n)] : []));
const post = async (caminho, corpo) => (await fetch(site + caminho, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(corpo) })).json();

const navegador = await chromium.launch(process.env.CANAL ? { channel: process.env.CANAL } : {});
const pagina = await (await navegador.newContext({ locale: 'pt-BR' })).newPage();

async function consentir(url) {
  await pagina.goto(url);
  await pagina.waitForURL(/\/painel\/(entrar|autorizar)/);
  if (pagina.url().includes('/entrar')) {
    await pagina.fill('[name=email]', email);
    await pagina.fill('[name=password]', senha);
    await pagina.press('[name=password]', 'Enter');
  }
  await pagina.waitForURL(/\/painel\/autorizar/);
  await pagina.click('button[value=autorizar]');
}

let falhas = 0;
let porta = 3911;
for (const versao of ['2026-07-28', '2025-11-25']) {
  // Só cliente público: a suíte ignora o segredo quando o servidor também aceita "none". Com segredo, quem testa é OAuthTest.
  for (const metodo of ['none']) {
    porta += 1;
    const cliente = await post('/oauth/register', { client_name: 'Suíte de conformidade', redirect_uris: [`http://127.0.0.1:${porta}/callback`], token_endpoint_auth_method: metodo });
    const saidaEm = mkdtempSync(join(tmpdir(), 'conformidade-'));
    const p = spawn(process.execPath, ['node_modules/@modelcontextprotocol/conformance/dist/index.js', 'authorization', '--url', site, '--client-id', cliente.client_id,
      ...(cliente.client_secret ? ['--client-secret', cliente.client_secret] : []), '--resource', `${site}/mcp`, '-p', String(porta), '--spec-version', versao, '-o', saidaEm], { stdio: ['ignore', 'pipe', 'pipe'] });
    let saida = '';
    let aberto = false;
    const ler = (d) => {
      saida += d;
      const url = /^(https?:\/\/\S+\/oauth\/authorize\?\S+)/m.exec(saida);
      if (url && !aberto) { aberto = true; consentir(url[1]).catch((e) => { saida += e; p.kill(); }); }
    };
    p.stdout.on('data', ler);
    p.stderr.on('data', ler);
    await new Promise((ok) => p.on('close', ok));
    const itens = achar(saidaEm).flatMap((f) => JSON.parse(readFileSync(f, 'utf8')));
    const ruins = itens.filter((c) => c.status !== 'SUCCESS');
    const bem = itens.length >= 2 && ruins.length === 0;
    if (!bem) falhas++;
    console.log(`${bem ? 'ok   ' : 'FALHA'} ${versao} cliente ${metodo} (${itens.length} verificações)`);
    for (const c of ruins) console.log(`      ${c.id}: ${c.status} ${c.errorMessage ?? ''}`);
    if (!itens.length) console.log(saida.slice(-800));
  }
}
await navegador.close();
process.exit(falhas ? 1 : 0);
