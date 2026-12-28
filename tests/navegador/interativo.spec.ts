import { expect, test, type Page } from '@playwright/test';
import { acessivel, semRolagemLateral, SERRA, TELAS } from './comum';

const INTERATIVA = `${SERRA}/interativa/`;
const recusar = async (page: Page) => { await page.getByRole('button', { name: 'Recusar' }).click(); };
const fundo = (page: Page) => page.evaluate(() => getComputedStyle(document.body).backgroundColor);

test.use({ viewport: TELAS.mesa, reducedMotion: 'reduce' });

test('o texto segue o parâmetro do endereço, e sem ele fica o de sempre', async ({ page, browser }) => {
  for (const [busca, titulo, apoio] of [['', 'Descanse na serra', 'Para todo mundo.'], ['?a=familia', 'Traga as crianças', 'Para todo mundo.'], ['?a=casal', 'Só vocês dois', 'Sem pressa.'], ['?a=nada', 'Descanse na serra', 'Para todo mundo.']]) {
    await page.goto(INTERATIVA + busca);
    await expect(page.locator('h1')).toHaveText(titulo);
    await expect(page.locator('#abre')).toContainText(apoio);
  }
  const c = await browser.newContext({ javaScriptEnabled: false });
  const parada = await c.newPage();
  await parada.goto(`${INTERATIVA}?a=casal`);
  await expect(parada.locator('h1')).toHaveText('Descanse na serra');
  await expect(parada.locator('#cores button')).toBeHidden();
  await c.close();
});

test('a troca de tema muda as cores e a imagem, e vale nas outras páginas', async ({ page }) => {
  await page.goto(INTERATIVA);
  await recusar(page);
  const claro = await fundo(page);
  const botao = page.locator('#cores button');
  await expect(botao).toHaveAttribute('aria-pressed', 'false');
  await expect(page.locator('#fotos .so-claro')).toBeVisible();
  await expect(page.locator('#fotos .so-escuro')).toBeHidden();
  await botao.click();
  await expect(botao).toHaveAttribute('aria-pressed', 'true');
  expect(await fundo(page)).toBe('rgb(17, 17, 17)');
  await expect(page.locator('#fotos .so-escuro')).toBeVisible();
  await expect(page.locator('#fotos .so-claro')).toBeHidden();
  await acessivel(page, 'interativa no escuro');
  await page.goto(`${SERRA}/blocos/`);
  expect(await fundo(page), 'a escolha segue para outra página').toBe('rgb(17, 17, 17)');
  await acessivel(page, 'todos os blocos no escuro');
  // A página que nasce escura obedece a mesma escolha.
  await page.goto(INTERATIVA);
  await botao.click();
  await page.goto(`${SERRA}/campanha/`);
  expect(await fundo(page)).toBe(claro);
});

test('a janela abre por link, prende o foco, fecha com Escape e devolve o lugar', async ({ page }) => {
  await page.goto(INTERATIVA);
  await recusar(page);
  const janela = page.getByRole('dialog', { name: 'Crie sua conta' });
  await expect(janela).toBeHidden();
  const link = page.locator('#lado').getByRole('link', { name: 'Criar conta' });
  await link.focus();
  await page.keyboard.press('Enter');
  await expect(janela).toBeVisible();
  await acessivel(page, 'janela aberta');
  await page.keyboard.press('Escape');
  await expect(janela).toBeHidden();
  await expect(link).toBeFocused();
  await link.click();
  await janela.getByRole('link', { name: 'Fechar' }).click();
  await expect(janela).toBeHidden();
  await page.goto(`${INTERATIVA}#cadastro`);
  await expect(janela, 'quem chega pelo endereço já a encontra aberta').toBeVisible();
});

test('a barra lateral recolhe na mesa e vira gaveta no celular', async ({ page }) => {
  await page.goto(INTERATIVA);
  await recusar(page);
  const largura = () => page.locator('#lado').evaluate((e) => Math.round(e.getBoundingClientRect().width));
  const recolher = page.locator('[data-recolher]');
  const antes = await largura();
  await recolher.click();
  await expect(recolher).toHaveAttribute('aria-expanded', 'false');
  expect(await largura()).toBeLessThan(antes / 2);
  await expect(page.locator('#lado').getByRole('link', { name: 'Quartos' }), 'só com o ícone, o nome continua para quem ouve a página').toBeVisible();
  await acessivel(page, 'barra recolhida');
  await page.reload();
  await expect(recolher, 'a escolha fica').toHaveAttribute('aria-expanded', 'false');
  await recolher.click();
  expect(await largura()).toBe(antes);

  await page.setViewportSize(TELAS.celular);
  await expect(page.locator('#lado')).toBeHidden();
  await page.getByRole('button', { name: 'Conversas' }).click();
  const gaveta = page.getByRole('dialog', { name: 'Conversas' });
  await expect(gaveta.getByRole('link', { name: 'Quartos' })).toBeVisible();
  await semRolagemLateral(page);
  await acessivel(page, 'gaveta aberta');
  await page.keyboard.press('Escape');
  await expect(gaveta).toBeHidden();
  await page.setViewportSize(TELAS.mesa);
  await expect(page.locator('#app .layout > #lado'), 'de volta ao lugar dela').toBeVisible();
});

test('a chamada do celular espera a primeira faixa sair da tela', async ({ page }) => {
  await page.setViewportSize(TELAS.celular);
  await page.goto(INTERATIVA);
  await recusar(page);
  const chamada = page.locator('#chamada');
  await expect(chamada).toBeHidden();
  await page.locator('#comum').evaluate((e) => e.scrollIntoView());
  await expect(chamada).toBeVisible();
  const r = await chamada.evaluate((e) => { const b = e.getBoundingClientRect(); return [Math.round(b.left), Math.round(innerWidth - b.right), Math.round(innerHeight - b.bottom)]; });
  expect(r, 'uma barra de ponta a ponta, no pé da tela').toEqual([0, 0, 0]);
  await page.evaluate(() => scrollTo(0, 0));
  await expect(chamada).toBeHidden();
  await page.setViewportSize(TELAS.mesa);
  await page.locator('#comum').evaluate((e) => e.scrollIntoView());
  await expect(chamada, 'só no celular').toBeHidden();
});

test('a faixa anda, para com o mouse e com a caixa, e fica parada para quem pede menos movimento', async ({ page }) => {
  await page.goto(INTERATIVA);
  await recusar(page);
  const trilho = page.locator('#faixa .trilho');
  const estado = () => trilho.evaluate((e) => { const c = getComputedStyle(e); return c.animationName === 'none' ? 'sem' : c.animationPlayState; });
  expect(await estado()).toBe('sem');
  await expect(page.locator('#faixa h3:visible')).toHaveCount(3);
  await page.emulateMedia({ reducedMotion: 'no-preference' });
  expect(await estado()).toBe('running');
  await semRolagemLateral(page);
  await page.locator('#faixa').scrollIntoViewIfNeeded();
  await page.locator('#faixa .faixa').hover({ position: { x: 300, y: 20 } });
  expect(await estado()).toBe('paused');
  await page.mouse.move(0, 0);
  expect(await estado()).toBe('running');
  await page.getByLabel('Parar o movimento').check();
  await page.mouse.move(0, 0);
  expect(await estado()).toBe('paused');
});

test('a conversa responde o que está escrito e leva a pergunta para o cadastro', async ({ page }) => {
  const pedidos: string[] = [];
  await page.goto(INTERATIVA);
  await recusar(page);
  page.on('request', (r) => { if (r.isNavigationRequest() || r.method() === 'POST') pedidos.push(r.url()); });
  const conversa = page.locator('#conversa');
  await expect(conversa.getByText('Boa pergunta.')).toBeHidden();
  await page.getByRole('textbox', { name: 'Sua pergunta' }).fill('<b>Tem lareira?</b> & vinho');
  await page.keyboard.press('Enter');
  await expect(conversa.getByText('<b>Tem lareira?</b> & vinho')).toBeVisible();
  await expect(conversa.getByText('Boa pergunta.')).toBeVisible();
  const ir = conversa.getByRole('link', { name: 'Criar conta agora' });
  await expect(ir).toHaveAttribute('href', 'https://app.casa.invalid/entrar?q=%3Cb%3ETem+lareira%3F%3C%2Fb%3E+%26+vinho');
  await conversa.getByRole('button', { name: 'Aceita cachorro?' }).click();
  await expect(conversa.locator('.fala-pessoa')).toHaveText('Aceita cachorro?');
  await acessivel(page, 'conversa respondida');
  expect(pedidos, 'nada do que foi digitado sai da página').toEqual([]);
});

test('a campanha segue nos links pedidos, e os cookies só depois do aceite e só para o site da lista', async ({ page, context }) => {
  await context.addCookies([{ name: 'casa_gclid', value: 'Cj0-abc', url: SERRA }, { name: '_fbp', value: 'fb.1.2.3', url: SERRA }]);
  await page.goto(`${INTERATIVA}?utm_source=insta&utm_campaign=volta&oppref=77&senha=nao`);
  const href = async (nome: string) => new URL(await page.getByRole('link', { name: nome }).getAttribute('href') ?? '', SERRA);
  const levar = async () => new URL(await page.locator('#conversa [data-levar]').getAttribute('href') ?? '');
  let saida = await href('Sair com a campanha');
  expect(Object.fromEntries(saida.searchParams), 'o que o link já define fica').toEqual({ utm_source: 'fixo', utm_campaign: 'volta', oppref: '77' });
  expect(Object.fromEntries((await levar()).searchParams)).toEqual({ utm_source: 'insta', utm_campaign: 'volta', oppref: '77' });
  expect((await href('Sair sem nada')).search).toBe('');
  await page.getByRole('button', { name: 'Aceitar', exact: false }).first().click();
  await expect.poll(async () => (await levar()).searchParams.get('gclid')).toBe('Cj0-abc');
  expect((await levar()).searchParams.get('_fbp')).toBe('fb.1.2.3');
  saida = await href('Sair com a campanha');
  expect(saida.searchParams.get('gclid'), 'cookie só vai para o site que o proprietário listou').toBeNull();
  // Aceita, a campanha é lembrada na página seguinte da mesma visita.
  await page.goto(INTERATIVA);
  expect((await levar()).searchParams.get('utm_campaign')).toBe('volta');
});

test('o redirecionamento monta o parâmetro da loja e sai do histórico', async ({ page }) => {
  await page.goto(`${SERRA}/quartos/`);
  await page.goto(`${SERRA}/abrir-loja/?oppref=X%26id%3Doutro`);
  await page.waitForURL(/\/contato\/\?id=app&referrer=oppref%3DX%26id%3Doutro$/, { timeout: 15_000 });
  await page.goBack();
  await expect(page, 'voltar pula a página do redirecionamento').toHaveURL(/\/quartos\/$/);
});

test('o formulário mostra o texto do erro conhecido, com link, e entrega o estado à página seguinte', async ({ page }) => {
  let resposta: object = { ok: false, mensagem: 'Este e-mail já tem conta.', erros: { '': 'Este e-mail já tem conta.' }, link: { texto: 'Entrar', url: 'https://app.casa.invalid/entrar' } };
  await page.route('**/_ap/formulario/cadastro', (r) => r.fulfill({ status: 'ok' in resposta && resposta.ok ? 200 : 422, json: resposta }));
  await page.goto(`${SERRA}/campanha/`);
  const enviar = async () => {
    await page.getByLabel('Nome').fill('Joana Prado');
    await page.getByLabel('Senha', { exact: false }).first().fill('uma senha comprida');
    await page.getByRole('button', { name: 'Criar conta' }).click();
  };
  await enviar();
  await expect(page.getByRole('alert')).toContainText('Este e-mail já tem conta.');
  await expect(page.getByRole('alert').getByRole('link', { name: 'Entrar' })).toHaveAttribute('href', 'https://app.casa.invalid/entrar');
  await acessivel(page, 'erro com link');
  resposta = { ok: true, mensagem: 'Pronto', para: '/confirme', estado: { passo: 'verify-email', email: '<i>joana</i>@example.com' } };
  await enviar();
  await expect(page).toHaveURL(/\/confirme\/$/);
  await expect(page.locator('h1')).toHaveText('Confirme o seu e-mail');
  await expect(page.getByText('Enviamos um link para <i>joana</i>@example.com.')).toBeVisible();
  // Quem chega sem ter enviado, ou com o valor escrito no endereço, vê o texto padrão.
  await page.evaluate(() => sessionStorage.clear());
  await page.goto(`${SERRA}/confirme/?email=outra%40example.com`);
  await expect(page.getByText('Enviamos um link para o seu e-mail.')).toBeVisible();
});

test('o texto sobre a foto de fundo é legível e o formulário cabe em qualquer tela', async ({ page }) => {
  for (const tela of Object.values(TELAS)) {
    await page.setViewportSize(tela);
    await page.goto(INTERATIVA);
    const capa = page.locator('#capa');
    await capa.scrollIntoViewIfNeeded();
    expect(await capa.evaluate((e) => getComputedStyle(e).backgroundImage)).toMatch(/^linear-gradient\(.+\), url\("/);
    expect(await capa.evaluate((e) => e.getBoundingClientRect().height)).toBeGreaterThanOrEqual(tela.height / 2 - 1);
    await semRolagemLateral(page);
  }
});
