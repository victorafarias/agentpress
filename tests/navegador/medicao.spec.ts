import { expect, test, type Page } from '@playwright/test';
import { acessivel, semRolagemLateral, SERRA, TELAS } from './comum';

const aviso = (page: Page) => page.locator('[data-consentimento-caixa]');
const decidir = (page: Page, nome: string) => aviso(page).getByRole('button', { name: nome }).click();

/** Muda o HTML que o servidor mandou, para um teste não mexer na configuração de que os outros dependem. */
async function comMudanca(page: Page, de: string, para: string): Promise<void> {
  await page.route((u) => u.origin === new URL(SERRA).origin && !u.pathname.startsWith('/assets/') && !u.pathname.startsWith('/media/') && !u.pathname.startsWith('/_ap/'), async (r) => {
    if (r.request().resourceType() !== 'document') return r.continue();
    const resposta = await r.fetch();
    const corpo = await resposta.text();
    expect(corpo, `a página não tem ${de}`).toContain(de);
    await r.fulfill({ response: resposta, body: corpo.replace(de, para) });
  });
}

/** Guarda a decisão como o servidor faria, sem gastar o limite de decisões por endereço, que os outros testes usam. */
async function decidirAqui(page: Page): Promise<void> {
  await page.route('**/_ap/consentimento', async (r) => {
    const { estatisticas, marketing } = r.request().postDataJSON() as { estatisticas: boolean; marketing: boolean };
    const versao = await aviso(page).getAttribute('data-versao');
    await page.context().addCookies([{ name: 'ap_consent', value: `${versao}.01ARZ3NDEKTSV4RRFFQ69G5FAV.${Number(estatisticas)}.${Number(marketing)}`, url: SERRA }]);
    await r.fulfill({ status: 204 });
  });
}

test.use({ viewport: TELAS.mesa, reducedMotion: 'reduce' });
test.beforeEach(async ({ page }) => { await decidirAqui(page); });

for (const [tela, viewport] of Object.entries(TELAS)) {
  test(`${tela}: na tela cheia o primeiro bloco começa no topo e o último termina no fim`, async ({ page }) => {
    await page.setViewportSize(viewport);
    await page.goto(`${SERRA}/tela`);
    await decidir(page, 'Recusar');
    const m = await page.evaluate(() => {
      const caixa = (id: string) => { const r = (document.getElementById(id) as HTMLElement).getBoundingClientRect(); return { topo: r.top + scrollY, pe: r.bottom + scrollY, lado: r.left, largura: r.width }; };
      return { primeiro: caixa('primeiro'), meio: caixa('meio'), ultimo: caixa('ultimo'), pagina: document.documentElement.scrollHeight, tela: document.documentElement.clientWidth };
    });
    expect(m.primeiro.topo).toBe(0);
    expect(m.primeiro.lado).toBe(0);
    expect(m.primeiro.largura).toBe(m.tela);
    expect(Math.abs(m.meio.topo - m.primeiro.pe), 'um bloco encosta no outro').toBeLessThanOrEqual(1);
    expect(Math.abs(m.pagina - m.ultimo.pe), 'nada depois do último').toBeLessThanOrEqual(1);
    await semRolagemLateral(page);
  });

  test(`${tela}: a barra reserva a própria altura uma vez só, e devolve tudo ao fechar`, async ({ page }) => {
    await page.setViewportSize(viewport);
    await page.goto(`${SERRA}/quartos`);
    await expect(aviso(page)).toBeVisible();
    const medir = () => page.evaluate(() => ({ margem: document.body.style.marginBottom, dentro: document.body.style.paddingBottom, rolagem: document.documentElement.style.scrollPaddingBottom, pagina: document.documentElement.scrollHeight, aviso: Math.ceil((document.querySelector('[data-consentimento-caixa]') as HTMLElement).getBoundingClientRect().height) }));
    await expect.poll(async () => { const m = await medir(); return m.margem === `${m.aviso}px`; }).toBe(true);
    const antes = await medir();
    expect(antes.dentro).toBe('');
    await decidir(page, 'Recusar');
    const depois = await medir();
    expect([depois.margem, depois.dentro, depois.rolagem]).toEqual(['', '', '']);
    expect(Math.abs(antes.pagina - depois.pagina - antes.aviso), 'a página cresceu só a altura da barra').toBeLessThanOrEqual(1);
  });

  test(`${tela}: o cartão flutua no canto e a janela pede a escolha`, async ({ page, context }) => {
    await page.setViewportSize(viewport);
    await comMudanca(page, 'class="consentimento" aria-labelledby="consentimento-titulo" data-consentimento-caixa data-lugar="barra"', 'class="consentimento consentimento-cartao" aria-labelledby="consentimento-titulo" data-consentimento-caixa data-lugar="cartao"');
    await page.goto(`${SERRA}/quartos`);
    await expect(aviso(page)).toBeVisible();
    const r = await aviso(page).evaluate((e) => { const b = e.getBoundingClientRect(); return { largura: b.width, direita: innerWidth - b.right, baixo: innerHeight - b.bottom, altura: b.height, tela: innerHeight, margem: document.body.style.marginBottom }; });
    expect(r.largura).toBeLessThanOrEqual(420);
    expect(r.margem, 'o cartão não empurra a página').toBe('');
    expect(r.altura).toBeLessThan(r.tela);
    if (tela === 'mesa') { expect(Math.round(r.direita)).toBeLessThanOrEqual(32); expect(Math.round(r.baixo)).toBe(16); }
    await decidir(page, 'Escolher');
    await expect(aviso(page).getByRole('checkbox', { name: /Estatísticas/ })).not.toBeChecked();
    await expect(aviso(page).getByRole('checkbox', { name: /marketing/ })).not.toBeChecked();
    await semRolagemLateral(page);
    await acessivel(page, 'aviso em cartão');

    const outra = await context.newPage();
    await decidirAqui(outra);
    await outra.setViewportSize(viewport);
    await comMudanca(outra, 'class="consentimento" aria-labelledby="consentimento-titulo" data-consentimento-caixa data-lugar="barra"', 'class="consentimento consentimento-centro" role="dialog" aria-modal="true" aria-labelledby="consentimento-titulo" data-consentimento-caixa data-lugar="centro"');
    await outra.goto(`${SERRA}/quartos`);
    await expect(aviso(outra)).toBeVisible();
    expect(await outra.evaluate(() => (document.querySelector('main') as HTMLElement).inert), 'o resto da página espera').toBe(true);
    await acessivel(outra, 'aviso no centro');
    await decidir(outra, 'Recusar');
    await expect(aviso(outra)).toBeHidden();
    expect(await outra.evaluate(() => (document.querySelector('main') as HTMLElement).inert)).toBe(false);
  });
}

type Janela = { barrados: string[]; ouvidos: unknown[]; dataLayer?: IArguments[]; fbq?: { queue: IArguments[] }; ttq?: { _i: Record<string, unknown[]> } & unknown[] };

/** O script de fora do plugin de teste recados, que entra em toda página com o aceite de estatísticas e não é assunto daqui. */
const PLUGIN = 'https://estatistica.example/';

/** Responde no lugar das empresas e anota o que foi pedido a elas e o que a política de conteúdo barrou. */
async function empresas(page: Page): Promise<string[]> {
  const pedidos: string[] = [];
  await page.addInitScript(() => {
    const w = window as unknown as Janela;
    w.barrados = [];
    w.ouvidos = [];
    document.addEventListener('securitypolicyviolation', (e) => w.barrados.push(`${e.violatedDirective} ${e.blockedURI}`));
    for (const n of ['agentpress:tracking-loaded', 'agentpress:tracking-event']) document.addEventListener(n, (e) => w.ouvidos.push([n, (e as CustomEvent).detail]));
  });
  await page.route((u) => u.origin !== new URL(SERRA).origin, (r) => { if (!r.request().url().startsWith(PLUGIN)) pedidos.push(r.request().url()); return r.fulfill({ contentType: 'text/javascript', body: '' }); });
  return pedidos;
}

test('sem o aceite nenhum serviço é chamado, e com ele cada um recebe só o que é dele', async ({ page }) => {
  const pedidos = await empresas(page);
  await page.goto(`${SERRA}/medida-fim`);
  await expect(aviso(page)).toContainText('Meta');
  await page.waitForTimeout(500);
  expect(pedidos, 'antes da escolha').toEqual([]);
  await decidir(page, 'Recusar');
  await expect(aviso(page)).toBeHidden();
  await page.goto(`${SERRA}/medida`);
  await page.waitForTimeout(500);
  expect(pedidos, 'depois da recusa').toEqual([]);

  // Só estatísticas: a tag de visitas entra, os anúncios não.
  await page.context().clearCookies();
  await page.goto(`${SERRA}/medida-fim`);
  await decidir(page, 'Escolher');
  await aviso(page).getByRole('checkbox', { name: /Estatísticas/ }).check();
  await decidir(page, 'Salvar escolha');
  await expect.poll(() => pedidos.length).toBe(1);
  expect(pedidos[0]).toBe('https://www.googletagmanager.com/gtag/js?id=G-TESTE12345');
  const fila = () => page.evaluate(() => ((window as unknown as Janela).dataLayer ?? []).map((a) => [...a]).filter((a) => a[0] !== 'js'));
  expect(await fila()).toEqual([['consent', 'default', { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'granted' }], ['config', 'G-TESTE12345', {}]]);

  await page.context().clearCookies();
  pedidos.length = 0;
  await page.goto(`${SERRA}/medida-fim`);
  await decidir(page, 'Aceitar');
  await expect.poll(() => new Set(pedidos.map((u) => new URL(u).hostname)).size).toBe(4);
  expect([...new Set(pedidos.map((u) => new URL(u).hostname))].sort()).toEqual(['analytics.tiktok.com', 'connect.facebook.net', 'medidor.casa.invalid', 'www.googletagmanager.com']);
  expect(pedidos.filter((u) => u.includes('googletagmanager')), 'um carregador atende às duas contas').toHaveLength(1);
  await expect.poll(async () => (await fila()).length).toBe(4);
  expect((await fila()).filter((a) => a[0] !== 'consent')).toEqual(expect.arrayContaining([['config', 'G-TESTE12345', {}], ['config', 'AW-123456789', {}], ['event', 'conversion', { send_to: 'AW-123456789/abc' }]]));
  expect(await page.evaluate(() => (window as unknown as Janela).fbq?.queue.map((a) => [...a]))).toEqual([['init', '123456789012345'], ['track', 'PageView', {}], ['track', 'Lead', { value: 10 }]]);
  expect(await page.evaluate(() => Object.keys((window as unknown as Janela).ttq?._i ?? {}))).toEqual(['C4TESTETESTE12345678']);
  expect(pedidos.find((u) => u.includes('tiktok'))).toContain('sdkid=C4TESTETESTE12345678');
  await expect.poll(() => page.evaluate(() => (window as unknown as Janela).ouvidos)).toEqual([['agentpress:tracking-loaded', { id: 'proprio', data: { plano: 'anual' } }]]);
  await expect(page.locator('script[data-chave="abc"]')).toHaveCount(1);
  expect(await page.evaluate(() => (window as unknown as Janela).barrados), 'a política de conteúdo já traz os endereços').toEqual([]);

  // Retirar o aceite tira os serviços da página que está aberta.
  pedidos.length = 0;
  await page.getByRole('button', { name: 'Preferências de cookies' }).click();
  await Promise.all([page.waitForEvent('load'), decidir(page, 'Recusar')]);
  await page.waitForTimeout(500);
  expect(pedidos).toEqual([]);
  expect(await page.evaluate(() => 'fbq' in window)).toBe(false);
});

/**
 * No lugar do contêiner do Google: tenta o que um HTML personalizado, um JavaScript personalizado e modelos da galeria tentariam,
 * sem olhar a lista do que está bloqueado. O que não rodar aqui foi a página que barrou.
 */
const CONTEINER = `
  window.rodou = [];
  const por = (src) => { const s = document.createElement('script'); s.src = src; document.head.append(s); };
  const embutido = document.createElement('script'); embutido.textContent = "rodou.push('HTML personalizado')"; document.body.append(embutido);
  const imagem = document.createElement('div'); imagem.innerHTML = '<img src="data:," onerror="rodou.push(\\'atributo\\')">'; document.body.append(imagem);
  try { rodou.push((0, eval)("'JavaScript personalizado'")); } catch {}
  try { rodou.push(new Function("return 'Function'")()); } catch {}
  por('https://connect.facebook.net/en_US/fbevents.js');
  por('https://medidor.casa.invalid/m.js');
  por('https://analytics.tiktok.com/i18n/pixel/events.js');
  por('https://qualquer.casa.invalid/x.js');
  por('data:text/javascript,rodou.push("data")');
  por(URL.createObjectURL(new Blob(["rodou.push('blob')"], { type: 'text/javascript' })));
  fetch('https://qualquer.casa.invalid/coleta?dado=1').catch(() => {});
  new Image().src = 'https://qualquer.casa.invalid/p.gif?dado=1';
`;

test('o contêiner do Tag Manager só entra com os dois aceites e só roda o que foi declarado', async ({ page }) => {
  const pedidos = await empresas(page);
  await page.route('https://www.googletagmanager.com/gtm.js**', (r) => { pedidos.push(r.request().url()); return r.fulfill({ contentType: 'text/javascript', body: CONTEINER }); });
  await page.goto(`${SERRA}/conteiner`);
  await decidir(page, 'Escolher');
  await aviso(page).getByRole('checkbox', { name: /marketing/ }).check();
  await decidir(page, 'Salvar escolha');
  await page.waitForTimeout(500);
  expect(pedidos, 'só marketing não basta: o contêiner também mede').toEqual([]);

  await page.getByRole('button', { name: 'Preferências de cookies' }).click();
  await decidir(page, 'Aceitar');
  await expect.poll(() => pedidos.map((u) => u.split('?')[0]).sort()).toEqual(['https://connect.facebook.net/en_US/fbevents.js', 'https://medidor.casa.invalid/m.js', 'https://www.googletagmanager.com/gtm.js']);
  expect(pedidos).toContain('https://www.googletagmanager.com/gtm.js?id=GTM-TESTE12');
  await page.waitForTimeout(500);
  expect(pedidos, 'nada chega a quem não foi declarado').toHaveLength(3);
  expect(await page.evaluate(() => (window as unknown as { rodou: string[] }).rodou), 'nenhum código escrito dentro do contêiner roda').toEqual([]);
  const barrados = await page.evaluate(() => (window as unknown as Janela).barrados.join('\n'));
  for (const b of ['script-src-elem inline', 'script-src-attr inline', 'script-src eval', 'script-src-elem https://analytics.tiktok.com', 'connect-src https://qualquer.casa.invalid', 'img-src https://qualquer.casa.invalid']) expect(barrados).toContain(b);

  // O próprio Tag Manager recebe a ordem de não tentar, antes de começar.
  const fila = await page.evaluate(() => ((window as unknown as { dataLayer: object[] }).dataLayer).map((a) => (Object.prototype.toString.call(a) === '[object Arguments]' ? [...(a as IArguments)] : a)));
  expect(fila).toEqual([
    ['consent', 'default', { ad_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'granted', analytics_storage: 'granted' }],
    { 'gtm.allowlist': expect.arrayContaining(['google', 'sandboxedScripts', 'nonGoogleScripts']), 'gtm.blocklist': ['customScripts'] },
    { 'gtm.start': expect.any(Number), event: 'gtm.js' },
    { event: 'comprou', valor: 10 },
  ]);
  expect((fila[1] as { 'gtm.allowlist': string[] })['gtm.allowlist']).not.toContain('customScripts');

  pedidos.length = 0;
  await page.getByRole('button', { name: 'Preferências de cookies' }).click();
  await Promise.all([page.waitForEvent('load'), decidir(page, 'Recusar')]);
  await page.waitForTimeout(500);
  expect(pedidos, 'retirar o aceite tira o contêiner').toEqual([]);
});

test('o contêiner e um serviço do Google ligado direto convivem na mesma página', async ({ page }) => {
  const pedidos = await empresas(page);
  await page.goto(`${SERRA}/conteiner-dois`);
  await decidir(page, 'Aceitar');
  await expect.poll(() => [...pedidos].sort()).toEqual(['https://www.googletagmanager.com/gtag/js?id=AW-987654321', 'https://www.googletagmanager.com/gtm.js?id=GTM-TESTE12']);
  const comandos = await page.evaluate(() => ((window as unknown as { dataLayer: object[] }).dataLayer).filter((a) => Object.prototype.toString.call(a) === '[object Arguments]').map((a) => [...(a as IArguments)]));
  expect(comandos.filter((a) => a[0] === 'consent'), 'um estado de consentimento só').toHaveLength(1);
  expect(comandos[0][0], 'antes de tudo').toBe('consent');
  expect(comandos).toContainEqual(['config', 'AW-987654321', {}]);
  expect(await page.evaluate(() => (window as unknown as Janela).barrados)).toEqual([]);
});

test('a página sem serviço não ganha nada', async ({ page }) => {
  const pedidos = await empresas(page);
  await page.goto(`${SERRA}/quartos`);
  await decidir(page, 'Aceitar');
  await page.waitForTimeout(500);
  expect(pedidos).toEqual([]);
  await expect(page.locator('[data-ap-tracking]')).toHaveCount(0);
});

test('a campanha fica no domínio só depois do aceite, com os nomes escolhidos', async ({ page }) => {
  await comMudanca(page, ' data-cookies="', ' data-dominio="casa.invalid" data-guardar="gclid=casa_gclid&amp;oppref=oppref" data-cookies="');
  // O navegador do teste está em localhost e recusaria o domínio: aqui vale o que a página pediu para gravar.
  await page.addInitScript(() => {
    const d = Object.getOwnPropertyDescriptor(Document.prototype, 'cookie') as PropertyDescriptor;
    const w = window as unknown as { gravados: string[] };
    w.gravados = [];
    Object.defineProperty(document, 'cookie', { configurable: true, get() { return d.get?.call(document) as string; }, set(v: string) { w.gravados.push(v); } });
  });
  const gravados = () => page.evaluate(() => (window as unknown as { gravados: string[] }).gravados);
  await page.goto(`${SERRA}/interativa?utm_source=insta%20bio&gclid=Cj0&oppref=77&ref=amigo&senha=nao`);
  expect((await gravados()).filter((c) => !c.includes('Max-Age=0'))).toEqual([]);
  await decidir(page, 'Aceitar');
  const resto = '; Domain=.casa.invalid; Path=/; Max-Age=7776000; SameSite=Lax; Secure';
  await expect.poll(async () => (await gravados()).filter((c) => !c.includes('Max-Age=0')).sort()).toEqual([`casa_gclid=Cj0${resto}`, `oppref=77${resto}`, `utm_source=insta%20bio${resto}`]);
});
