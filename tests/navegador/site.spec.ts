import { expect, test } from '@playwright/test';
import { acessivel, LITORAL, percorrer, semRolagemLateral, SERRA, TELAS } from './comum';

const PAGINAS = ['/', '/blocos', '/quartos', '/quartos/quarto-ipe', '/blog/festa-do-pinhao', '/duvidas', '/_ap/busca?q=serra', '/nao-existe'];

for (const [tema, base] of [['serra', SERRA], ['litoral', LITORAL]] as const) {
  for (const [tela, viewport] of Object.entries(TELAS)) {
    test.describe(`tema ${tema}, ${tela}`, () => {
      test.use({ viewport, reducedMotion: 'reduce' });
      for (const p of PAGINAS) {
        test(`${p} é acessível, cabe na tela e não registra erro`, async ({ page }) => {
          const erros: string[] = [];
          page.on('console', (m) => { if (m.type() === 'error' && !/404/.test(m.text())) erros.push(m.text()); });
          page.on('pageerror', (e) => erros.push(String(e)));
          await page.goto(base + p);
          await expect(page.locator('h1')).toHaveCount(1);
          await semRolagemLateral(page);
          await acessivel(page, p);
          expect(erros).toEqual([]);
        });
      }
    });
  }

  test(`tema ${tema}: todos os blocos funcionam por teclado`, async ({ page }) => {
    await page.setViewportSize(TELAS.mesa);
    await page.goto(`${base}/blocos`);
    expect((await percorrer(page)).length).toBeGreaterThan(15);
    // Pergunta abre e fecha com Enter.
    const pergunta = page.locator('.k-core-faq summary').first();
    await pergunta.focus();
    await page.keyboard.press('Enter');
    await expect(page.locator('.k-core-faq details').first()).toHaveAttribute('open', '');
    await page.keyboard.press('Enter');
    await expect(page.locator('.k-core-faq details').first()).not.toHaveAttribute('open', '');
  });

  test(`tema ${tema}: menu do celular abre e fecha por teclado`, async ({ page }) => {
    await page.setViewportSize(TELAS.celular);
    await page.goto(base);
    const botao = page.locator('.site-menu-abrir');
    await expect(botao).toHaveAttribute('aria-expanded', 'false');
    await expect(page.getByRole('link', { name: 'Como chegar' })).toBeHidden();
    await botao.focus();
    await page.keyboard.press('Enter');
    await expect(botao).toHaveAttribute('aria-expanded', 'true');
    await expect(page.getByRole('link', { name: 'Como chegar' })).toBeVisible();
    await acessivel(page, 'menu aberto');
    await page.keyboard.press('Escape');
    await expect(botao).toHaveAttribute('aria-expanded', 'false');
  });
}

test('sem JavaScript o menu e as perguntas continuam alcançáveis', async ({ browser }) => {
  const c = await browser.newContext({ javaScriptEnabled: false, viewport: TELAS.celular });
  const page = await c.newPage();
  await page.goto(SERRA);
  await expect(page.getByRole('link', { name: 'Como chegar' })).toBeVisible();
  await page.goto(`${SERRA}/duvidas`);
  await page.locator('summary').first().click();
  await expect(page.getByText('Sim, até dois por quarto.')).toBeVisible();
  await c.close();
});
