// A fila do Google e o Consent Mode. A tag do Google e o Tag Manager usam a mesma, e qualquer um dos dois pode chegar primeiro.
import { aceite, type Aceite } from './comum';

type Janela = { dataLayer?: unknown[]; gtag?: (...a: unknown[]) => void };

const w = window as unknown as Janela;

/** O que o Google pode fazer com cada dado, conforme o que a pessoa aceitou. */
const permissoes = (a: Aceite) => {
  const pode = (sim: boolean) => (sim ? 'granted' : 'denied');
  const anuncio = pode(a.marketing);
  const permissao = { ad_storage: anuncio, ad_user_data: anuncio, ad_personalization: anuncio, analytics_storage: pode(a.estatisticas) };
  // Sem a categoria no aviso, ninguém respondeu por ela, e o Google não recebe uma recusa que não houve.
  return a.preferencias === undefined ? permissao : { ...permissao, functionality_storage: pode(a.preferencias), personalization_storage: pode(a.preferencias) };
};

export const fila = (w.dataLayer ??= []);

if (!w.gtag) {
  // O Google só reconhece o objeto "arguments", e não uma lista.
  w.gtag = function () { fila.push(arguments); };
  w.gtag('consent', 'default', permissoes(aceite));
  document.addEventListener('agentpress:consentimento', (e) => w.gtag?.('consent', 'update', permissoes((e as CustomEvent<Aceite>).detail)));
}
export const gtag = w.gtag;
