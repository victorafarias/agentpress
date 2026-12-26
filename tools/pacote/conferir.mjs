// Instala o pacote de verdade em Apache, nginx com PHP-FPM e LiteSpeed e confere o que só o pacote pode quebrar:
// dependências prefixadas, contêiner compilado, arquivos fechados ao público, convivência com outra versão do Twig e
// os comandos do manual, que são executados aqui, inclusive a configuração de nginx de docs/nginx.conf.exemplo.
// Com AP_CLAUDE=1, um agente de linha de comando de verdade também se conecta. Usa a conta do Claude Code da máquina.
// Uso: node tools/pacote/conferir.mjs build/agentpress-0.9.0.zip [apache] [nginx] [litespeed]
import { afirma, emCada, Visitante } from './ambiente.mjs';

const [zip, ...escolhidos] = process.argv.slice(2);
const servidores = escolhidos.length ? escolhidos : ['apache', 'nginx', 'litespeed'];

process.exitCode = await emCada(servidores, async (site, diz) => {
  await site.sobe(zip);
  const v = await site.instala();
  diz('instalado pelo assistente');

  const visita = new Visitante(site.url);
  await visita.pede('/');
  afirma(visita.status === 200 && visita.html.includes('Pousada do Pacote'), `página inicial: ${visita.status}`);
  for (const [, src] of visita.html.matchAll(/(?:href|src)="([^"]*\/assets\/[^"]+)"/g)) afirma((await fetch(new URL(src, site.url))).status === 200, `não abre ${src}`);
  const cache = await visita.pede('/');
  afirma(cache.html.includes('Pousada do Pacote'), 'segunda visita, do cache');

  // Nada do núcleo nem dos dados sai pela internet.
  for (const p of ['agentpress/LICENSE', 'agentpress/composer.json', 'agentpress/vendor/autoload.php', 'agentpress/core/lang/en/api.php', 'agentpress-dados/config.php', 'agentpress-anterior/LICENSE', '.htaccess', 'agentpress-data.php', '../agentpress-dados/config.php']) {
    const r = await fetch(`${site.url}/${p}`);
    afirma(r.status >= 400, `${p} respondeu ${r.status}`);
  }
  diz('site no ar, núcleo fechado');

  for (const tela of ['', '/audiencia', '/conteudo', '/aparencia', '/pessoas', '/plugins', '/agentes', '/historico', '/sistema', '/conta']) {
    await v.pede(`/painel${tela}`);
    afirma(v.status === 200, `/painel${tela} respondeu ${v.status}`);
  }
  const agente = await site.agente(v);
  // Inclui o comando do agendador, que a hospedagem chama por fora do servidor web.
  const exemplos = await site.segueOManual(agente.token, zip);
  await v.pede('/painel/sistema');
  afirma(!v.html.includes('Sem sinal na última hora'), 'o painel não viu o agendador');
  diz(`exemplos do manual funcionam (${exemplos})`);
  if (process.env.AP_CLAUDE) {
    const r = await site.agenteDeLinhaDeComando(agente.token);
    afirma(r.fim.includes('Pousada do Pacote'), `o agente respondeu: ${r.fim.slice(0, 300)}`);
    diz(`o Claude Code conectou e usou ${r.usadas.join(' e ')}`);
  }
  const nomes = await agente.lista();
  await agente.usa('site_overview');
  const { changeset_id } = await agente.usa('changeset_open', { title: 'Teste do pacote' });
  await agente.usa('content_create', { changeset_id, type: 'page', title: 'Como chegar', path: '/como-chegar', blocks: [{ component: 'core/text', props: { html: '<p>Pela serra, 12 km depois do trevo.</p>' } }] });
  await agente.usa('changeset_publish', { changeset_id });
  await visita.pede('/como-chegar');
  afirma(visita.status === 200 && visita.html.includes('depois do trevo'), 'a página criada pelo agente não abriu');
  diz(`painel e agente funcionam (${nomes.length} ferramentas)`);

  // A medição que se envia para uma hospedagem, com poucos números. O nginx do manual só executa index.php: ali, pela linha de comando.
  await site.executa('cp /projeto/tools/sonda/medir.php public/agentpress-medir.php');
  let medida;
  if (site.servidor === 'nginx') medida = JSON.parse(await site.executa('php public/agentpress-medir.php 1000 2>/dev/null; true'));
  else {
    await visita.pede('/agentpress-medir.php');
    afirma(visita.status === 403, `a medição abriu para quem não entrou: ${visita.status}`);
    await v.pede('/agentpress-medir.php');
    await v.envia({ faz: 'comecar', visitas: '1000' }, 'comecar');
    for (let i = 0; i < 60 && v.html.includes('<progress'); i++) await v.pede('/agentpress-medir.php');
    const texto = /<pre>([\s\S]*?)<\/pre>/.exec(v.html)?.[1].replaceAll('&quot;', '"') ?? '';
    afirma(texto.startsWith('{'), `a medição parou: ${v.status} ${v.html.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').slice(-400)}`);
    medida = JSON.parse(texto);
  }
  afirma(medida.dados.paginas_vistas_em_30_dias >= 1000 && medida.painel.telas.length === 4 && medida.leitura_por_agente.chamadas === 40, `medição: ${JSON.stringify(medida).slice(0, 400)}`);
  afirma((await site.sql("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'apm%'")).trim() === '0', 'a medição deixou tabelas no banco');
  await site.executa('rm public/agentpress-medir.php');
  diz(`medição em hospedagem: painel em ${Math.max(...medida.painel.telas.map((t) => t.mediana_ms))} ms, pico de ${medida.memoria.pico_mb} MB`);

  // Um plugin que leva o próprio Twig, de versão antiga e sem prefixo, no mesmo processo do sistema.
  const r = await site.executa('mkdir -p /tmp/t && cd /tmp/t && COMPOSER_CACHE_DIR=/tmp/c COMPOSER_HOME=/tmp/h COMPOSER_NO_SECURITY_BLOCKING=1 composer require --no-interaction --no-progress --quiet --no-audit twig/twig:2.16.1 && php /projeto/tools/pacote/twig-antigo.php /app /tmp/t');
  afirma(r.trim() === 'ok', `Twig: ${r}`);
  diz('convive com o Twig 2.16');
});
