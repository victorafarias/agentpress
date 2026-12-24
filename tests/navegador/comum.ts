import { AxeBuilder } from '@axe-core/playwright';
import { expect, type Page } from '@playwright/test';

export const SERRA = process.env.AP_SERRA ?? '';
export const LITORAL = process.env.AP_LITORAL ?? '';
export const VAZIO = process.env.AP_VAZIO ?? '';
export const TELAS = { celular: { width: 390, height: 844 }, mesa: { width: 1280, height: 900 } } as const;

/** Nenhuma falha automática de acessibilidade, incluindo as regras da WCAG 2.2 AA. */
export async function acessivel(page: Page, contexto = ''): Promise<void> {
  // Depois de um clique, a página nova pode ainda não ter recebido o estilo, e a análise mediria links sem tamanho.
  await page.waitForLoadState('load');
  const r = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice']).analyze();
  expect(r.violations.map((v) => `${v.id}: ${v.nodes.slice(0, 3).map((n) => `${n.html.slice(0, 160)} (${n.any[0]?.message ?? n.none[0]?.message ?? ''})`).join(' | ')}`), contexto).toEqual([]);
}

export async function semRolagemLateral(page: Page): Promise<void> {
  expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), 'a página não pode rolar para o lado').toBeLessThanOrEqual(0);
}

/** Percorre a página com Tab e confere que cada parada é visível e tem foco aparente. */
export async function percorrer(page: Page, maximo = 120): Promise<string[]> {
  await page.evaluate(() => { (document.activeElement as HTMLElement | null)?.blur(); window.scrollTo(0, 0); });
  const visto: string[] = [];
  for (let i = 0; i < maximo; i++) {
    await page.keyboard.press('Tab');
    const ver = () => page.evaluate(() => {
      const e = document.activeElement as HTMLElement | null;
      if (!e || e === document.body) return null;
      const c = getComputedStyle(e);
      const r = e.getBoundingClientRect();
      const alvo = e.matches('input[type=radio], input[type=checkbox]') ? (e.closest('label') ?? e) : e;
      const ca = getComputedStyle(alvo);
      const aparente = (x: CSSStyleDeclaration) => (x.outlineStyle !== 'none' && parseFloat(x.outlineWidth) > 0) || x.boxShadow !== 'none';
      return { nome: `${e.tagName.toLowerCase()} ${(e.getAttribute('aria-label') ?? e.textContent ?? e.getAttribute('name') ?? '').trim().replace(/\s+/g, ' ').slice(0, 40)}`, visivel: r.width > 0 && r.height > 0 && c.visibility !== 'hidden', foco: aparente(c) || aparente(ca), id: (e as HTMLElement & { _n?: number })._n ??= Math.random() };
    });
    let f = await ver();
    // Com vários navegadores disputando a máquina, a página pode levar um instante para se saber em foco.
    for (let n = 0; n < 4 && f && !f.foco; n++) { await page.bringToFront(); await page.waitForTimeout(250); f = await ver(); }
    if (!f) break;
    // Um campo de data tem paradas internas: dia, mês e ano são o mesmo elemento.
    if (visto.at(-1) === String(f.id)) continue;
    if (visto.includes(String(f.id))) break;
    visto.push(String(f.id));
    expect(f.visivel, `foco em algo invisível: ${f.nome}`).toBe(true);
    expect(f.foco, `foco sem destaque: ${f.nome}`).toBe(true);
  }
  return visto;
}
