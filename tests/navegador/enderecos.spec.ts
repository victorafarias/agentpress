import { createServer, request, type Server } from 'node:http';
import type { AddressInfo } from 'node:net';
import { expect, test } from '@playwright/test';
import { SERRA } from './comum';

test('os links da página levam direto ao endereço com barra, sem redirecionamento', async ({ page }) => {
  const saltos: string[] = [];
  page.on('response', (r) => { if (r.status() >= 300 && r.status() < 400 && r.request().isNavigationRequest()) saltos.push(r.url()); });
  await page.goto(`${SERRA}/quartos/`);
  await page.getByRole('link', { name: 'Quarto Ipê' }).first().click();
  await expect(page).toHaveURL(`${SERRA}/quartos/quarto-ipe/`);
  expect(saltos).toEqual([]);
  await page.goto(`${SERRA}/quartos?utm_source=insta#fim`);
  await expect(page).toHaveURL(`${SERRA}/quartos/?utm_source=insta#fim`);
  expect(saltos).toEqual([`${SERRA}/quartos?utm_source=insta`]);
});

test.describe('quem já visitou o site antes da mudança', () => {
  let porta: Server;
  let origem = '';
  let antiga = true;

  // O mesmo site atrás de uma porta que, no começo, responde como a versão antiga: do endereço com barra para o sem barra, para sempre.
  test.beforeAll(async () => {
    porta = createServer((q, r) => {
      const [caminho, busca] = (q.url ?? '/').split('?');
      if (antiga && caminho !== '/' && caminho.endsWith('/')) { r.writeHead(301, { Location: caminho.slice(0, -1) + (busca ? `?${busca}` : '') }).end(); return; }
      if (antiga) { r.writeHead(200, { 'Content-Type': 'text/html' }).end('<h1>Antes</h1>'); return; }
      q.pipe(request(SERRA + q.url, { method: q.method, headers: { ...q.headers, host: new URL(SERRA).host, 'accept-encoding': 'identity' } }, (s) => {
        const partes: Buffer[] = [];
        s.on('data', (p: Buffer) => partes.push(p)).on('end', () => {
          const corpo = Buffer.concat(partes);
          const texto = /html/.test(s.headers['content-type'] ?? '');
          const { 'content-length': _, 'transfer-encoding': __, ...cabecalhos } = s.headers;
          const politica = cabecalhos['content-security-policy'];
          if (typeof politica === 'string') cabecalhos['content-security-policy'] = politica.replaceAll(SERRA, origem);
          r.writeHead(s.statusCode ?? 500, cabecalhos).end(texto ? corpo.toString().replaceAll(SERRA, origem) : corpo);
        });
      }));
    }).listen(0, '127.0.0.1');
    await new Promise((ok) => porta.once('listening', ok));
    origem = `http://localhost:${(porta.address() as AddressInfo).port}`;
  });
  test.afterAll(() => { porta.close(); });

  test('não fica preso entre o endereço antigo e o novo', async ({ page }) => {
    antiga = true;
    await page.goto(`${origem}/duvidas/`);
    expect(page.url()).toBe(`${origem}/duvidas`);
    antiga = false;
    // A resposta antiga ainda está guardada: a página abre assim mesmo, e o endereço se acerta sozinho.
    expect((await page.goto(`${origem}/duvidas/`))?.status()).toBe(200);
    await expect(page.locator('h1')).toHaveText('Dúvidas');
    await expect(page).toHaveURL(`${origem}/duvidas/`);
    // Na visita seguinte já não há o que acertar.
    const pedidos: string[] = [];
    page.on('request', (p) => { if (p.isNavigationRequest()) pedidos.push(p.url()); });
    await page.goto(`${origem}/`);
    await page.goto(`${origem}/duvidas/`);
    expect(pedidos).toEqual([`${origem}/`, `${origem}/duvidas/`]);
  });
});
