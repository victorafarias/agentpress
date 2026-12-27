// Google Tag e Google Ads. Um carregador só atende às duas contas, e cada uma recebe a própria configuração.
import { carregar, item, texto, type Valores } from './comum';
import { gtag } from './consentimento';

const id = texto(item?.config.measurement_id);

if (item && id !== '') {
  // A marca é nossa: um contêiner do Tag Manager também pode trazer um carregador, para outra conta.
  if (!document.querySelector('script[data-ap-gtag]')) {
    gtag('js', new Date());
    carregar('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id), { 'data-ap-gtag': '' });
  }
  gtag('config', id, (item.config.params as Valores | undefined) ?? {});
  for (const e of item.events) gtag('event', e.name, { send_to: id, ...e.params });
}
