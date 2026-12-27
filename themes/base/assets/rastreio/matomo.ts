// Matomo: a fila _paq, lida pelo matomo.js do servidor de quem cuida do site.
import { carregar, item, registrar, texto } from './comum';

const w = window as unknown as { _paq?: unknown[][] };
const url = texto(item?.config.url);

if (item && url !== '') {
  const fila = (w._paq ??= []);
  fila.push(['setTrackerUrl', url + 'matomo.php'], ['setSiteId', texto(item.config.site_id)], ['trackPageView'], ['enableLinkTracking']);
  // Um evento do Matomo tem categoria, ação, nome e valor, nesta ordem. A fila é lida de novo a cada um: o script dele troca a lista por um objeto.
  registrar((nome, p) => { w._paq?.push(['trackEvent', texto(p.category) || 'site', nome, ...(p.name === undefined && p.value === undefined ? [] : [p.name ?? '', p.value])]); });
  carregar(texto(item.config.script_url));
}
