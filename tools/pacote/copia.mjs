// O critério da cópia de segurança: um site restaurado em outra hospedagem é idêntico. A cópia é feita e baixada pelo
// painel de um site; a restauração passa pelo instalador de outro, em outro servidor web e outro banco.
// Depois, quebra o site de origem e o restaura no mesmo lugar, pelo caminho descrito em docs/manual/pt-BR/backup.md.
// Uso: node tools/pacote/copia.mjs build/agentpress-0.9.0.zip [apache:nginx] [nginx:litespeed] [litespeed:apache]
import { mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { afirma, docker, emCada, espera, raiz, SENHA, Site, Visitante } from './ambiente.mjs';

const [zip, ...escolhidos] = process.argv.slice(2);
const pares = escolhidos.length ? escolhidos : ['apache:nginx', 'nginx:litespeed', 'litespeed:apache'];
const pasta = join(raiz, 'build/ensaio-copia');
mkdirSync(pasta, { recursive: true });
const foto = Buffer.from(await docker(['run', '--rm', 'agentpress-cli:8.3', 'php', '-r', '$i=imagecreatetruecolor(1400,900); for($n=0;$n<60;$n++) imagefilledellipse($i, random_int(0,1400), random_int(0,900), 200, 200, imagecolorallocate($i, random_int(0,255), random_int(80,200), 60)); ob_start(); imagejpeg($i); echo base64_encode(ob_get_clean());']), 'base64');
/** O endereço, os selos dos formulários e o nome da folha de estilo mudam de propósito; o resto, não. */
const limpa = (html, url) => html.replaceAll(url, 'URL').replaceAll(url.replaceAll('/', '\\/'), 'URL').replace(/name="_\w+" value="[^"]*"/g, '').replace(/_estilo\/\w+\.css/g, '').replace(/\?v=[\w.-]+/g, '');

process.exitCode = await emCada(pares.map((p) => p.split(':')[0]), async (antigo, diz) => {
  const para = pares.find((p) => p.startsWith(`${antigo.servidor}:`)).split(':')[1];
  const novo = new Site(para, antigo.banco === 'mysql' ? 'mariadb' : 'mysql');
  try {
    await antigo.sobe(zip);
    const v = await antigo.instala('Pousada que vai mudar');
    const agente = await antigo.agente(v, 'builder');
    const envio = await agente.usa('media_upload', { file_name: 'fachada.jpg', alt: 'Fachada ao entardecer' });
    const m = await fetch(envio.upload_url, { method: envio.method ?? 'PUT', body: foto, headers: { 'content-type': 'image/jpeg' } });
    afirma(m.ok, `imagem: ${m.status} ${await m.clone().text()}`);
    const { media_id } = await m.json();
    const { changeset_id } = await agente.usa('changeset_open', { title: 'Conteúdo antes da mudança' });
    await agente.usa('content_create', { changeset_id, type: 'page', title: 'A fachada', path: '/fachada', seo: { description: 'A casa vista da estrada.' }, blocks: [{ component: 'core/hero', props: { title: 'Bem-vindos à serra', layout: 'split', image: media_id } }] });
    await agente.usa('content_create', { changeset_id, type: 'page', title: 'Regras da casa', path: '/regras', blocks: [{ component: 'core/text', props: { html: '<p>Silêncio depois das 22h. Ação, coração e pé de moleque: “acentos”, emoji 🌲 e ß.</p>' } }] });
    await agente.usa('changeset_publish', { changeset_id });
    const paginas = ['/fachada', '/', '/regras', '/sitemap.xml', '/blog', '/nao-existe'];
    const le = async (site) => Promise.all(paginas.map(async (p) => { const r = await fetch(`${site.url}${p}?_=1`); return [p, r.status, limpa(await r.text(), site.url)]; }));
    await le(antigo);
    await espera(1500);
    const antes = await le(antigo);
    afirma(antes[0][2].includes('fachada') && antes[2][1] === 200, 'o site de origem não ficou pronto');

    await v.pede('/painel/sistema');
    await v.envia({}, 'painel/sistema/copias"');
    let baixar;
    for (let i = 0; i < 60 && !baixar; i++) { await espera(500); await v.pede('/painel/sistema'); baixar = /href="([^"]+\/baixar)"/.exec(v.html)?.[1]; }
    afirma(baixar, 'a cópia não apareceu no painel');
    const r = await fetch(new URL(baixar, antigo.url), { headers: { cookie: [...v.cookies].map(([k, x]) => `${k}=${x}`).join('; '), 'sec-fetch-site': 'same-origin' }, redirect: 'manual' });
    const tar = Buffer.from(await r.arrayBuffer());
    afirma(r.status === 200 && tar.length > 100_000, `download: ${r.status}, ${tar.length} bytes`);
    diz(`cópia baixada pelo painel: ${(tar.length / 1048576).toFixed(1)} MB (${antigo.banco})`);

    await novo.sobe(zip);
    const w = await novo.preparaInstalacao();
    afirma(w.html.includes('/instalar/restaurar'), 'o instalador não oferece a restauração');
    await w.pede('/instalar/restaurar');
    if (para === 'nginx') {
      // Pelo gerenciador de arquivos: o arquivo aparece ao lado da pasta do site.
      const f = join(pasta, `${novo.id}.tar`);
      writeFileSync(f, tar);
      const c = `${novo.nome}-fpm`;
      await docker(['cp', f, `${c}:/app/minha-copia.tar`]);
      await docker(['exec', '--user', '0', c, 'chown', `${novo.dono}:${novo.dono}`, '/app/minha-copia.tar']);
      rmSync(f);
      await w.pede('/instalar/restaurar');
    } else {
      // Pelo formulário, quando cabe no limite do servidor.
      const dados = new FormData();
      dados.set('_csrf', /name="_csrf" value="([^"]+)"/.exec(w.html)[1]);
      dados.set('arquivo', new Blob([tar]), 'minha-copia.tar');
      await w.pede('/instalar/restaurar', { method: 'POST', body: dados });
    }
    const id = /name="copia" value="(\w+)"/.exec(w.html)?.[1];
    afirma(id && w.html.includes('Pousada que vai mudar'), `a cópia não apareceu: ${w.html.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').slice(0, 500)}`);
    await w.envia({ copia: id });
    let voltas = 0;
    while (w.html.includes('<progress') && voltas++ < 100) { await espera(200); await w.pede('/instalar/restaurar'); }
    afirma(w.url.includes('/painel/entrar') && w.html.includes('Site restaurado'), `parou em ${w.url}: ${w.html.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').slice(0, 500)}`);

    await le(novo);
    await espera(1500);
    const depois = await le(novo);
    for (const [i, [p, status, html]] of antes.entries()) {
      afirma(depois[i][1] === status, `${p}: ${status} virou ${depois[i][1]}`);
      const onde = [...html].findIndex((c, k) => c !== [...depois[i][2]][k]);
      afirma(depois[i][2] === html, `${p} mudou: …${html.slice(Math.max(0, onde - 100), onde + 100)}… virou …${depois[i][2].slice(Math.max(0, onde - 100), onde + 100)}…`);
    }
    const soma = (s) => s.executa('cd public/media && find . -type f ! -path "./_estilo/*" | sort | xargs md5sum');
    afirma(await soma(antigo) === await soma(novo) && (await soma(novo)).split('\n').length > 3, 'as imagens não são as mesmas');
    await w.envia({ email: 'rita@example.com', password: SENHA });
    afirma(w.url.endsWith('/painel') && w.status === 200, `entrada no painel: ${w.url}`);
    // O token vale só para o endereço que o emitiu: uma cópia em outro domínio não herda os acessos.
    const recusado = await novo.cliente(agente.token).usa('site_overview').then(() => '', (e) => e.message);
    afirma(recusado.includes('invalid_token'), `token do endereço antigo: ${recusado || 'aceito'}`);
    const o = await (await novo.agente(w)).usa('site_overview');
    afirma(o.site.name === 'Pousada que vai mudar', 'um agente novo não funciona no site restaurado');
    await new Visitante(novo.url).pede('/instalar').then((x) => afirma(x.status === 404, 'o instalador continua aberto'));
    afirma(!(await novo.executa('ls /app/*.tar /app/agentpress-dados/*.tar 2>/dev/null; true')).trim(), 'o arquivo com a chave ficou onde estava');
    diz(`restaurada em ${para} com ${novo.banco}: páginas, imagens e contas idênticas`);

    // No mesmo lugar: imagens perdidas e uma tabela destruída.
    const imagens = await soma(antigo);
    await antigo.sql('SET FOREIGN_KEY_CHECKS=0; DROP TABLE ap_revisions; DELETE FROM ap_entries;');
    await antigo.executa('find public/media -name "*.jpg" -delete; find public/media -name "*.webp" -delete; mv agentpress-dados/config.php agentpress-dados/config-antigo.php');
    await antigo.outroBanco();
    const x = await antigo.preparaInstalacao();
    await x.pede('/instalar/restaurar');
    const aqui = /name="copia" value="(\w+)"/.exec(x.html)?.[1];
    afirma(aqui, 'a cópia guardada no próprio site não apareceu no instalador');
    await x.envia({ copia: aqui });
    for (let i = 0; i < 100 && x.html.includes('<progress'); i++) { await espera(200); await x.pede('/instalar/restaurar'); }
    afirma(x.url.includes('/painel/entrar') && x.html.includes('Site restaurado'), `no mesmo lugar, parou em ${x.url}: ${x.html.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').slice(0, 500)}`);
    await le(antigo);
    await espera(1500);
    const volta = await le(antigo);
    for (const [i, [p, status, html]] of antes.entries()) afirma(volta[i][1] === status && volta[i][2] === html, `no mesmo lugar, ${p} mudou`);
    afirma(await soma(antigo) === imagens, 'no mesmo lugar, as imagens não são as mesmas');
    // O endereço é o mesmo: os agentes continuam conectados.
    await agente.usa('site_overview');
    diz('quebrada e restaurada no mesmo lugar: idêntica, e o agente continua conectado');
  } finally {
    if (!process.env.AP_MANTER) await novo.apaga(); else diz(`destino mantido em ${novo.url} (${novo.nome})`);
  }
});
rmSync(pasta, { recursive: true, force: true });
