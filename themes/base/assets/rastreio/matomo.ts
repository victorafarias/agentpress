// Matomo: a fila _paq, lida pelo matomo.js do servidor de quem cuida do site.
import { carregar, item, texto, type Valores } from './comum';

const w = window as unknown as { _paq?: unknown[][] };
const url = texto(item?.config.url);

if (item && url !== '') {
  const fila = (w._paq ??= []);
  fila.push(['setTrackerUrl', url + 'matomo.php'], ['setSiteId', texto(item.config.site_id)], ['trackPageView'], ['enableLinkTracking']);
  for (const e of item.events) {
    const p = e.params as Valores;
    // Um evento do Matomo tem categoria, ação, nome e valor, nesta ordem.
    fila.push(['trackEvent', texto(p.category) || 'site', e.name, ...(p.name === undefined && p.value === undefined ? [] : [p.name ?? '', p.value])]);
  }
  carregar(texto(item.config.script_url));
}
