import { existsSync, readFileSync } from 'node:fs';
import { expect, test, type Page } from '@playwright/test';
import { acessivel, percorrer, semRolagemLateral, VAZIO } from './comum';

/** Vai até o campo com Tab, como quem não usa mouse. */
async function ate(page: Page, seletor: string): Promise<void> {
  for (let i = 0; i < 60; i++) {
    if (await page.evaluate((s) => document.activeElement?.matches(s) ?? false, seletor)) return;
    await page.keyboard.press('Tab');
  }
  throw new Error(`Tab não chega em ${seletor}`);
}
async function preencher(page: Page, campos: Record<string, string>): Promise<void> {
  for (const [nome, valor] of Object.entries(campos)) {
    await ate(page, `[name="${nome}"]`);
    await page.keyboard.press('ControlOrMeta+A');
    await page.keyboard.type(valor);
  }
}
async function continuar(page: Page): Promise<void> {
  await ate(page, 'button.botao-principal');
  // O evento é o da página que vem depois do envio, já com os redirecionamentos.
  await Promise.all([page.waitForEvent('load', { timeout: 40_000 }), page.keyboard.press('Enter')]);
}

test('instala do zero só com o teclado', async ({ page }) => {
  test.setTimeout(150_000);
  const conferir = async (passo: string) => { await semRolagemLateral(page); await acessivel(page, passo); };
  await page.goto(VAZIO);
  await conferir('idioma');
  await expect(page.getByRole('radiogroup')).toHaveAccessibleName(/\S/);
  await continuar(page);
  await expect(page).toHaveURL(/servidor/);
  await conferir('servidor');
  await percorrer(page);
  await continuar(page);
  await expect(page).toHaveURL(/banco/);
  const [servidor] = (process.env.AP_TEST_DB ?? '').split(':');
  const banco = { host: servidor, name: process.env.AP_VAZIO_DB ?? '', user: 'root', password: 'senha errada' };
  await preencher(page, banco);
  await continuar(page);
  await expect(page.locator('[role=alert]')).toBeVisible();
  await expect(page).toHaveTitle(/^Erro: /);
  await conferir('banco com erro');
  await preencher(page, { ...banco, password: process.env.AP_TEST_DB_PASSWORD ?? 'raiz' });
  await continuar(page);
  // Banco em outro servidor: o instalador pede um código que só quem tem acesso aos arquivos lê.
  if (await page.locator('[name=proof]').count()) {
    await conferir('código');
    expect(existsSync('agentpress-codigo.php')).toBe(true);
    const codigo = /code: ([0-9A-F]{8})/.exec(readFileSync('agentpress-codigo.php', 'utf8'))?.[1] ?? '';
    await preencher(page, { password: process.env.AP_TEST_DB_PASSWORD ?? 'raiz', proof: codigo });
    await continuar(page);
  }
  await expect(page).toHaveURL(/site/);
  // Quem tem uma cópia restaura daqui; quem entrou por engano volta e segue instalando.
  await page.goto(`${VAZIO}/instalar/restaurar`);
  await conferir('restaurar');
  expect((await percorrer(page)).length).toBeGreaterThan(1);
  await page.locator('input[type=file]').setInputFiles({ name: 'foto.tar', mimeType: 'application/x-tar', buffer: Buffer.from('isto não é uma cópia') });
  await Promise.all([page.waitForEvent('load'), page.locator('form:has(input[type=file]) button').click()]);
  await expect(page.locator('[role=alert]')).toContainText('não é uma cópia do AgentPress');
  await conferir('restaurar com arquivo que não é cópia');
  await page.goto(`${VAZIO}/instalar/site`);
  await preencher(page, { name: 'Pousada do Teste' });
  await conferir('site');
  await continuar(page);
  await expect(page).toHaveURL(/conta/);
  await preencher(page, { name: 'Rita', email: 'rita@example.com', password: 'curta', password2: 'curta' });
  await continuar(page);
  await conferir('conta com erro');
  await preencher(page, { name: 'Rita', email: 'rita@example.com', password: 'uma senha bem longa 9', password2: 'uma senha bem longa 9' });
  await continuar(page);
  await expect(page).toHaveURL(/privacidade/);
  await conferir('privacidade');
  await preencher(page, { controller: 'Pousada do Teste Ltda', contact: 'rita@example.com' });
  await continuar(page);
  await page.waitForURL(/painel/);
  await conferir('fim da instalação');

  // O site já nasce apresentável e o instalador não abre de novo.
  await page.goto(VAZIO);
  await expect(page.locator('h1')).toHaveText('Pousada do Teste');
  await conferir('site novo');
  const r = await page.goto(`${VAZIO}/instalar`);
  expect(r?.status()).toBe(404);
});
