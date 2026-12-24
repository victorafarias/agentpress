// Chaves e assinatura das versões publicadas. Sem dependências: pode ser copiado para um computador sem internet.
//
//   node tools/assinar.mjs gerar principal D:/cofre           cria a chave (pede a senha)
//   node tools/assinar.mjs gerar reserva E:/cofre
//   node tools/assinar.mjs registrar D:/cofre/principal.json E:/cofre/reserva.json      grava só as partes públicas em core/release.json
//   node tools/assinar.mjs assinar build/agentpress-0.9.1.zip --chave D:/cofre/principal.json --confere <sha256 da CI> [--notas notas.json]
//   node tools/assinar.mjs trocar --reserva E:/cofre/reserva.json --nova D:/cofre/principal-2.json [--nova-reserva E:/cofre/reserva-2.json] --motivo "texto"
//
// Uma correção de segurança é marcada no código, em "secure_since" de core/release.json: quem está abaixo dessa versão
// a instala sozinho, mesmo que pule algumas no caminho.
//
// A chave privada nunca sai deste programa: fica cifrada em disco e só é aberta com a senha digitada em um terminal.
// Por isso ele se recusa a guardar chaves dentro do repositório e a ler a senha de outro lugar. Chaves criadas com
// --teste são descartáveis, servem aos testes automáticos e nunca devem ir para uma versão publicada.
import { createCipheriv, createDecipheriv, createHash, createPrivateKey, createPublicKey, generateKeyPairSync, randomBytes, scryptSync, sign, verify } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { basename, dirname, join, relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { inflateRawSync } from 'node:zlib';

const raiz = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const PUBLICACAO = join(raiz, 'core/release.json');
// Cada versão fica no próprio endereço; só o arquivo assinado é procurado sempre no mesmo lugar.
const VERSOES = 'https://github.com/victorafarias/agentpress/releases/download';
const TROCAS = join(raiz, 'tools/pacote/trocas.json');
const SCRYPT = { N: 131072, r: 8, p: 1, maxmem: 256 * 1024 * 1024 };
// O texto antes do conteúdo separa os usos: a assinatura de uma versão não vale como troca de chave, e vice-versa.
const VERSAO = 'agentpress-release-v1\n';
const TROCA = 'agentpress-key-change-v1\n';

const parar = (t) => { console.error(t); process.exit(1); };
const ler = (f) => JSON.parse(readFileSync(f, 'utf8'));
const gravar = (f, o) => writeFileSync(f, `${JSON.stringify(o, null, 2)}\n`);
export const idDaChave = (publica) => createHash('sha256').update(Buffer.from(publica, 'base64')).digest('hex').slice(0, 16);

const posicionais = [];
const opcoes = {};
for (let i = 2; i < process.argv.length; i++) {
  const a = process.argv[i];
  if (!a.startsWith('--')) { posicionais.push(a); continue; }
  const nome = a.slice(2);
  opcoes[nome] = nome === 'teste' ? true : (process.argv[++i] ?? '');
}

function foraDoRepositorio(caminho) {
  const r = relative(raiz, resolve(caminho));
  if (!r.startsWith('..') && !/^[A-Za-z]:/.test(r)) parar(`${caminho} fica dentro do repositório. Guarde as chaves em outro lugar, de preferência em um pendrive.`);
}

function senha(pergunta, teste) {
  if (teste) return Promise.resolve('descartavel');
  if (!process.stdin.isTTY) parar('A senha só pode ser digitada em um terminal, pela pessoa responsável pela chave.');
  return new Promise((ok) => {
    process.stdout.write(pergunta);
    let s = '';
    process.stdin.setRawMode(true).resume().setEncoding('utf8');
    const tecla = (d) => {
      for (const c of d) {
        if (c === '\u0003') process.exit(130);
        if (c === '\r' || c === '\n') { process.stdin.setRawMode(false).pause().off('data', tecla); process.stdout.write('\n'); ok(s); return; }
        s = c === '\u007f' || c === '\b' ? s.slice(0, -1) : s + c;
      }
    };
    process.stdin.on('data', tecla);
  });
}

const pem = (semente) => createPrivateKey({ key: Buffer.concat([Buffer.from('302e020100300506032b657004220420', 'hex'), semente]), format: 'der', type: 'pkcs8' });
const deBase64 = (publica) => createPublicKey({ key: Buffer.concat([Buffer.from('302a300506032b6570032100', 'hex'), Buffer.from(publica, 'base64')]), format: 'der', type: 'spki' });

async function gerar(papel, pasta) {
  if (!['principal', 'reserva'].includes(papel) || !pasta) parar('Uso: gerar principal|reserva <pasta>');
  if (!opcoes.teste) foraDoRepositorio(pasta);
  const arquivo = join(resolve(pasta), `${opcoes.nome ?? papel}.json`);
  if (existsSync(arquivo)) parar(`${arquivo} já existe. Uma chave nunca é gravada por cima de outra.`);
  const s = await senha('Senha para proteger a chave (12 caracteres ou mais): ', opcoes.teste);
  if (s.length < 11 || (!opcoes.teste && s.length < 12)) parar('Use uma senha com 12 caracteres ou mais.');
  if (await senha('Repita a senha: ', opcoes.teste) !== s) parar('As senhas são diferentes.');
  const { privateKey, publicKey } = generateKeyPairSync('ed25519');
  const semente = privateKey.export({ format: 'der', type: 'pkcs8' }).subarray(-32);
  const publica = publicKey.export({ format: 'der', type: 'spki' }).subarray(-32).toString('base64');
  const [sal, iv] = [randomBytes(16), randomBytes(12)];
  const c = createCipheriv('aes-256-gcm', scryptSync(s, sal, 32, SCRYPT), iv);
  const dados = Buffer.concat([c.update(semente), c.final()]);
  mkdirSync(dirname(arquivo), { recursive: true });
  gravar(arquivo, { papel, id: idDaChave(publica), publica, ...(opcoes.teste ? { teste: true } : {}), privada: { kdf: 'scrypt', n: SCRYPT.N, r: SCRYPT.r, p: SCRYPT.p, sal: sal.toString('base64'), iv: iv.toString('base64'), marca: c.getAuthTag().toString('base64'), dados: dados.toString('base64') } });
  console.log(`${arquivo}\nid ${idDaChave(publica)}\npública ${publica}`);
  if (!opcoes.teste) console.log('Guarde este arquivo e a senha em lugares diferentes. Sem os dois, a chave está perdida.');
}

async function abrir(arquivo) {
  const k = ler(arquivo);
  if (!k.teste) foraDoRepositorio(arquivo);
  const s = await senha(`Senha da chave ${k.papel} (${k.id}): `, k.teste);
  try {
    const d = createDecipheriv('aes-256-gcm', scryptSync(s, Buffer.from(k.privada.sal, 'base64'), 32, { ...SCRYPT, N: k.privada.n, r: k.privada.r, p: k.privada.p }), Buffer.from(k.privada.iv, 'base64'));
    d.setAuthTag(Buffer.from(k.privada.marca, 'base64'));
    return { ...k, chave: pem(Buffer.concat([d.update(Buffer.from(k.privada.dados, 'base64')), d.final()])) };
  } catch { return parar('Senha errada ou arquivo danificado.'); }
}

/** Assina um conteúdo e confere na hora, com a chave pública do arquivo. */
function assinado(k, uso, conteudo) {
  const texto = JSON.stringify(conteudo);
  const valor = sign(null, Buffer.from(uso + texto), k.chave);
  if (!verify(null, Buffer.from(uso + texto), deBase64(k.publica), valor)) parar('A assinatura não confere com a chave pública do arquivo.');
  return { content: Buffer.from(texto).toString('base64'), key: k.id, signature: valor.toString('base64') };
}

/** Lê um arquivo de dentro do ZIP, sem extrair. */
function doZip(zip, nome) {
  const b = readFileSync(zip);
  let fim = b.length - 22;
  while (fim >= 0 && b.readUInt32LE(fim) !== 0x06054b50) fim--;
  for (let p = b.readUInt32LE(fim + 16), n = b.readUInt16LE(fim + 10); n > 0; n--) {
    const [tam, extra, com, local] = [b.readUInt16LE(p + 28), b.readUInt16LE(p + 30), b.readUInt16LE(p + 32), b.readUInt32LE(p + 42)];
    if (b.toString('utf8', p + 46, p + 46 + tam) === nome) {
      const inicio = local + 30 + b.readUInt16LE(local + 26) + b.readUInt16LE(local + 28);
      const dados = b.subarray(inicio, inicio + b.readUInt32LE(p + 20));
      return (b.readUInt16LE(p + 10) === 0 ? dados : inflateRawSync(dados)).toString('utf8');
    }
    p += 46 + tam + extra + com;
  }
  return parar(`${nome} não está no pacote.`);
}

async function assinar(zip) {
  if (!zip || !opcoes.chave) parar('Uso: assinar <pacote.zip> --chave <arquivo> [--confere <sha256>] [--url <endereço da pasta>] [--notas <arquivo.json>] [--saida <arquivo>]');
  const sha256 = createHash('sha256').update(readFileSync(zip)).digest('hex');
  const version = /CURRENT = '([^']+)'/.exec(doZip(zip, 'agentpress/core/src/Kernel/Version.php'))?.[1];
  const plugin = /PLUGIN_API = '([^']+)'/.exec(doZip(zip, 'agentpress/core/src/Kernel/Version.php'))?.[1];
  const dentro = JSON.parse(doZip(zip, 'agentpress/core/release.json'));
  const k = ler(opcoes.chave);
  // O pacote precisa sair com as chaves que assinam a próxima versão, senão quem atualizar fica sem atualização automática.
  if (dentro.keys.main !== k.publica) parar(`O pacote traz outra chave principal (${dentro.keys.main ? idDaChave(dentro.keys.main) : 'nenhuma'}). Rode "registrar" ou "trocar" e gere o pacote de novo.`);
  if (!dentro.keys.reserve) parar('O pacote não traz a chave de reserva.');
  if (opcoes.confere && opcoes.confere.toLowerCase() !== sha256) parar(`O pacote não é o que a integração contínua gerou.\nAqui: ${sha256}\nLá:   ${opcoes.confere}`);
  if (!opcoes.confere && !k.teste) parar('Informe --confere com o sha256 publicado pela integração contínua. Se ele não bate com o do pacote gerado aqui, não assine.');
  const notes = opcoes.notas ? ler(opcoes.notas) : {};
  const url = `${(opcoes.url ?? `${VERSOES}/v${version}`).replace(/\/$/, '')}/${basename(zip)}`;
  const conteudo = { version, url, sha256, size: readFileSync(zip).length, published_at: new Date().toISOString().replace(/\.\d+Z$/, 'Z'), secure_since: dentro.secure_since ?? '', min_php: '8.3.0', plugin_api: plugin, notes };
  console.log(JSON.stringify(conteudo, null, 2));
  if (conteudo.secure_since === version) console.log(`\nCORREÇÃO DE SEGURANÇA: os sites abaixo da ${version} vão instalá-la sozinhos.\n`);
  const saida = opcoes.saida ?? join(dirname(zip), 'agentpress-atualizacao.json');
  gravar(saida, { format: 1, ...assinado(await abrir(opcoes.chave), VERSAO, conteudo), key_changes: existsSync(TROCAS) && !k.teste ? ler(TROCAS) : (opcoes.trocas ? ler(opcoes.trocas) : []) });
  console.log(`Assinado: ${saida}`);
}

async function trocar() {
  if (!opcoes.reserva || !opcoes.nova || !opcoes.motivo) parar('Uso: trocar --reserva <arquivo> --nova <arquivo da nova principal> [--nova-reserva <arquivo>] --motivo "texto"');
  const publicacao = opcoes.publicacao ? resolve(opcoes.publicacao) : PUBLICACAO;
  const lista = opcoes.trocas ? resolve(opcoes.trocas) : TROCAS;
  const p = ler(publicacao);
  const r = await abrir(opcoes.reserva);
  if (r.publica !== p.keys.reserve) parar('Esta não é a chave de reserva em uso.');
  const nova = { main: ler(opcoes.nova).publica, reserve: opcoes['nova-reserva'] ? ler(opcoes['nova-reserva']).publica : p.keys.reserve };
  const trocas = existsSync(lista) ? ler(lista) : [];
  const serial = p.keys.serial + 1;
  trocas.push(assinado(r, TROCA, { serial, ...nova, at: new Date().toISOString().replace(/\.\d+Z$/, 'Z'), reason: opcoes.motivo }));
  gravar(lista, trocas);
  gravar(publicacao, { ...p, keys: { serial, ...nova } });
  console.log(`Troca ${serial} autorizada pela reserva. Ela acompanha todas as versões a partir de agora. Gere o pacote de novo e assine com a chave nova.`);
}

function registrar(principal, reserva) {
  if (!principal || !reserva) parar('Uso: registrar <principal.json> <reserva.json>');
  const publicacao = opcoes.publicacao ? resolve(opcoes.publicacao) : PUBLICACAO;
  const p = existsSync(publicacao) ? ler(publicacao) : { secure_since: '', keys: {} };
  if (p.keys.main && !opcoes.teste) parar('Já há chaves registradas. Para trocar a principal, use "trocar" com a reserva: sem isso, os sites instalados recusam a chave nova.');
  const [m, r] = [ler(principal), ler(reserva)];
  if (m.papel !== 'principal' || r.papel !== 'reserva' || m.publica === r.publica) parar('Informe a chave principal e depois a de reserva.');
  if ((m.teste || r.teste) && publicacao === PUBLICACAO) parar('Chaves de teste não entram no código do sistema.');
  gravar(publicacao, { ...p, keys: { serial: 0, main: m.publica, reserve: r.publica } });
  console.log(`Partes públicas gravadas em ${publicacao}`);
}

const [comando, ...resto] = posicionais;
const comandos = { gerar, registrar, assinar, trocar };
if (!Object.hasOwn(comandos, comando ?? '')) parar('Comandos: gerar, registrar, assinar, trocar. Veja o início deste arquivo.');
await comandos[comando](...resto);
