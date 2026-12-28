// Atualiza até o pacote novo um site instalado com cada versão já publicada e confere que nada se perdeu:
// páginas, painel, formulário, acesso do agente e estrutura do banco, que precisa ficar igual à de uma instalação nova.
// As versões antigas são as de verdade; só as chaves públicas são trocadas por descartáveis, para o ensaio poder assinar.
// Uso: node tools/pacote/desde.mjs build/agentpress-0.9.1.zip pasta-com-os-zips-publicados [apache] [nginx] [litespeed]
import { execFile } from 'node:child_process';
import { existsSync, mkdirSync, readdirSync, rmSync } from 'node:fs';
import { basename, join, relative, resolve } from 'node:path';
import { promisify } from 'node:util';
import { afirma, docker, emCada, espera, raiz, Site, Visitante } from './ambiente.mjs';

const [novo, publicadas, ...escolhidos] = process.argv.slice(2);
if (!novo || !publicadas) { console.error('Uso: node tools/pacote/desde.mjs <pacote novo.zip> <pasta com as versões publicadas>'); process.exit(1); }
const servidores = escolhidos.length ? escolhidos : ['apache', 'nginx', 'litespeed'];
const versaoDe = (f) => /-(\d+\.\d+\.\d+(?:-\w+\.\d+)?)\.zip$/.exec(f)?.[1];
const ate = versaoDe(novo);
const antigas = (existsSync(publicadas) ? readdirSync(publicadas) : []).filter((f) => versaoDe(f) && versaoDe(f) !== ate).sort((a, b) => versaoDe(a).localeCompare(versaoDe(b), 'en', { numeric: true }));
if (antigas.length === 0) { console.log('Nenhuma versão anterior publicada: nada a conferir.'); process.exit(0); }

const pasta = join(raiz, 'build/ensaio-desde');
const local = (f) => relative(raiz, resolve(f)).replaceAll('\\', '/');
const assinar = (...args) => promisify(execFile)(process.execPath, [join(raiz, 'tools/assinar.mjs'), ...args]);
rmSync(pasta, { recursive: true, force: true });
mkdirSync(pasta, { recursive: true });
const chave = (n) => join(pasta, `${n}.json`);
await assinar('gerar', 'principal', pasta, '--teste', '--nome', 'principal');
await assinar('gerar', 'reserva', pasta, '--teste', '--nome', 'reserva');
await assinar('registrar', chave('principal'), chave('reserva'), '--teste', '--publicacao', join(pasta, 'release.json'));
const comChaves = async (zip) => {
  const saida = join(pasta, `agentpress-${versaoDe(zip)}.zip`);
  await docker(['run', '--rm', '-v', `${raiz}:/app`, '-w', '/app', 'agentpress-cli:8.3', 'php', 'tools/pacote/variante.php', local(zip), local(saida), versaoDe(zip), local(join(pasta, 'release.json'))]);
  return saida;
};
const pacote = await comChaves(novo);
await assinar('assinar', pacote, '--chave', chave('principal'), '--url', 'https://versoes.example');
const pacotes = await Promise.all(antigas.map((f) => comChaves(join(publicadas, f))));

/** Colunas e índices, sem a ordem das colunas: uma migração pode acrescentar no fim o que a instalação nova já cria no meio. */
const estrutura = async (site) => (await site.sql(`SELECT CONCAT_WS('|', 'c', TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COALESCE(COLUMN_DEFAULT, '-'), EXTRA) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
  UNION ALL SELECT CONCAT_WS('|', 'i', TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()`)).trim().split('\n').sort();
const modelo = new Site('apache');
let esperada;
try { await modelo.sobe(pacote); await modelo.instala(); esperada = await estrutura(modelo); } finally { await modelo.apaga(); }

let codigo = 0;
for (const zip of pacotes) {
  const de = versaoDe(zip);
  console.log(`\nDa ${de} para a ${ate}`);
  codigo ||= await emCada(servidores, async (site, diz) => {
    await site.sobe(zip);
    const v = await site.instala();
    const agente = await site.agente(v, 'custom', ['content:read', 'content:write', 'content:publish', 'design:write', 'settings:write', 'system:manage']);
    const { changeset_id } = await agente.usa('changeset_open', { title: 'Antes da atualização' });
    await agente.usa('component_save', { changeset_id, handle: 'site/aviso', label: 'Aviso', description: 'Uma frase em destaque.', schema: { type: 'object', properties: { texto: { type: 'string' } } }, template: '<p class="aviso">{{ props.texto }}</p>', css: '.aviso { padding: 1rem; }', example: { texto: 'Olá' } });
    await agente.usa('content_create', { changeset_id, type: 'page', title: 'Quem somos', path: '/quem-somos', seo: { description: 'A família e a casa.' }, blocks: [{ component: 'core/text', props: { html: '<p>Texto que precisa continuar aqui.</p>' } }, { component: 'site/aviso', props: { texto: 'Aviso do componente próprio.' } }] });
    await agente.usa('form_save', { changeset_id, form: 'recado', name: 'Recado', fields: [{ name: 'mensagem', label: 'Mensagem', type: 'long_text', required: true }] });
    await agente.usa('content_create', { changeset_id, type: 'page', title: 'Recado', path: '/recado', blocks: [{ component: 'core/form', props: { form: 'recado' } }] });
    await agente.usa('changeset_publish', { changeset_id });

    const conteiner = site.servidor === 'nginx' ? `${site.nome}-fpm` : site.nome;
    await site.executa('mkdir -p agentpress-dados/atualizacao');
    for (const f of [pacote, join(pasta, 'agentpress-atualizacao.json')]) await docker(['cp', f, `${conteiner}:/app/agentpress-dados/atualizacao/${basename(f)}`]);
    await docker(['exec', '--user', '0', conteiner, 'chown', '-R', `${site.dono}:${site.dono}`, '/app/agentpress-dados/atualizacao']);
    await agente.usa('system_update', { version: ate });
    const noAr = async () => { const x = new Visitante(site.url); await x.pede(`/painel/entrar?_=${Math.random()}`); return /painel\.css\?v=([\w.-]+)-\w+"/.exec(x.html)?.[1] ?? `${x.status}`; };
    const provando = () => site.executa('ls public/agentpress-anterior/em-prova.json 2>/dev/null; true');
    for (let i = 0; i < 60 && (await noAr() !== ate || (await provando()).trim()); i++) { await site.executa('php public/agentpress/core/cron.php >/dev/null 2>&1; true'); await espera(500); }
    afirma(await noAr() === ate, `parou em ${await noAr()}: ${await site.sql("SELECT status, COALESCE(result, ''), COALESCE(error, '') FROM ap_jobs WHERE type = 'system.update'")}`);

    const visita = new Visitante(site.url);
    await visita.pede('/quem-somos');
    afirma(visita.status === 200 && visita.html.includes('Texto que precisa continuar aqui') && visita.html.includes('Aviso do componente próprio'), 'a página mudou');
    afirma(visita.url.endsWith('/quem-somos/'), `o endereço antigo não leva ao oficial: ${visita.url}`);
    await visita.pede('/recado');
    await visita.envia({ mensagem: 'Mandado depois da atualização' });
    afirma(visita.status === 200, `formulário: ${visita.status}`);
    for (const tela of ['', '/audiencia', '/velocidade', '/conteudo', '/aparencia', '/plugins', '/pessoas', '/pessoas/mensagens', '/agentes', '/historico', '/sistema', '/conta']) {
      await v.pede(`/painel${tela}`);
      afirma(v.status === 200, `/painel${tela} respondeu ${v.status}`);
    }
    afirma((await agente.usa('site_overview')).site.version === ate, 'o agente fala com outra versão');
    const outra = await agente.usa('changeset_open', { title: 'Depois da atualização' });
    await agente.usa('content_create', { changeset_id: outra.changeset_id, type: 'page', title: 'Nova', path: '/nova', blocks: [{ component: 'site/aviso', props: { texto: 'Escrita depois.' } }] });
    await agente.usa('changeset_publish', { changeset_id: outra.changeset_id });
    await visita.pede('/nova');
    afirma(visita.html.includes('Escrita depois.'), 'não publica depois da atualização');
    const tem = await estrutura(site);
    const diferente = [...tem.filter((x) => !esperada.includes(x)).map((x) => `sobra ${x}`), ...esperada.filter((x) => !tem.includes(x)).map((x) => `falta ${x}`)];
    afirma(diferente.length === 0, `o banco não ficou igual ao de uma instalação nova: ${diferente.slice(0, 8).join('; ')}`);
    diz(`atualizada: conteúdo, painel, formulário, agente e banco em ordem`);
  });
}
rmSync(pasta, { recursive: true, force: true });
process.exitCode = codigo;
