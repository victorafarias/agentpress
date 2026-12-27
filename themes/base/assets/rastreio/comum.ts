// O que os arquivos de cada serviço usam. Um arquivo destes só chega à página depois do aceite da categoria dele, posto por site.ts.

import { resolver } from './marcadores';

export type Valores = Record<string, unknown>;
export type Evento = { on: string; name: string; params: Valores; selector?: string; depths?: number[]; form?: string; once?: boolean };
export type Item = { id: string; provider: string; config: Valores; events: Evento[] };
/** "preferencias" só existe quando o aviso pergunta por ela. */
export type Aceite = { estatisticas: boolean; marketing: boolean; preferencias?: boolean };
/** Como um serviço recebe um evento, na conta dele. */
export type Enviar = (nome: string, params: Valores) => void;

// Vale enquanto o arquivo roda: depois disso o navegador já não diz qual marca o trouxe.
const marca = document.currentScript as HTMLScriptElement | null;

/** Todos os serviços desta página, inclusive os que a pessoa não aceitou. */
export const itens: Item[] = (() => {
  try { return JSON.parse(document.querySelector('script[data-ap-tracking]')?.textContent ?? '[]') as Item[]; } catch { return []; }
})();

/** O serviço que trouxe este arquivo. */
export const item: Item | undefined = itens.find((i) => i.id === marca?.dataset.item);

export const aceite: Aceite = { estatisticas: marca?.dataset.estatisticas === '1', marketing: marca?.dataset.marketing === '1', ...(marca?.dataset.preferencias === undefined ? {} : { preferencias: marca.dataset.preferencias === '1' }) };

/** A marca de um script de fora que ainda está a caminho. */
export const CHEGANDO = 'data-ap-chegando';

export const texto = (v: unknown): string => (typeof v === 'string' ? v : '');

export function carregar(src: string, atributos: Record<string, string> = {}): HTMLScriptElement {
  const s = document.createElement('script');
  s.async = true;
  s.src = src;
  for (const [nome, valor] of Object.entries(atributos)) s.setAttribute(nome, valor);
  // Enquanto a marca existe, quem vai sair da página espera um pouco por ele: ver esvaziar(), em despachante.ts.
  s.setAttribute(CHEGANDO, '');
  for (const fim of ['load', 'error']) s.addEventListener(fim, () => { s.removeAttribute(CHEGANDO); });
  document.head.append(s);
  return s;
}

/** O serviço começou: saem os eventos de página aberta e, em seguida, os que esperavam por ele em despachante.ts. */
export function registrar(enviar: Enviar): void {
  if (!item) return;
  for (const e of item.events) if (e.on === 'pageview') enviar(e.name, resolver(e.params));
  document.dispatchEvent(new CustomEvent('agentpress:pronto', { detail: { id: item.id, enviar } }));
}

/** O serviço não vai começar: o que esperava por ele se perde, em vez de segurar quem sai da página. */
export function desistir(id: string): void {
  document.dispatchEvent(new CustomEvent('agentpress:pronto', { detail: { id, enviar: () => { /* ninguém recebe */ } } }));
}
