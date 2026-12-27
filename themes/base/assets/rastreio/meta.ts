// Meta Pixel: a fila oficial, que guarda as chamadas até o script da Meta chegar.
import { carregar, item, itens, texto } from './comum';

type Fila = ((...a: unknown[]) => void) & { callMethod?: (...a: unknown[]) => void; queue: unknown[]; push: unknown; loaded: boolean; version: string };
type Janela = { fbq?: Fila; _fbq?: Fila };

const w = window as unknown as Janela;
const id = texto(item?.config.pixel_id);
/** Os eventos que a Meta já conhece. Qualquer outro nome vai como personalizado. */
const PADRAO = ['AddPaymentInfo', 'AddToCart', 'AddToWishlist', 'CompleteRegistration', 'Contact', 'CustomizeProduct', 'Donate', 'FindLocation', 'InitiateCheckout', 'Lead', 'PageView', 'Purchase', 'Schedule', 'Search', 'StartTrial', 'SubmitApplication', 'Subscribe', 'ViewContent'];

if (item && id !== '') {
  if (!w.fbq) {
    const f = function () {
      if (f.callMethod) f.callMethod.apply(f, arguments as unknown as unknown[]); else f.queue.push(arguments);
    } as Fila;
    f.push = f;
    f.loaded = true;
    f.version = '2.0';
    f.queue = [];
    w.fbq = f;
    w._fbq ??= f;
    carregar('https://connect.facebook.net/en_US/fbevents.js');
  }
  const fbq = w.fbq;
  fbq('init', id);
  // Com dois pixels na página, "track" contaria nos dois: cada um recebe só o que é dele.
  const sozinho = itens.filter((i) => i.provider === 'meta_pixel').length === 1;
  const contar = (nome: string, valores: object) => {
    const conhecido = PADRAO.includes(nome);
    if (sozinho) fbq(conhecido ? 'track' : 'trackCustom', nome, valores); else fbq(conhecido ? 'trackSingle' : 'trackSingleCustom', id, nome, valores);
  };
  contar('PageView', {});
  for (const e of item.events) contar(e.name, e.params);
}
