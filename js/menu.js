document.addEventListener('DOMContentLoaded', () => {
  const botao = document.querySelector('#menu-botao');
  const menu = document.querySelector('#menu-principal');
  const icone = document.querySelector('#menu-icone');
  if (!botao || !menu) return;

  function abrirMenu() {
    menu.classList.remove('hidden');
    botao.setAttribute('aria-expanded', 'true');
    if (icone) icone.textContent = '✕';
  }
  function fecharMenu() {
    menu.classList.add('hidden');
    botao.setAttribute('aria-expanded', 'false');
    if (icone) icone.textContent = '☰';
  }
  botao.addEventListener('click', () => {
    botao.getAttribute('aria-expanded') === 'true' ? fecharMenu() : abrirMenu();
  });
  document.addEventListener('keydown', (evento) => {
    if (evento.key === 'Escape' && botao.getAttribute('aria-expanded') === 'true') {
      fecharMenu();
      botao.focus();
    }
  });
  window.matchMedia('(min-width: 768px)').addEventListener('change', (evento) => {
    if (evento.matches) fecharMenu();
  });
});
