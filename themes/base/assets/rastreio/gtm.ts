// Contêiner do Google Tag Manager, em modo restrito. HTML e JavaScript escritos dentro dele não rodam: a política de conteúdo da página já os barra,
// e a lista abaixo faz o próprio Tag Manager nem tentar. O que ele carrega de fora só passa se o endereço foi declarado na configuração.
import { carregar, item, registrar, texto } from './comum';
import { fila } from './consentimento';

/**
 * Bloquear uma classe bloqueia junto os modelos da galeria, a menos que "sandboxedScripts" esteja na lista do que pode. E, com essa lista,
 * o que não está nela não roda: por isso ela traz todas as classes, menos customScripts, e os itens que o Google não pôs em classe nenhuma.
 * https://developers.google.com/tag-platform/tag-manager/restrict
 */
const PODE = ['google', 'nonGoogleScripts', 'nonGoogleIframes', 'nonGooglePixels', 'customPixels', 'sandboxedScripts', 'flc', 'fls', 'fsl', 'lcl'];
const NAO_PODE = ['customScripts'];

const id = texto(item?.config.container_id);

if (item && id !== '') {
  if (!document.querySelector('script[data-ap-gtm]')) {
    fila.push({ 'gtm.allowlist': PODE, 'gtm.blocklist': NAO_PODE });
    fila.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
  }
  // Dois itens podem dividir um contêiner, cada um com os próprios eventos: ele carrega uma vez só.
  if (!document.querySelector(`script[data-ap-gtm="${CSS.escape(id)}"]`)) carregar('https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent(id), { 'data-ap-gtm': id });
  // Dentro do contêiner, cada um destes é um acionador de evento personalizado.
  registrar((nome, params) => { fila.push({ ...params, event: nome }); });
}
