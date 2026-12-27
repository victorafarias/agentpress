// Google Tag e Google Ads. Um carregador só atende às duas contas, e cada uma recebe a própria configuração.
import { carregar, item, itens, registrar, texto, type Valores } from './comum';
import { gtag } from './consentimento';

const id = texto(item?.config.measurement_id);

if (item && id !== '') {
  // A marca é nossa: um contêiner do Tag Manager também pode trazer um carregador, para outra conta.
  let carregador = document.querySelector<HTMLScriptElement>('script[data-ap-gtag]');
  if (!carregador) {
    gtag('js', new Date());
    carregador = carregar('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id), { 'data-ap-gtag': '' });
  }
  // A ligação entre domínios é uma só para a página toda, e o Google a lê no "config": vão juntos os domínios de todas as contas que a pessoa aceitou.
  const aceitos = itens.filter((i) => document.querySelector(`template[data-item="${CSS.escape(i.id)}"][data-carregado]`));
  const domains = [...new Set(aceitos.flatMap((i) => (i.config.linker_domains as string[] | undefined) ?? []))];
  if (domains.length > 0 && carregador.dataset.dominios !== domains.join(' ')) {
    carregador.dataset.dominios = domains.join(' ');
    gtag('set', 'linker', { domains });
  }
  gtag('config', id, (item.config.params as Valores | undefined) ?? {});
  registrar((nome, params) => gtag('event', nome, { send_to: id, ...params }));
}
