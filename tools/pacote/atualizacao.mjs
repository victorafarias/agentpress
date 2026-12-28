// Ensaia a atualização de um site instalado pelo pacote, em Apache, nginx com PHP-FPM e LiteSpeed:
// interrompida em cada etapa, com versões defeituosas, pacote adulterado e troca de chaves.
// Enquanto isso, alguém visita o site sem parar: nenhuma visita pode receber erro em uma atualização que dá certo.
// Uso: node tools/pacote/atualizacao.mjs build/agentpress-0.9.0.zip [apache] [nginx] [litespeed]
import { execFile } from 'node:child_process';
import { copyFileSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { basename, join } from 'node:path';
import { promisify } from 'node:util';
import { afirma, docker, emCada, espera, raiz, Visitante } from './ambiente.mjs';

const [zip, ...escolhidos] = process.argv.slice(2);
const servidores = escolhidos.length ? escolhidos : ['apache', 'nginx', 'litespeed'];
const de = /agentpress-(\d+\.\d+\.\d+)/.exec(basename(zip))[1];
const versao = (n) => de.replace(/\d+$/, (p) => Number(p) + n);
const pasta = join(raiz, 'build/ensaio');
const assinar = (...args) => promisify(execFile)(process.execPath, [join(raiz, 'tools/assinar.mjs'), ...args]);

// --- Pacotes do ensaio, feitos uma vez para todos os servidores ---

rmSync(pasta, { recursive: true, force: true });
mkdirSync(pasta, { recursive: true });
const arquivo = (nome, texto) => { writeFileSync(join(pasta, nome), texto); return `build/ensaio/${nome}`; };
const chave = (n) => join(pasta, `${n}.json`);
await assinar('gerar', 'principal', pasta, '--teste', '--nome', 'principal');
await assinar('gerar', 'principal', pasta, '--teste', '--nome', 'principal2');
await assinar('gerar', 'reserva', pasta, '--teste', '--nome', 'reserva');
await assinar('registrar', chave('principal'), chave('reserva'), '--teste', '--publicacao', join(pasta, 'release.json'));

/** Monta uma variante do pacote e a assina. Devolve o que é preciso para publicá-la em um site. */
async function pacote(v, { com = [], com_chave = 'principal', release = 'release.json', trocas, segura } = {}) {
  const d = join(pasta, v);
  mkdirSync(d, { recursive: true });
  const r = JSON.parse(readFileSync(join(pasta, release), 'utf8'));
  writeFileSync(join(d, 'release.json'), JSON.stringify({ ...r, secure_since: segura ? v : '' }));
  await docker(['run', '--rm', '-v', `${raiz}:/app`, '-w', '/app', 'agentpress-cli:8.3', 'php', 'tools/pacote/variante.php', zip.replaceAll('\\', '/'), `build/ensaio/${v}/agentpress-${v}.zip`, v, `build/ensaio/${v}/release.json`, ...com]);
  await assinar('assinar', join(d, `agentpress-${v}.zip`), '--chave', chave(com_chave), '--url', 'https://versoes.example', '--notas', join(pasta, 'notas.json'), ...(trocas ? ['--trocas', join(pasta, trocas)] : []));
  return { v, zip: join(d, `agentpress-${v}.zip`), assinado: join(d, 'agentpress-atualizacao.json') };
}
arquivo('notas.json', JSON.stringify({ 'pt-BR': 'Ensaio de atualização.', en: 'Update rehearsal.' }));
// Uma migração lenta, para dar tempo de derrubar o servidor no meio dela.
const migracao = arquivo('migracao.sql', 'ALTER TABLE ap_redirects ADD COLUMN ensaio_a INT NULL;\nDO SLEEP(4);\nALTER TABLE ap_redirects ADD COLUMN ensaio_b INT NULL;\n');
const n = (i) => versao(i);
const base = await pacote(de);
const nova = await pacote(n(1), { com: [`agentpress/core/migrations/8001_ensaio.sql=${migracao}`] });
const visitas = await pacote(n(2));
// O mesmo número com outro conteúdo, como dois pacotes da integração contínua: quem troca os arquivos à mão recebe um destes.
const igual = join(pasta, 'mesmo-numero.zip');
await docker(['run', '--rm', '-v', `${raiz}:/app`, '-w', '/app', 'agentpress-cli:8.3', 'php', 'tools/pacote/variante.php', zip.replaceAll('\\', '/'), 'build/ensaio/mesmo-numero.zip', de, 'build/ensaio/release.json', `agentpress/core/migrations/8000_a_mao.sql=${arquivo('a-mao.sql', 'ALTER TABLE ap_terms ADD COLUMN ensaio_mao INT NULL;\n')}`]);
const defeitos = {
  'erro de sintaxe no núcleo': [`agentpress/core/src/Kernel/Kernel.php=${arquivo('a.php', '<?php\nnamespace AgentPress\\Kernel;\nclass Kernel { function\n')}`],
  'função que não existe, antes de tudo': [`+agentpress/core/boot.php=${arquivo('b.php', "agentpress_funcao_que_nao_existe();\n")}`],
  'exceção em toda página': [`+agentpress/core/src/Http/Router.php=${arquivo('c.php', "throw new \\LogicException('defeito de ensaio');\n")}`],
  'migração que falha': [`agentpress/core/migrations/8002_quebrada.sql=${arquivo('d.sql', 'ALTER TABLE ap_redirects ADD COLUMN ensaio_c INT NULL;\nALTER TABLE ap_nao_existe ADD COLUMN x INT;\n')}`],
  'só o painel quebrado': [`agentpress/panel/templates/entrar.twig=${arquivo('e.twig', "{% extends 'layout.twig' %}{{ funcao_que_nao_existe() }}\n")}`],
};
const ruins = await Promise.all(Object.entries(defeitos).map(async ([nome, com], i) => ({ nome, ...(await pacote(n(10 + i), { com })) })));
const calada = await pacote(n(20), { com: defeitos['erro de sintaxe no núcleo'] });
// A principal vazou: a reserva autoriza outra, e a versão seguinte já sai assinada pela nova.
copyFileSync(join(pasta, 'release.json'), join(pasta, 'release2.json'));
await assinar('trocar', '--reserva', chave('reserva'), '--nova', chave('principal2'), '--motivo', 'Ensaio: a principal vazou', '--publicacao', join(pasta, 'release2.json'), '--trocas', join(pasta, 'trocas.json'));
const ladrao = await pacote(n(30), { segura: true });
const trocada = await pacote(n(31), { com_chave: 'principal2', release: 'release2.json', trocas: 'trocas.json', segura: true });
console.log('pacotes de ensaio prontos');

/** Alguém que visita o site sem parar e anota o que não abriu. */
class Vigia {
  constructor(site) { this.site = site; this.erros = []; this.total = 0; this.segue = true; this.fim = this.anda(); }

  async anda() {
    for (let i = 0; this.segue; i++) {
      const p = ['/', '/painel/entrar', '/quem-somos/'][i % 3];
      const r = await fetch(`${this.site.url}${p}?_=${i}`, { redirect: 'manual', signal: AbortSignal.timeout(30_000) }).then((x) => x.status, (e) => e.cause?.code ?? e.name);
      this.total++;
      if (!(typeof r === 'number' && r < 500)) this.erros.push({ p, r, quando: Date.now() });
      await espera(60);
    }
  }

  /** Erros desde a última pergunta. */
  colhe() { const e = this.erros; this.erros = []; return e; }

  async para() { this.segue = false; await this.fim; }
}

process.exitCode = await emCada(servidores, async (site, diz) => {
  await site.sobe(base.zip, site.servidor === 'nginx' ? { extra: 'opcache.validate_timestamps = 0' } : {});
  const v = await site.instala();
  const agente = await site.agente(v, 'custom', ['content:read', 'content:write', 'content:publish', 'system:manage']);
  const { changeset_id } = await agente.usa('changeset_open', { title: 'Página do ensaio' });
  await agente.usa('content_create', { changeset_id, type: 'page', title: 'Quem somos', path: '/quem-somos', blocks: [{ component: 'core/text', props: { html: '<p>Texto que precisa continuar aqui.</p>' } }] });
  await agente.usa('changeset_publish', { changeset_id });
  const conteiner = site.servidor === 'nginx' ? `${site.nome}-fpm` : site.nome;
  const php = site.servidor === 'litespeed' ? '/usr/local/lsws/lsphp83/bin/php' : 'php';
  const dentro = (sh, env = []) => docker(['exec', ...env.flatMap((e) => ['-e', e]), '--user', `${site.dono}`, '-w', '/app/public', conteiner, 'sh', '-c', sh], { aceitar: true });
  const publica = async (p) => {
    await dentro('mkdir -p ../agentpress-dados/atualizacao; rm -f ../agentpress-dados/atualizacao/*');
    for (const f of [p.zip, p.assinado]) await docker(['cp', f, `${conteiner}:/app/agentpress-dados/atualizacao/${basename(f)}`]);
    await docker(['exec', '--user', '0', conteiner, 'chown', '-R', `${site.dono}:${site.dono}`, '/app/agentpress-dados/atualizacao']);
  };
  /** O processo que caiu perde a reserva da tarefa: aqui, sem esperar os 3 minutos. */
  const vence = async (visitasTrabalham = true) => {
    await site.sql("UPDATE ap_jobs SET reserved_until = '2020-01-01 00:00:00', attempts = 0 WHERE status = 'running'; UPDATE ap_jobs SET run_at = '2020-01-01 00:00:00' WHERE status = 'queued' AND type = 'system.update'");
    if (visitasTrabalham) await dentro('rm -f ../agentpress-dados/storage/fila.txt');
  };
  /** As visitas também andam com a fila. Para derrubar um processo certo, só o agendador pode trabalhar. */
  const soAgendador = () => dentro('cd ../agentpress-dados/storage && rm -f fila.txt && echo 4102444800 > fila.txt && chmod 444 fila.txt');
  const cron = (env) => dentro(`${php} agentpress/core/cron.php 2>&1`, env);
  const noAr = async () => { const x = new Visitante(site.url); await x.pede(`/painel/entrar?_=${Math.random()}`); return /painel\.css\?v=([\d.]+)-/.exec(x.html)?.[1] ?? `${x.status}`; };
  const situacao = () => site.sql("SELECT status, attempts, COALESCE(result, ''), COALESCE(error, '') FROM ap_jobs WHERE type = 'system.update' ORDER BY id DESC LIMIT 1");
  const termina = async () => { for (let i = 0; i < 100 && /^(queued|running)/.test(await situacao()); i++) { await cron(); await espera(200); } };
  const inteiro = async () => {
    const x = new Visitante(site.url);
    await x.pede(`/quem-somos?_=${Math.random()}`);
    afirma(x.status === 200 && x.html.includes('Texto que precisa continuar aqui'), `a página do site respondeu ${x.status}`);
  };
  const ate = async (esperada) => {
    for (let i = 0; i < 12; i++) {
      if (await noAr() === esperada && !(await dentro('ls agentpress-anterior/em-prova.json 2>/dev/null')).trim()) return;
      await vence();
      await cron();
    }
    throw new Error(`Esperava ${esperada}, está ${await noAr()}. Tarefa: ${await situacao()}`);
  };

  afirma(await noAr() === de, `versão inicial: ${await noAr()}`);

  // --- Arquivos trocados à mão, com o mesmo número de versão ---
  // As instalações de antes do resumo no pacote só têm o número anotado.
  await dentro(`printf '${de}' > ../agentpress-dados/storage/versao.txt`);
  await docker(['cp', igual, `${conteiner}:/tmp/igual.zip`]);
  await docker(['exec', '--user', '0', conteiner, 'chmod', '644', '/tmp/igual.zip']);
  await dentro(`${php} -r '$z = new ZipArchive(); $z->open("/tmp/igual.zip"); $z->extractTo(".");'`);
  // Onde o OPcache não confere datas, só reiniciar o PHP mostra um arquivo trocado à mão.
  await docker(['restart', conteiner]);
  if (site.servidor === 'nginx') await docker(['exec', site.nome, 'nginx', '-s', 'reload']);
  for (let i = 0; i < 60 && await fetch(site.url).then((r) => r.status >= 500, () => true); i++) await espera(500);
  await inteiro();
  afirma((await site.sql("SHOW COLUMNS FROM ap_terms LIKE 'ensaio_mao'")).trim() !== '', 'a migração do pacote trocado à mão não rodou');
  afirma(await noAr() === de, `trocados à mão, os arquivos mostram ${await noAr()}`);
  diz('arquivos trocados à mão por outro pacote com o mesmo número: banco atualizado na primeira visita');

  const vigia = new Vigia(site);
  try {
    // --- Um byte trocado no pacote ---
    await publica(nova);
    await dentro(`${php} -r '$f="../agentpress-dados/atualizacao/agentpress-${nova.v}.zip"; $s=file_get_contents($f); $m=intdiv(strlen($s),2); $s[$m]=chr(ord($s[$m])^1); file_put_contents($f,$s);'`);
    await v.pede('/painel/sistema');
    await v.envia({}, 'painel/sistema/procurar');
    afirma(v.html.includes(`${nova.v} disponível`), 'o painel não mostrou a versão nova');
    await v.envia({ versao: nova.v });
    await cron();
    afirma((await situacao()).includes('update_bad_package'), `pacote adulterado: ${await situacao()}`);
    afirma(await noAr() === de && !(await dentro('ls -d agentpress-nova 2>/dev/null')).trim(), 'o pacote adulterado mexeu no site');
    diz('pacote com um byte trocado: recusado');

    // --- Interrompida em cada etapa ---
    await publica(nova);
    await soAgendador();
    await agente.usa('system_update', { version: nova.v });
    const D = '../agentpress-dados/storage';
    for (const [etapa, quando] of [
      ['ao trazer o pacote', `[ -e ${D}/atualizacao/pacote.zip ]`],
      ['ao copiar o banco', `ls ${D}/copias/*/banco.jsonl.gz >/dev/null 2>&1`],
      ['ao extrair', '[ -d agentpress-nova/panel ] || [ -d agentpress-nova/vendor/composer ]'],
      ['depois de extrair', `grep -q extracted ${D}/atualizacao/estado.json 2>/dev/null`],
    ]) {
      await vence(false);
      const saida = await dentro(`${php} agentpress/core/cron.php >/dev/null 2>&1 & P=$!; until ${quando.includes('||') ? `{ ${quando}; }` : quando} || ! kill -0 $P 2>/dev/null; do :; done; kill -9 $P 2>/dev/null && echo morto; wait $P 2>/dev/null; true`);
      afirma(saida.includes('morto'), `não deu tempo de interromper ${etapa}`);
      afirma(await noAr() === de, `interrompida ${etapa}, o site ficou em ${await noAr()}`);
      await inteiro();
    }
    afirma(vigia.colhe().length === 0, 'alguma visita recebeu erro antes da troca');
    diz('interrompida antes da troca em 4 pontos: site no ar');

    // Entre as duas renomeações, que é um instante curto demais para acertar: o estado é montado à mão.
    await dentro(`printf '{"version":"${nova.v}","since":%s,"failures":0}' $(date +%s) > agentpress/em-prova.json && mv agentpress agentpress-anterior`);
    // Uma visita que já estava no meio, neste instante, pode perder o chão. As que chegam depois, não.
    await espera(500);
    vigia.colhe();
    await inteiro();
    afirma(await noAr() === de, 'sem a pasta principal, a anterior não atendeu');
    await espera(6000);
    await inteiro();
    afirma((await dentro('ls agentpress/core/boot.php agentpress-nova/core/boot.php')).split('\n').length > 1, 'a pasta não voltou ao nome certo');
    afirma(vigia.colhe().length === 0, 'alguma visita recebeu erro entre as renomeações');
    diz('interrompida entre as duas renomeações: site no ar e pastas em ordem');

    // Durante a migração da versão nova, o servidor inteiro cai.
    await vence(false);
    const trabalho = dentro(`${php} agentpress/core/cron.php >/dev/null 2>&1`);
    for (let i = 0; i < 300 && !(await site.sql("SHOW COLUMNS FROM ap_redirects LIKE 'ensaio_a'")).trim(); i++) await espera(50);
    await docker(['kill', conteiner]);
    await trabalho;
    afirma(!(await site.sql("SHOW COLUMNS FROM ap_redirects LIKE 'ensaio_b'")).trim(), 'a migração já tinha acabado');
    await docker(['start', conteiner]);
    if (site.servidor === 'nginx') await docker(['exec', site.nome, 'nginx', '-s', 'reload']);
    for (let i = 0; i < 60 && await fetch(site.url).then((r) => r.status >= 500, () => true); i++) await espera(500);
    vigia.colhe();
    await inteiro();
    await ate(nova.v);
    afirma((await site.sql("SHOW COLUMNS FROM ap_redirects LIKE 'ensaio%'")).trim().split('\n').length === 2, 'a migração não terminou');
    afirma((await site.sql("SELECT COUNT(*) FROM ap_migrations WHERE scope = 'core:parcial'")).trim() === '0', 'sobrou anotação da migração');
    await inteiro();
    diz(`servidor derrubado no meio da migração: voltou e terminou em ${nova.v}`);

    // --- Só com visitas, sem agendador ---
    vigia.colhe();
    await publica(visitas);
    await agente.usa('system_update', { version: visitas.v });
    const inicio = Date.now();
    const x = new Visitante(site.url);
    while (Date.now() - inicio < 240_000 && (await noAr() !== visitas.v || (await dentro('ls agentpress-anterior/em-prova.json 2>/dev/null')).trim())) { await x.pede(`/?_=${Math.random()}`); await espera(200); }
    afirma(await noAr() === visitas.v, `só com visitas parou em ${await noAr()}: ${await situacao()}`);
    const ruim = vigia.colhe();
    afirma(ruim.length === 0, `${ruim.length} visitas com erro na troca: ${JSON.stringify(ruim.slice(0, 3))}`);
    await v.pede('/painel/sistema');
    afirma(v.status === 200 && v.html.includes('Antes de atualizar'), 'a cópia feita antes não aparece no painel');
    diz(`só com visitas, em ${Math.round((Date.now() - inicio) / 1000)} s: nenhuma das visitas recebeu erro`);

    // --- Versões defeituosas ---
    const avisos = async () => Number((await site.sql("SELECT COUNT(*) FROM ap_audit_log WHERE action = 'system.update_failed'")).trim());
    for (const p of ruins) {
      const antes = await avisos();
      await publica(p);
      await agente.usa('system_update', { version: p.v });
      await cron();
      for (let i = 0; i < 100 && (await noAr() !== visitas.v || await avisos() === antes); i++) await espera(300);
      afirma(await noAr() === visitas.v, `${p.nome}: ficou em ${await noAr()}`);
      await inteiro();
      afirma(await avisos() === antes + 1, `${p.nome}: o proprietário não foi avisado`);
      await termina();
      const u = await agente.usa('system_update');
      afirma(u.last_update?.version === p.v && u.last_update.ran === true, `${p.nome}: ${JSON.stringify(u.last_update)}`);
      const e = vigia.colhe();
      const fora = e.length ? Math.round((e.at(-1).quando - e[0].quando) / 100) / 10 : 0;
      diz(`${p.nome}: voltou à ${visitas.v} (${e.length} visitas com erro, ${fora} s) ${u.last_update.why.slice(0, 90)}`);
    }
    // Hospedagem que não deixa o site chamar a si mesmo: quem percebe o defeito é a primeira visita, que já recebe a página certa.
    await publica(calada);
    await vigia.para();
    await soAgendador();
    await agente.usa('system_update', { version: calada.v });
    await cron(['AGENTPRESS_LOOPBACK=127.0.0.1:9']);
    afirma((await dentro('ls agentpress-anterior/em-prova.json 2>/dev/null')).trim(), 'a versão devia estar em prova');
    await inteiro();
    afirma(await noAr() === visitas.v, 'a visita não trouxe a versão anterior de volta');
    diz('sem o site alcançar a si mesmo: a primeira visita trouxe a versão anterior e recebeu a página');

    // --- Chave principal vazada: o que ela assina ainda vale até a reserva autorizar outra ---
    await publica(trocada);
    await site.sql("UPDATE ap_jobs SET run_at = '2020-01-01 00:00:00' WHERE type = 'system.daily' AND status = 'queued'");
    await dentro('rm -f ../agentpress-dados/storage/fila.txt');
    await ate(trocada.v);
    await inteiro();
    afirma((await site.sql("SELECT COUNT(*) FROM ap_audit_log WHERE action = 'system.updated' AND detail LIKE '%\"automatic\": true%' OR action = 'system.updated' AND detail LIKE '%\"automatic\":true%'")).trim() !== '0', 'a correção de segurança não entrou sozinha');
    diz(`correção de segurança com a chave trocada pela reserva: entrou sozinha, ${trocada.v}`);
    await publica({ ...ladrao, zip: ladrao.zip });
    await dentro(`sed -i 's/x/x/' ../agentpress-dados/atualizacao/agentpress-atualizacao.json`);
    const r = await agente.usa('system_update', {}, { erro: true });
    afirma(JSON.stringify(r).includes('update_bad_signature'), `a chave antiga ainda vale: ${JSON.stringify(r).slice(0, 300)}`);
    diz('o que a chave antiga assina não vale mais');
  } finally {
    if (vigia.segue) await vigia.para();
  }
});
