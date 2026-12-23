import { expect, test, type Page } from '@playwright/test';
import { acessivel, percorrer, semRolagemLateral, SERRA, TELAS } from './comum';

const SENHA = 'uma senha de teste 9';
const TELAS_PAINEL = ['', '/audiencia', '/velocidade', '/conteudo', '/aparencia', '/plugins', '/pessoas', '/pessoas/membros', '/pessoas/grupos', '/pessoas/mensagens', '/agentes', '/agentes/novo', '/historico', '/sistema', '/conta'];

async function entrar(page: Page): Promise<void> {
  await page.goto(`${SERRA}/painel/entrar`);
  await page.keyboard.press('Tab');
  for (let i = 0; i < 6 && !(await page.evaluate(() => document.activeElement?.getAttribute('name') === 'email')); i++) await page.keyboard.press('Tab');
  await page.keyboard.type('rita@example.com');
  await page.keyboard.press('Tab');
  await page.keyboard.type(SENHA);
  await page.keyboard.press('Enter');
  await expect(page.locator('.app-nav')).toBeVisible();
}

for (const colorScheme of ['light', 'dark'] as const) {
  for (const [tela, viewport] of Object.entries(TELAS)) {
    test(`painel ${colorScheme}, ${tela}: todas as telas são acessíveis e cabem`, async ({ browser }) => {
      test.setTimeout(150_000);
      const c = await browser.newContext({ colorScheme, viewport, reducedMotion: 'reduce', locale: 'pt-BR' });
      const page = await c.newPage();
      const erros: string[] = [];
      // O axe tenta entrar nas prévias de componentes, que não aceitam script: esse aviso é do teste.
      page.on('console', (m) => { if (m.type() === 'error' && !m.text().startsWith('Blocked script execution')) erros.push(`${page.url()}: ${m.text()}`); });
      await page.goto(`${SERRA}/painel/entrar`);
      await acessivel(page, 'entrar');
      await entrar(page);
      for (const t of TELAS_PAINEL) {
        await page.goto(`${SERRA}/painel${t}`);
        await semRolagemLateral(page);
        await acessivel(page, `/painel${t}`);
      }
      await page.goto(`${SERRA}/painel/historico`);
      await page.locator('.mudancas a').first().click();
      await semRolagemLateral(page);
      await acessivel(page, 'detalhe da mudança');
      expect(erros).toEqual([]);
      await c.close();
    });
  }
}

test('painel inteiro por teclado', async ({ page }) => {
  await page.setViewportSize(TELAS.mesa);
  await entrar(page);
  // O primeiro Tab oferece pular a navegação.
  await page.goto(`${SERRA}/painel`);
  await page.keyboard.press('Tab');
  await expect(page.locator('.pular')).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(page.locator('#principal')).toBeFocused();
  for (const t of ['', '/agentes', '/conteudo', '/historico', '/sistema', '/conta']) {
    await page.goto(`${SERRA}/painel${t}`);
    expect((await percorrer(page)).length, t).toBeGreaterThan(12);
  }
  // Pausar abre uma confirmação, que fecha com Escape e devolve o foco.
  await page.goto(`${SERRA}/painel`);
  const pausar = page.getByRole('button', { name: 'Pausar agentes' }).first();
  await pausar.focus();
  await page.keyboard.press('Enter');
  await expect(page.getByRole('dialog')).toBeVisible();
  await acessivel(page, 'confirmação de pausa');
  await page.keyboard.press('Escape');
  await expect(page.getByRole('dialog')).toBeHidden();
  await expect(pausar).toBeFocused();
});
