// Serviço que o sistema não conhece: carrega o script dele com os atributos pedidos e avisa a página, sem executar nada escrito na configuração.
// Quem escuta: document.addEventListener('agentpress:tracking-loaded', (e) => e.detail.id) e 'agentpress:tracking-event', com name e params.
import { carregar, desistir, item, registrar, texto } from './comum';

const src = texto(item?.config.script_url);
if (item && src !== '') {
  const { id, config } = item;
  const avisar = (nome: string, detail: object) => document.dispatchEvent(new CustomEvent(nome, { detail }));
  const script = carregar(src, (config.attributes as Record<string, string> | undefined) ?? {});
  script.addEventListener('error', () => { desistir(id); });
  script.addEventListener('load', () => {
    avisar('agentpress:tracking-loaded', { id, data: config.data });
    registrar((name, params) => avisar('agentpress:tracking-event', { id, name, params }));
  });
}
