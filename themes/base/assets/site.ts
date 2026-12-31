// Comportamento dos sites. As páginas funcionam sem este arquivo: aqui só há melhorias e o consentimento.
import { desistir, type Aceite as Categorias } from './rastreio/comum';
import { esvaziar, falhou, permitir, track } from './rastreio/despachante';
import { CAMPANHA, guardarEstado, juntar, montar } from './visita';

const COOKIE = 'ap_consent';
/** Lembra que uma recusa já vale neste navegador, mas ainda não foi registrada no servidor. */
const PENDENTE = 'ap_consent_pendente';
/** O mesmo prazo de Consent::DAYS. */
const DIAS = 180;
const raiz = document.documentElement;
const caixa = document.querySelector<HTMLElement>('[data-consentimento-caixa]');
const versao = caixa?.dataset.versao ?? '';
const base = caixa?.dataset.base ?? '';
/** Na prévia de um pacote, o aviso aparece para ser lido: a escolha de quem revisa não é registrada nem guardada. */
const naPrevia = caixa?.dataset.previa !== undefined;
const campo = (n: string) => caixa?.querySelector<HTMLInputElement>(`[name="${n}"]`) ?? null;
/** As categorias que o aviso pergunta. A de preferências só vai junto quando ele tem a caixa dela. */
const categorias = (ler: (nome: string) => boolean): Categorias => ({ estatisticas: ler('estatisticas'), marketing: ler('marketing'), ...(campo('preferencias') ? { preferencias: ler('preferencias') } : {}) });
const todas = () => categorias(() => true);
const nenhuma = () => categorias(() => false);

function lerEscolha(): Categorias | null {
  if (naPrevia) return null;
  const c = document.cookie.split('; ').find((v) => v.startsWith(COOKIE + '='))?.slice(COOKIE.length + 1);
  if (!c) return null;
  const [v, , estatisticas, marketing, preferencias] = decodeURIComponent(c).split('.');
  const campos: Record<string, string | undefined> = { estatisticas, marketing, preferencias };
  // Mudou o texto do aviso: a escolha antiga não vale para o texto novo.
  return v === versao ? categorias((n) => campos[n] === '1') : null;
}

function idAtual(): string {
  const c = document.cookie.split('; ').find((v) => v.startsWith(COOKIE + '='))?.slice(COOKIE.length + 1);
  return c ? decodeURIComponent(c).split('.')[1] ?? '' : '';
}

/** Um script pode pedir mais de uma categoria, separadas por espaço: o contêiner que traz medição e anúncios só entra com as duas. */
const aceitou = (t: HTMLElement, c: Categorias): boolean => (t.dataset.categoria ?? '').split(' ').every((n) => n === 'necessarios' || c[n as keyof Categorias]);

/** O que vale nesta página: o que está gravado, e nunca um aceite que ainda não foi registrado. */
let escolha: Categorias | null = null;

/** Diz a quem mede o que a pessoa quer desde o clique dela: o que ela tirou para na hora, e o que ela aceitou espera na fila até o serviço chegar. */
function avisarMedicao(c: Categorias): void {
  const marcas = [...document.querySelectorAll<HTMLTemplateElement>('template[data-item]')];
  permitir((id) => marcas.some((t) => t.dataset.item === id && aceitou(t, c)));
}

const ALFABETO = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
/** Um identificador no formato que o servidor aceita, para o registro que chegar depois apontar para a mesma escolha. */
function novoId(): string {
  let hora = Date.now();
  let id = '';
  for (let i = 0; i < 10; i++) { id = ALFABETO[hora % 32] + id; hora = Math.floor(hora / 32); }
  for (const n of crypto.getRandomValues(new Uint8Array(16))) id += ALFABETO[n % 32];
  return id;
}

/** Grava a escolha sem o servidor. Só serve para tirar: um aceite sem registro não teria como ser provado. */
function gravar(c: Categorias): void {
  const campos = [versao, idAtual() || novoId(), c.estatisticas, c.marketing, ...(c.preferencias === undefined ? [] : [c.preferencias])];
  document.cookie = `${COOKIE}=${campos.map((v) => (typeof v === 'string' ? v : Number(v))).join('.')}; path=${base}/; max-age=${DIAS * 86400}; samesite=lax${location.protocol === 'https:' ? '; secure' : ''}`;
}

function lembrar(acao: string | null): void {
  try { if (acao === null) localStorage.removeItem(PENDENTE); else localStorage.setItem(PENDENTE, acao); } catch { /* bloqueado: a escolha já vale, só o registro não será refeito */ }
}

/** O servidor guarda a decisão e grava o cookie. Só a resposta dele diz que ela ficou registrada. */
async function registrar(acao: string, c: Categorias): Promise<boolean> {
  try {
    const r = await fetch(`${base}/_ap/consentimento`, { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ acao, id: idAtual(), ...c }), signal: 'timeout' in AbortSignal ? AbortSignal.timeout(8000) : null });
    return r.ok;
  } catch { return false; }
}

/** O que um plugin pode usar: o que a pessoa aceitou e os eventos "custom" da configuração. Quem recebe cada evento é o sistema que decide. */
Object.assign(window, { agentpress: Object.freeze({
  consent: () => (escolha ? { statistics: escolha.estatisticas, marketing: escolha.marketing, preferences: escolha.preferencias ?? false } : null),
  track,
}) });

function aplicar(c: Categorias): void {
  document.dispatchEvent(new CustomEvent('agentpress:consentimento', { detail: c }));
  for (const b of document.querySelectorAll<HTMLElement>('.mapa-abrir')) b.hidden = false;
  for (const b of document.querySelectorAll<HTMLElement>('.mapa-abrir')) b.dataset.liberado = c.marketing ? '1' : '';
  // Scripts de plugins: só entram na página os da categoria aceita.
  for (const t of document.querySelectorAll<HTMLTemplateElement>('template[data-script]')) {
    if (t.dataset.carregado || !aceitou(t, c)) continue;
    t.dataset.carregado = '1';
    const s = document.createElement('script');
    s.src = t.dataset.script ?? '';
    s.defer = true;
    // Barrado por um bloqueador ou sem rede: nada mais espera por ele.
    s.addEventListener('error', () => { desistir(t.dataset.item ?? ''); });
    // Os serviços de medição ligados por configuração leem daqui qual deles é e o que a pessoa aceitou.
    if (t.dataset.item) Object.assign(s.dataset, { item: t.dataset.item, ...Object.fromEntries(Object.entries(c).map(([n, sim]) => [n, sim ? '1' : ''])) });
    document.head.append(s);
  }
}

const lugar = caixa?.dataset.lugar ?? 'barra';
/** Se o resto da página espera a escolha. */
const bloqueia = lugar === 'centro' || caixa?.dataset.bloqueia !== undefined;
const largo = matchMedia('(max-width: 767.98px)');
const fechar = caixa?.querySelector<HTMLElement>('[data-fechar-aviso]') ?? null;
const semEscolha = fechar?.getAttribute('aria-label') ?? '';
let quemAbriu: HTMLElement | null = null;
let parados: HTMLElement[] = [];

/**
 * O único lugar que reserva espaço para o aviso. A barra tapa o pé da página inteira, e sem a margem o fim dela não poderia ser visto.
 * O cartão e a janela flutuam: a página não muda de tamanho. No celular, o cartão que ocupa a largura toda tapa o pé como a barra.
 */
function reservar(): void {
  const altura = caixa && !caixa.hidden ? `${Math.ceil(caixa.getBoundingClientRect().height)}px` : '';
  // Um link em foco não pode parar escondido atrás do aviso (WCAG 2.4.11).
  raiz.style.scrollPaddingBottom = lugar === 'centro' ? '' : altura;
  // Margem, e não espaço interno: assim o rodapé não se mexe quando o aviso aparece.
  document.body.style.marginBottom = lugar === 'barra' || (largo.matches && caixa?.classList.contains('consentimento-largo')) ? altura : '';
}

/** Com a janela no centro, ou com o aviso que bloqueia, o resto da página espera a escolha, também para o teclado e o leitor de tela. */
function parar(sim: boolean): void {
  if (sim && parados.length === 0) parados = [...document.body.children].filter((e): e is HTMLElement => e instanceof HTMLElement && e !== caixa && !e.inert);
  for (const e of parados) e.inert = sim;
  if (!sim) parados = [];
}

function mostrarAviso(v: boolean): void {
  if (!caixa) return;
  const tinhaFoco = caixa.contains(document.activeElement);
  caixa.hidden = !v;
  if (bloqueia) parar(v);
  // Quem só fecha precisa saber o que acontece: sem escolha, vale como recusa.
  if (v) fechar?.setAttribute('aria-label', (escolha && fechar.dataset.manter) || semEscolha);
  reservar();
  // Fechar não pode deixar quem usa teclado sem lugar: volta para o botão que abriu ou para o começo do conteúdo.
  if (!v && tinhaFoco) (quemAbriu ?? document.getElementById('conteudo'))?.focus({ preventScroll: true });
  if (!v) quemAbriu = null;
}

async function decidir(acao: string, c: Categorias): Promise<void> {
  if (!caixa) return;
  if (naPrevia) { mostrarAviso(false); return; }
  const antes = lerEscolha();
  const certo = categorias((n) => Boolean(antes?.[n as keyof Categorias] && c[n as keyof Categorias]));
  const nomes = Object.keys(c) as (keyof Categorias)[];
  const aceitaMais = nomes.some((n) => c[n] && !certo[n]);
  // Tirar não depende da rede: vale já, também se o servidor não responder ou se a pessoa fechar a página agora.
  if (antes ? nomes.some((n) => certo[n] !== antes[n]) : !aceitaMais) gravar(certo);
  escolha = lerEscolha();
  avisarMedicao(c);
  lembrar(null);
  falha(false);
  mostrarAviso(false);
  if (await registrar(acao, c)) escolha = c;
  else if (aceitaMais) {
    // Sem registro não houve aceite: nada novo carrega, e a pessoa fica sabendo.
    avisarMedicao(certo);
    mostrarAviso(true);
    if (bloqueia) caixa.querySelector<HTMLElement>('h2')?.focus();
    falha(true);
  } else lembrar(acao);
  if (escolha) aplicar(escolha);
  const vale = escolha ?? nenhuma();
  // Um script de fora que já está na página continuaria rodando depois da recusa: só uma página nova o tira.
  if ([...document.querySelectorAll<HTMLTemplateElement>('template[data-script][data-carregado]')].some((t) => !aceitou(t, vale))) location.reload();
}

/** Diz no próprio aviso que a escolha não foi guardada. */
function falha(sim: boolean): void {
  const p = caixa?.querySelector<HTMLElement>('[data-aviso-falha]');
  if (!p) return;
  p.hidden = !sim;
  p.textContent = sim ? p.dataset.avisoFalha ?? '' : '';
  reservar();
}

if (caixa) {
  const escolhas = caixa.querySelector<HTMLElement>('[data-escolhas]');
  caixa.addEventListener('click', (e) => {
    // Fechar nunca aceita: para quem ainda não escolheu, é recusar.
    if (fechar?.contains(e.target as Node)) {
      if (lerEscolha() ?? escolha) mostrarAviso(false); else void decidir('reject_all', nenhuma());
      return;
    }
    const b = (e.target as HTMLElement).closest<HTMLElement>('[data-decidir]');
    if (!b) return;
    const o = b.dataset.decidir;
    if (o === 'escolher' && escolhas?.hidden) {
      escolhas.hidden = false;
      mostrarAviso(true);
      b.textContent = b.dataset.salvar ?? '';
      campo('estatisticas')?.focus();
      return;
    }
    const tinha = lerEscolha() !== null;
    if (o === 'aceitar') void decidir('accept_all', todas());
    else if (o === 'recusar') void decidir(tinha ? 'withdraw' : 'reject_all', nenhuma());
    else void decidir('custom', categorias((n) => campo(n)?.checked ?? false));
  });
  const atual = lerEscolha();
  if (atual) {
    escolha = atual;
    avisarMedicao(atual);
    aplicar(atual);
    let falta: string | null = null;
    try { falta = localStorage.getItem(PENDENTE); } catch { /* bloqueado: não há o que refazer */ }
    if (falta) void registrar(falta, atual).then((ok) => { if (ok) lembrar(null); });
  } else {
    mostrarAviso(true);
    if (bloqueia) caixa.querySelector<HTMLElement>('h2')?.focus();
  }
  // Muda de altura quando a tela gira, a letra chega ou as opções abrem.
  new ResizeObserver(reservar).observe(caixa);
  // Quem já escolheu e só voltou para olhar pode sair da janela sem mudar nada.
  caixa.addEventListener('keydown', (e) => { if (e.key === 'Escape' && bloqueia && lerEscolha()) mostrarAviso(false); });
  // Com um botão preso à tela, os outros sobram: o do rodapé, ou o que um layout e um componente antigos escreveram.
  // Eles saem da vista, com o item de lista que só tinha o botão. O que diz "manter" fica, como o do texto da política de cookies.
  const sozinho = document.querySelector<HTMLElement>('.reabrir-cookies:not([data-outros])');
  for (const b of document.querySelectorAll<HTMLButtonElement>('[data-abrir-consentimento]')) {
    b.hidden = sozinho !== null && b !== sozinho && b.dataset.abrirConsentimento !== 'manter';
    const item = b.hidden ? b.closest('li') : null;
    if (item && item.textContent?.trim() === b.textContent?.trim()) item.hidden = true;
    b.addEventListener('click', () => {
      const c = lerEscolha();
      for (const n of ['estatisticas', 'marketing', 'preferencias'] as const) { const x = campo(n); if (x) x.checked = c?.[n] ?? false; }
      quemAbriu = b;
      mostrarAviso(true);
      caixa.querySelector<HTMLElement>('h2')?.focus();
    });
  }
} else {
  aplicar(nenhuma());
}

// O botão preso a um canto sai da frente do que estiver preso ao pé da tela: um bloco que flutua, a barra de um componente ou a conversa de um serviço de fora.
// Quem quer mudar a escolha precisa alcançá-lo. A pergunta é feita à própria tela, no lugar dele, e por isso vale para qualquer elemento, sem marca nenhuma.
const reabrir = document.querySelector<HTMLElement>('.reabrir-cookies');
if (reabrir && reabrir.dataset.comBarra !== 'ficar') {
  const VAO = 8;
  const naEsquerda = reabrir.classList.contains('reabrir-esquerda');
  const vigiar = new ResizeObserver(() => { depois(); });
  let [subiu, trocou, marcado] = [0, false, 0];
  const presoNoPe = (e: Element): boolean => {
    if (reabrir.contains(e) || e.closest('.consentimento, [data-topo]')) return false;
    const c = getComputedStyle(e);
    const b = e.getBoundingClientRect();
    // O que toma a tela toda, como uma janela ou um menu aberto, não deixa lugar acima dele.
    if (b.height > innerHeight / 2) return false;
    return c.position === 'fixed' || (c.position === 'sticky' && Math.abs(b.bottom + parseFloat(c.bottom) - innerHeight) < 2);
  };
  /** Quanto ele precisa subir, com a borda esquerda em x e o pé em y, para nada preso à tela ficar no mesmo lugar. */
  const falta = (x: number, y: number, { width, height }: DOMRect): number => {
    let sobe = 0;
    for (let vez = 0; vez < 5; vez++) {
      let alto = Infinity;
      for (const px of [x - VAO + 1, x + width / 2, x + width + VAO - 1]) for (const py of [y - sobe - height, y - sobe - height / 2, y - sobe + VAO - 1]) {
        for (const e of document.elementsFromPoint(Math.min(Math.max(px, 0), innerWidth - 1), Math.min(Math.max(py, 0), innerHeight - 1))) {
          if (!presoNoPe(e)) continue;
          vigiar.observe(e);
          alto = Math.min(alto, e.getBoundingClientRect().top);
        }
      }
      if (alto === Infinity) break;
      sobe = Math.ceil(y - alto + VAO);
    }
    return sobe;
  };
  const acomodar = (): void => {
    const eu = reabrir.getBoundingClientRect();
    if (eu.width === 0) return;
    // Em tela muito baixa ele está no fim da página, e não preso.
    const preso = getComputedStyle(reabrir).position === 'fixed';
    const [pe, espelho] = [eu.bottom + subiu, raiz.clientWidth - eu.right];
    let sobe = preso ? falta(trocou ? espelho : eu.left, pe, eu) : 0;
    const troca = sobe > 0 && reabrir.dataset.comBarra === 'outro-lado' && falta(trocou ? eu.left : espelho, pe, eu) === 0;
    if (troca) sobe = 0;
    if (sobe !== subiu) reabrir.style.setProperty('--reabrir-sobe', `${sobe}px`);
    if (troca !== trocou) {
      reabrir.classList.toggle('reabrir-esquerda', naEsquerda !== troca);
      reabrir.classList.toggle('reabrir-direita', naEsquerda === troca);
    }
    [subiu, trocou] = [sobe, troca];
  };
  // Uma barra pode entrar e sair a qualquer momento. Uma conferência a cada tanto basta, e não pesa na rolagem.
  const depois = (): void => { marcado ||= window.setTimeout(() => { marcado = 0; acomodar(); }, 100); };
  vigiar.observe(reabrir);
  vigiar.observe(document.body);
  new MutationObserver(depois).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'style', 'hidden', 'open', 'inert'] });
  for (const e of ['transitionend', 'animationend']) document.addEventListener(e, depois);
  for (const e of ['resize', 'scroll']) addEventListener(e, depois, { passive: true });
  acomodar();
}

// Menu no celular
const abrir = document.querySelector<HTMLButtonElement>('.site-menu-abrir');
if (abrir) {
  abrir.hidden = false;
  abrir.addEventListener('click', () => abrir.setAttribute('aria-expanded', String(abrir.getAttribute('aria-expanded') !== 'true')));
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && abrir.getAttribute('aria-expanded') === 'true') { abrir.setAttribute('aria-expanded', 'false'); abrir.focus(); }
  });
}

// Submenu aberto pelo ponteiro ou pelo foco cobre a página: Escape fecha sem mexer no ponteiro (WCAG 1.4.13).
for (const item of document.querySelectorAll<HTMLElement>('.site-menu li')) {
  if (!item.querySelector('ul')) continue;
  const reabrir = () => { delete item.dataset.fechado; };
  item.addEventListener('mouseleave', reabrir);
  item.addEventListener('focusout', (e) => { if (!item.contains(e.relatedTarget as Node | null)) reabrir(); });
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape' || !item.matches(':hover, :focus-within')) return;
    if (item.querySelector('ul')?.contains(document.activeElement)) item.querySelector('a')?.focus();
    item.dataset.fechado = '';
  });
}

// Vídeo e mapa: o quadro externo só é criado quando a pessoa pede.
document.addEventListener('click', (e) => {
  const v = (e.target as HTMLElement).closest<HTMLElement>('.video-abrir, .mapa-abrir');
  if (!v?.dataset.quadro) return;
  if (v.classList.contains('mapa-abrir') && !v.dataset.liberado) {
    // Conteúdo de terceiros ainda não aceito: abre a escolha em vez do mapa.
    document.querySelector<HTMLButtonElement>('[data-abrir-consentimento]')?.click();
    quemAbriu = v;
    return;
  }
  e.preventDefault();
  const q = document.createElement('iframe');
  q.src = v.dataset.quadro;
  q.title = v.dataset.titulo ?? '';
  q.allow = 'autoplay; fullscreen; picture-in-picture';
  q.allowFullscreen = true;
  q.referrerPolicy = 'strict-origin-when-cross-origin';
  (v.closest('.moldura, .mapa') ?? v).replaceChildren(q);
  q.focus();
});

// Cabeçalho que fica na tela: a página reserva a altura que ele tem de verdade, e o que é aberto por um link ou recebe foco para abaixo dele.
const topo = document.querySelector<HTMLElement>('[data-topo]');
const comoFica = raiz.dataset.cabecalho;
if (topo && comoFica) {
  let largura = 0;
  const medir = () => {
    // Menu aberto no celular: o cabeçalho cresce por cima da página, e não a empurra.
    if (topo.querySelector('[aria-expanded="true"], details[open]')) return;
    // Um cabeçalho que encolhe ao rolar não muda a conta: a página pularia no meio da leitura.
    if (largura === innerWidth && !raiz.hasAttribute('data-no-alto')) return;
    largura = innerWidth;
    raiz.dataset.cabecalho = comoFica;
    const altura = Math.ceil(topo.getBoundingClientRect().height);
    // Se tomaria quase metade da tela, ele rola com a página, como em tela muito baixa.
    if (altura > innerHeight * 0.4) delete raiz.dataset.cabecalho;
    if (['sticky', 'fixed'].includes(getComputedStyle(topo).position)) raiz.style.setProperty('--cabecalho-altura', `${altura}px`);
    else raiz.style.removeProperty('--cabecalho-altura');
  };
  const rolar = () => { raiz.toggleAttribute('data-no-alto', scrollY < 8); };
  rolar();
  medir();
  new ResizeObserver(medir).observe(topo);
  addEventListener('resize', () => { largura = 0; medir(); });
  addEventListener('scroll', rolar, { passive: true });
}

// Barra presa no topo: o que gruda abaixo dela e o que recebe foco param na altura que ela tem de verdade.
const barra = document.querySelector<HTMLElement>('[data-barra]');
if (barra) new ResizeObserver(() => { raiz.style.setProperty('--barra', getComputedStyle(barra).position === 'sticky' ? `${Math.ceil(barra.getBoundingClientRect().height)}px` : '0px'); }).observe(barra);

// Redirecionamento: conta os segundos e vai. Quem quiser ficar aperta o botão. O destino é o que está no link, escrito por quem edita o site.
for (const caixaIr of document.querySelectorAll<HTMLElement>('[data-ir]')) {
  const link = caixaIr.querySelector<HTMLAnchorElement>('[data-ir-destino]');
  const aviso = caixaIr.querySelector<HTMLElement>('[data-ir-aviso]');
  const ficar = caixaIr.querySelector<HTMLButtonElement>('[data-ir-ficar]');
  if (!link) continue;
  const nomes = (caixaIr.dataset.irParametros ?? '').split(',').filter(Boolean);
  const destino = new URL(link.href);
  const busca = new URLSearchParams(location.search);
  // O mapa vem antes: o nome que ele escreve não pode ser tomado por um parâmetro solto da visita.
  for (const [nome, texto] of new URLSearchParams(caixaIr.dataset.irMapa ?? '')) juntar(destino, nome, montar(texto, busca));
  for (const [nome, valor] of busca) {
    if (nomes.includes(nome) || (caixaIr.dataset.irCampanha === '1' && CAMPANHA.test(nome))) juntar(destino, nome, valor);
  }
  if (destino.href !== link.href) link.href = destino.href;
  // Na prévia, quem revisa precisa conseguir ver a página.
  if (caixaIr.dataset.ir === '' || document.querySelector('.previa')) continue;
  let faltam = Number(caixaIr.dataset.ir);
  // Com replace, esta página sai do histórico: o botão de voltar leva a quem mandou a pessoa para cá.
  const ir = () => (caixaIr.dataset.irTroca === '1' ? location.replace(link.href) : location.assign(link.href));
  if (faltam === 0) { ir(); continue; }
  const contar = () => { if (aviso) aviso.textContent = (aviso.dataset.irAviso ?? '').replace('{n}', String(faltam)); };
  contar();
  const relogio = setInterval(() => {
    faltam -= 1;
    if (faltam <= 0) { clearInterval(relogio); ir(); return; }
    // O leitor de tela fala a cada mudança: só o começo e o fim interessam a ele.
    if (aviso) { aviso.setAttribute('aria-live', 'off'); contar(); }
  }, 1000);
  const parar = () => { clearInterval(relogio); if (ficar) ficar.hidden = true; if (aviso) { aviso.setAttribute('aria-live', 'polite'); aviso.textContent = aviso.dataset.irParou ?? ''; } };
  if (ficar) { ficar.hidden = false; ficar.addEventListener('click', () => { parar(); link.focus(); }); }
  // Quem volta com o botão do navegador não pode ser mandado embora de novo.
  addEventListener('pageshow', (e) => { if (e.persisted) parar(); });
}

const descricao = (c: Element): string[] => (c.getAttribute('aria-describedby') ?? '').split(' ').filter(Boolean);

// Formulários: envia sem recarregar e mostra o resultado no lugar. Sem script, o envio comum faz o mesmo.
for (const f of document.querySelectorAll<HTMLFormElement>('form.formulario[data-enviar]')) {
  const inicio = Date.now();
  f.addEventListener('submit', async (e) => {
    e.preventDefault();
    const b = f.querySelector<HTMLButtonElement>('button[type="submit"]');
    const dados = new FormData(f);
    dados.set('_tempo', String(Math.round((Date.now() - inicio) / 1000)));
    if (location.search.length > 1) dados.set('_q', location.search);
    if (b) b.disabled = true;
    try {
      const r = await fetch(f.action, { method: 'POST', body: dados, headers: { Accept: 'application/json' } });
      const d = await r.json() as { ok?: boolean; mensagem?: string; erros?: Record<string, string>; para?: string; estado?: Record<string, string>; link?: { texto: string; url: string } };
      for (const c of f.querySelectorAll('[aria-invalid]')) {
        c.removeAttribute('aria-invalid');
        const dicas = descricao(c).filter((id) => !document.getElementById(id)?.classList.contains('erro'));
        if (dicas.length) c.setAttribute('aria-describedby', dicas.join(' ')); else c.removeAttribute('aria-describedby');
      }
      for (const p of f.querySelectorAll('.erro')) p.remove();
      if (d.ok) {
        document.dispatchEvent(new CustomEvent('agentpress:meta', { detail: { formulario: f.dataset.enviar } }));
        if (d.estado) guardarEstado(d.estado);
        if (d.para) { await esvaziar(); location.assign(d.para); return; }
        const p = document.createElement('p');
        p.className = 'formulario-aviso'; p.tabIndex = -1; p.setAttribute('role', 'status'); p.textContent = d.mensagem ?? '';
        f.replaceWith(p); p.focus();
        return;
      }
      falhou(f.dataset.enviar ?? '');
      // A senha é digitada de novo, como na versão sem script.
      for (const c of f.querySelectorAll<HTMLInputElement>('input[type="password"]')) c.value = '';
      // Cada verificação antirrobô vale para um envio só.
      const robo = f.querySelector<HTMLElement>('.cf-turnstile');
      if (robo) (window as { turnstile?: { reset(e: HTMLElement): void } }).turnstile?.reset(robo);
      let primeiro: HTMLElement | null = null;
      for (const [nome, texto] of Object.entries(d.erros ?? { '': d.mensagem ?? '' })) {
        const c = nome === '' ? null : f.querySelector<HTMLElement>(`[name="${CSS.escape(nome)}"], [data-campo="${CSS.escape(nome)}"] input`);
        const p = document.createElement('small');
        p.className = 'erro'; p.textContent = texto; p.id = 'erro-' + (nome || 'geral');
        if (nome === '' && d.link) {
          const a = document.createElement('a');
          a.textContent = d.link.texto; a.href = d.link.url;
          p.append(' ', a);
        }
        if (c) { c.setAttribute('aria-invalid', 'true'); c.setAttribute('aria-describedby', [p.id, ...descricao(c)].join(' ')); (c.closest('.campo, fieldset') ?? c).append(p); primeiro ??= c; } else { p.setAttribute('role', 'alert'); f.append(p); }
      }
      primeiro?.focus();
    } catch { falhou(f.dataset.enviar ?? ''); await esvaziar(); f.submit(); } finally { if (b) b.disabled = false; }
  });
}

// Máscara: escreve os separadores enquanto a pessoa digita. O servidor aceita com ou sem eles.
function mascarar(mascara: string, valor: string): string {
  const letras = [...valor.replace(/[^\p{L}\p{N}]+/gu, '')];
  const vagas = (m: string) => m.replace(/[^0A*]/g, '').length;
  const opcoes = mascara.split('|');
  const m = opcoes.find((o) => vagas(o) >= letras.length) ?? opcoes[opcoes.length - 1];
  let saida = '';
  for (const c of m) {
    if (letras.length === 0) break;
    if (!/[0A*]/.test(c)) { saida += c; continue; }
    const serve = c === '0' ? /[0-9]/ : c === 'A' ? /\p{L}/u : /./u;
    while (letras.length > 0 && !serve.test(letras[0])) letras.shift();
    saida += letras.shift() ?? '';
  }
  return saida;
}
for (const c of document.querySelectorAll<HTMLInputElement>('input[data-mascara]')) {
  c.addEventListener('input', (e) => {
    // Ao apagar ou corrigir no meio, o cursor não pode pular: a máscara volta quando a pessoa sai do campo.
    if ((e as InputEvent).inputType?.startsWith('delete') || c.selectionStart !== c.value.length) return;
    c.value = mascarar(c.dataset.mascara ?? '', c.value);
  });
  c.addEventListener('change', () => { c.value = mascarar(c.dataset.mascara ?? '', c.value); });
}

// O texto de erro do próprio site no lugar do texto do navegador.
for (const c of document.querySelectorAll<HTMLInputElement | HTMLTextAreaElement>('[data-erro]')) {
  c.addEventListener('invalid', () => { if (!c.validity.valueMissing) c.setCustomValidity(c.dataset.erro ?? ''); });
  c.addEventListener('input', () => c.setCustomValidity(''));
}

for (const b of document.querySelectorAll<HTMLButtonElement>('[data-mostrar]')) {
  const c = document.getElementById(b.dataset.mostrar ?? '') as HTMLInputElement | null;
  if (!c) continue;
  const mostrar = b.textContent ?? '';
  const trocar = (visivel: boolean) => { c.type = visivel ? 'text' : 'password'; b.textContent = visivel ? b.dataset.ocultar ?? '' : mostrar; };
  b.hidden = false;
  b.addEventListener('click', () => trocar(c.type === 'password'));
  // Enviar com a senha à vista a deixaria nas sugestões de preenchimento do navegador.
  c.form?.addEventListener('submit', () => trocar(false));
}

// Sem rodapé não há o botão que reabre a escolha: o mapa bloqueado abre o aviso direto.
if (caixa && !document.querySelector('.site-rodape, footer')) {
  document.addEventListener('click', (e) => {
    const v = (e.target as HTMLElement).closest<HTMLElement>('.mapa-abrir');
    if (!v || v.dataset.liberado || document.querySelector('[data-abrir-consentimento]')) return;
    mostrarAviso(true);
    caixa.querySelector<HTMLElement>('h2')?.focus();
  });
}

// Até a 0.9.5 o endereço oficial era o sem barra, e o navegador de quem já visitou o site guarda para sempre o redirecionamento de lá para cá.
// Pedir o endereço oficial de novo, sem usar o que está guardado, troca a resposta antiga pela página.
const oficial = document.querySelector<HTMLLinkElement>('link[rel="canonical"]')?.href;
if (oficial === `${location.origin}${location.pathname}/`) {
  void fetch(oficial + location.search, { cache: 'reload' }).then((r) => { if (r.ok && !r.redirected) history.replaceState(history.state, '', oficial + location.search + location.hash); }, () => {});
}
