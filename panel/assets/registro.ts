// Registro: tráfego e mudanças dos agentes no mesmo eixo de tempo.
// Portado do protótipo em docs/design/design-system.html. Dados em <script type="application/json">.

type Mudanca = { dia: number; trilha: 0 | 1 | 2; hora: string; nome: string; por: string; texto: string; desfeita: boolean; link: string };
type Dados = {
  idioma: string; dias: string[]; atual: number[]; antes: number[]; mudancas: Mudanca[]; trilhas: string[];
  textos: { unidade: string; anterior: string; antes7: string; depois7: string; porDia: string; comparacao: string; falta7: string; desfeita: string; ver: string; vizinhas: string };
};

const LARGURA_DA_MARCA = 26;
const NS = 'http://www.w3.org/2000/svg';
const FORMAS: [string, Record<string, string>][] = [
  ['rect', { x: '2.5', y: '2.5', width: '9', height: '9' }],
  ['circle', { cx: '7', cy: '7', r: '4.8' }],
  ['path', { d: 'M7 1.8l5.4 9.8H1.6z', 'stroke-linejoin': 'round' }],
];

function svg(tag: string, attrs: Record<string, string | number>, texto?: string): SVGElement {
  const e = document.createElementNS(NS, tag);
  for (const [k, v] of Object.entries(attrs)) e.setAttribute(k, String(v));
  if (texto !== undefined) e.textContent = texto;
  return e;
}

function html(tag: string, texto: string): HTMLElement {
  const e = document.createElement(tag);
  e.textContent = texto;
  return e;
}

/** Teto do eixo em número redondo, com quatro divisões. */
export function teto(maior: number): number {
  if (maior <= 4) return 4;
  const p = 10 ** Math.floor(Math.log10(maior));
  for (const m of [1, 1.2, 1.6, 2, 2.4, 3.2, 4, 6, 8, 10]) if (m * p >= maior && (m * p) % 4 === 0) return m * p;
  return 10 * p;
}

export function iniciarRegistro(): void {
  const plot = document.getElementById('plot');
  const fonte = document.getElementById('registro-dados');
  if (!plot || !fonte?.textContent) return;
  const d = JSON.parse(fonte.textContent) as Dados;
  const n = d.atual.length;
  const fmt = (v: number) => v.toLocaleString(d.idioma);
  const A = 190, TR = 30, EIXO = 26, ESQ = 74, DIR = 14, TOPO = 8;
  const MAX = teto(Math.max(...d.atual, ...d.antes, 1));
  let sel = d.mudancas.length - 1, foco = -1, larg = 0;
  const x = (i: number) => ESQ + i * (larg - ESQ - DIR) / Math.max(1, n - 1);
  const y = (v: number) => TOPO + A - v / MAX * A;
  const yT = (t: number) => TOPO + A + 14 + TR * t + TR / 2;
  const H = TOPO + A + 14 + TR * 3 + EIXO;
  const dica = html('div', ''); dica.className = 'dica';
  let mira: SVGElement;
  let grupos: number[][] = [];

  // Em tela estreita, dias vizinhos ficam mais perto do que um dedo distingue: viram uma marca só,
  // e o detalhe lista as mudanças que ela reúne.
  function agrupar(): number[][] {
    const g: number[][] = [];
    for (let t = 0; t < 3; t++) {
      let inicio = -Infinity;
      d.mudancas.forEach((m, k) => {
        if (m.trilha !== t) return;
        if (x(m.dia) - inicio >= LARGURA_DA_MARCA) { g.push([k]); inicio = x(m.dia); } else g[g.length - 1].push(k);
      });
    }
    return g;
  }

  function escolher(k: number): void { sel = k; desenha(); detalhe(); }

  function linha(a: number[]): string { return a.map((v, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)} ${y(v).toFixed(1)}`).join(''); }

  // O último dia ainda não terminou: o trecho até ele é tracejado.
  function hoje(): string { return n < 2 ? '' : `M${x(n - 2).toFixed(1)} ${y(d.atual[n - 2]).toFixed(1)}L${x(n - 1).toFixed(1)} ${y(d.atual[n - 1]).toFixed(1)}`; }

  function desenha(): void {
    if (!plot) return;
    larg = plot.clientWidth;
    const ativo = (document.activeElement as HTMLElement | null)?.dataset?.ev;
    const s = svg('svg', { class: 'tela', height: H, viewBox: `0 0 ${larg} ${H}`, 'aria-hidden': 'true' });
    for (let q = 0; q < 4; q++) {
      const v = MAX / 4 * q;
      s.append(svg('line', { class: 'grade', x1: ESQ, x2: larg - DIR, y1: y(v), y2: y(v) }), svg('text', { x: ESQ - 10, y: y(v) + 4, 'text-anchor': 'end' }, fmt(v)));
    }
    const passo = Math.max(1, Math.round(n / (larg < 480 ? 3 : 5)));
    for (let i = 0; i < n; i += passo) {
      s.append(svg('line', { class: 'grade', x1: x(i), x2: x(i), y1: TOPO, y2: H - EIXO }), svg('text', { x: x(i), y: H - 6, 'text-anchor': i ? (i > n - 2 ? 'end' : 'middle') : 'start' }, d.dias[i]));
    }
    d.trilhas.forEach((t, k) => s.append(svg('line', { class: 'trilho', x1: ESQ, x2: larg - DIR, y1: yT(k), y2: yT(k) }), svg('text', { class: 'trilha-nome', x: 0, y: yT(k) + 4 }, t)));
    const e = d.mudancas[sel];
    if (e) s.append(svg('line', { class: 'liga', x1: x(e.dia), x2: x(e.dia), y1: y(d.atual[e.dia]), y2: yT(e.trilha) }));
    s.append(svg('path', { class: 'traco antes', d: linha(d.antes) }), svg('path', { class: 'traco', d: linha(d.atual.slice(0, -1)) }), svg('path', { class: 'traco hoje', d: hoje() }));
    if (e) s.append(svg('circle', { class: 'ponto', cx: x(e.dia), cy: y(d.atual[e.dia]), r: 5 }));
    mira = svg('g', { visibility: 'hidden' });
    mira.append(svg('line', { class: 'mira-l', y1: TOPO, y2: H - EIXO }), svg('circle', { class: 'ponto', r: 5 }));
    s.append(mira);
    plot.replaceChildren(s, dica);
    grupos = agrupar();
    grupos.forEach((g, ig) => {
      const dentro = g.includes(sel), k = dentro ? sel : g[0], m = d.mudancas[k];
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'marca'; b.dataset.ev = String(ig); b.dataset.desfeita = m.desfeita ? '1' : '0';
      b.setAttribute('aria-pressed', String(dentro));
      const outras = g.length > 1 ? `. ${d.textos.vizinhas.replace('{n}', String(g.length))}` : '';
      b.setAttribute('aria-label', `${d.dias[m.dia]}, ${d.trilhas[m.trilha]}: ${m.nome}${m.desfeita ? ', ' + d.textos.desfeita : ''}${outras}`);
      // Em porcentagem: se a tela encolhe, a marca acompanha antes mesmo de o gráfico ser refeito, e a página não rola para o lado.
      b.style.left = `${x(d.mudancas[g[0]].dia) / larg * 100}%`; b.style.top = `${yT(m.trilha)}px`;
      const ic = svg('svg', { viewBox: '0 0 14 14', 'aria-hidden': 'true' });
      ic.append(svg(...FORMAS[m.trilha]));
      b.append(ic);
      if (g.length > 1) b.append(html('span', String(g.length)));
      b.addEventListener('click', () => escolher(k));
      plot.append(b);
    });
    if (ativo !== undefined) plot.querySelector<HTMLElement>(`[data-ev="${ativo}"]`)?.focus();
  }

  function apontar(i: number): void {
    foco = i;
    if (i < 0) { mira.setAttribute('visibility', 'hidden'); dica.style.visibility = 'hidden'; return; }
    mira.setAttribute('visibility', 'visible');
    const [l, c] = [mira.children[0], mira.children[1]];
    l.setAttribute('x1', String(x(i))); l.setAttribute('x2', String(x(i)));
    c.setAttribute('cx', String(x(i))); c.setAttribute('cy', String(y(d.atual[i])));
    dica.replaceChildren(html('b', d.dias[i]), html('span', `${fmt(d.atual[i])} ${d.textos.unidade}`), html('span', `${fmt(d.antes[i] ?? 0)} ${d.textos.anterior}`),
      ...d.mudancas.filter((m) => m.dia === i).map((m) => html('span', m.nome)));
    let esq = x(i) + 14;
    if (esq + 190 > larg) esq = x(i) - 204;
    dica.style.left = `${Math.max(0, esq)}px`; dica.style.top = '8px'; dica.style.visibility = 'visible';
  }

  function detalhe(): void {
    const caixa = document.getElementById('detalhe');
    const e = d.mudancas[sel];
    if (!caixa || !e) return;
    const media = (a: number[]) => Math.round(a.reduce((m, v) => m + v, 0) / a.length);
    const a = d.atual.slice(Math.max(0, e.dia - 7), e.dia), p = d.atual.slice(e.dia + 1, Math.min(e.dia + 8, n - 1));
    const texto = document.createElement('div');
    texto.append(html('h3', e.nome));
    if (e.texto) texto.append(html('p', e.texto));
    const link = document.createElement('a');
    link.href = e.link; link.textContent = d.textos.ver;
    const quando = html('p', `${d.dias[e.dia]}, ${e.hora}, ${e.por}. `);
    quando.append(link);
    texto.append(quando);
    const g = grupos.find((v) => v.includes(sel)) ?? [];
    if (g.length > 1) {
      const lista = document.createElement('ul'); lista.className = 'vizinhas';
      lista.setAttribute('aria-label', d.textos.vizinhas.replace('{n}', String(g.length)));
      for (const k of g) {
        const b = document.createElement('button');
        b.type = 'button'; b.textContent = `${d.dias[d.mudancas[k].dia]}: ${d.mudancas[k].nome}`;
        b.setAttribute('aria-pressed', String(k === sel));
        b.addEventListener('click', () => { escolher(k); caixa.querySelector<HTMLElement>('.vizinhas [aria-pressed="true"]')?.focus(); });
        const li = document.createElement('li'); li.append(b); lista.append(li);
      }
      texto.append(lista);
    }
    const dl = document.createElement('dl'); dl.className = 'comparo';
    const par = (t: string, v: string) => { const g = document.createElement('div'); g.append(html('dt', t), html('dd', v)); dl.append(g); };
    if (a.length === 7 && p.length === 7) { par(d.textos.antes7, `${fmt(media(a))} ${d.textos.porDia}`); par(d.textos.depois7, `${fmt(media(p))} ${d.textos.porDia}`); } else par(d.textos.comparacao, d.textos.falta7);
    caixa.replaceChildren(texto, dl);
  }

  plot.addEventListener('pointermove', (e) => {
    const px = e.clientX - plot.getBoundingClientRect().left;
    apontar(px < ESQ - 8 ? -1 : Math.max(0, Math.min(n - 1, Math.round((px - ESQ) / (larg - ESQ - DIR) * (n - 1)))));
  });
  plot.addEventListener('pointerleave', () => apontar(-1));
  plot.addEventListener('blur', () => apontar(-1));
  plot.addEventListener('keydown', (e) => {
    if (e.target !== plot || (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight')) return;
    e.preventDefault();
    apontar(Math.max(0, Math.min(n - 1, foco < 0 ? n - 1 : foco + (e.key === 'ArrowRight' ? 1 : -1))));
    // A caixa ao lado da linha só serve a quem enxerga. Com o ponteiro, ler cada dia seria ruído.
    const falado = document.getElementById('plot-dia');
    if (falado) falado.textContent = [...dica.children].map((c) => c.textContent).join(', ');
  });
  desenha(); detalhe();
  new ResizeObserver(() => { if (plot.clientWidth !== larg) { desenha(); detalhe(); } }).observe(plot);
  document.fonts?.ready.then(desenha);
}
