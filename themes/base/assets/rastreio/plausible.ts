// Plausible: conta a página sozinho quando o script chega. Os eventos esperam na fila oficial.
import { carregar, item, texto } from './comum';

type Fila = ((nome: string, opcoes?: object) => void) & { q?: unknown[]; o?: object; init?: (opcoes?: object) => void };
const w = window as unknown as { plausible?: Fila };
const src = texto(item?.config.script_url);

if (item && src !== '') {
  if (!w.plausible) {
    const f: Fila = function () { (f.q ??= []).push(arguments); };
    // O script novo do Plausible, um por site, só começa depois desta chamada. O antigo a ignora.
    f.init = (opcoes) => { f.o = opcoes ?? {}; };
    w.plausible = f;
    f.init();
  }
  carregar(src, { 'data-domain': texto(item.config.domain) });
  for (const e of item.events) w.plausible(e.name, { props: e.params });
}
