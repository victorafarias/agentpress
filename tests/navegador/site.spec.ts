import { expect, test } from '@playwright/test';
import { acessivel, cabeAmpliado, LITORAL, percorrer, semRolagemLateral, SERRA, TELAS } from './comum';

const PAGINAS = ['/', '/blocos/', '/campanha/', '/aplicativo/', '/interativa/', '/tela/', '/quartos/', '/quartos/quarto-ipe/', '/blog/festa-do-pinhao/', '/duvidas/', '/busca/?q=serra', '/nao-existe'];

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

  test(`tema ${tema}: tudo cabe com 400% de zoom e com o texto espaçado`, async ({ page }) => {
    for (const p of PAGINAS) {
      await page.goto(base + p);
      await cabeAmpliado(page, p);
    }
  });

  test(`tema ${tema}: todos os blocos funcionam por teclado`, async ({ page }) => {
    await page.setViewportSize(TELAS.mesa);
    await page.goto(`${base}/blocos/`);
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

test('submenu fecha com Escape sem perder o foco, e volta a abrir', async ({ page }) => {
  await page.setViewportSize(TELAS.mesa);
  await page.goto(LITORAL);
  const pai = page.locator('.site-menu > ul > li', { has: page.locator('ul') });
  const filho = pai.locator('ul a');
  await expect(filho).toBeHidden();
  await pai.locator('a').first().focus();
  await expect(filho).toBeVisible();
  await acessivel(page, 'submenu aberto');
  await page.keyboard.press('Tab');
  await expect(filho).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(filho).toBeHidden();
  await expect(pai.locator('a').first()).toBeFocused();
  // Sair do item e voltar abre de novo.
  await page.locator('.site-marca').focus();
  await pai.locator('a').first().focus();
  await expect(filho).toBeVisible();
});

for (const [tela, viewport] of Object.entries(TELAS)) {
  test(`${tela}: o aviso de cookies não esconde quem está em foco e devolve o lugar ao fechar`, async ({ browser }) => {
    const c = await browser.newContext({ viewport, reducedMotion: 'reduce', locale: 'pt-BR' });
    const page = await c.newPage();
    await page.goto(`${SERRA}/blocos/`);
    const aviso = page.locator('[data-consentimento-caixa]');
    await expect(aviso).toBeVisible();
    for (let i = 0; i < 80; i++) {
      await page.keyboard.press('Tab');
      const e = await page.evaluate(() => {
        const a = document.activeElement as HTMLElement, x = document.querySelector('[data-consentimento-caixa]') as HTMLElement;
        const r = a.getBoundingClientRect();
        return { dentro: x.contains(a), nome: a.outerHTML.slice(0, 120), topo: Math.round(r.top), aviso: Math.round(x.getBoundingClientRect().top) };
      });
      if (e.dentro) break;
      expect(e.topo, `atrás do aviso: ${e.nome}`).toBeLessThan(e.aviso);
    }
    await aviso.getByRole('button', { name: 'Recusar' }).focus();
    await page.keyboard.press('Enter');
    await expect(aviso).toBeHidden();
    await expect(page.locator('#conteudo')).toBeFocused();
    const rever = page.getByRole('button', { name: 'Preferências de cookies' });
    await rever.focus();
    await page.keyboard.press('Enter');
    await expect(aviso.getByRole('heading')).toBeFocused();
    await aviso.getByRole('button', { name: 'Recusar' }).focus();
    await page.keyboard.press('Enter');
    await expect(rever).toBeFocused();
    await c.close();
  });
}

test('blocos dentro de colunas e de grupo seguem a grade de quem os contém', async ({ page }) => {
  const caixas = (k: string) => page.locator(`.k-core-${k} .bloco`).evaluateAll((l) => l.map((e) => { const r = e.getBoundingClientRect(); return { x: Math.round(r.x), y: Math.round(r.y), l: Math.round(r.width) }; }));
  await page.setViewportSize(TELAS.mesa);
  await page.goto(`${SERRA}/blocos/`);
  const [texto, foto] = await caixas('columns');
  expect(texto.y, 'lado a lado').toBe(foto.y);
  expect(Math.abs(texto.l - foto.l), 'com a mesma largura').toBeLessThanOrEqual(1);
  expect(foto.x).toBeGreaterThan(texto.x + texto.l);
  const [paragrafo] = await caixas('group');
  expect(paragrafo.l, 'texto do grupo com largura de leitura').toBeGreaterThan(500);
  expect(paragrafo.l).toBeLessThanOrEqual(760);
  await page.setViewportSize(TELAS.celular);
  const pagina = await page.locator('.k-core-cards').evaluate((e) => Math.round(e.getBoundingClientRect().width));
  for (const k of ['columns', 'group']) for (const c of await caixas(k)) expect(c.l, `${k} usa a largura do celular`).toBeGreaterThanOrEqual(pagina - 2);
});

test('o conteúdo não pula no celular quando o menu recolhe nem quando a imagem chega', async ({ page }) => {
  await page.setViewportSize(TELAS.celular);
  // Com os arquivos atrasados, qualquer espaço não reservado aparece sempre, e não só em conexão ruim.
  await page.route(/\/assets\/site\.js|\.(jpe?g|webp|avif)/, async (r) => { await new Promise((ok) => setTimeout(ok, 500)); await r.continue(); });
  await page.route('**/*.woff2*', (r) => r.abort());
  for (const p of ['/quartos/', '/blocos/']) {
    await page.goto(SERRA + p, { waitUntil: 'load' });
    await page.waitForTimeout(300);
    const pulo = await page.evaluate(() => new Promise<number>((ok) => {
      let v = 0;
      new PerformanceObserver((l) => l.getEntries().forEach((e) => { v += (e as PerformanceEntry & { value: number }).value; })).observe({ type: 'layout-shift', buffered: true });
      setTimeout(() => ok(v), 100);
    }));
    expect(pulo, p).toBeLessThan(0.01);
  }
});

test('sem JavaScript o menu e as perguntas continuam alcançáveis', async ({ browser }) => {
  const c = await browser.newContext({ javaScriptEnabled: false, viewport: TELAS.celular });
  const page = await c.newPage();
  await page.goto(SERRA);
  await expect(page.getByRole('link', { name: 'Como chegar' })).toBeVisible();
  await page.goto(`${SERRA}/duvidas/`);
  await page.locator('summary').first().click();
  await expect(page.getByText('Sim, até dois por quarto.')).toBeVisible();
  await c.close();
});

test('a página de campanha tem outras cores e nem topo nem rodapé; o resto do site fica como era', async ({ page }) => {
  const fundo = () => page.evaluate(() => getComputedStyle(document.body).backgroundColor);
  await page.goto(`${SERRA}/campanha/`);
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'escuro');
  expect(await fundo()).toBe('rgb(17, 17, 17)');
  await expect(page.locator('.site-topo, .site-rodape')).toHaveCount(0);
  await page.goto(SERRA);
  await expect(page.locator('html[data-theme]')).toHaveCount(0);
  expect(await fundo()).not.toBe('rgb(17, 17, 17)');
  await expect(page.locator('.site-topo')).toHaveCount(1);
});

test('no estilo de aplicativo, a barra e o menu ficam na tela e nada cobre o que está em foco', async ({ page }) => {
  // Sem a rolagem animada, o lugar de cada coisa é medido com a página parada.
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.setViewportSize(TELAS.mesa);
  await page.goto(`${SERRA}/aplicativo/`);
  await page.getByRole('button', { name: 'Recusar' }).click();
  const caixa = (id: string) => page.locator(`#${id}`).evaluate((e) => { const r = e.getBoundingClientRect(); return { x: Math.round(r.x), y: Math.round(r.y), l: Math.round(r.width), a: Math.round(r.height) }; });
  await page.evaluate(() => window.scrollTo(0, 700));
  const [topo, lado, miolo, flutua] = [await caixa('topo'), await caixa('lado'), await caixa('miolo'), await caixa('flutua')];
  expect(topo.y, 'a barra acompanha a página').toBe(0);
  expect(topo.l, 'de ponta a ponta').toBeGreaterThan(TELAS.mesa.width - 20);
  expect(lado.x, 'o menu encosta na borda').toBe(0);
  expect(Math.abs(lado.y - topo.a), 'e começa logo abaixo da barra').toBeLessThanOrEqual(1);
  expect(lado.y + lado.a).toBeLessThanOrEqual(TELAS.mesa.height + 1);
  expect(miolo.x).toBeGreaterThanOrEqual(lado.x + lado.l);
  expect(flutua.y + flutua.a).toBeLessThanOrEqual(TELAS.mesa.height);
  expect(flutua.a, 'no máximo um terço da tela').toBeLessThanOrEqual(TELAS.mesa.height / 3 + 1);
  expect(flutua.l).toBeLessThanOrEqual(384);
  await page.evaluate(() => window.scrollTo(0, 0));
  for (let i = 0; i < 30; i++) {
    await page.keyboard.press('Tab');
    const coberto = await page.evaluate(() => {
      const a = document.activeElement as HTMLElement | null;
      if (!a || a === document.body) return '';
      const r = a.getClientRects()[0];
      const por = document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2);
      return por && (a.contains(por) || por.contains(a)) ? '' : `${a.outerHTML.slice(0, 100)} atrás de ${por?.outerHTML.slice(0, 100)}`;
    });
    expect(coberto).toBe('');
  }
  await page.setViewportSize(TELAS.celular);
  await page.evaluate(() => window.scrollTo(0, 0));
  const [em, depois] = [await caixa('lado'), await caixa('miolo')];
  expect(depois.y, 'no celular um fica embaixo do outro').toBeGreaterThanOrEqual(em.y + em.a);
  // Celular deitado: não há altura para prender nada.
  await page.setViewportSize({ width: 844, height: 390 });
  expect(await page.locator('#flutua').evaluate((e) => getComputedStyle(e).position)).toBe('static');
});

test('o redirecionamento conta, leva os parâmetros pedidos e deixa a pessoa ficar', async ({ page, browser }) => {
  await page.goto(`${SERRA}/conta-criada/?utm_source=anuncio&oppref=77&senha=nao&origem=outra`);
  await expect(page).toHaveTitle('Conta criada');
  await expect(page.getByRole('link', { name: 'Abrir agora' })).toHaveAttribute('href', /\/contato\/\?origem=site&utm_source=anuncio&oppref=77$/);
  await page.getByRole('button', { name: 'Ficar nesta página' }).click();
  await page.waitForTimeout(5000);
  await expect(page).toHaveURL(/\/conta-criada/);
  await acessivel(page, 'redirecionamento parado');
  await page.goto(`${SERRA}/conta-criada/?utm_source=anuncio&oppref=77`);
  await page.waitForURL(/\/contato\/\?origem=site&utm_source=anuncio&oppref=77$/, { timeout: 15_000 });
  const c = await browser.newContext({ javaScriptEnabled: false });
  const semScript = await c.newPage();
  await semScript.goto(`${SERRA}/conta-criada/`);
  await expect(semScript.getByRole('button', { name: 'Ficar nesta página' })).toBeHidden();
  await semScript.getByRole('link', { name: 'Abrir agora' }).click();
  await expect(semScript).toHaveURL(/\/contato\/\?origem=site$/);
  await c.close();
});

test('o cadastro formata o celular, mostra e oculta a senha, e volta sem ela quando a API não responde', async ({ page }) => {
  await page.goto(`${SERRA}/campanha/`);
  const senha = page.getByLabel('Senha', { exact: false }).first();
  await page.getByLabel('Nome').fill('Joana Prado');
  await page.getByLabel('Celular com DDD').pressSequentially('11987654321');
  await expect(page.getByLabel('Celular com DDD')).toHaveValue('(11) 98765-4321');
  await senha.pressSequentially('curta');
  await page.getByRole('button', { name: 'Criar conta' }).click();
  expect(await senha.evaluate((e: HTMLInputElement) => e.validationMessage), 'o texto do site, não o do navegador').toBe('Use pelo menos 8 caracteres.');
  await senha.fill('uma senha comprida');
  await page.getByRole('button', { name: 'Mostrar senha' }).click();
  await expect(senha).toHaveAttribute('type', 'text');
  await page.getByRole('button', { name: 'Ocultar senha' }).click();
  await expect(senha).toHaveAttribute('type', 'password');
  await page.getByRole('button', { name: 'Criar conta' }).click();
  await expect(page.getByText('Não conseguimos confirmar o envio agora.', { exact: false })).toBeVisible();
  await expect(senha).toHaveValue('');
  await expect(page.getByLabel('Nome')).toHaveValue('Joana Prado');
  await acessivel(page, 'cadastro com erro');
});

test('sem JavaScript o cadastro volta com a cor da campanha, os dados e o erro, sem a senha', async ({ browser }) => {
  const c = await browser.newContext({ javaScriptEnabled: false, locale: 'pt-BR' });
  const page = await c.newPage();
  await page.goto(`${SERRA}/campanha/?utm_source=teste`);
  await expect(page.getByRole('button', { name: 'Mostrar senha' })).toBeHidden();
  await page.getByLabel('Nome').fill('Caio Lins');
  await page.locator('input[type="password"]').fill('outra senha longa');
  await page.getByRole('button', { name: 'Criar conta' }).click();
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'escuro');
  await expect(page.getByText('Não conseguimos confirmar o envio agora.', { exact: false })).toBeVisible();
  await expect(page.getByLabel('Nome')).toHaveValue('Caio Lins');
  await expect(page.locator('input[type="password"]')).toHaveValue('');
  expect(await page.content()).not.toContain('outra senha longa');
  await c.close();
});

test('com o link do componente no lugar do link do sistema, a primeira tecla Tab o mostra e ele pula a navegação', async ({ page }) => {
  await page.goto(`${SERRA}/vitrine/`);
  const links = page.getByRole('link', { name: 'Ir para o conteúdo' });
  await expect(links).toHaveCount(1);
  await page.keyboard.press('Tab');
  await expect(links).toBeFocused();
  await expect(links).toBeInViewport();
  await page.keyboard.press('Enter');
  await page.keyboard.press('Tab');
  await expect(page.getByRole('link', { name: 'Fale com a pousada' })).toBeFocused();
});
