// Blocos interativos. Tudo parte do HTML que o servidor escreveu: nenhum texto daqui vira HTML, e sem este arquivo a página mostra o conteúdo parado.
import { CAMPANHA, juntar, lerCookie, lerEstado, podeAtribuir } from './visita';

const eu = document.currentScript as HTMLScriptElement | null;
const lista = (v: string | undefined) => (v ?? '').split(',').filter(Boolean);
const guardar = (onde: Storage, nome: string, valor: string) => { try { onde.setItem(nome, valor); } catch { /* bloqueado: vale só para esta página */ } };
const ler = (onde: () => Storage, nome: string) => { try { return onde().getItem(nome); } catch { return null; } };
const naPrevia = document.querySelector('.previa') !== null;

// ---- Textos conforme um parâmetro do endereço ou o que um formulário deixou
const busca = new URLSearchParams(location.search);
const estado = lerEstado();
for (const bloco of document.querySelectorAll<HTMLElement>('[data-por]')) {
  const nome = bloco.dataset.por ?? '';
  const valor = busca.get(nome) ?? (Object.hasOwn(estado, nome) ? estado[nome] : '');
  const caso = [...bloco.querySelectorAll<HTMLTemplateElement>(':scope > template[data-caso]')].find((t) => t.dataset.caso === valor);
  if (caso) bloco.replaceChildren(caso.content.cloneNode(true));
}
for (const s of document.querySelectorAll<HTMLElement>('[data-visita]')) {
  const nome = s.dataset.visita ?? '';
  // Só o que veio de um formulário deste site, nunca do endereço: um link não pode pôr palavras na boca da página.
  if (Object.hasOwn(estado, nome)) s.textContent = estado[nome];
}

// ---- Troca de esquema de cor
const raiz = document.documentElement;
const temas = document.querySelector<HTMLElement>('script[data-claro][data-escuro]')?.dataset;
if (temas) {
  const botoes = document.querySelectorAll<HTMLButtonElement>('[data-alternar-tema]');
  const estaEscuro = () => (raiz.dataset.theme ?? '') === (temas.escuro ?? '');
  const mostrar = () => { for (const b of botoes) b.setAttribute('aria-pressed', String(estaEscuro())); };
  const usar = (escuro: boolean) => {
    const nome = (escuro ? temas.escuro : temas.claro) ?? '';
    if (nome === '') delete raiz.dataset.theme; else raiz.dataset.theme = nome;
    mostrar();
  };
  for (const b of botoes) {
    b.hidden = false;
    b.addEventListener('click', () => { usar(!estaEscuro()); guardar(localStorage, 'ap_tema', estaEscuro() ? 'escuro' : 'claro'); });
  }
  mostrar();
  // Outra aba do mesmo site acompanha a escolha.
  addEventListener('storage', (e) => { if (e.key === 'ap_tema' && e.newValue) usar(e.newValue === 'escuro'); });
}

// ---- Janelas e gavetas
function abrir(d: HTMLDialogElement): void { if (!d.open) d.showModal(); }
for (const d of document.querySelectorAll<HTMLDialogElement>('dialog.janela')) {
  d.addEventListener('click', (e) => {
    const alvo = e.target as HTMLElement;
    if (alvo.closest('[data-fechar]')) { e.preventDefault(); d.close(); return; }
    // Um link de dentro que leva a outro ponto desta página precisa que a janela saia da frente.
    if (alvo.closest('a[href^="#"]')) { d.close(); return; }
    // Fora da caixa, na parte escura: o clique cai no próprio dialog, mas longe da área dele.
    if (alvo !== d) return;
    const r = d.getBoundingClientRect();
    if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) d.close();
  });
}
const nomeEm = (hash: string) => { try { return decodeURIComponent(hash.slice(1)); } catch { return ''; } };
/** O dialog do bloco com este id: o dele mesmo ou a gaveta de um layout, quando ela está em uso. */
function janelaDe(id: string): HTMLDialogElement | null {
  const alvo = id === '' ? null : document.getElementById(id);
  return alvo?.querySelector<HTMLDialogElement>(':scope > dialog.janela:not([data-vazia])') ?? null;
}
document.addEventListener('click', (e) => {
  if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey) return;
  const link = (e.target as HTMLElement).closest<HTMLAnchorElement>('a[href*="#"]');
  if (!link || link.origin !== location.origin || link.pathname !== location.pathname) return;
  const d = janelaDe(nomeEm(link.hash));
  if (!d) return;
  e.preventDefault();
  abrir(d);
});

// ---- Barra lateral que recolhe e que vira gaveta no celular
for (const caixa of document.querySelectorAll<HTMLElement>('[data-lateral]')) {
  const bloco = caixa.parentElement;
  const barra = caixa.children[caixa.classList.contains('arranjo-sidebar-right') ? 1 : 0] as HTMLElement | undefined;
  if (!bloco || !barra) continue;
  barra.classList.add('barra-lateral');
  const recolher = bloco.querySelector<HTMLButtonElement>(':scope > [data-recolher]');
  if (recolher) {
    const nome = 'ap_lateral_' + bloco.id;
    const marcar = (sim: boolean) => {
      caixa.classList.toggle('recolhida', sim);
      recolher.setAttribute('aria-expanded', String(!sim));
    };
    barra.id ||= bloco.id + '-lateral';
    recolher.setAttribute('aria-controls', barra.id);
    recolher.hidden = false;
    barra.prepend(recolher);
    marcar(ler(() => localStorage, nome) === '1');
    recolher.addEventListener('click', () => { const sim = !caixa.classList.contains('recolhida'); marcar(sim); guardar(localStorage, nome, sim ? '1' : '0'); });
  }
  const gaveta = bloco.querySelector<HTMLDialogElement>(':scope > dialog.gaveta');
  const botao = bloco.querySelector<HTMLButtonElement>(':scope > [data-abrir-lateral]');
  if (!gaveta || !botao) continue;
  const dentro = gaveta.querySelector<HTMLElement>('.janela-dentro') ?? gaveta;
  // O lugar da barra fica guardado: sem ele, o conteúdo viraria o primeiro filho e tomaria as regras dela.
  const lugar = document.createElement('div');
  lugar.hidden = true;
  const larga = matchMedia(`(min-width: ${caixa.classList.contains('empilha-small') ? 40 : caixa.classList.contains('empilha-large') ? 64 : 48}rem)`);
  const arrumar = () => {
    if (larga.matches) {
      if (gaveta.open) gaveta.close();
      if (lugar.isConnected) lugar.replaceWith(barra);
    } else if (!lugar.isConnected) {
      barra.replaceWith(lugar);
      dentro.append(barra);
    }
    botao.hidden = larga.matches;
    gaveta.toggleAttribute('data-vazia', larga.matches);
  };
  arrumar();
  larga.addEventListener('change', arrumar);
  botao.addEventListener('click', () => abrir(gaveta));
}
// Quem chega por um link para uma janela já a encontra aberta.
if (location.hash.length > 1) {
  const d = janelaDe(nomeEm(location.hash));
  if (d) abrir(d);
}

// ---- Chamada que aparece depois da primeira faixa
for (const b of document.querySelectorAll<HTMLElement>('[data-aparece]')) {
  const primeira = [...document.querySelectorAll<HTMLElement>('.miolo > .bloco')].find((o) => o !== b && !o.hasAttribute('data-barra') && o.getBoundingClientRect().height > 0);
  if (!primeira) continue;
  b.classList.add('espera');
  // Também some de volta quando a pessoa sobe: a primeira faixa já tem o mesmo botão.
  new IntersectionObserver(([v]) => { b.classList.toggle('espera', v.isIntersecting || v.boundingClientRect.top > 0); }).observe(primeira);
}

// ---- Campanha nos links de saída
const dominios = lista(eu?.dataset.dominios);
const parametros = lista(eu?.dataset.parametros);
const cookies = [...new URLSearchParams(eu?.dataset.cookies ?? '')];
const LEMBRADO = 'ap_campanha';
// Domínio em que a campanha fica guardada, para um subdomínio do mesmo site, como o do aplicativo, também a ler. Vazio: nada é gravado.
const dominio = eu?.dataset.dominio ?? '';
const guardados = new Map(new URLSearchParams(eu?.dataset.guardar ?? ''));
const DURA = 90 * 24 * 3600;
function campanha(): [string, string][] {
  const agora = [...busca].filter(([n, v]) => v !== '' && (CAMPANHA.test(n) || parametros.includes(n))).slice(0, 30);
  if (!podeAtribuir()) return agora;
  // Lembrar de uma página para a outra é atribuição: só com o aceite, ou em site sem o aviso.
  if (agora.length > 0) guardar(sessionStorage, LEMBRADO, new URLSearchParams(agora).toString());
  return agora.length > 0 ? agora : [...new URLSearchParams(ler(() => sessionStorage, LEMBRADO) ?? '')];
}
/** "ref" é um nome comum demais para gravar sem o proprietário dizer em qual cookie. */
const cookieDe = (nome: string) => guardados.get(nome) ?? (CAMPANHA.test(nome) && nome !== 'ref' ? nome : '');
const gravar = (nome: string, valor: string, dura: number) => { document.cookie = `${nome}=${encodeURIComponent(valor)}; Domain=.${dominio}; Path=/; Max-Age=${dura}; SameSite=Lax; Secure`; };
function lembrarNoDominio(): void {
  if (dominio === '') return;
  if (podeAtribuir()) {
    for (const [n, v] of campanha()) if (cookieDe(n) !== '') gravar(cookieDe(n), v.slice(0, 500), DURA);
    return;
  }
  // Sem o aceite nada é gravado, e o que havia de uma escolha anterior sai.
  const nossos = new Set(guardados.values());
  for (const c of document.cookie.split('; ')) {
    const n = c.split('=')[0];
    if (nossos.has(n) || cookieDe(n) === n) gravar(n, '', 0);
  }
}
function completar(a: HTMLAnchorElement): void {
  if (!/^https?:$/.test(a.protocol) || a.origin === location.origin) return;
  const nosso = dominios.some((d) => a.hostname === d);
  if (!nosso && !a.closest('[data-campanha]')) return;
  const destino = new URL(a.href);
  for (const [n, v] of campanha()) juntar(destino, n, v);
  // Cookie só segue para os endereços que o proprietário listou, seja quem for que escreveu o link.
  if (nosso && podeAtribuir()) for (const [n, c] of cookies) juntar(destino, n, lerCookie(c).slice(0, 1000));
  if (destino.href !== a.href) a.href = destino.href;
}
if (!naPrevia) {
  const todos = () => { for (const a of document.querySelectorAll<HTMLAnchorElement>('a[href]')) completar(a); };
  todos();
  lembrarNoDominio();
  document.addEventListener('agentpress:consentimento', () => {
    // Quem retira o aceite também apaga o que estava lembrado.
    if (!podeAtribuir()) try { sessionStorage.removeItem(LEMBRADO); } catch { /* bloqueado: não havia nada */ }
    todos();
    lembrarNoDominio();
  });
  // Um cookie pode chegar depois da página, com o script do anúncio: confere de novo na hora de sair.
  for (const tipo of ['pointerdown', 'click', 'auxclick', 'contextmenu']) {
    document.addEventListener(tipo, (e) => { const a = (e.target as Element | null)?.closest?.<HTMLAnchorElement>('a[href]'); if (a) completar(a); }, true);
  }
}

// ---- Demonstração de conversa: a resposta é a que está escrita na página. Nada do que a pessoa digita sai daqui sem ela apertar o botão.
for (const c of document.querySelectorAll<HTMLElement>('[data-conversa]')) {
  const f = c.querySelector<HTMLFormElement>('form');
  const campo = f?.querySelector<HTMLInputElement>('input[type="text"]');
  const falas = c.querySelector<HTMLElement>('[data-falas]');
  const resposta = c.querySelector<HTMLElement>('[data-resposta]');
  const convite = c.querySelector<HTMLElement>('[data-convite]');
  if (!f || !campo || !falas || !resposta) continue;
  const levar = convite?.querySelector<HTMLAnchorElement>('[data-levar]');
  const nome = c.dataset.conversa ?? '';
  resposta.hidden = true;
  if (convite) convite.hidden = true;
  falas.hidden = true;
  for (const b of c.querySelectorAll<HTMLButtonElement>('[data-sugestao]')) {
    b.type = 'button';
    b.addEventListener('click', () => { campo.value = b.textContent?.trim() ?? ''; f.requestSubmit(); });
  }
  let espera = 0;
  f.addEventListener('submit', (e) => {
    e.preventDefault();
    const dito = campo.value.trim().slice(0, 500);
    if (dito === '') { campo.focus(); return; }
    const p = document.createElement('p');
    p.className = 'fala-pessoa';
    p.textContent = dito;
    falas.hidden = false;
    // Uma pergunta por vez: a anterior e a resposta dela saem.
    falas.querySelector('.fala-pessoa')?.remove();
    falas.prepend(p);
    resposta.hidden = true;
    if (convite) convite.hidden = true;
    campo.value = '';
    c.classList.add('pensando');
    if (levar && nome !== '') { const u = new URL(levar.href); u.searchParams.set(nome, dito); levar.href = u.href; }
    clearTimeout(espera);
    espera = window.setTimeout(() => {
      c.classList.remove('pensando');
      resposta.hidden = false;
      if (convite) convite.hidden = false;
    }, matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 700);
  });
}
