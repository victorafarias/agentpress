// O aceite só vale depois de registrado, e tirar vale na hora, mesmo que o servidor não responda.
import { expect, test, type Page } from '@playwright/test';
import { SERRA, TELAS } from './comum';
import { aviso, decidir, decidirAqui, empresas } from './medida';

const SERVICOS = ['analytics.tiktok.com', 'connect.facebook.net', 'medidor.casa.invalid', 'www.googletagmanager.com'];
const cookie = async (page: Page) => (await page.context().cookies()).find((c) => c.name === 'ap_consent');
const escolha = async (page: Page) => (await cookie(page))?.value.split('.').slice(2).join('.');
const chamados = (pedidos: string[]) => [...new Set(pedidos.map((u) => new URL(u).hostname))].sort();
const consentiu = (page: Page) => page.evaluate(() => (window as unknown as { agentpress: { consent(): unknown } }).agentpress.consent());
const abrir = (page: Page) => page.getByRole('button', { name: 'Preferências de cookies' }).click();
const FALHA = 'Não foi possível guardar sua escolha';

test.use({ viewport: TELAS.mesa, reducedMotion: 'reduce' });

for (const situacao of [429, 500, 0]) {
  test(`aceitar sem registro (${situacao || 'sem rede'}) não liga nada, avisa e deixa tentar de novo`, async ({ page }) => {
    let agora = situacao;
    const pedidos = await empresas(page);
    await decidirAqui(page, () => agora);
    await page.goto(`${SERRA}/medida-fim/`);
    await decidir(page, 'Aceitar');
    await expect(aviso(page).getByRole('alert')).toContainText(FALHA);
    await expect(aviso(page)).toBeVisible();
    await page.waitForTimeout(300);
    expect(chamados(pedidos)).toEqual([]);
    expect(await cookie(page)).toBeUndefined();
    expect(await consentiu(page), 'um plugin não pode saber de um aceite que não houve').toBeNull();

    agora = 204;
    await decidir(page, 'Aceitar');
    await expect.poll(() => chamados(pedidos)).toEqual(SERVICOS);
    await expect(aviso(page)).toBeHidden();
    expect(await consentiu(page)).toEqual({ statistics: true, marketing: true, preferences: false });
  });

  test(`retirar sem registro (${situacao || 'sem rede'}) vale na hora, e o registro é refeito depois`, async ({ page }) => {
    let agora = 204;
    const pedidos = await empresas(page);
    const decisoes = await decidirAqui(page, () => agora);
    await page.goto(`${SERRA}/medida-fim/`);
    await decidir(page, 'Aceitar');
    await expect.poll(() => chamados(pedidos)).toEqual(SERVICOS);
    const id = (await cookie(page))?.value.split('.')[1];

    agora = situacao;
    pedidos.length = 0;
    await abrir(page);
    await Promise.all([page.waitForEvent('load'), decidir(page, 'Recusar')]);
    await page.waitForTimeout(400);
    expect(chamados(pedidos), 'a página nova vem sem os serviços').toEqual([]);
    expect(await escolha(page)).toBe('0.0');
    expect((await cookie(page))?.value.split('.')[1], 'é a mesma pessoa que tinha aceitado').toBe(id);
    await expect(aviso(page)).toBeHidden();
    expect(await consentiu(page)).toEqual({ statistics: false, marketing: false, preferences: false });

    // A página seguinte tenta de novo, e para quando consegue.
    agora = 204;
    const antes = decisoes.length;
    await page.goto(`${SERRA}/medida/`);
    await expect.poll(() => decisoes.length).toBe(antes + 1);
    expect(decisoes.at(-1)).toEqual({ acao: 'withdraw' });
    await expect.poll(() => page.evaluate(() => localStorage.getItem('ap_consent_pendente'))).toBeNull();
    await page.goto(`${SERRA}/medida-fim/`);
    await page.waitForTimeout(300);
    expect(decisoes).toHaveLength(antes + 1);
    expect(chamados(pedidos)).toEqual([]);
  });
}

test('recusar sem rede na primeira visita não faz o aviso voltar, e o identificador serve ao servidor', async ({ page }) => {
  await decidirAqui(page, () => 0);
  await page.goto(`${SERRA}/quartos/`);
  await decidir(page, 'Recusar');
  await expect.poll(() => escolha(page)).toBe('0.0');
  const c = await cookie(page);
  expect(c?.value.split('.')[1]).toMatch(/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/);
  expect(c).toMatchObject({ path: '/', sameSite: 'Lax', httpOnly: false });
  await page.reload();
  await expect(aviso(page)).toBeHidden();
});

test('trocar uma categoria pela outra sem registro tira a que saiu e não liga a que entrou', async ({ page }) => {
  let agora = 204;
  const pedidos = await empresas(page);
  await decidirAqui(page, () => agora);
  await page.goto(`${SERRA}/medida-fim/`);
  await decidir(page, 'Escolher');
  await aviso(page).getByRole('checkbox', { name: /Estatísticas/ }).check();
  await decidir(page, 'Salvar escolha');
  await expect.poll(() => chamados(pedidos)).toEqual(['www.googletagmanager.com']);
  agora = 500;
  pedidos.length = 0;
  await abrir(page);
  await aviso(page).getByRole('checkbox', { name: /Estatísticas/ }).uncheck();
  await aviso(page).getByRole('checkbox', { name: /marketing/ }).check();
  await Promise.all([page.waitForEvent('load'), decidir(page, 'Salvar escolha')]);
  await page.waitForTimeout(300);
  expect(chamados(pedidos)).toEqual([]);
  expect(await escolha(page)).toBe('0.0');
});

test('o script opcional de um plugin sai da página com a retirada', async ({ page }) => {
  await empresas(page);
  await decidirAqui(page);
  await page.goto(`${SERRA}/quartos/`);
  await expect(page.locator('template[data-item]'), 'só o do plugin: nenhum serviço por configuração vale aqui').toHaveCount(0);
  const doPlugin = page.locator('head script[src^="https://estatistica.example/"]');
  await decidir(page, 'Aceitar');
  await expect(doPlugin).toHaveCount(1);
  await abrir(page);
  await Promise.all([page.waitForEvent('load'), decidir(page, 'Recusar')]);
  await expect(doPlugin).toHaveCount(0);
});
