document.addEventListener('DOMContentLoaded', async () => {
  const lista = document.getElementById('lista-quartos');
  const estado = document.getElementById('estado-quartos');
  const modal = document.getElementById('modal-galeria-quartos');
  const imagemAmpliada = document.getElementById('imagem-ampliada-quarto');
  const contadorAmpliado = document.getElementById('contador-galeria-quartos');
  const botaoFechar = document.getElementById('fechar-galeria-quartos');
  const botaoAnteriorAmpliado = document.getElementById('galeria-quartos-anterior');
  const botaoSeguinteAmpliado = document.getElementById('galeria-quartos-seguinte');
  let galeriaAtiva = null;
  let imagemQueAbriu = null;

  const atualizarImagemAmpliada = () => {
    if (!galeriaAtiva || !imagemAmpliada) return;
    imagemAmpliada.src = galeriaAtiva.imagens[galeriaAtiva.indice];
    imagemAmpliada.alt = `${galeriaAtiva.titulo} — fotografia ${galeriaAtiva.indice + 1} de ${galeriaAtiva.imagens.length}`;
    if (contadorAmpliado) contadorAmpliado.textContent = `${galeriaAtiva.indice + 1} / ${galeriaAtiva.imagens.length}`;
  };

  const fecharModal = () => {
    if (!modal) return;
    modal.classList.remove('ativo');
    modal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
    imagemQueAbriu?.focus();
    galeriaAtiva = null;
  };

  const criarElemento = (tag, classe, texto) => {
    const elemento = document.createElement(tag);
    if (classe) elemento.className = classe;
    if (texto !== undefined) elemento.textContent = texto;
    return elemento;
  };

  const criarBotaoGaleria = (texto, etiqueta) => {
    const botao = criarElemento('button', 'w-8 h-8 rounded-full bg-black/65 hover:bg-black/85 text-white text-2xl leading-none flex items-center justify-center shadow focus:outline-none focus-visible:ring-2 focus-visible:ring-white', texto);
    botao.type = 'button';
    botao.setAttribute('aria-label', etiqueta);
    return botao;
  };

  const criarQuarto = quarto => {
    const artigo = criarElemento('article', 'card-quarto-horizontal p-5 flex flex-col md:flex-row items-center justify-between gap-6');
    const imagens = Array.isArray(quarto.imagens) && quarto.imagens.length
      ? quarto.imagens
      : (quarto.imagem ? [quarto.imagem] : []);
    const galeria = criarElemento('div', 'espaco-foto w-full md:w-56 h-36 flex-shrink-0 flex items-center justify-center');
    galeria.dataset.galeria = quarto.slug;
    galeria.dataset.imagens = JSON.stringify(imagens);

    const imagem = criarElemento('img');
    imagem.src = quarto.imagem || imagens[0] || '';
    imagem.alt = quarto.nome;
    galeria.appendChild(imagem);

    const informacao = criarElemento('div', 'flex-1 text-center md:text-left');
    informacao.appendChild(criarElemento('h2', 'text-xl font-bold text-[#204928]', quarto.nome));
    informacao.appendChild(criarElemento('p', 'text-xs sm:text-sm text-slate-600 mt-1', quarto.descricao || ''));
    const capacidade = Number(quarto.capacidade);
    informacao.appendChild(criarElemento('p', 'text-xs text-slate-500 mt-1', `Capacidade: ${capacidade} ${capacidade === 1 ? 'pessoa' : 'pessoas'}`));
    const preco = Number(quarto.preco).toLocaleString('pt-PT', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    informacao.appendChild(criarElemento('p', 'text-sm sm:text-base font-bold text-[#204928] mt-2', `Desde ${preco} € / noite`));

    const areaReserva = criarElemento('div', 'w-full md:w-auto');
    const reservar = criarElemento('a', 'btn-vermelho w-full md:w-auto text-sm py-2.5 px-6', 'Reservar Quarto');
    reservar.href = `reserva.html?quarto=${encodeURIComponent(quarto.slug)}`;
    areaReserva.appendChild(reservar);
    artigo.append(galeria, informacao, areaReserva);
    lista.appendChild(artigo);

    if (!imagens.length || !imagem.src) return;

    let indice = 0;
    let anterior;
    let seguinte;
    const controlador = {
      imagens,
      titulo: quarto.nome,
      get indice() { return indice; },
      mostrar(novoIndice) {
        indice = Math.max(0, Math.min(novoIndice, imagens.length - 1));
        imagem.src = imagens[indice];
        imagem.alt = `${quarto.nome} — fotografia ${indice + 1} de ${imagens.length}`;
        if (anterior) anterior.disabled = indice === 0;
        if (seguinte) seguinte.disabled = indice === imagens.length - 1;
        if (galeriaAtiva === controlador) {
          atualizarImagemAmpliada();
          if (botaoAnteriorAmpliado) botaoAnteriorAmpliado.disabled = indice === 0;
          if (botaoSeguinteAmpliado) botaoSeguinteAmpliado.disabled = indice === imagens.length - 1;
        }
        const contador = galeria.querySelector('[data-contador-galeria]');
        if (contador) contador.textContent = `${indice + 1} / ${imagens.length}`;
      },
    };

    const controlos = criarElemento('div', 'absolute inset-x-0 bottom-2 flex items-center justify-between px-2');
    anterior = criarBotaoGaleria('‹', `Foto anterior de ${quarto.nome}`);
    const contador = criarElemento('span', 'bg-black/65 text-white text-xs font-semibold px-2 py-1 rounded-full');
    contador.dataset.contadorGaleria = '';
    contador.setAttribute('aria-live', 'polite');
    seguinte = criarBotaoGaleria('›', `Foto seguinte de ${quarto.nome}`);
    anterior.addEventListener('click', () => controlador.mostrar(indice - 1));
    seguinte.addEventListener('click', () => controlador.mostrar(indice + 1));
    controlos.append(anterior, contador, seguinte);
    galeria.appendChild(controlos);

    imagem.tabIndex = 0;
    imagem.setAttribute('role', 'button');
    imagem.setAttribute('aria-label', `Ampliar fotografia de ${quarto.nome}`);
    imagem.addEventListener('click', () => {
      galeriaAtiva = controlador;
      imagemQueAbriu = imagem;
      controlador.mostrar(indice);
      modal.classList.add('ativo');
      modal.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
      botaoFechar?.focus();
    });
    imagem.addEventListener('keydown', evento => {
      if (evento.key === 'Enter' || evento.key === ' ') {
        evento.preventDefault();
        imagem.click();
      }
    });
    controlador.mostrar(0);
  };

  botaoFechar?.addEventListener('click', fecharModal);
  botaoAnteriorAmpliado?.addEventListener('click', () => galeriaAtiva?.mostrar(galeriaAtiva.indice - 1));
  botaoSeguinteAmpliado?.addEventListener('click', () => galeriaAtiva?.mostrar(galeriaAtiva.indice + 1));
  modal?.addEventListener('click', evento => {
    if (evento.target === modal) fecharModal();
  });
  document.addEventListener('keydown', evento => {
    if (!galeriaAtiva || !modal?.classList.contains('ativo')) return;
    if (evento.key === 'Escape') fecharModal();
    else if (evento.key === 'ArrowLeft') galeriaAtiva.mostrar(galeriaAtiva.indice - 1);
    else if (evento.key === 'ArrowRight') galeriaAtiva.mostrar(galeriaAtiva.indice + 1);
  });

  try {
    const resposta = await fetch('api/quartos.php');
    const dados = await resposta.json();
    if (!resposta.ok || !dados.ok) throw new Error(dados.erro || 'Não foi possível carregar os quartos.');
    lista.replaceChildren();
    dados.quartos.forEach(criarQuarto);
    estado.textContent = dados.quartos.length ? `${dados.quartos.length} quartos carregados.` : 'Não há quartos disponíveis neste momento.';
  } catch (erro) {
    estado.textContent = erro instanceof Error ? erro.message : 'Não foi possível carregar os quartos.';
    estado.classList.add('text-red-600');
  }
});