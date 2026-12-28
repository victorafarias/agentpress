import { expect, test, type Page } from '@playwright/test';
import { acessivel, percorrer, semRolagemLateral, SERRA, TELAS } from './comum';

const FORA = 'https://estatistica.example/medir.js';

/** Endereços de script pedidos pelo navegador. O externo é respondido aqui, sem sair da máquina. */
async function pedidos(page: Page): Promise<string[]> {
  const lista: string[] = [];
  page.on('request', (r) => { if (r.resourceType() === 'script') lista.push(r.url()); });
  await page.route('https://estatistica.example/**', (r) => r.fulfill({ body: 'document.documentElement.dataset.medido = "1";', contentType: 'text/javascript' }));
  return lista;
}

test('script de categoria recusada não carrega; o necessário carrega sempre', async ({ page }) => {
  const lista = await pedidos(page);
  const recusados: string[] = [];
  page.on('console', (m) => { if (/Content.Security.Policy/i.test(m.text())) recusados.push(m.text()); });
  await page.goto(`${SERRA}/mural/`);
  await expect(page.locator('.mural')).toHaveClass(/pronto/);
  const aviso = page.getByRole('region', { name: 'Cookies neste site' });
  await aviso.getByRole('button', { name: 'Recusar' }).click();
  await expect(aviso).toBeHidden();
  await page.waitForTimeout(500);
  await page.goto(`${SERRA}/mural/`, { waitUntil: 'networkidle' });
  expect(lista).not.toContain(FORA);
  expect(await page.locator('html').getAttribute('data-medido')).toBeNull();
  expect(lista.some((u) => u.endsWith('/assets/mural.js'))).toBe(true);
  expect(recusados).toEqual([]);
});

test('aceita só a categoria dele, o script externo carrega e a política de conteúdo permite', async ({ page }) => {
  const lista = await pedidos(page);
  await page.goto(`${SERRA}/quartos/`);
  expect(lista.some((u) => u.endsWith('/assets/mural.js')), 'o script do bloco só vai onde o bloco está').toBe(false);
  const aviso = page.getByRole('region', { name: 'Cookies neste site' });
  await aviso.getByRole('button', { name: 'Escolher' }).click();
  await aviso.getByRole('checkbox', { name: /Estatísticas/ }).check();
  await aviso.getByRole('button', { name: 'Salvar escolha' }).click();
  await expect(page.locator('html')).toHaveAttribute('data-medido', '1');
  expect(lista.filter((u) => u === FORA)).toHaveLength(1);
  await page.goto(`${SERRA}/contato/`);
  await expect(page.locator('html')).toHaveAttribute('data-medido', '1');
});

for (const [tela, viewport] of Object.entries(TELAS)) {
  for (const cor of ['light', 'dark'] as const) {
    test(`telas de plugins, ${tela} ${cor}: acessíveis, por teclado e com o estado de cada um`, async ({ browser }) => {
      test.slow();
      const c = await browser.newContext({ viewport, colorScheme: cor, reducedMotion: 'reduce', locale: 'pt-BR' });
      const page = await c.newPage();
      await page.goto(`${SERRA}/painel/entrar`);
      await page.getByLabel('E-mail').fill('rita@example.com');
      await page.getByLabel('Senha').fill('uma senha de teste 9');
      await page.getByRole('button', { name: 'Entrar' }).click();
      await page.waitForURL('**/painel');
      for (const p of ['/painel/plugins', '/painel/plugins/recados', '/painel/plugins/previsao', '/painel/plugins/reservas', '/painel/plugins/recados/codigo']) {
        await page.goto(SERRA + p);
        await expect(page.locator('h1')).toHaveCount(1);
        await semRolagemLateral(page);
        await acessivel(page, p);
        expect((await percorrer(page)).length, p).toBeGreaterThan(8);
      }
      await page.goto(`${SERRA}/painel/plugins`);
      const linha = (nome: string) => page.getByRole('row').filter({ hasText: nome });
      await expect(linha('Recados')).toContainText('em observação');
      await expect(linha('Previsão do tempo')).toContainText('Desligado depois de falhar');
      await linha('Previsão do tempo').getByRole('link').click();
      await expect(page.getByText('Call to undefined function chuva()')).toBeVisible();
      await c.close();
    });
  }
}
