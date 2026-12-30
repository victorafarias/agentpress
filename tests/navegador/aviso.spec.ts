// O que o dono do site pode mudar no aviso de cookies. As trocas de HTML são as que o servidor faz, conferidas em tests/Integration/ConsentNoticeTest.php.
import { expect, test, type Page } from '@playwright/test';
import { acessivel, semRolagemLateral, SERRA, TELAS } from './comum';
import { aviso, comMudanca, decidir, decidirAqui, empresas } from './medida';

const SECAO = 'class="consentimento" aria-labelledby="consentimento-titulo" data-consentimento-caixa data-lugar="barra"';
/** O aviso em outro lugar, com outras classes e outros atributos. */
const secao = (lugar: string, classes = '', atributos = ''): [string, string] => [SECAO, `class="consentimento${lugar === 'cartao' ? ' consentimento-cartao' : lugar === 'centro' ? ' consentimento-centro' : ''}${classes}" ${lugar === 'centro' || atributos.includes('data-bloqueia') ? 'role="dialog" aria-modal="true" ' : ''}aria-labelledby="consentimento-titulo" data-consentimento-caixa data-lugar="${lugar}"${atributos}`];
const FECHAR: [string, string] = ['Escolher</button></div></div></section>', 'Escolher</button></div></div><button type="button" class="consentimento-fechar" data-fechar-aviso aria-label="Fechar sem aceitar" data-manter="Fechar e manter a escolha"><span aria-hidden="true">×</span></button></section>'];
const PREFERENCIAS: [string, string] = ['</fieldset>', '<label class="opcao"><input type="checkbox" name="preferencias"><b>Preferências<span>Lembram o idioma.</span></b></label></fieldset>'];

/** O estilo que o servidor escreve na folha da página. */
async function estilo(page: Page, css: string): Promise<void> {
  await page.evaluate((c) => { const s = new CSSStyleSheet(); s.replaceSync(c); document.adoptedStyleSheets = [...document.adoptedStyleSheets, s]; }, css);
}
const medidas = (page: Page) => aviso(page).evaluate((e) => { const b = e.getBoundingClientRect(); return { largura: b.width, esquerda: b.left, direita: document.documentElement.clientWidth - b.right, baixo: innerHeight - b.bottom, altura: Math.ceil(b.height), canto: getComputedStyle(e).borderTopLeftRadius, margem: document.body.style.marginBottom }; });
const inerte = (page: Page) => page.evaluate(() => (document.querySelector('main') as HTMLElement).inert);
const escolha = (page: Page) => page.evaluate(() => (window as unknown as { agentpress: { consent(): unknown } }).agentpress.consent());

test.use({ viewport: TELAS.mesa, reducedMotion: 'reduce' });

test('o cartão largo tem a medida pedida no computador e a tela toda no celular', async ({ page }) => {
  await decidirAqui(page);
  await comMudanca(page, secao('cartao', ' consentimento-largo'));
  await page.goto(`${SERRA}/quartos/`);
  await estilo(page, '.consentimento-cartao{--aviso-largura:526px;--aviso-margem:24px;}');
  expect(await medidas(page)).toMatchObject({ largura: 526, direita: 24, baixo: 24, margem: '' });
  await page.setViewportSize({ width: 768, height: 900 });
  expect(await medidas(page), 'em 768 px ainda é um cartão').toMatchObject({ largura: 526, direita: 24 });
  await page.setViewportSize(TELAS.celular);
  const m = await medidas(page);
  expect(m).toMatchObject({ largura: 390, esquerda: 0, direita: 0, baixo: 0, canto: '0px' });
  await expect.poll(async () => (await medidas(page)).margem, { message: 'o fim da página não fica escondido' }).toBe(`${m.altura}px`);
  await semRolagemLateral(page);
  await acessivel(page, 'cartão na largura toda');
  await decidir(page, 'Recusar');
  await expect.poll(() => page.evaluate(() => document.body.style.marginBottom)).toBe('');
});

test('sem mexer em nada, o cartão continua com as medidas de antes', async ({ page }) => {
  await comMudanca(page, secao('cartao'));
  await page.goto(`${SERRA}/quartos/`);
  expect(await medidas(page)).toMatchObject({ largura: 420, direita: 16, baixo: 16 });
  await page.setViewportSize(TELAS.celular);
  expect(await medidas(page)).toMatchObject({ largura: 358, esquerda: 16, direita: 16, baixo: 16 });
});

test('o título escondido continua dando nome ao aviso', async ({ page }) => {
  await comMudanca(page, ['<h2 id="consentimento-titulo" tabindex="-1">', '<h2 id="consentimento-titulo" class="so-leitor" tabindex="-1">']);
  await page.goto(`${SERRA}/quartos/`);
  await expect(page.getByRole('region', { name: 'Cookies neste site' })).toBeVisible();
  const h = await page.locator('#consentimento-titulo').evaluate((e) => [e.offsetWidth, e.offsetHeight, getComputedStyle(e).clipPath]);
  expect(h).toEqual([1, 1, 'inset(50%)']);
  await acessivel(page, 'aviso sem título à vista');
});

test('aceitar e recusar têm o mesmo tamanho em qualquer ordem, lugar e largura', async ({ page }) => {
  await page.goto(`${SERRA}/quartos/`);
  const ordens = [['aceitar', 'recusar', 'escolher'], ['recusar', 'aceitar', 'escolher'], ['aceitar', 'escolher', 'recusar'], ['recusar', 'escolher', 'aceitar'], ['escolher', 'aceitar', 'recusar'], ['escolher', 'recusar', 'aceitar']];
  for (const largura of [320, 390, 600, 1280]) {
    await page.setViewportSize({ width: largura, height: 900 });
    for (const lugar of ['', 'consentimento-cartao', 'consentimento-cartao consentimento-largo', 'consentimento-centro']) {
      for (const [n, ordem] of ordens.entries()) {
        const caixas = await aviso(page).evaluate((e, [classe, nomes]) => {
          e.className = classe as string;
          const acoes = e.querySelector('.consentimento-acoes') as HTMLElement;
          const b = (nomes as string[]).map((o) => acoes.querySelector(`[data-decidir="${o}"]`) as HTMLElement);
          acoes.replaceChildren(...b);
          const dentro = e.getBoundingClientRect();
          return Object.fromEntries(b.map((x) => { const r = x.getBoundingClientRect(); return [x.dataset.decidir, { l: Math.round(r.width), a: Math.round(r.height), cabe: r.left >= dentro.left && r.right <= dentro.right }]; }));
        }, [`consentimento ${lugar} ${n === 0 ? '' : 'consentimento-ordem'}`, ordem] as const);
        const onde = `${largura} px, ${lugar || 'barra'}, ${ordem.join(', ')}`;
        expect(caixas.aceitar, onde).toEqual(caixas.recusar);
        expect(caixas.aceitar.a, onde).toBeGreaterThanOrEqual(44);
        expect(Object.values(caixas).every((c) => c.cabe), onde).toBe(true);
      }
    }
  }
});

for (const lugar of ['barra', 'cartao', 'centro']) {
  test(`${lugar}: fechar sem ter escolhido recusa, e fechar depois mantém a escolha`, async ({ page }) => {
    const pedidos = await empresas(page);
    const decisoes = await decidirAqui(page);
    await comMudanca(page, secao(lugar, ' consentimento-fecha'), FECHAR);
    await page.goto(`${SERRA}/medida-fim/`);
    expect(await escolha(page)).toBeNull();
    const x = await page.locator('[data-fechar-aviso]').boundingBox();
    expect(x && Math.min(x.width, x.height)).toBeGreaterThanOrEqual(44);
    const coberto = () => aviso(page).evaluate((e) => { const f = (e.querySelector('[data-fechar-aviso]') as HTMLElement).getBoundingClientRect(); return [...e.querySelectorAll('h2, p, .consentimento-acoes button')].some((o) => { const d = document.createRange(); d.selectNodeContents(o); const r = o.tagName === 'BUTTON' ? o.getBoundingClientRect() : d.getBoundingClientRect(); return r.right > f.left && r.left < f.right && r.top < f.bottom && r.bottom > f.top; }); });
    expect(await coberto(), 'o botão não fica sobre o texto').toBe(false);
    await page.setViewportSize(TELAS.celular);
    expect(await coberto(), 'nem no celular').toBe(false);
    await acessivel(page, `aviso com botão de fechar: ${lugar}`);
    await aviso(page).getByRole('button', { name: 'Fechar sem aceitar' }).click();
    await expect(aviso(page)).toBeHidden();
    await expect.poll(() => decisoes).toEqual([{ acao: 'reject_all' }]);
    await page.waitForTimeout(500);
    expect(pedidos, 'nenhum serviço carrega').toEqual([]);
    expect(await escolha(page)).toEqual({ statistics: false, marketing: false, preferences: false });

    await page.getByRole('button', { name: 'Preferências de cookies' }).click();
    await decidir(page, 'Aceitar');
    await expect.poll(() => decisoes.length).toBe(2);
    await page.reload();
    await expect(aviso(page)).toBeHidden();
    await page.getByRole('button', { name: 'Preferências de cookies' }).click();
    await aviso(page).getByRole('button', { name: 'Fechar e manter a escolha' }).click();
    await expect(aviso(page)).toBeHidden();
    await expect(page.getByRole('button', { name: 'Preferências de cookies' })).toBeFocused();
    expect(decisoes.map((d) => d.acao), 'fechar não decide de novo').toEqual(['reject_all', 'accept_all']);
    expect(await escolha(page)).toEqual({ statistics: true, marketing: true, preferences: false });
  });
}

for (const lugar of ['barra', 'cartao']) {
  test(`${lugar}: o aviso que bloqueia para a página até a escolha`, async ({ page }) => {
    await decidirAqui(page);
    await comMudanca(page, secao(lugar, ' consentimento-bloqueia', ' data-bloqueia'));
    await page.goto(`${SERRA}/quartos/`);
    await expect(page.getByRole('dialog', { name: 'Cookies neste site' })).toBeVisible();
    expect(await inerte(page)).toBe(true);
    await expect(page.locator('#consentimento-titulo')).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(aviso(page), 'Escape não foge da escolha').toBeVisible();
    await acessivel(page, `aviso que bloqueia: ${lugar}`);
    await decidir(page, 'Recusar');
    await expect(aviso(page)).toBeHidden();
    expect(await inerte(page)).toBe(false);
    await page.getByRole('button', { name: 'Preferências de cookies' }).click();
    expect(await inerte(page)).toBe(true);
    await page.keyboard.press('Escape');
    await expect(aviso(page), 'quem já escolheu pode sair').toBeHidden();
    expect(await inerte(page)).toBe(false);
  });
}

test('um script de preferências só carrega com o aceite dessa categoria, e o cookie de antes continua valendo', async ({ page }) => {
  const decisoes = await decidirAqui(page);
  await page.route('**/assets/idioma.js', (r) => r.fulfill({ contentType: 'text/javascript', body: 'window.idioma = true;' }));
  await comMudanca(page, PREFERENCIAS, ['</body>', '<template data-script="/assets/idioma.js" data-categoria="preferencias"></template></body>']);
  const carregou = () => page.evaluate(() => 'idioma' in window);
  await page.goto(`${SERRA}/quartos/`);
  await decidir(page, 'Escolher');
  await expect(aviso(page).getByRole('checkbox', { name: /Preferências/ })).not.toBeChecked();
  await aviso(page).getByRole('checkbox', { name: /Estatísticas/ }).check();
  await decidir(page, 'Salvar escolha');
  await expect.poll(() => decisoes).toEqual([{ acao: 'custom', preferencias: false }]);
  await page.waitForTimeout(300);
  expect(await carregou()).toBe(false);
  expect(await escolha(page)).toEqual({ statistics: true, marketing: false, preferences: false });

  await page.getByRole('button', { name: 'Preferências de cookies' }).click();
  await expect(aviso(page).getByRole('checkbox', { name: /Estatísticas/ })).toBeChecked();
  await aviso(page).getByRole('checkbox', { name: /Preferências/ }).check();
  await decidir(page, 'Salvar escolha');
  await expect.poll(carregou).toBe(true);
  expect(await escolha(page)).toEqual({ statistics: true, marketing: false, preferences: true });
  await page.reload();
  await expect(aviso(page)).toBeHidden();
  await expect.poll(carregou).toBe(true);

  // Quatro campos, como até a 0.9.4: vale, e a categoria nova não foi aceita.
  const versao = await aviso(page).getAttribute('data-versao');
  await page.context().addCookies([{ name: 'ap_consent', value: `${versao}.01ARZ3NDEKTSV4RRFFQ69G5FAV.1.1`, url: SERRA }]);
  await page.reload();
  await expect(aviso(page)).toBeHidden();
  expect(await escolha(page)).toEqual({ statistics: true, marketing: true, preferences: false });
  await page.waitForTimeout(300);
  expect(await carregou()).toBe(false);
});

test('a categoria de preferências chega ao Consent Mode do Google', async ({ page }) => {
  await empresas(page);
  await decidirAqui(page);
  await comMudanca(page, PREFERENCIAS);
  await page.goto(`${SERRA}/medida/`);
  await decidir(page, 'Escolher');
  await aviso(page).getByRole('checkbox', { name: /Estatísticas/ }).check();
  await decidir(page, 'Salvar escolha');
  const permissoes = () => page.evaluate(() => ((window as unknown as { dataLayer?: IArguments[] }).dataLayer ?? []).map((a) => [...a]).filter((a) => a[0] === 'consent'));
  const negado = { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'granted' };
  await expect.poll(permissoes).toEqual([['consent', 'default', { ...negado, functionality_storage: 'denied', personalization_storage: 'denied' }]]);
  await page.getByRole('button', { name: 'Preferências de cookies' }).click();
  await aviso(page).getByRole('checkbox', { name: /Preferências/ }).check();
  await decidir(page, 'Salvar escolha');
  await expect.poll(async () => (await permissoes()).at(-1)).toEqual(['consent', 'update', { ...negado, functionality_storage: 'granted', personalization_storage: 'granted' }]);
});

test('na prévia de um pacote, o aviso aparece e a escolha de quem revisa não é guardada', async ({ page, context }) => {
  const enviados: string[] = [];
  page.on('request', (r) => { if (r.method() === 'POST') enviados.push(r.url()); });
  await comMudanca(page, secao('barra', '', ' data-previa'));
  await page.goto(`${SERRA}/quartos/`);
  const antes = (await context.cookies()).map((c) => c.name);
  await aviso(page).getByRole('button', { name: 'Aceitar' }).click();
  await expect(aviso(page)).toBeHidden();
  expect((await context.cookies()).map((c) => c.name)).toEqual(antes);
  expect(enviados.filter((u) => u.includes('consentimento'))).toEqual([]);
  await page.reload();
  await expect(aviso(page), 'cada página da prévia mostra o aviso de novo').toBeVisible();
});

/** Contraste entre o texto e o fundo de um elemento, pela conta da WCAG. */
const contraste = (page: Page, seletor: string) => page.locator(seletor).evaluate((e) => {
  const luz = (c: string) => { const [r, g, b] = (c.match(/[\d.]+/g) ?? []).map((v) => Number(v) / 255).map((v) => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)); return 0.2126 * (r ?? 0) + 0.7152 * (g ?? 0) + 0.0722 * (b ?? 0); };
  const c = getComputedStyle(e);
  const [a, b] = [luz(c.color), luz(c.backgroundColor)].sort((x, y) => y - x);
  return ((a ?? 0) + 0.05) / ((b ?? 0) + 0.05);
});

for (const [caso, css] of [
  // As duas formas que o servidor escreve, conferidas em ConsentNoticeTest: a fonte é a do tema, ou só a do aviso.
  ['a fonte própria do tema', ':root{--fonte-titulo:"Marca da Casa", serif;--fonte-texto:"Marca da Casa", serif;--raio-p:14px;--raio-g:28px;}'],
  ['a fonte escolhida para o aviso', '.consentimento{--fonte-titulo:"Marca da Casa", serif;--fonte-texto:"Marca da Casa", serif;font-family:var(--fonte-texto);}'],
] as const) {
  test(`o aviso aparece com ${caso}, e aceitar e recusar continuam iguais e legíveis`, async ({ page }) => {
    await comMudanca(page, secao('cartao'));
    await page.goto(`${SERRA}/quartos/`);
    await estilo(page, `@font-face{font-family:"Marca da Casa";src:url("${SERRA}/assets/fontes/bitter-latin.woff2") format("woff2");font-weight:100 900}${css}`);
    await page.evaluate(() => document.fonts.ready);
    expect(await page.evaluate(() => [...document.fonts].filter((f) => f.family.includes('Marca da Casa')).map((f) => f.status))).toEqual(['loaded']);
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('DOM.enable');
    await cdp.send('CSS.enable');
    const { root } = await cdp.send('DOM.getDocument');
    for (const parte of ['#consentimento-titulo', '.consentimento p', '[data-decidir=aceitar]', '[data-decidir=recusar]', '[data-decidir=escolher]']) {
      const { nodeId } = await cdp.send('DOM.querySelector', { nodeId: root.nodeId, selector: parte });
      const { fonts } = await cdp.send('CSS.getPlatformFontsForNode', { nodeId });
      // Um arquivo com todos os pesos se apresenta pelo nome do primeiro deles.
      expect(fonts.map((f) => [f.familyName.split(' ')[0], f.isCustomFont]), `${parte}: a letra que o navegador desenhou`).toEqual([['Bitter', true]]);
    }
    const [aceitar, recusar] = await Promise.all(['aceitar', 'recusar'].map((k) => page.locator(`[data-decidir=${k}]`).evaluate((e) => { const b = e.getBoundingClientRect(); return [b.width, b.height]; })));
    expect(aceitar).toEqual(recusar);
    for (const k of ['aceitar', 'recusar']) expect(await contraste(page, `[data-decidir=${k}]`), k).toBeGreaterThanOrEqual(4.5);
    if (css.startsWith(':root')) expect(await page.locator('[data-decidir=aceitar]').evaluate((e) => getComputedStyle(e).borderRadius), 'os cantos também são os do tema').toBe('14px');
    await acessivel(page, 'aviso com outra letra');
  });
}
