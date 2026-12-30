// O cabeçalho que fica na tela, o espaço do topo e o botão que reabre o aviso. O tema Litoral usa os três; as outras escolhas são trocas no HTML,
// as mesmas que o servidor faz e que tests/Integration/SiteFrameTest.php confere.
import { expect, test, type Page } from '@playwright/test';
import { acessivel, cabeAmpliado, LITORAL, percorrer, semRolagemLateral, TELAS } from './comum';

/** A mesma página com outra escolha do tema. */
async function trocar(page: Page, ...trocas: [string, string][]): Promise<void> {
  await page.route((u) => u.origin === new URL(LITORAL).origin && !/^\/(assets|media|_ap)\//.test(u.pathname), async (r) => {
    const resposta = await r.fetch();
    let corpo = await resposta.text();
    for (const [de, para] of trocas) {
      expect(corpo, `a página não tem ${de}`).toContain(de);
      corpo = corpo.replace(de, para);
    }
    await r.fulfill({ response: resposta, body: corpo });
  });
}
const FIXO: [string, string] = ['data-cabecalho="sticky"', 'data-cabecalho="fixed"'];
const SOBRE: [string, string] = ['site-topo-center', 'site-topo-overlay'];
const topo = (page: Page) => page.locator('[data-topo]').evaluate((e) => { const b = e.getBoundingClientRect(); return { alto: b.top, baixo: b.bottom, altura: b.height, posicao: getComputedStyle(e).position, fundo: getComputedStyle(e).backgroundColor }; });
/** Quanto o texto do elemento fica abaixo do cabeçalho. Negativo: coberto. */
const folga = (page: Page, seletor: string) => page.locator(seletor).first().evaluate((e) => e.getBoundingClientRect().top - (document.querySelector('[data-topo]') as HTMLElement).getBoundingClientRect().bottom);

/** A escolha fica no navegador do teste, sem registro no servidor. */
const guardarEscolha = (page: Page) => page.route('**/_ap/consentimento', async (r) => {
  const versao = await page.locator('[data-consentimento-caixa]').getAttribute('data-versao');
  await page.context().addCookies([{ name: 'ap_consent', value: `${versao}.01ARZ3NDEKTSV4RRFFQ69G5FAV.0.0`, url: LITORAL }]);
  await r.fulfill({ status: 204 });
});
const recusar = async (page: Page) => {
  await page.locator('[data-consentimento-caixa]').getByRole('button', { name: 'Recusar' }).click();
  await expect(page.locator('[data-consentimento-caixa]')).toBeHidden();
};
/** Algo de fora do sistema preso à tela: uma barra, a bolha de uma conversa, uma janela. Sem marca nenhuma. */
const prender = (page: Page, id: string, estilo: Record<string, string>) => page.evaluate(([id, estilo]) => {
  const e = document.createElement('div');
  e.id = id;
  e.textContent = id;
  Object.assign(e.style, { position: 'fixed', bottom: '0px', background: '#222222', color: '#ffffff', ...estilo });
  document.body.append(e);
}, [id, estilo] as const);
const BARRA = { left: '0px', right: '0px', height: '80px' };
const BOLHA = { right: '10px', bottom: '10px', width: '64px', height: '64px' };
const lugar = async (page: Page) => { const b = (await page.locator('.reabrir-cookies').boundingBox())!; return { x: Math.round(b.x), y: Math.round(b.y), pe: Math.round(b.y + b.height) }; };

test.use({ reducedMotion: 'reduce' });

for (const [tela, viewport] of Object.entries(TELAS)) {
  for (const fixo of [false, true]) {
    test(`${tela}: cabeçalho ${fixo ? 'fixed' : 'sticky'} fica na tela e não cobre nada`, async ({ page }) => {
      await page.setViewportSize(viewport);
      if (fixo) await trocar(page, FIXO);
      await page.goto(`${LITORAL}/duvidas/`);
      expect(await folga(page, 'h1'), 'o título começa abaixo do cabeçalho').toBeGreaterThanOrEqual(0);
      const t = await topo(page);
      expect(t).toMatchObject({ alto: 0, posicao: fixo ? 'fixed' : 'sticky' });
      const reserva = () => page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--cabecalho-altura'));
      expect(await reserva()).toBe(`${Math.ceil(t.altura)}px`);
      if (fixo) expect(await page.evaluate(() => getComputedStyle(document.body).paddingTop)).toBe(await reserva());

      // Um link para uma parte da página para abaixo do cabeçalho, sem o título precisar de scroll-margin-top.
      await page.goto(`${LITORAL}/blocos/`);
      const alvo = await page.evaluate(() => {
        const t = [...document.querySelectorAll('main h2')].find((h) => h.getBoundingClientRect().top > innerHeight * 2) as HTMLElement;
        t.id = 'alvo';
        location.hash = 'alvo';
        return getComputedStyle(t).scrollMarginTop;
      });
      expect(alvo).toBe('0px');
      await expect.poll(() => page.evaluate(() => scrollY)).toBeGreaterThan(500);
      expect((await topo(page)).alto, 'continua à vista').toBe(0);
      const f = await folga(page, '#alvo');
      expect(f).toBeGreaterThanOrEqual(0);
      expect(f, 'e perto dele').toBeLessThan(60);

      // De trás para a frente, com o teclado: nada que recebe foco fica atrás do cabeçalho nem do botão do aviso.
      const cobertos = await page.evaluate(() => {
        const campos = [...document.querySelectorAll<HTMLElement>('main a[href], main button, main input:not([type=hidden]), main summary')].filter((e) => e.checkVisibility({ visibilityProperty: true }) && getComputedStyle(e).position !== 'absolute').reverse();
        return campos.filter((e) => {
          e.focus();
          if (document.activeElement !== e) return false;
          const b = e.getBoundingClientRect();
          return b.bottom <= (document.querySelector('[data-topo]') as HTMLElement).getBoundingClientRect().bottom;
        }).map((e) => e.outerHTML.slice(0, 120));
      });
      expect(cobertos).toEqual([]);
      await semRolagemLateral(page);
      await acessivel(page, 'página rolada');
    });
  }
}

test('no celular, o menu aberto cresce por cima da página e cabe na tela', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 460 });
  await page.goto(`${LITORAL}/blocos/`);
  const titulo = () => page.locator('h1').evaluate((e) => Math.round(e.getBoundingClientRect().top + scrollY));
  const [antes, altura] = [await titulo(), (await topo(page)).altura];
  await trocarTexto(page);
  await page.locator('.site-menu-abrir').click();
  await expect(page.locator('.site-menu-abrir')).toHaveAttribute('aria-expanded', 'true');
  expect((await topo(page)).altura).toBeGreaterThan(altura);
  expect((await topo(page)).altura, 'um menu comprido rola dentro do cabeçalho').toBeLessThanOrEqual(460);
  await expect.poll(() => page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--cabecalho-altura'))).toBe(`${Math.ceil(altura)}px`);
  await page.locator('.site-menu a').last().focus();
  await expect(page.locator('.site-menu a').last()).toBeInViewport();
  await page.keyboard.press('Escape');
  await expect.poll(titulo).toBe(antes);
});
/** Um menu mais comprido do que a tela. */
const trocarTexto = (page: Page) => page.evaluate(() => { const l = document.querySelector('.site-menu > ul') as HTMLElement; for (let i = 0; i < 12; i++) l.append((l.lastElementChild as HTMLElement).cloneNode(true)); });

test('sem espaço para prender, e no papel, o cabeçalho volta para o lugar dele', async ({ page }) => {
  await trocar(page, FIXO);
  await page.setViewportSize({ width: 844, height: 390 });
  await page.goto(`${LITORAL}/duvidas/`);
  expect((await topo(page)).posicao).toBe('static');
  expect(await page.evaluate(() => getComputedStyle(document.body).paddingTop)).toBe('0px');
  // Volta quando há espaço de novo: a pessoa virou o aparelho.
  await page.setViewportSize({ width: 390, height: 844 });
  await expect.poll(async () => (await topo(page)).posicao).toBe('fixed');
  expect(await folga(page, 'h1')).toBeGreaterThanOrEqual(0);
  // Um cabeçalho que tomaria metade da tela também se solta.
  await page.locator('[data-topo]').evaluate((e) => { e.style.setProperty('min-height', '400px'); });
  await expect.poll(async () => (await topo(page)).posicao).not.toBe('fixed');
  expect(await page.evaluate(() => getComputedStyle(document.body).paddingTop)).toBe('0px');
  await page.emulateMedia({ media: 'print' });
  await expect(page.locator('.reabrir-cookies')).toBeHidden();
  await page.emulateMedia({ media: 'screen' });
  await cabeAmpliado(page, 'cabeçalho preso');
});

test('sem script, o cabeçalho flutuante ocupa o lugar dele e nada fica por baixo', async ({ browser }) => {
  const c = await browser.newContext({ javaScriptEnabled: false, viewport: TELAS.mesa });
  const page = await c.newPage();
  await trocar(page, FIXO);
  await page.goto(`${LITORAL}/duvidas/`);
  await expect(page.locator('[data-topo]')).toHaveCSS('position', 'sticky');
  const [t, h] = [await page.locator('[data-topo]').boundingBox(), await page.locator('h1').boundingBox()];
  expect(h!.y).toBeGreaterThanOrEqual(t!.y + t!.height);
  await expect(page.locator('.reabrir-cookies'), 'sem script não há aviso para reabrir').toBeHidden();
  await c.close();
});

for (const fixo of [false, true]) {
  test(`sobre a foto de abertura, o cabeçalho ${fixo ? 'fixed' : 'sticky'} ganha fundo depois que a página rola`, async ({ page }) => {
    await page.setViewportSize(TELAS.mesa);
    await trocar(page, SOBRE, ...(fixo ? [FIXO] : []));
    await page.goto(`${LITORAL}/abertura/`);
    await expect(page.locator('main .k-core-hero:first-child .abertura-overlay')).toHaveCount(1);
    expect((await topo(page)).fundo).toBe('rgba(0, 0, 0, 0)');
    expect(await page.locator('.abertura-overlay').first().evaluate((e) => Math.round(e.getBoundingClientRect().top)), 'a foto começa no alto da tela').toBeLessThanOrEqual(0);
    expect(await folga(page, 'h1')).toBeGreaterThanOrEqual(0);
    // O submenu tem o fundo da página, e o texto dele também.
    await page.locator('.site-menu > ul > li > a').first().focus();
    const filho = page.locator('.site-menu ul ul a').first();
    await expect(filho).toBeVisible();
    await expect(filho).toHaveCSS('color', 'rgb(15, 42, 58)');
    await page.evaluate(() => scrollTo(0, 600));
    await expect.poll(async () => (await topo(page)).fundo).toBe('rgb(255, 255, 255)');
    await acessivel(page, 'cabeçalho com fundo');
  });
}

test('o botão que reabre o aviso aparece depois da escolha, em qualquer página, e abre o aviso', async ({ page }) => {
  await page.setViewportSize(TELAS.celular);
  await guardarEscolha(page);
  const botao = page.locator('.reabrir-cookies');
  const aviso = page.locator('[data-consentimento-caixa]');
  await page.goto(`${LITORAL}/campanha/`);
  await expect(aviso).toBeVisible();
  await expect(botao, 'com o aviso aberto ele não tem o que fazer').toBeHidden();
  await aviso.getByRole('button', { name: 'Recusar' }).click();
  await expect(aviso).toBeHidden();
  await expect(botao).toBeVisible();
  for (const p of ['/campanha/', '/nao-existe', '/blocos/', '/aplicativo/', '/interativa/']) {
    await page.goto(LITORAL + p);
    await expect(botao, p).toBeVisible();
    const b = (await botao.boundingBox())!;
    expect(Math.min(b.width, b.height), p).toBeGreaterThanOrEqual(44);
    await semRolagemLateral(page);
    await acessivel(page, p);
    // Sai da frente do que flutua no mesmo canto.
    const coberto = () => botao.evaluate((e) => { const b = e.getBoundingClientRect(); return !e.contains(document.elementFromPoint(b.left + b.width / 2, b.top + b.height / 2)); });
    await expect.poll(coberto, { message: p }).toBe(false);
    await page.evaluate(() => scrollTo(0, document.documentElement.scrollHeight));
    await expect.poll(coberto, { message: `${p} no fim` }).toBe(false);
  }
  await page.goto(`${LITORAL}/duvidas/`);
  await botao.focus();
  await page.keyboard.press('Enter');
  await expect(aviso).toBeVisible();
  await expect(page.locator('#consentimento-titulo')).toBeFocused();
  await expect(botao).toBeHidden();
  await aviso.getByRole('button', { name: 'Recusar' }).click();
  await expect(botao).toBeVisible();
  // O fim do rodapé não fica escondido atrás dele.
  await page.evaluate(() => scrollTo(0, document.documentElement.scrollHeight));
  const [link, b] = [(await page.locator('.site-rodape a, .site-rodape button').last().boundingBox())!, (await botao.boundingBox())!];
  expect(link.y + link.height).toBeLessThanOrEqual(b.y);
  await page.setViewportSize(TELAS.mesa);
  await page.goto(`${LITORAL}/duvidas/`);
  expect((await percorrer(page)).length).toBeGreaterThan(5);
});

for (const [tela, viewport] of Object.entries(TELAS)) {
  test(`${tela}: o botão sobe com qualquer coisa presa ao pé da tela, e desce quando ela some`, async ({ page }) => {
    await page.setViewportSize(viewport);
    await guardarEscolha(page);
    await page.goto(`${LITORAL}/duvidas/`);
    await recusar(page);
    const alto = viewport.height;
    const antes = await lugar(page);
    expect(antes.pe, 'a distância que o tema escolheu').toBe(alto - 16);
    await prender(page, 'barra', BARRA);
    await expect.poll(async () => (await lugar(page)).pe, { message: 'logo acima da barra' }).toBe(alto - 80 - 8);
    // Duas coisas, uma em cima da outra.
    await prender(page, 'bolha', { ...BOLHA, bottom: '90px' });
    await expect.poll(async () => (await lugar(page)).pe).toBe(alto - 90 - 64 - 8);
    await page.locator('#bolha').evaluate((e) => { e.style.setProperty('visibility', 'hidden'); });
    await expect.poll(async () => (await lugar(page)).pe, { message: 'o que não aparece não conta' }).toBe(alto - 80 - 8);
    await page.locator('#barra').evaluate((e) => { e.style.setProperty('height', '120px'); });
    await expect.poll(async () => (await lugar(page)).pe, { message: 'a barra cresceu' }).toBe(alto - 120 - 8);
    await page.locator('.reabrir-cookies').click();
    await expect(page.locator('[data-consentimento-caixa]')).toBeVisible();
    await recusar(page);
    await page.locator('#barra').evaluate((e) => { e.hidden = true; });
    await expect.poll(() => lugar(page)).toEqual(antes);
    // Uma janela que toma a tela não deixa lugar acima dela: ele não vai parar no meio da página.
    await prender(page, 'janela', { inset: '0px' });
    await page.waitForTimeout(300);
    expect(await lugar(page)).toEqual(antes);
  });
}

test('o botão troca de lado quando o outro está livre, ou fica onde está, como o tema escolher', async ({ page }) => {
  await page.setViewportSize(TELAS.celular);
  await guardarEscolha(page);
  await page.goto(`${LITORAL}/duvidas/`);
  await recusar(page);
  const antes = await lugar(page);
  await trocar(page, ['data-abrir-consentimento aria-label', 'data-abrir-consentimento data-com-barra="outro-lado" aria-label']);
  await page.reload();
  await prender(page, 'bolha', BOLHA);
  await expect.poll(() => lugar(page), { message: 'do outro lado, na mesma altura' }).toEqual({ ...antes, x: 16 });
  await prender(page, 'barra', BARRA);
  await expect.poll(async () => { const l = await lugar(page); return [l.x, l.pe]; }, { message: 'sem lado livre, sobe' }).toEqual([antes.x, 844 - 80 - 8]);
  await page.locator('#barra, #bolha').evaluateAll((todos) => { todos.forEach((e) => { e.remove(); }); });
  await expect.poll(() => lugar(page)).toEqual(antes);

  await page.unrouteAll({ behavior: 'wait' });
  await trocar(page, ['data-abrir-consentimento aria-label', 'data-abrir-consentimento data-com-barra="ficar" aria-label']);
  await page.goto(`${LITORAL}/duvidas/`);
  await prender(page, 'barra', BARRA);
  await page.waitForTimeout(300);
  expect(await lugar(page)).toEqual(antes);
});

test('com o botão na tela, os outros que reabrem o aviso saem da vista', async ({ page }) => {
  await page.setViewportSize(TELAS.mesa);
  await guardarEscolha(page);
  const antigos: [string, string] = ['<ul class="site-rodape-legal">', '<ul class="site-rodape-legal"><li id="item-antigo"><button type="button" class="como-link" data-abrir-consentimento hidden>Cookies do site</button></li><li id="item-misto">Privacidade e <button type="button" class="como-link" data-abrir-consentimento>cookies</button></li><li id="item-mantido"><button type="button" class="como-link" data-abrir-consentimento="manter">Rever agora</button></li>'];
  await trocar(page, antigos);
  await page.goto(`${LITORAL}/duvidas/`);
  await recusar(page);
  await expect(page.locator('.reabrir-cookies')).toBeVisible();
  await expect(page.locator('#item-antigo'), 'o item que só tinha o botão some inteiro').toBeHidden();
  await expect(page.locator('#item-misto')).toBeVisible();
  await expect(page.locator('#item-misto button')).toBeHidden();
  await acessivel(page, 'rodapé sem os botões antigos');
  await page.locator('#item-mantido button').click();
  await expect(page.locator('[data-consentimento-caixa]')).toBeVisible();
  await recusar(page);

  await page.unrouteAll({ behavior: 'wait' });
  await trocar(page, antigos, ['data-abrir-consentimento aria-label', 'data-abrir-consentimento data-outros="manter" aria-label']);
  await page.goto(`${LITORAL}/duvidas/`);
  for (const id of ['item-antigo', 'item-misto', 'item-mantido']) await expect(page.locator(`#${id} button`), id).toBeVisible();
});

test('sem fundo, o botão tem o texto da página com um contorno', async ({ page }) => {
  await page.setViewportSize(TELAS.celular);
  await guardarEscolha(page);
  await trocar(page, ['reabrir-direita reabrir-icone', 'reabrir-direita reabrir-icone reabrir-transparente']);
  await page.goto(`${LITORAL}/duvidas/`);
  await recusar(page);
  const c = await page.locator('.reabrir-cookies').evaluate((e) => ({ contorno: getComputedStyle(e.querySelector('svg') as SVGElement).filter, sombra: getComputedStyle(e).textShadow }));
  expect(c.contorno).toContain('drop-shadow');
  expect(c.sombra).not.toBe('none');
});

test('uma página tem o próprio cabeçalho, e o CSS do site fica em volta do CSS do componente', async ({ page }) => {
  await page.setViewportSize(TELAS.mesa);
  await page.goto(`${LITORAL}/cabecalho-proprio/`);
  expect(await topo(page)).toMatchObject({ alto: 0, posicao: 'fixed' });
  expect(await folga(page, 'h1')).toBeGreaterThanOrEqual(0);
  await page.evaluate(() => scrollTo(0, 600));
  await expect.poll(async () => (await topo(page)).alto).toBe(0);
  const e = await page.locator('.etiqueta').evaluate((o) => { const c = getComputedStyle(o); return [c.letterSpacing, c.wordSpacing, c.textIndent]; });
  expect(e, 'o componente vale mais que a base, os ajustes valem mais que o componente, e a base vale no que ninguém mudou').toEqual(['1px', '5px', '3px']);
  await page.goto(`${LITORAL}/duvidas/`);
  expect((await topo(page)).posicao, 'as outras seguem o site').toBe('sticky');
});
