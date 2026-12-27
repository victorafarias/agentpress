// Google Tag e Google Ads. Um carregador só atende às duas contas, e cada uma recebe a própria configuração.
import { aceite, carregar, item, texto, type Aceite, type Valores } from './comum';

type Janela = { dataLayer?: unknown[]; gtag?: (...a: unknown[]) => void };

const w = window as unknown as Janela;
const id = texto(item?.config.measurement_id);
/** O que o Google pode fazer com cada dado, conforme o que a pessoa aceitou. */
const permissoes = (a: Aceite) => {
  const anuncio = a.marketing ? 'granted' : 'denied';
  return { ad_storage: anuncio, ad_user_data: anuncio, ad_personalization: anuncio, analytics_storage: a.estatisticas ? 'granted' : 'denied' };
};

if (item && id !== '') {
  if (!w.gtag) {
    const fila = (w.dataLayer ??= []);
    // O Google só reconhece o objeto "arguments", e não uma lista.
    w.gtag = function () { fila.push(arguments); };
    w.gtag('consent', 'default', permissoes(aceite));
    w.gtag('js', new Date());
    document.addEventListener('agentpress:consentimento', (e) => w.gtag?.('consent', 'update', permissoes((e as CustomEvent<Aceite>).detail)));
    carregar('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id));
  }
  w.gtag('config', id, (item.config.params as Valores | undefined) ?? {});
  for (const e of item.events) w.gtag('event', e.name, { send_to: id, ...e.params });
}
