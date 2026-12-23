import { createHash, randomBytes } from 'node:crypto';
import http from 'node:http';
import { expect, test } from '@playwright/test';
import { acessivel, percorrer, semRolagemLateral, SERRA, TELAS } from './comum';

/** Um aplicativo web de verdade: registra-se, manda a pessoa autorizar, troca o código e usa o MCP. */
for (const [tela, viewport] of Object.entries(TELAS)) {
  test(`aplicativo conecta por OAuth e perde o acesso ao ser revogado, ${tela}`, async ({ browser }) => {
    test.setTimeout(90_000);
    const recebido: { url?: URL } = {};
    const app = http.createServer((q, r) => { recebido.url ??= new URL(q.url ?? '/', 'http://localhost'); r.setHeader('Content-Type', 'text/html'); r.end('<title>App</title>Conectado'); }).listen(0, '127.0.0.1');
    await new Promise((ok) => app.once('listening', ok));
    const volta = `http://127.0.0.1:${(app.address() as { port: number }).port}/volta`;
    const nome = `Assistente ${tela}`;
    const cliente = await (await fetch(`${SERRA}/oauth/register`, { method: 'POST', body: JSON.stringify({ client_name: nome, redirect_uris: [volta], token_endpoint_auth_method: 'none' }) })).json();
    const verificador = randomBytes(32).toString('base64url');
    const pedido = new URLSearchParams({ response_type: 'code', client_id: cliente.client_id, redirect_uri: volta, state: 'e1', scope: 'content:read content:write', code_challenge: createHash('sha256').update(verificador).digest('base64url'), code_challenge_method: 'S256', resource: `${SERRA}/mcp` });

    const c = await browser.newContext({ viewport, reducedMotion: 'reduce', locale: 'pt-BR' });
    const page = await c.newPage();
    await page.goto(`${SERRA}/oauth/authorize?${pedido}`);
    await page.waitForURL(/\/painel\/entrar/);
    await page.fill('[name=email]', 'rita@example.com');
    await page.fill('[name=password]', 'uma senha de teste 9');
    await page.press('[name=password]', 'Enter');
    await page.waitForURL(/\/painel\/autorizar/);
    await expect(page.locator('h1')).toHaveText(`Conectar ${nome}?`);
    await page.locator('details summary').click();
    await acessivel(page, 'autorizar');
    await semRolagemLateral(page);
    await expect(page.locator('input[value="code:write"]')).not.toBeChecked();
    await percorrer(page);
    await page.screenshot({ path: `test-results/autorizar-${tela}.png`, fullPage: true });
    await page.click('button[value=autorizar]');
    await page.waitForURL(/127\.0\.0\.1:\d+\/volta/);
    expect(recebido.url?.searchParams.get('state')).toBe('e1');
    expect(recebido.url?.searchParams.get('iss')).toBe(SERRA);

    const token = await (await fetch(`${SERRA}/oauth/token`, { method: 'POST', body: new URLSearchParams({ grant_type: 'authorization_code', code: recebido.url?.searchParams.get('code') ?? '', client_id: cliente.client_id, redirect_uri: volta, code_verifier: verificador }) })).json();
    expect(token.scope).toBe('content:read content:write');
    const chamar = () => fetch(`${SERRA}/mcp`, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json, text/event-stream', Authorization: `Bearer ${token.access_token}`, 'MCP-Protocol-Version': '2025-11-25' }, body: JSON.stringify({ jsonrpc: '2.0', id: 1, method: 'tools/call', params: { name: 'site_overview', arguments: {} } }) });
    const r = await chamar();
    expect(r.status).toBe(200);
    expect(await r.text()).toContain('Casa Aroeira');

    await page.goto(`${SERRA}/painel/agentes`);
    await page.getByRole('link', { name: nome }).click();
    await acessivel(page, 'agente conectado por aplicativo');
    await page.getByRole('button', { name: 'Revogar agente' }).first().click();
    const dialogo = page.locator('dialog[open]');
    if (await dialogo.count()) await dialogo.getByRole('button', { name: 'Revogar' }).click();
    await page.waitForURL(/ok=revoked/);
    expect((await chamar()).status).toBe(401);
    await c.close();
    app.close();
  });
}
