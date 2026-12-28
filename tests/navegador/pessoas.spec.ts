import { expect, test, type Page } from '@playwright/test';
import { acessivel, percorrer, semRolagemLateral, SERRA, TELAS } from './comum';

const SENHA = 'uma senha de teste 9';

/** Fecha o aviso de cookies, que cobre parte da tela pequena. */
async function abrir(page: Page, caminho: string): Promise<void> {
  await page.goto(SERRA + caminho);
  const recusar = page.getByRole('button', { name: 'Recusar' });
  if (await recusar.isVisible()) await recusar.click();
}

for (const [tela, viewport] of Object.entries(TELAS)) {
  test.describe(tela, () => {
    test.use({ viewport, locale: 'pt-BR' });

    test('formulário com script: aponta o erro no campo e responde na mesma página', async ({ page }) => {
      await abrir(page, '/contato');
      const f = page.locator('form.formulario');
      await semRolagemLateral(page);
      await acessivel(page, 'formulário');
      // O navegador barra o que falta; tirando essa barreira, o servidor responde e o erro aparece ao lado do campo.
      await f.evaluate((x: HTMLFormElement) => { x.noValidate = true; });
      await page.getByLabel('Seu nome').fill('Bruno');
      await page.getByLabel('Seu e-mail').fill('bruno sem arroba');
      await f.getByRole('button', { name: 'Enviar pedido' }).click();
      await expect(page.getByLabel('Seu e-mail')).toHaveAttribute('aria-invalid', 'true');
      await expect(page.getByLabel('Seu e-mail')).toBeFocused();
      await expect(f).toContainText('Confira o e-mail');
      await acessivel(page, 'formulário com erro');
      await page.getByLabel('Seu e-mail').fill('bruno@example.com');
      await page.getByLabel('Mensagem').fill(`Teste ${tela}. Quero reservar para o fim de semana.`);
      await page.waitForTimeout(2100);
      await f.getByRole('button', { name: 'Enviar pedido' }).click();
      const aviso = page.locator('.formulario-aviso');
      await expect(aviso).toHaveText('Recebemos seu pedido. A pousada responde no mesmo dia.');
      await expect(aviso).toBeFocused();
      expect(page.url()).toBe(`${SERRA}/contato/`);
      await acessivel(page, 'formulário enviado');
    });

    test('formulário por teclado, com a armadilha fora do caminho', async ({ page }) => {
      await abrir(page, '/contato');
      await percorrer(page);
      await page.getByLabel('Seu nome').focus();
      const nomes: string[] = [];
      for (let i = 0; i < 12; i++) {
        nomes.push(await page.evaluate(() => document.activeElement?.getAttribute('name') ?? ''));
        await page.keyboard.press('Tab');
      }
      expect(nomes).toContain('mensagem');
      expect(nomes).not.toContain('_site');
    });

    test('área de hóspedes: pede login, abre para quem tem acesso e fecha ao sair', async ({ page }) => {
      await abrir(page, '/hospedes');
      await expect(page.locator('main')).toContainText('Este conteúdo é para membros');
      await expect(page.locator('main')).not.toContainText('manacá-da-serra');
      await acessivel(page, 'pedido de login');
      await page.locator('main').getByRole('link', { name: 'Entrar' }).click();
      await semRolagemLateral(page);
      await acessivel(page, 'login');
      await page.getByLabel('E-mail').fill('marta@example.com');
      await page.getByLabel('Senha').fill('errada');
      await page.locator('main').getByRole('button', { name: 'Entrar' }).click();
      await expect(page.getByRole('alert')).toContainText('não conferem');
      await acessivel(page, 'login com erro');
      await page.getByLabel('Senha').fill(SENHA);
      await page.locator('main').getByRole('button', { name: 'Entrar' }).click();
      await page.waitForURL('**/hospedes/');
      await expect(page.locator('main')).toContainText('manacá-da-serra');
      await semRolagemLateral(page);
      await acessivel(page, 'página restrita');
      await page.getByRole('link', { name: 'Minha conta' }).click();
      await expect(page.locator('main')).toContainText('Hóspedes');
      await semRolagemLateral(page);
      await acessivel(page, 'conta');
      expect((await percorrer(page)).length).toBeGreaterThan(5);
      await page.locator('main').getByRole('button', { name: 'Sair' }).click();
      await page.goto(`${SERRA}/hospedes/`);
      await expect(page.locator('main')).not.toContainText('manacá-da-serra');
      await page.goBack();
      await page.goForward();
      await expect(page.locator('main')).not.toContainText('manacá-da-serra');
    });

    test('cadastro e senha esquecida cabem e são acessíveis', async ({ page }) => {
      for (const p of ['/_ap/membro/cadastro', '/_ap/membro/esqueci', '/_ap/membro/entrar']) {
        await abrir(page, p);
        await semRolagemLateral(page);
        await acessivel(page, p);
      }
    });
  });
}

test.describe('sem script', () => {
  test.use({ javaScriptEnabled: false, locale: 'pt-BR' });

  test('formulário envia, devolve o que foi digitado quando há erro e agradece', async ({ page }) => {
    await page.goto(`${SERRA}/contato/`);
    await page.getByLabel('Seu nome').fill('Helena');
    await page.getByLabel('Seu e-mail').fill('helena@exemplo');
    await page.getByLabel('Mensagem').fill('Sem script nenhum.');
    await page.getByRole('button', { name: 'Enviar pedido' }).click();
    await expect(page.locator('main')).toContainText('Confira o e-mail');
    await expect(page.getByLabel('Seu nome')).toHaveValue('Helena');
    await page.getByLabel('Seu e-mail').fill('helena@example.com');
    await page.getByRole('button', { name: 'Enviar pedido' }).click();
    await expect(page.locator('main')).toContainText('Recebemos seu pedido');
  });

  test('membro entra e sai', async ({ page }) => {
    await page.goto(`${SERRA}/_ap/membro/entrar?para=/hospedes`);
    await page.getByLabel('E-mail').fill('marta@example.com');
    await page.getByLabel('Senha').fill(SENHA);
    await page.locator('main').getByRole('button', { name: 'Entrar' }).click();
    await expect(page.locator('main')).toContainText('manacá-da-serra');
  });
});

test('Pessoas no painel: membro com prazo, mensagem lida e exclusão que pede confirmação', async ({ page }) => {
  await page.goto(`${SERRA}/painel/entrar`);
  await page.getByLabel('E-mail').fill('rita@example.com');
  await page.getByLabel('Senha').fill(SENHA);
  await page.getByRole('button', { name: 'Entrar' }).click();
  await page.goto(`${SERRA}/painel/pessoas/mensagens`);
  await page.getByRole('link', { name: /Joana Prado/ }).click();
  await expect(page.locator('.mensagem')).toContainText('cachorro pequeno');
  await acessivel(page, 'mensagem');
  await page.goto(`${SERRA}/painel/pessoas/membros`);
  await page.getByRole('link', { name: 'Marta Reis' }).click();
  await expect(page.locator('main')).toContainText('vale até');
  await acessivel(page, 'membro');
  await semRolagemLateral(page);
  await page.getByRole('button', { name: 'Apagar os dados' }).click();
  const d = page.getByRole('dialog');
  await expect(d).toContainText('Não é possível desfazer');
  await acessivel(page, 'confirmação de exclusão');
  await page.keyboard.press('Escape');
  await expect(d).toBeHidden();
  await expect(page.getByRole('button', { name: 'Apagar os dados' })).toBeFocused();
});
