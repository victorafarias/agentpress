// TikTok Pixel: a fila oficial, que guarda as chamadas até o script do TikTok chegar.
import { carregar, item, itens, registrar, texto } from './comum';

type Fila = unknown[] & Record<string, unknown> & {
  methods: string[]; _i: Record<string, Fila>; _t: Record<string, number>; _o: Record<string, object>; _u?: string;
  instance(id: string): Fila; load(id: string, opcoes?: object): void; page(v?: object): void; track(nome: string, valores?: object): void;
};
type Janela = { ttq?: Fila; TiktokAnalyticsObject?: string };

const w = window as unknown as Janela;
const id = texto(item?.config.pixel_id);
const ORIGEM = 'https://analytics.tiktok.com/i18n/pixel/events.js';
const METODOS = ['page', 'track', 'identify', 'instances', 'debug', 'on', 'off', 'once', 'ready', 'alias', 'group', 'enableCookie', 'disableCookie', 'holdConsent', 'revokeConsent', 'grantConsent'];

function criar(): Fila {
  const guardar = (fila: Fila, nome: string) => { (fila as Record<string, unknown>)[nome] = (...a: unknown[]) => { fila.push([nome, ...a]); }; };
  const q = [] as unknown as Fila;
  q.methods = METODOS;
  for (const m of METODOS) guardar(q, m);
  q.instance = (conta) => {
    const fila = q._i?.[conta] ?? ([] as unknown as Fila);
    for (const m of METODOS) guardar(fila, m);
    return fila;
  };
  q.load = (conta, opcoes) => {
    (q._i ??= {})[conta] = [] as unknown as Fila;
    q._i[conta]._u = ORIGEM;
    (q._t ??= {})[conta] = Date.now();
    (q._o ??= {})[conta] = opcoes ?? {};
    carregar(`${ORIGEM}?sdkid=${encodeURIComponent(conta)}&lib=ttq`);
  };
  return q;
}

if (item && id !== '') {
  const primeiro = !w.ttq;
  const ttq = (w.ttq ??= criar());
  w.TiktokAnalyticsObject ??= 'ttq';
  ttq.load(id);
  // A partir do segundo pixel, cada um fala só pela própria conta.
  const conta = primeiro ? ttq : ttq.instance(id);
  conta.page();
  // Um evento pode vir muito depois, com todos os pixels no ar: aí a fila comum falaria por todos eles.
  const sozinho = itens.filter((i) => i.provider === 'tiktok_pixel').length === 1;
  registrar((nome, params) => { const t = w.ttq ?? ttq; (sozinho ? t : t.instance(id)).track(nome, params); });
}
