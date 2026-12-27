// Compila CSS e TypeScript para public/assets. O servidor nunca precisa de Node: o pacote já leva o resultado.
import { build } from 'esbuild';
import { copyFileSync, existsSync, mkdirSync, readFileSync, writeFileSync, statSync } from 'node:fs';

const out = 'public/assets';
mkdirSync(`${out}/fontes`, { recursive: true });
copyFileSync('docs/design/fontes/archivo-latin.woff2', `${out}/fontes/archivo-latin.woff2`);
copyFileSync('docs/design/fontes/OFL-Archivo.txt', `${out}/fontes/OFL-Archivo.txt`);
copyFileSync('panel/assets/icone.svg', `${out}/icone.svg`);
copyFileSync('themes/base/assets/exemplo.svg', `${out}/exemplo.svg`);
// Fontes oferecidas aos temas dos sites. Os nomes são os de AgentPress\Theme\Themes::FONTS.
for (const [nome, pacote] of Object.entries({ inter: 'inter', fraunces: 'fraunces', 'source-serif': 'source-serif-4', bitter: 'bitter', figtree: 'figtree', karla: 'karla', bricolage: 'bricolage-grotesque' })) {
  const dir = `node_modules/@fontsource-variable/${pacote}`;
  copyFileSync(`${dir}/files/${pacote}-latin-wght-normal.woff2`, `${out}/fontes/${nome}-latin.woff2`);
  copyFileSync(`${dir}/LICENSE`, `${out}/fontes/OFL-${nome}.txt`);
}

writeFileSync(`${out}/.painel.css`, readFileSync('docs/design/tokens.css', 'utf8') + readFileSync('panel/assets/painel.css', 'utf8'));
const comum = { bundle: true, minify: true, target: ['es2022'], logLevel: 'warning', legalComments: 'none' };
await build({ ...comum, entryPoints: [`${out}/.painel.css`], outfile: `${out}/painel.css`, external: ['*.woff2'], target: ['chrome120', 'firefox121', 'safari17'] });
await build({ ...comum, entryPoints: ['panel/assets/sistema.css'], outfile: `${out}/sistema.css`, target: ['chrome120', 'firefox121', 'safari17'] });
await build({ ...comum, entryPoints: ['themes/base/assets/site.css'], outfile: `${out}/site.css`, target: ['chrome120', 'firefox121', 'safari17'] });
await build({ ...comum, entryPoints: ['panel/assets/painel.ts'], outfile: `${out}/painel.js`, format: 'esm' });
for (const nome of ['site', 'tema', 'interativo', 'coletor']) {
  const src = `themes/base/assets/${nome}.ts`;
  if (existsSync(src)) await build({ ...comum, entryPoints: [src], outfile: `${out}/${nome}.js`, format: 'iife', target: ['es2020'] });
}
// Um arquivo por serviço de medição: a página só pede o do que a pessoa aceitou.
for (const nome of ['google', 'gtm', 'meta', 'tiktok', 'plausible', 'matomo', 'externo']) {
  await build({ ...comum, entryPoints: [`themes/base/assets/rastreio/${nome}.ts`], outfile: `${out}/rastreio-${nome}.js`, format: 'iife', target: ['es2020'] });
}
if (existsSync(`${out}/coletor.js`)) {
  const { gzipSync } = await import('node:zlib');
  const kb = gzipSync(readFileSync(`${out}/coletor.js`)).length;
  if (kb > 3072) { console.error(`coletor.js tem ${kb} bytes comprimido; o limite é 3072.`); process.exit(1); }
  console.log(`coletor.js: ${statSync(`${out}/coletor.js`).size} bytes, ${kb} comprimido`);
}
