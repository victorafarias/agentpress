// O que a visita traz e pode seguir viagem: parâmetros do endereço, cookies de atribuição e o que um formulário deixou para a página seguinte.

export const CAMPANHA = /^(utm_[a-z_]+|gclid|fbclid|ttclid|msclkid|gbraid|wbraid|ref)$/;
const ESPACO = /\{([A-Za-z_][A-Za-z0-9_.-]{0,59})\}/g;
const ESTADO = 'ap_estado';
const VALE = 30 * 60 * 1000;

/** Atribuição é marketing: com o aviso de cookies ligado, só depois do aceite dessa categoria. Na prévia, nunca. */
export function podeAtribuir(): boolean {
  if (document.querySelector('.previa')) return false;
  const caixa = document.querySelector<HTMLElement>('[data-consentimento-caixa]');
  if (!caixa) return true;
  const [versao, , , marketing] = lerCookie('ap_consent').split('.');
  return versao === (caixa.dataset.versao ?? '') && marketing === '1';
}

export function lerCookie(nome: string): string {
  const c = document.cookie.split('; ').find((v) => v.startsWith(nome + '='))?.slice(nome.length + 1) ?? '';
  try { return decodeURIComponent(c); } catch { return c; }
}

/** Escreve um texto como "oppref={oppref}" com os valores da visita. Faltou um, não há texto: metade de um valor enganaria o destino. */
export function montar(texto: string, busca: URLSearchParams): string {
  let falta = false;
  const saida = texto.replace(ESPACO, (_, nome: string) => {
    const v = (busca.get(nome) ?? '').slice(0, 500);
    if (v === '') falta = true;
    return v;
  });
  return falta ? '' : saida;
}

/** Junta um parâmetro. O que o destino já define não é trocado por quem mandou o link. */
export function juntar(destino: URL, nome: string, valor: string): void {
  if (valor !== '' && !destino.searchParams.has(nome)) destino.searchParams.append(nome, valor);
}

/** O que um formulário deste site deixou para esta aba, por meia hora. */
export function lerEstado(): Record<string, string> {
  try {
    const e = JSON.parse(sessionStorage.getItem(ESTADO) ?? '{}') as { ate?: number; valores?: Record<string, unknown> };
    if ((e.ate ?? 0) < Date.now()) { sessionStorage.removeItem(ESTADO); return {}; }
    return Object.fromEntries(Object.entries(e.valores ?? {}).filter((v): v is [string, string] => typeof v[1] === 'string'));
  } catch { return {}; }
}

export function guardarEstado(valores: Record<string, string>): void {
  try { sessionStorage.setItem(ESTADO, JSON.stringify({ ate: Date.now() + VALE, valores })); } catch { /* sem espaço ou bloqueado: a página seguinte mostra o texto padrão */ }
}
