// Troca os marcadores dos parâmetros, como {depth}, pelo valor da hora do evento. A lista é a de AgentPress\Tracking\Markers.
// Nada aqui lê um campo de formulário nem uma mensagem de erro. O endereço pode trazer o que a pessoa digitou na página anterior: um e-mail não passa.
import type { Valores } from './comum';

/** O que só existe na hora do evento: quanto da página passou, qual formulário e o elemento clicado. */
export type Contexto = { depth?: number; form?: string; alvo?: Element };

const MARCADOR = /\{(path|depth|form|attr|query)(?::([A-Za-z_][\w.-]*))?\}/g;
const MAIOR = 200;
const EMAIL = /[^\s@]+@[^\s@]+\.[^\s@]+/;

function valor(tipo: string, nome: string, c: Contexto): string {
  if (tipo === 'path') return location.pathname.slice((document.querySelector<HTMLElement>('[data-consentimento-caixa]')?.dataset.base ?? '').length) || '/';
  if (tipo === 'depth') return c.depth === undefined ? '' : String(c.depth);
  if (tipo === 'form') return c.form ?? '';
  if (tipo === 'attr') return nome.startsWith('data-') ? c.alvo?.getAttribute(nome) ?? '' : '';
  return new URLSearchParams(location.search).get(nome) ?? '';
}

/** O texto pronto, ou undefined quando um marcador não tem valor. Um texto sem marcador sai como foi escrito. */
function trocar(texto: string, c: Contexto): string | undefined {
  let falta = false;
  let trocou = false;
  const pronto = texto.replace(MARCADOR, (_, tipo: string, nome: string | undefined) => {
    const lido = valor(tipo, nome ?? '', c);
    const v = EMAIL.test(lido) ? '' : lido;
    trocou = true;
    falta ||= v === '';
    return v;
  });
  return falta ? undefined : trocou ? pronto.slice(0, MAIOR) : texto;
}

function pronto(v: unknown, c: Contexto): unknown {
  if (typeof v === 'string') return trocar(v, c);
  if (Array.isArray(v)) return v.map((x) => pronto(x, c)).filter((x) => x !== undefined);
  return v !== null && typeof v === 'object' ? resolver(v as Valores, c) : v;
}

/** Os parâmetros com os valores no lugar dos marcadores. O que ficou sem valor sai da lista. */
export const resolver = (params: Valores, c: Contexto = {}): Valores => Object.fromEntries(Object.entries(params).map(([k, v]) => [k, pronto(v, c)]).filter(([, v]) => v !== undefined));
