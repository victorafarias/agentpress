// Troca de esquema de cor: aplica a escolha da pessoa antes de a página aparecer. Roda no topo da página, então faz só isto.
const marca = document.currentScript as HTMLScriptElement;
const { claro = '', escuro = '', inicio = '' } = marca.dataset;
let guardado: string | null = null;
try { guardado = localStorage.getItem('ap_tema'); } catch { /* bloqueado: fica o esquema da página */ }
// "claro" ou "escuro", e não o nome do esquema: a escolha continua valendo se o tema mudar de nome.
const querEscuro = guardado === 'escuro' || (guardado !== 'claro' && inicio === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
if (guardado === 'claro' || guardado === 'escuro' || inicio === 'system') {
  const nome = querEscuro ? escuro : claro;
  if (nome === '') delete document.documentElement.dataset.theme; else document.documentElement.dataset.theme = nome;
}

export {};
