// Comportamento do painel. Tudo funciona sem este arquivo, exceto copiar e o gráfico interativo.
import { iniciarRegistro } from './registro';

// Trocar o texto do botão em foco não é lido por todo leitor de tela: o aviso também sai por uma região própria.
const fala = document.createElement('p');
fala.className = 'so-leitor';
fala.setAttribute('role', 'status');
document.body.append(fala);

document.addEventListener('click', async (e) => {
  const alvo = e.target as HTMLElement;
  const copiar = alvo.closest<HTMLElement>('[data-copiar]');
  if (copiar) {
    const antes = copiar.textContent;
    await navigator.clipboard.writeText(copiar.dataset.copiar ?? '');
    copiar.textContent = copiar.dataset.copiado ?? '';
    fala.textContent = copiar.dataset.copiado ?? '';
    setTimeout(() => { copiar.textContent = antes; fala.textContent = ''; }, 1600);
  }
  const abrir = alvo.closest<HTMLElement>('[data-dialogo]');
  if (abrir) {
    const d = document.getElementById(abrir.dataset.dialogo ?? '');
    if (d instanceof HTMLDialogElement) { e.preventDefault(); d.showModal(); }
  }
  if (alvo.closest('[data-fechar]')) alvo.closest('dialog')?.close();
});

for (const bloco of document.querySelectorAll<HTMLElement>('[data-mostrar-se]')) {
  const [nome, valor] = (bloco.dataset.mostrarSe ?? '=').split('=');
  const campos = document.querySelectorAll<HTMLSelectElement | HTMLInputElement>(`[name="${nome}"]`);
  const atual = () => [...campos].find((c) => !(c instanceof HTMLInputElement && ['radio', 'checkbox'].includes(c.type)) || c.checked)?.value;
  const aplicar = () => { bloco.hidden = !(valor ?? '').split('|').includes(atual() ?? ''); };
  for (const c of campos) c.addEventListener('change', aplicar);
  aplicar();
}

// Instalador e tela Agentes: avisa quando a primeira conexão chega.
const espera = document.querySelector<HTMLElement>('[data-espera]');
if (espera) {
  const ver = async () => {
    try {
      const r = await fetch(espera.dataset.espera ?? '', { headers: { Accept: 'application/json' } });
      const d = await r.json() as { conectado?: boolean };
      if (d.conectado) { espera.querySelector('[data-antes]')?.setAttribute('hidden', ''); espera.querySelector('[data-depois]')?.removeAttribute('hidden'); return; }
    } catch { /* tenta de novo */ }
    setTimeout(ver, 3000);
  };
  setTimeout(ver, 2000);
}

iniciarRegistro();
