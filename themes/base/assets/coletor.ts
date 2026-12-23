// Coletor de indicadores. Só conta o que a pessoa permitiu: sem aceite, no máximo avisa que uma página foi vista.
// Sem dependências, sem cookie próprio (quem grava é o servidor) e sem atrapalhar a página: tudo vai por sendBeacon.

type Escolha = { estatisticas: boolean };

((): void => {
  const eu = document.currentScript as HTMLScriptElement | null;
  const nav = navigator;
  if (!eu || nav.webdriver) return;
  const base = eu.dataset.base ?? '';
  const versao = eu.dataset.versao ?? '';
  const faltou = eu.dataset.tipo === 'nao-encontrada';
  let contou = false, aceitou = false, atencao = 0, desde = 0, medido = false;
  const medidas: Record<string, number> = {};
  let maiorToque = 0, pulo = 0, janela = 0, inicioJanela = 0, ultimoPulo = 0;

  const caminho = () => location.pathname.slice(base.length) || '/';
  const enviar = (d: object) => { nav.sendBeacon(base + '/_ap/coletar', JSON.stringify(d)); };

  function escolha(): Escolha | null {
    const c = document.cookie.match(/(?:^|; )ap_consent=([^;]*)/);
    const p = c ? decodeURIComponent(c[1]).split('.') : [];
    return versao && p[0] === versao ? { estatisticas: p[2] === '1' } : null;
  }

  function vista(): void {
    if (contou) return;
    contou = true;
    if (!aceitou) { if (!faltou) enviar({ k: 'anon', p: caminho() }); return; }
    const q = new URLSearchParams(location.search), u: Record<string, string> = {};
    for (const [k, n] of [['s', 'utm_source'], ['m', 'utm_medium'], ['c', 'utm_campaign']]) { const v = q.get(n); if (v) u[k] = v.slice(0, 120); }
    for (const n of ['gclid', 'gbraid', 'wbraid', 'msclkid', 'ttclid']) if (q.has(n)) { u.k = n; break; }
    enviar({ k: 'view', p: caminho(), r: document.referrer.split('?')[0].slice(0, 300), l: nav.language, u });
    desde = document.hidden ? 0 : performance.now();
  }

  function decidiu(c: Escolha | null): void {
    if (!c) return;
    aceitou = c.estatisticas;
    vista();
  }

  function saiu(): void {
    // Foi embora sem decidir: conta só a página vista.
    if (!contou) { vista(); return; }
    if (!aceitou || faltou) return;
    const e = Math.round(atencao + (desde ? performance.now() - desde : 0));
    atencao = 0; desde = 0;
    let m: Record<string, number> | undefined;
    if (!medido && medidas.ttfb !== undefined) {
      medido = true;
      m = { ...medidas, cls: Math.round(pulo * 1e4) / 1e4 };
      if (maiorToque) m.inp = maiorToque;
    }
    if (e > 0 || m) enviar({ k: 'leave', p: caminho(), e, m });
  }

  function observar(tipo: string, fn: (e: PerformanceEntry) => void, extra?: object): void {
    try { new PerformanceObserver((l) => l.getEntries().forEach(fn)).observe({ type: tipo, buffered: true, ...extra }); } catch { /* navegador não mede isso */ }
  }

  function medir(): void {
    const n = performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming & { activationStart?: number } | undefined;
    const zero = n?.activationStart ?? 0;
    if (n && n.responseStart > 0) medidas.ttfb = Math.round(Math.max(0, n.responseStart - zero));
    let parou = false;
    observar('largest-contentful-paint', (e) => { if (!parou && !document.hidden) medidas.lcp = Math.round(Math.max(0, e.startTime - zero)); });
    for (const t of ['keydown', 'pointerdown']) addEventListener(t, () => { parou = true; }, { once: true, capture: true });
    observar('event', (e) => { if ((e as PerformanceEntry & { interactionId?: number }).interactionId) maiorToque = Math.max(maiorToque, Math.round(e.duration)); }, { durationThreshold: 40 });
    observar('layout-shift', (x) => {
      const e = x as PerformanceEntry & { value: number; hadRecentInput: boolean };
      if (e.hadRecentInput) return;
      // Soma por janelas de até 5 s, com menos de 1 s entre um pulo e outro; vale a pior.
      if (e.startTime - ultimoPulo > 1000 || e.startTime - inicioJanela > 5000) { janela = 0; inicioJanela = e.startTime; }
      janela += e.value; ultimoPulo = e.startTime; pulo = Math.max(pulo, janela);
    });
  }

  function comecar(): void {
    medir();
    decidiu(escolha());
    document.addEventListener('agentpress:consentimento', (e) => { decidiu(escolha() ?? (e as CustomEvent<Escolha>).detail); });
    document.addEventListener('visibilitychange', () => { if (document.hidden) saiu(); else if (aceitou) desde = performance.now(); });
    addEventListener('pagehide', saiu);
    // Voltou pelo botão do navegador, com a página guardada na memória: é outra página vista.
    addEventListener('pageshow', (e) => { if (e.persisted) { contou = false; decidiu(escolha()); } });
    document.addEventListener('click', (e) => {
      const a = (e.target as Element).closest?.('a[href]') as HTMLAnchorElement | null;
      if (!a || !aceitou) return;
      const fora = /^(tel|mailto|sms):/.test(a.protocol) || a.origin !== location.origin;
      const arquivo = a.pathname.startsWith(base + '/media/');
      if (fora || arquivo) enviar({ k: 'click', p: caminho(), h: fora ? a.href.split(/[?#]/)[0].slice(0, 200) : a.pathname.slice(base.length) });
    }, true);
    // Plugins e componentes avisam assim: document.dispatchEvent(new CustomEvent('agentpress:evento', { detail: { nome: 'simulou', valor: 10 } }))
    document.addEventListener('agentpress:evento', (e) => {
      const d = (e as CustomEvent<{ nome?: string; valor?: number }>).detail;
      if (aceitou && d?.nome) enviar({ k: 'event', p: caminho(), n: d.nome, v: d.valor });
    });
  }

  if ((document as Document & { prerendering?: boolean }).prerendering) document.addEventListener('prerenderingchange', comecar, { once: true });
  else comecar();
})();
