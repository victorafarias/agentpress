// O que os testes do aviso de cookies e dos serviços de medição dividem.
import { expect, type Page } from '@playwright/test';
import { SERRA } from './comum';

export const aviso = (page: Page) => page.locator('[data-consentimento-caixa]');
export const decidir = (page: Page, nome: string) => aviso(page).getByRole('button', { name: nome }).click();

/** Muda o HTML que o servidor mandou, para um teste não mexer na configuração de que os outros dependem. */
export async function comMudanca(page: Page, ...trocas: [string, string][]): Promise<void> {
  await page.route((u) => u.origin === new URL(SERRA).origin && !u.pathname.startsWith('/assets/') && !u.pathname.startsWith('/media/') && !u.pathname.startsWith('/_ap/'), async (r) => {
    if (r.request().resourceType() !== 'document') return r.continue();
    const resposta = await r.fetch();
    let corpo = await resposta.text();
    for (const [de, para] of trocas) {
      expect(corpo, `a página não tem ${de}`).toContain(de);
      corpo = corpo.replace(de, para);
    }
    await r.fulfill({ response: resposta, body: corpo });
  });
}

/**
 * Guarda a decisão como o servidor faria, sem gastar o limite de decisões por endereço, que os outros testes usam. Devolve o que a página pediu.
 * Com outra situação, faz o papel do servidor que não guarda nada; com zero, o da rede que caiu.
 */
export async function decidirAqui(page: Page, situacao: () => number = () => 204): Promise<{ acao: string; preferencias?: boolean }[]> {
  const pedidos: { acao: string; preferencias?: boolean }[] = [];
  await page.route('**/_ap/consentimento', async (r) => {
    const { acao, estatisticas, marketing, preferencias } = r.request().postDataJSON() as { acao: string; estatisticas: boolean; marketing: boolean; preferencias?: boolean };
    pedidos.push({ acao, ...(preferencias === undefined ? {} : { preferencias }) });
    if (situacao() === 0) return r.abort();
    if (situacao() !== 204) return r.fulfill({ status: situacao() });
    const versao = await aviso(page).getAttribute('data-versao');
    await page.context().addCookies([{ name: 'ap_consent', value: `${versao}.01ARZ3NDEKTSV4RRFFQ69G5FAV.${Number(estatisticas)}.${Number(marketing)}${preferencias === undefined ? '' : `.${Number(preferencias)}`}`, url: SERRA }]);
    await r.fulfill({ status: 204 });
  });
  return pedidos;
}

export type Janela = { barrados: string[]; ouvidos: unknown[]; dataLayer?: IArguments[]; fbq?: { queue: IArguments[] }; ttq?: { _i: Record<string, unknown[]> } & unknown[] };

/** O script de fora do plugin de teste recados, que entra em toda página com o aceite de estatísticas e não é assunto daqui. */
const PLUGIN = 'https://estatistica.example/';

/** Responde no lugar das empresas e anota o que foi pedido a elas e o que a política de conteúdo barrou. */
export async function empresas(page: Page): Promise<string[]> {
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
