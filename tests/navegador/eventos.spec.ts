// Eventos de rastreamento por interação. A página /eventos liga os mesmos eventos em um serviço de cada tipo (preparar.php).
import { expect, test, type Page } from '@playwright/test';
import { SERRA, TELAS } from './comum';
import { aviso, decidir, decidirAqui, empresas, type Janela } from './medida';

type Evento = [string, Record<string, unknown>];
type Pagina = Janela & { _paq?: unknown[][]; plausible?: { q?: IArguments[] }; agentpress: { consent(): unknown; track(nome: string, params?: unknown): void } };
const SERVICOS = ['google', 'ads', 'conteiner', 'meta', 'tiktok', 'plausible', 'matomo', 'proprio'] as const;

/** O que cada serviço recebeu, na forma dele, reduzido a nome e parâmetros. */
const recebidos = (page: Page): Promise<Record<string, Evento[]>> => page.evaluate(() => {
  const w = window as unknown as Pagina;
  const camada = (w.dataLayer ?? []) as unknown[];
  const gtag = camada.filter((a) => Object.prototype.toString.call(a) === '[object Arguments]').map((a) => [...(a as IArguments)]).filter((a) => a[0] === 'event');
  const daConta = (id: string) => gtag.filter((a) => (a[2] as { send_to: string }).send_to === id).map((a) => { const { send_to: _, ...resto } = a[2] as Record<string, unknown>; return [a[1], resto] as [string, Record<string, unknown>]; });
  return {
    google: daConta('G-EVENTOS123'), ads: daConta('AW-555555555'),
    conteiner: camada.filter((a) => a !== null && typeof a === 'object' && 'event' in a && a.event !== 'gtm.js').map((a) => { const { event, ...resto } = a as { event: string }; return [event, resto]; }),
    meta: (w.fbq?.queue ?? []).map((a) => [...a]).filter((a) => a[0] === 'track' || a[0] === 'trackCustom').filter((a) => a[1] !== 'PageView').map((a) => [a[1], a[2]]),
    tiktok: ((w.ttq ?? []) as unknown[][]).filter((a) => a[0] === 'track').map((a) => [a[1], a[2]] as [string, Record<string, unknown>]),
    plausible: (w.plausible?.q ?? []).map((a) => [a[0] as string, (a[1] as { props: Record<string, unknown> }).props]),
    matomo: (w._paq ?? []).filter((a) => a[0] === 'trackEvent').map((a) => [a[2] as string, {}]),
    proprio: (w.ouvidos as [string, { name: string; params: Record<string, unknown> }][]).filter(([n]) => n === 'agentpress:tracking-event').map(([, d]) => [d.name, d.params]),
  };
});
const todos = (lista: Evento[]) => Object.fromEntries(SERVICOS.map((s) => [s, s === 'matomo' ? lista.map(([n]) => [n, {}]) : lista]));
const deUm = async (page: Page, nome: string) => (await recebidos(page)).google.filter(([n]) => n === nome).map(([, p]) => p);
const pronto = (page: Page) => expect.poll(async () => Object.values(await recebidos(page)).filter((l) => l.some(([n]) => n === 'lp_view')).length).toBe(SERVICOS.length);
/** Um botão como o de um plugin, com um dado para o evento levar e outro que ninguém pediu. */
const porBotao = (page: Page) => page.evaluate(() => { const b = document.createElement('button'); b.id = 'cta'; b.dataset.cta = 'topo'; b.value = 'segredo'; b.innerHTML = '<span>Quero</span>'; document.querySelector('main')?.prepend(b); });

test.use({ viewport: TELAS.mesa, reducedMotion: 'reduce' });
test.beforeEach(async ({ page }) => { await decidirAqui(page); });

test('cada interação chega uma vez a cada serviço, com os marcadores trocados', async ({ page }) => {
  await empresas(page);
  await page.goto(`${SERRA}/eventos/?utm_source=${'a'.repeat(250)}&email=ana@example.com`);
  await porBotao(page);
  await decidir(page, 'Aceitar');
  await pronto(page);
  const vista: Evento = ['lp_view', { source: 'a'.repeat(200), page: 'em /eventos/' }];
  expect(await recebidos(page), 'utm_term não veio no endereço, e o parâmetro sai da lista').toEqual(todos([vista]));

  await page.locator('#cta span').click();
  await page.locator('#cta').click();
  for (let i = 0; i < 2; i++) await page.locator('#plano a').click();
  const cta: Evento = ['cta_click', { section: 'topo' }];
  const cliques: Evento[] = [vista, cta, cta, ['plan_click', {}]];
  expect(await recebidos(page), 'com once, só o primeiro').toEqual(todos(cliques));

  const rolar = (parte: number) => page.evaluate(async (p) => { scrollTo(0, (document.documentElement.scrollHeight - innerHeight) * p); await new Promise((r) => { requestAnimationFrame(() => requestAnimationFrame(r)); }); }, parte);
  const fundo = (d: number): Evento => ['lp_scroll', { depth: String(d) }];
  await rolar(0.3);
  await expect.poll(() => deUm(page, 'lp_scroll')).toEqual([{ depth: '25' }]);
  for (const p of [0, 0.3, 1, 0, 1]) await rolar(p);
  await expect.poll(() => deUm(page, 'lp_scroll')).toEqual([{ depth: '25' }, { depth: '50' }, { depth: '100' }]);
  const rolados = [...cliques, fundo(25), fundo(50), fundo(100)];
  expect(await recebidos(page)).toEqual(todos(rolados));

  // O formulário: começa uma vez só, falha e depois passa.
  let resposta: object = { ok: false, erros: { nome: 'Ana, este nome já existe.' } };
  await page.route('**/_ap/formulario/cadastro', (r) => r.fulfill({ json: resposta }));
  await page.getByLabel('Nome').fill('Ana Segredo');
  await page.getByLabel('Celular com DDD').fill('31999990000');
  await page.locator('#conteudo input[type=password]').fill('uma senha secreta');
  await page.getByRole('button', { name: 'Criar conta' }).click();
  await expect(page.getByText('este nome já existe')).toBeVisible();
  resposta = { ok: true, mensagem: 'Tudo certo.' };
  await page.locator('#conteudo input[type=password]').fill('uma senha secreta');
  await page.getByRole('button', { name: 'Criar conta' }).click();
  await expect(page.getByText('Tudo certo.')).toBeVisible();
  const f = { form_id: 'cadastro' };
  const enviados: Evento[] = [...rolados, ['lead_start', f], ['lead_error', f], ['Lead', f]];
  expect(await recebidos(page)).toEqual(todos(enviados));

  await page.evaluate(() => {
    const { track } = (window as unknown as Pagina).agentpress;
    track('begin_signup');
    track('begin_signup', { method: 'google', plano: 'não declarado' });
    track('begin_signup', { method: () => 1, page: { a: { b: { c: 1 } } } });
    track('begin_signup', { method: { tipo: 'google', partes: [1, 2] }, page: '{path}' });
    track('cta_click', { section: 'x' });
    track('fora_daqui');
    track('nao_declarado', { method: 'a' });
    track('begin_signup', null);
  });
  const conta = (method: unknown, pagina = '/eventos/'): Evento => ['begin_signup', { method, page: pagina }];
  const fim = [...enviados, conta('email'), conta('google'), conta('email'), conta({ tipo: 'google', partes: [1, 2] }, '{path}'), conta('email')];
  expect(await recebidos(page), 'só os nomes, os parâmetros e as páginas da configuração').toEqual(todos(fim));
  expect(JSON.stringify(await recebidos(page)), 'nada do que a pessoa digitou, nem o erro que voltou').not.toMatch(/segredo|Segredo|secreta|99999|example\.com|já existe/);
  expect(await page.evaluate(() => (window as unknown as Pagina).barrados)).toEqual([]);
});

test('o evento de antes do aceite se perde, e o de logo depois espera o serviço e chega uma vez', async ({ page }) => {
  await empresas(page);
  let soltar = () => {};
  const solto = new Promise<void>((r) => { soltar = r; });
  await page.route('**/assets/rastreio-*.js*', async (r) => { await solto; await r.continue(); });
  await page.goto(`${SERRA}/eventos/`);
  await porBotao(page);
  await page.locator('#cta').click();
  await page.evaluate(() => (window as unknown as Pagina).agentpress.track('begin_signup'));
  await decidir(page, 'Aceitar');
  await page.locator('#cta').click();
  await page.evaluate(() => { for (let i = 0; i < 60; i++) (window as unknown as Pagina).agentpress.track('begin_signup', { method: `n${i}` }); });
  await page.waitForTimeout(300);
  expect(Object.values(await recebidos(page)).flat()).toEqual([]);
  soltar();
  await pronto(page);
  const esperado: Evento[] = [['lp_view', { page: 'em /eventos/' }], ['cta_click', { section: 'topo' }], ...Array.from({ length: 49 }, (_, i): Evento => ['begin_signup', { method: `n${i}`, page: '/eventos/' }])];
  await expect.poll(() => recebidos(page), { message: 'a fila guarda até 50' }).toEqual(todos(esperado));
  await page.locator('#cta').click();
  expect(await recebidos(page)).toEqual(todos([...esperado, ['cta_click', { section: 'topo' }]]));
});

test('cada serviço só recebe com o aceite da categoria dele, e a recusa corta na hora', async ({ page }) => {
  await empresas(page);
  await page.goto(`${SERRA}/eventos/`);
  await porBotao(page);
  await decidir(page, 'Escolher');
  await aviso(page).getByRole('checkbox', { name: /Estatísticas/ }).check();
  await decidir(page, 'Salvar escolha');
  await expect.poll(() => deUm(page, 'lp_view')).toHaveLength(1);
  await page.locator('#cta').click();
  await expect.poll(async () => Object.entries(await recebidos(page)).filter(([, l]) => l.some(([n]) => n === 'cta_click')).map(([s]) => s)).toEqual(['google', 'plausible', 'matomo']);

  // Entre a recusa e a página nova, nada mais sai.
  await page.route('**/_ap/consentimento', async (r) => { await new Promise((ok) => { setTimeout(ok, 400); }); await r.fallback(); });
  await page.getByRole('button', { name: 'Preferências de cookies' }).click();
  await Promise.all([
    page.waitForEvent('load'),
    page.evaluate(async () => {
      (document.querySelector('[data-decidir=recusar]') as HTMLElement).click();
      (document.querySelector('#cta') as HTMLElement).click();
      sessionStorage.setItem('depois', String(((window as unknown as Pagina).dataLayer ?? []).filter((a) => a[0] === 'event' && a[1] === 'cta_click').length));
    }),
  ]);
  expect(await page.evaluate(() => sessionStorage.getItem('depois'))).toBe('1');
  await porBotao(page);
  await page.locator('#cta').click();
  await page.evaluate(() => (window as unknown as Pagina).agentpress.track('begin_signup'));
  await page.waitForTimeout(300);
  expect(Object.values(await recebidos(page)).flat()).toEqual([]);

  // Fora das páginas dele, também não.
  await page.context().clearCookies();
  await page.goto(`${SERRA}/quartos/`);
  await decidir(page, 'Aceitar');
  await page.evaluate(() => (window as unknown as Pagina).agentpress.track('begin_signup'));
  await page.waitForTimeout(300);
  expect(Object.values(await recebidos(page)).flat()).toEqual([]);
});

test('o formulário que leva a outra página envia o evento antes de sair', async ({ page }) => {
  await empresas(page);
  // O serviço ainda está chegando quando o envio dá certo.
  await page.route('**/assets/rastreio-externo.js*', async (r) => { await new Promise((ok) => { setTimeout(ok, 700); }); await r.continue(); });
  await page.addInitScript(() => document.addEventListener('agentpress:tracking-event', (e) => sessionStorage.setItem('saiu', `${sessionStorage.getItem('saiu') ?? ''} ${(e as CustomEvent<{ name: string }>).detail.name}@${location.pathname}`)));
  await page.route('**/_ap/formulario/cadastro', (r) => r.fulfill({ json: { ok: true, para: '/quartos/' } }));
  await page.goto(`${SERRA}/eventos/`);
  await page.getByLabel('Nome').fill('Ana');
  await page.locator('#conteudo input[type=password]').fill('uma senha secreta');
  await decidir(page, 'Aceitar');
  await page.getByRole('button', { name: 'Criar conta' }).click();
  await page.waitForURL('**/quartos/');
  expect(await page.evaluate(() => sessionStorage.getItem('saiu'))).toBe(' lp_view@/eventos/ Lead@/eventos/');
});

test('os domínios ligados chegam ao Google antes da primeira conta', async ({ page }) => {
  await empresas(page);
  const comandos = () => page.evaluate(() => ((window as unknown as Pagina).dataLayer ?? []).filter((a) => Object.prototype.toString.call(a) === '[object Arguments]').map((a) => [...a]).filter((a) => a[0] === 'set' || a[0] === 'config').map((a) => (a[0] === 'set' ? [a[1], (a[2] as { domains: string[] }).domains] : a[1])));
  await page.goto(`${SERRA}/eventos/`);
  await decidir(page, 'Escolher');
  await aviso(page).getByRole('checkbox', { name: /Estatísticas/ }).check();
  await decidir(page, 'Salvar escolha');
  await expect.poll(comandos).toEqual([['linker', ['loja.casa.invalid']], 'G-EVENTOS123']);
  // Com mais uma conta aceita depois, a lista cresce antes do "config" dela.
  await page.getByRole('button', { name: 'Preferências de cookies' }).click();
  await decidir(page, 'Aceitar');
  await expect.poll(comandos).toEqual([['linker', ['loja.casa.invalid']], 'G-EVENTOS123', ['linker', ['loja.casa.invalid', 'ajuda.casa.invalid']], 'AW-555555555']);
  await page.reload();
  await expect.poll(async () => (await comandos()).length).toBe(3);
  expect((await comandos())[0]).toEqual(['linker', ['loja.casa.invalid', 'ajuda.casa.invalid']]);
});

test('um script de plugin consulta a escolha e é avisado quando ela muda', async ({ page }) => {
  await page.addInitScript(() => {
    const w = window as unknown as Pagina & { mudou: unknown[] };
    w.mudou = [];
    document.addEventListener('agentpress:consentimento', () => w.mudou.push(w.agentpress.consent()));
  });
  await page.goto(`${SERRA}/quartos/`);
  const ler = () => page.evaluate(() => { const w = window as unknown as Pagina & { mudou: unknown[] }; return [w.agentpress.consent(), w.mudou]; });
  expect(await ler()).toEqual([null, []]);
  await decidir(page, 'Aceitar');
  const sim = { statistics: true, marketing: true, preferences: false };
  await expect.poll(ler).toEqual([sim, [sim]]);
  await page.reload();
  expect(await ler(), 'quem volta já chega com a escolha').toEqual([sim, [sim]]);
});

/** Deixa um formulário que leva a outra página pronto para enviar, e anota a hora da resposta e a da saída. */
async function prontoParaSair(page: Page): Promise<void> {
  await page.addInitScript(() => {
    const pedir = window.fetch;
    window.fetch = async (...a) => { const r = await pedir(...a); if (String(a[0]).includes('/_ap/formulario/')) sessionStorage.setItem('respondeu', String(Date.now())); return r; };
    addEventListener('pagehide', () => { if (sessionStorage.getItem('respondeu') && !sessionStorage.getItem('saiu')) sessionStorage.setItem('saiu', String(Date.now())); });
  });
  await page.route('**/_ap/formulario/cadastro', (r) => r.fulfill({ json: { ok: true, para: '/quartos/' } }));
  await page.goto(`${SERRA}/eventos/`);
  await page.getByLabel('Nome').fill('Ana');
  await page.locator('#conteudo input[type=password]').fill('uma senha secreta');
  await decidir(page, 'Aceitar');
  await page.waitForFunction(() => 'fbq' in window);
}
const demora = (page: Page) => page.evaluate(() => Number(sessionStorage.getItem('saiu')) - Number(sessionStorage.getItem('respondeu')));

test('um serviço barrado por um bloqueador não segura a saída da página', async ({ page }) => {
  await empresas(page);
  await page.route('https://medidor.casa.invalid/**', (r) => r.abort('blockedbyclient'));
  await page.route('**/assets/rastreio-tiktok.js*', (r) => r.abort('blockedbyclient'));
  await prontoParaSair(page);
  await page.waitForTimeout(400);
  await page.getByRole('button', { name: 'Criar conta' }).click();
  await page.waitForURL('**/quartos/');
  expect(await demora(page)).toBeLessThan(700);
});

test('quem sai da página espera o script da empresa que já recebeu o evento', async ({ page }) => {
  await empresas(page);
  const chegaram: string[] = [];
  await page.route('https://www.facebook.com/tr*', (r) => { chegaram.push(new URL(r.request().url()).searchParams.get('ev') ?? ''); return r.fulfill({ status: 200, body: '' }); });
  let soltar = () => {};
  const solto = new Promise<void>((ok) => { soltar = ok; });
  // Faz o papel do script da Meta: ao chegar, esvazia a fila que a página guardou.
  await page.route('https://connect.facebook.net/**', async (r) => { await solto; await r.fulfill({ contentType: 'text/javascript', body: "for (const a of window.fbq.queue.splice(0)) if (String(a[0]).startsWith('track')) navigator.sendBeacon('https://www.facebook.com/tr?ev=' + a[1]);" }); });
  await prontoParaSair(page);
  await page.getByRole('button', { name: 'Criar conta' }).click();
  await page.waitForFunction(() => sessionStorage.getItem('respondeu') !== null);
  soltar();
  await page.waitForURL('**/quartos/');
  await expect.poll(() => chegaram).toContain('Lead');
});

test('um e-mail no endereço não vira parâmetro de evento', async ({ page }) => {
  await empresas(page);
  await page.goto(`${SERRA}/eventos/?utm_source=ana%40example.com&utm_term=pousada`);
  await decidir(page, 'Aceitar');
  await pronto(page);
  expect(await recebidos(page)).toEqual(todos([['lp_view', { term: 'pousada', page: 'em /eventos/' }]]));
});
