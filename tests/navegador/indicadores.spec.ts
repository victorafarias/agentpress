import { expect, test, type Page } from '@playwright/test';
import { acessivel, percorrer, semRolagemLateral, SERRA, TELAS } from './comum';

const PESSOA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';
const nomes = async (page: Page) => (await page.context().cookies()).map((c) => c.name).filter((n) => n.startsWith('ap_')).sort();

const envios = async (page: Page): Promise<Record<string, unknown>[]> => (await page.evaluate(() => sessionStorage.getItem('envios') ?? '')).split('\n').filter(Boolean).map((l) => JSON.parse(l) as Record<string, unknown>);

test.describe('visitante', () => {
  // O coletor ignora navegador automatizado: aqui o teste se apresenta como uma pessoa.
  test.use({ userAgent: PESSOA, viewport: TELAS.mesa });
  // Os avisos de saída não aparecem nos eventos de rede do Playwright: são anotados antes de sair.
  test.beforeEach(async ({ page }) => {
    await page.addInitScript(() => {
      Object.defineProperty(navigator, 'webdriver', { get: () => false });
      const enviar = navigator.sendBeacon.bind(navigator);
      navigator.sendBeacon = (u, d) => { sessionStorage.setItem('envios', (sessionStorage.getItem('envios') ?? '') + String(d) + '\n'); return enviar(u, d); };
    });
  });

  test('nenhum cookie de estatística existe antes do aceite, e recusar mantém assim', async ({ page }) => {
    await page.goto(SERRA);
    const aviso = page.getByRole('region', { name: 'Cookies neste site' });
    await expect(aviso).toBeVisible();
    await page.goto(`${SERRA}/quartos/`);
    expect(await nomes(page)).toEqual([]);
    // As três opções têm o mesmo tamanho e a mesma cor.
    await expect(aviso.getByRole('checkbox'), 'as categorias só aparecem para quem pede para escolher').toHaveCount(0);
    const estilos = await aviso.getByRole('button').evaluateAll((bs) => bs.map((b) => { const c = getComputedStyle(b), r = b.getBoundingClientRect(); return [c.backgroundColor, c.color, c.fontWeight, c.fontSize, Math.round(r.width), Math.round(r.height)].join('|'); }));
    expect(estilos).toHaveLength(3);
    expect(new Set(estilos).size, estilos.join('\n')).toBe(1);
    await aviso.getByRole('button', { name: 'Recusar' }).click();
    await expect(aviso).toBeHidden();
    await expect.poll(() => nomes(page)).toEqual(['ap_consent']);
    await page.goto(`${SERRA}/duvidas/`);
    await expect(aviso).toBeHidden();
    expect(await nomes(page)).toEqual(['ap_consent']);
    // Cada página contou uma vez, sem nada além do endereço.
    expect(await envios(page)).toEqual([{ k: 'anon', p: '/' }, { k: 'anon', p: '/quartos/' }, { k: 'anon', p: '/duvidas/' }]);
  });

  test('aceitar grava os cookies, mudar de ideia pelo rodapé apaga', async ({ page }) => {
    await page.goto(`${SERRA}/?utm_source=boletim&utm_medium=email&utm_campaign=teste-navegador`);
    await page.getByRole('button', { name: 'Aceitar' }).click();
    await expect.poll(() => nomes(page)).toEqual(['ap_consent', 'ap_sid', 'ap_vid']);
    const c = await page.context().cookies();
    expect(c.find((x) => x.name === 'ap_vid')?.httpOnly).toBe(true);
    await page.goto(`${SERRA}/contato/`);
    await page.getByRole('button', { name: 'Preferências de cookies' }).click();
    const aviso = page.getByRole('region', { name: 'Cookies neste site' });
    await expect(aviso).toBeVisible();
    await acessivel(page, 'aviso reaberto');
    await aviso.getByRole('button', { name: 'Recusar' }).click();
    await expect.poll(() => nomes(page)).toEqual(['ap_consent']);
  });

  test('o mapa interativo só abre depois do aceite de conteúdo de terceiros', async ({ page }) => {
    await page.route('https://www.google.com/**', (r) => r.fulfill({ body: '<title>mapa</title>', contentType: 'text/html' }));
    await page.goto(`${SERRA}/como-chegar/`);
    const aviso = page.getByRole('region', { name: 'Cookies neste site' });
    await expect(page.locator('.mapa-abrir')).toBeHidden();
    await aviso.getByRole('button', { name: 'Escolher' }).click();
    await acessivel(page, 'escolhas abertas');
    await aviso.getByRole('checkbox', { name: /Estatísticas/ }).check();
    await aviso.getByRole('button', { name: 'Salvar escolha' }).click();
    await expect.poll(async () => (await page.context().cookies()).find((c) => c.name === 'ap_consent')?.value).toMatch(/\.1\.0$/);
    await page.locator('.mapa-abrir').click();
    await expect(page.locator('iframe')).toHaveCount(0);
    await expect(aviso, 'sem aceite, o botão do mapa leva à escolha').toBeVisible();
    await aviso.getByRole('button', { name: 'Aceitar' }).click();
    await expect.poll(async () => (await page.context().cookies()).find((c) => c.name === 'ap_consent')?.value).toMatch(/\.1\.1$/);
    await page.locator('.mapa-abrir').click();
    await expect(page.locator('iframe')).toHaveCount(1);
  });

  test('a visita chega ao servidor com origem, atenção e velocidade', async ({ page }) => {
    await page.goto(`${SERRA}/quartos/?gclid=abc`, { referer: 'https://www.google.com/' });
    await page.getByRole('button', { name: 'Aceitar' }).click();
    await expect.poll(async () => (await envios(page)).length).toBe(1);
    await page.waitForTimeout(400);
    await page.getByRole('link', { name: /Quarto Ipê/ }).first().click();
    await page.waitForURL('**/quarto-ipe/');
    await expect.poll(async () => (await envios(page)).filter((e) => e.k === 'view').length).toBe(2);
    const lista = await envios(page);
    expect(lista[0]).toMatchObject({ k: 'view', p: '/quartos/', r: 'https://www.google.com/', l: 'pt-BR', u: { k: 'gclid' } });
    const saida = lista.find((e) => e.k === 'leave') as { p: string; e: number; m: Record<string, number> };
    expect(saida.p).toBe('/quartos/');
    expect(saida.e).toBeGreaterThan(300);
    expect(saida.m.lcp).toBeGreaterThan(0);
    expect(saida.m.ttfb).toBeGreaterThan(0);
    expect(saida.m.cls).toBeLessThan(0.1);
  });

  // Medida de tempo: tools/navegador.mjs a roda sozinha, porque telas abertas ao lado disputam o processador e mudam o resultado.
  test('o coletor não muda a velocidade medida da página', { tag: '@sozinho' }, async ({ page }) => {
    test.slow();
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('Emulation.setCPUThrottlingRate', { rate: 4 });
    await cdp.send('Network.enable');
    // O bloqueio é do navegador porque interceptar pelo Playwright atrasa a página e desliga o cache. As fontes ficam fora dos dois lados: a hora em que chegam muda o texto de lugar e encobre a medida.
    const medir = async (coletor: boolean) => {
      await cdp.send('Network.setBlockedURLs', { urls: ['*.woff2*', ...(coletor ? [] : ['*coletor.js*'])] });
      await page.goto(`${SERRA}/blocos/`, { waitUntil: 'load' });
      await page.waitForTimeout(300);
      return page.evaluate(() => new Promise<{ lcp: number; cls: number; travou: number }>((ok) => {
        let lcp = 0, cls = 0, travou = 0;
        new PerformanceObserver((l) => l.getEntries().forEach((e) => { lcp = e.startTime; })).observe({ type: 'largest-contentful-paint', buffered: true });
        new PerformanceObserver((l) => l.getEntries().forEach((e) => { cls += (e as PerformanceEntry & { value: number }).value; })).observe({ type: 'layout-shift', buffered: true });
        new PerformanceObserver((l) => l.getEntries().forEach((e) => { travou += Math.max(0, e.duration - 50); })).observe({ type: 'longtask', buffered: true });
        setTimeout(() => ok({ lcp, cls, travou }), 100);
      }));
    };
    const com: Awaited<ReturnType<typeof medir>>[] = [], sem: Awaited<ReturnType<typeof medir>>[] = [];
    await medir(true);
    expect(await page.evaluate(() => performance.getEntriesByType('resource').some((r) => r.name.includes('coletor.js') && (r as PerformanceResourceTiming).decodedBodySize > 0))).toBe(true);
    // Com poucas medidas, o menor tempo de um lado ainda é o da máquina: o mesmo código já passou em uma execução e deu 56 ms na seguinte.
    for (let i = 0; i < 20; i++) {
      // A ordem alterna para nenhum lado ficar sempre com a máquina mais quente.
      for (const lado of i % 2 ? [com, sem] : [sem, com]) lado.push(await medir(lado === com));
    }
    // O menor de cada lado tira o ruído da máquina.
    const menor = (a: typeof com, k: 'lcp' | 'cls' | 'travou') => Math.min(...a.map((x) => x[k]));
    test.info().annotations.push({ type: 'medida', description: `LCP com ${menor(com, 'lcp')} e sem ${menor(sem, 'lcp')}; CLS com ${com.map((x) => x.cls.toFixed(3))} e sem ${sem.map((x) => x.cls.toFixed(3))}` });
    const tempos = (a: typeof com) => a.map((x) => Math.round(x.lcp)).sort((x, y) => x - y).join(' ');
    expect(menor(com, 'lcp') - menor(sem, 'lcp'), `LCP em ms, com o coletor: ${tempos(com)}; sem: ${tempos(sem)}`).toBeLessThan(50);
    expect(menor(com, 'cls') - menor(sem, 'cls')).toBeLessThan(0.001);
    expect(menor(com, 'travou') - menor(sem, 'travou')).toBeLessThan(20);
  });
});

for (const [tela, viewport] of Object.entries(TELAS)) {
  for (const cor of ['light', 'dark'] as const) {
    test(`painel com números, ${tela} ${cor}: acessível, por teclado e com tabela`, async ({ browser }) => {
      test.slow();
      const c = await browser.newContext({ viewport, colorScheme: cor, reducedMotion: 'reduce', locale: 'pt-BR' });
      const page = await c.newPage();
      const erros: string[] = [];
      page.on('pageerror', (e) => erros.push(String(e)));
      await page.goto(`${SERRA}/painel/entrar`);
      await page.getByLabel('E-mail').fill('rita@example.com');
      await page.getByLabel('Senha').fill('uma senha de teste 9');
      await page.getByRole('button', { name: 'Entrar' }).click();
      await page.waitForURL('**/painel');
      for (const p of ['/painel', '/painel/audiencia', '/painel/velocidade']) {
        await page.goto(SERRA + p);
        await expect(page.locator('h1')).toHaveCount(1);
        await semRolagemLateral(page);
        await acessivel(page, p);
      }
      await page.goto(`${SERRA}/painel`);
      const plot = page.locator('#plot');
      await plot.focus();
      await page.keyboard.press('ArrowLeft');
      const dica = page.locator('.dica');
      await expect(dica).toBeVisible();
      const primeiro = await dica.textContent();
      await page.keyboard.press('ArrowLeft');
      expect(await dica.textContent()).not.toBe(primeiro);
      // O número do gráfico é o mesmo da tabela.
      const [dia, sessoes] = await dica.evaluate((d) => [d.children[0].textContent, parseInt((d.children[1].textContent ?? '').replace(/\D/g, ''), 10)]);
      await page.getByText('Ver em tabela').click();
      const linha = page.locator('details.tabela tr').filter({ has: page.getByRole('rowheader', { name: dia as string, exact: true }) });
      expect(parseInt((await linha.locator('td').first().textContent() ?? '').replace(/\D/g, ''), 10)).toBe(sessoes);
      // As marcas são botões e abrem o detalhe.
      const marca = page.locator('.marca').first();
      await marca.focus();
      await page.keyboard.press('Enter');
      await expect(page.locator('.marca').first()).toHaveAttribute('aria-pressed', 'true');
      await expect(page.locator('#detalhe h3')).not.toBeEmpty();
      await page.reload();
      expect((await percorrer(page)).length).toBeGreaterThan(15);
      expect(erros).toEqual([]);
      await c.close();
    });
  }
}
