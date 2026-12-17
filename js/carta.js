document.addEventListener('DOMContentLoaded', () => {
  const imagens = ['imagens/FRENTE PT.jpg', 'imagens/TRAS PT.jpg'];
  let indiceAtual = 0;

  const cardsFoto = document.querySelectorAll('.card-foto-menu');
  const modal = document.getElementById('modal-lightbox');
  const btnFechar = document.getElementById('fechar-lightbox');
  const setaAnterior = document.getElementById('seta-anterior');
  const setaSeguinte = document.getElementById('seta-seguinte');
  const imgModal = document.getElementById('img-lightbox');

  function atualizarImagem(indice) {
    indiceAtual = Math.max(0, Math.min(indice, imagens.length - 1));
    if (setaAnterior) setaAnterior.disabled = indiceAtual === 0;
    if (setaSeguinte) setaSeguinte.disabled = indiceAtual === imagens.length - 1;
    if (imgModal) {
      imgModal.src = imagens[indiceAtual];
      imgModal.classList.remove('zoom');
    }
  }
  function abrirModal(indice) {
    if (!modal) return;
    atualizarImagem(indice);
    modal.classList.add('ativo');
    document.body.style.overflow = 'hidden';
  }
  function fecharModal() {
    if (!modal) return;
    modal.classList.remove('ativo');
    document.body.style.overflow = '';
    if (imgModal) imgModal.classList.remove('zoom');
  }
  cardsFoto.forEach((card) => {
    card.addEventListener('click', () => {
      abrirModal(parseInt(card.getAttribute('data-index') || '0', 10));
    });
  });
  setaAnterior?.addEventListener('click', (e) => { e.stopPropagation(); atualizarImagem(indiceAtual - 1); });
  setaSeguinte?.addEventListener('click', (e) => { e.stopPropagation(); atualizarImagem(indiceAtual + 1); });
  btnFechar?.addEventListener('click', (e) => { e.stopPropagation(); fecharModal(); });
  modal?.addEventListener('click', (e) => {
    if (e.target === modal || e.target.classList.contains('lightbox-conteudo')) fecharModal();
  });
  imgModal?.addEventListener('click', (e) => { e.stopPropagation(); imgModal.classList.toggle('zoom'); });
  document.addEventListener('keydown', (e) => {
    if (!modal || !modal.classList.contains('ativo')) return;
    if (e.key === 'Escape') fecharModal();
    else if (e.key === 'ArrowLeft') atualizarImagem(indiceAtual - 1);
    else if (e.key === 'ArrowRight') atualizarImagem(indiceAtual + 1);
  });
});
