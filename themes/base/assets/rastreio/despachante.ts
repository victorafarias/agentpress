// Leva o que acontece na página aos serviços de medição ligados nela. Vai dentro de site.js: escuta uma vez só, por todos os serviços,
// e cada um diz como quer receber quando começa (registrar, em comum.ts).
import { CHEGANDO, itens, type Enviar, type Evento, type Item, type Valores } from './comum';
import { resolver, type Contexto } from './marcadores';

/** Um serviço da página: se a pessoa o aceitou, como ele recebe e o que espera ele começar. */
type Posto = { item: Item; aceito: boolean; enviar?: Enviar; fila: [string, Valores][] };

const LIMITE = 50;
const postos: Posto[] = itens.map((item) => ({ item, aceito: false, fila: [] }));
const saidos = new Set<Evento>();
const tem = (...tipos: string[]) => postos.some((p) => p.item.events.some((e) => tipos.includes(e.on)));

/** Se algum serviço já recebeu uma interação nesta página. */
let entregues = false;

function entregar(p: Posto, nome: string, params: Valores): void {
  entregues = true;
  // O arquivo é de fora: um erro dele não pode parar um clique nem um formulário deste site.
  try { p.enviar?.(nome, params); } catch (e) { console.error(e); }
}

function sair(p: Posto, e: Evento, c: Contexto, trocas: Valores = {}): void {
  // Antes do aceite o evento se perde, e não conta como saído: guardá-lo seria medir quem ainda não deixou.
  if (!p.aceito || (e.once && saidos.has(e)) || (!p.enviar && p.fila.length >= LIMITE)) return;
  if (e.once) saidos.add(e);
  const params = { ...resolver(e.params, c), ...trocas };
  if (p.enviar) entregar(p, e.name, params); else p.fila.push([e.name, params]);
}

/** Cada evento de um gatilho, em todos os serviços da página. */
function cada(tipo: string, f: (p: Posto, e: Evento) => void): void {
  for (const p of postos) for (const e of p.item.events) if (e.on === tipo) f(p, e);
}

/** Diz quais serviços a pessoa aceita agora. Vale desde o clique dela, antes de o arquivo do serviço chegar. */
export function permitir(aceito: (id: string) => boolean): void {
  for (const p of postos) {
    p.aceito = aceito(p.item.id);
    if (!p.aceito) p.fila = [];
  }
}

document.addEventListener('agentpress:pronto', (e) => {
  const { id, enviar } = (e as CustomEvent<{ id: string; enviar: Enviar }>).detail;
  const p = postos.find((x) => x.item.id === id);
  if (!p || p.enviar) return;
  p.enviar = enviar;
  for (const [nome, params] of p.fila.splice(0)) entregar(p, nome, params);
});

/**
 * Espera a fila de quem ainda está começando, e o script de fora que já recebeu algo e ainda está a caminho: ele também guarda uma fila,
 * na própria página. Uma página que vai embora antes levaria os eventos com ela.
 */
export async function esvaziar(ate = 1000): Promise<void> {
  const fim = Date.now() + ate;
  const espera = () => postos.some((p) => p.aceito && p.fila.length > 0) || (entregues && document.querySelector(`script[${CHEGANDO}]`) !== null);
  while (Date.now() < fim && espera()) await new Promise((r) => { setTimeout(r, 25); });
}

// ---- Clique. Antes dos outros ouvintes, porque um deles pode sair da página ou parar o evento.
function achar(alvo: Element, seletor: string): Element | null {
  // Um seletor que este navegador não entende não acha nada.
  try { return alvo.closest(seletor); } catch { return null; }
}
if (tem('click')) document.addEventListener('click', (ev) => {
  const alvo = ev.target instanceof Element ? ev.target : null;
  // O que se aperta no próprio aviso é a escolha da pessoa, e não uma visita.
  if (!alvo || alvo.closest('[data-consentimento-caixa]')) return;
  cada('click', (p, e) => { const a = achar(alvo, e.selector ?? ''); if (a) sair(p, e, { alvo: a }); });
}, true);

// ---- Rolagem: quanto da página já passou pela tela. Cada porcentagem conta uma vez, mesmo que tenha passado antes do aceite.
let passou = 0;
let medindo = false;
function medir(): void {
  medindo = false;
  // Um pixel de folga: com zoom, o fim da página pode parar em uma fração.
  const agora = Math.min(100, ((scrollY + innerHeight + 1) / document.documentElement.scrollHeight) * 100);
  if (agora <= passou) return;
  const antes = passou;
  passou = agora;
  cada('scroll', (p, e) => { for (const d of e.depths ?? []) if (d > antes && d <= agora) sair(p, e, { depth: d }); });
}
if (tem('scroll')) document.addEventListener('scroll', () => { if (!medindo) { medindo = true; requestAnimationFrame(medir); } }, { passive: true });

// ---- Formulários. Do formulário só sai o nome dele: nem campo, nem mensagem.
const FORMULARIO = 'form.formulario[data-enviar]';
const comecados = new WeakSet<Element>();
const doFormulario = (tipo: string, form: string) => cada(tipo, (p, e) => { if (!e.form || e.form === form) sair(p, e, { form }); });
function comecar(ev: Event): void {
  const f = ev.target instanceof Element ? ev.target.closest<HTMLElement>(FORMULARIO) : null;
  if (!f || comecados.has(f)) return;
  comecados.add(f);
  doFormulario('form_start', f.dataset.enviar ?? '');
}
if (tem('form_start')) for (const tipo of ['click', 'input', 'change', 'submit']) document.addEventListener(tipo, comecar, true);
document.addEventListener('agentpress:meta', (e) => { doFormulario('form_submit', (e as CustomEvent<{ formulario?: string } | null>).detail?.formulario ?? ''); });
export const falhou = (form: string): void => doFormulario('form_error', form);

// ---- Eventos que um plugin pede, por window.agentpress.track(). Só os que a configuração declara, e só com os parâmetros que ela declara.
const NOME = /^[A-Za-z_][A-Za-z0-9_.-]{0,59}$/;
const MAIOR = 3000;

/** A mesma conferência de TrackingRules::plain. */
function simples(v: unknown, nivel = 1): boolean {
  if (v === null || typeof v === 'string' || typeof v === 'boolean') return true;
  if (typeof v === 'number') return Number.isFinite(v);
  if (typeof v !== 'object' || nivel > 2) return false;
  if (Array.isArray(v)) return v.every((x) => simples(x, nivel + 1));
  return [Object.prototype, null].includes(Object.getPrototypeOf(v) as object | null) && Object.entries(v).every(([k, x]) => NOME.test(k) && simples(x, nivel + 1));
}

export function track(nome: string, params: Valores = {}): void {
  const dados = params !== null && typeof params === 'object' ? params : {};
  cada('custom', (p, e) => {
    if (e.name !== nome) return;
    const trocas = Object.fromEntries(Object.keys(e.params).filter((k) => Object.hasOwn(dados, k) && simples(dados[k])).map((k) => [k, dados[k]]));
    const texto = JSON.stringify(trocas);
    // Uma cópia: quem chamou pode mudar o objeto enquanto o evento espera na fila.
    sair(p, e, {}, texto.length > MAIOR ? {} : JSON.parse(texto) as Valores);
  });
}
