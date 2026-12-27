import { expect, test, type Page } from '@playwright/test';
import { acessivel, cabeAmpliado, percorrer, semRolagemLateral, SERRA, TELAS } from './comum';

const SENHA = 'uma senha de teste 9';
const TELAS_PAINEL = ['', '/audiencia', '/velocidade', '/conteudo', '/conteudo/arquivos', '/conteudo/redirecionamentos', '/aparencia', '/aparencia/ajustes', '/plugins', '/pessoas', '/pessoas/membros', '/pessoas/grupos', '/pessoas/mensagens', '/pessoas/formularios', '/pessoas/formularios/novo', '/pessoas/formularios/cadastro', '/pessoas/cookies', '/pessoas/cookies?servico=meta', '/pessoas/cookies?servico=conteiner', '/agentes', '/agentes/novo', '/historico', '/sistema', '/conta'];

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
      const titulos: string[] = [];
      for (const t of TELAS_PAINEL) {
        await page.goto(`${SERRA}/painel${t}`);
        await semRolagemLateral(page);
        await acessivel(page, `/painel${t}`);
        titulos.push(await page.title());
      }
      expect(new Set(titulos).size, `cada tela tem o próprio título: ${titulos.join(' / ')}`).toBe(TELAS_PAINEL.filter((t) => !t.includes('?')).length);
      await page.goto(`${SERRA}/painel/historico`);
      await page.locator('.mudancas a').first().click();
      await semRolagemLateral(page);
      await acessivel(page, 'detalhe da mudança');
      expect(erros).toEqual([]);
      await c.close();
    });
  }
}

test('painel cabe com 400% de zoom e com o texto espaçado', async ({ page }) => {
  test.setTimeout(90_000);
  await entrar(page);
  for (const t of TELAS_PAINEL) {
    await page.goto(`${SERRA}/painel${t}`);
    await cabeAmpliado(page, `/painel${t}`);
  }
});

test('uma página e um bloco se ajustam pela tela, e dá para desfazer', async ({ page }) => {
  test.setTimeout(120_000);
  await entrar(page);
  await page.goto(`${SERRA}/painel/conteudo?q=mudada`);
  await page.locator('.mudancas tbody a').filter({ hasText: 'Mudada pela tela' }).first().click();
  const ficha = page.url();
  await acessivel(page, 'ficha da página');
  for (const largura of [TELAS.mesa, TELAS.celular]) {
    await page.setViewportSize(largura);
    await page.goto(ficha);
    await semRolagemLateral(page);
    await page.getByRole('link', { name: 'Ajustar a página' }).click();
    await semRolagemLateral(page);
    await acessivel(page, 'ajuste da página');
    await page.goto(ficha);
    await page.locator('.arvore a').nth(2).click();
    await page.evaluate(() => document.querySelectorAll('details').forEach((d) => { d.open = true; }));
    await semRolagemLateral(page);
    await acessivel(page, 'ajuste de um bloco');
    await cabeAmpliado(page, 'ajuste de um bloco');
  }
  await page.setViewportSize(TELAS.mesa);
  await page.goto(ficha);
  await page.getByRole('link', { name: 'Ajustar a página' }).click();
  await page.getByLabel('Esconder o rodapé do site').check();
  await page.getByRole('button', { name: 'Salvar e publicar' }).click();
  await expect(page.getByRole('status').filter({ hasText: 'Mudança no ar' })).toBeVisible();
  await page.goto(`${SERRA}/mudada`);
  await expect(page.locator('.site-rodape')).toHaveCount(0);
  await page.goto(`${SERRA}/painel/historico`);
  await page.locator('.mudancas a').filter({ hasText: 'Ajuste da página Mudada pela tela' }).first().click();
  await page.getByRole('button', { name: 'Desfazer' }).first().click();
  await expect(page.locator('.aviso-ok')).toBeVisible();
  await page.goto(`${SERRA}/mudada`);
  await expect(page.locator('.site-rodape')).toHaveCount(1);
});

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
  // O foco começa no que não muda nada.
  await expect(page.getByRole('dialog').getByRole('button', { name: 'Cancelar' })).toBeFocused();
  await acessivel(page, 'confirmação de pausa');
  await page.keyboard.press('Escape');
  await expect(page.getByRole('dialog')).toBeHidden();
  await expect(pausar).toBeFocused();
});

test('painel diz ao leitor de tela o que só aparecia na tela', async ({ page, context }) => {
  await context.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: new URL(SERRA).origin });
  await entrar(page);
  await page.goto(`${SERRA}/painel`);
  await page.locator('#plot').focus();
  await page.keyboard.press('ArrowLeft');
  await expect(page.locator('#plot-dia')).toContainText('sess');
  await page.goto(`${SERRA}/painel/sistema`);
  await page.locator('[data-copiar]').first().focus();
  await page.keyboard.press('Enter');
  await expect(page.locator('body > p[role=status]')).toHaveText('Copiado');
  // Botões iguais em várias linhas dizem de quem são.
  await page.goto(`${SERRA}/painel/pessoas/grupos`);
  await expect(page.locator('tbody button').first()).toHaveAccessibleDescription(/\S/);
});
