document.addEventListener('DOMContentLoaded', async () => {
  const params = new URLSearchParams(window.location.search);
  const quartoParam = params.get('quarto');
  const selectQuarto = document.querySelector('#quarto-select');
  const inputCheckIn = document.querySelector('#data-checkin');
  const inputCheckOut = document.querySelector('#data-checkout');
  const erroDatas = document.querySelector('#erro-datas');
  const resumoCalculo = document.querySelector('#resumo-calculo');
  const formReserva = document.querySelector('#form-reserva');
  const mensagemSucesso = document.querySelector('#mensagem-sucesso');
  const disponibilidade = document.querySelector('#estado-disponibilidade');
  let quartos = [];
  let epoca = 'baixa';

  try {
    const response = await fetch('api/quartos.php');
    const data = await response.json();
    if (data.ok) {
      quartos = data.quartos; epoca = data.epoca;
      if (selectQuarto) {
        selectQuarto.innerHTML = '<option value="">-- Selecione uma opção --</option>';
        quartos.forEach(q => {
          const option = document.createElement('option'); option.value = q.slug;
          option.textContent = `${q.nome} (${Number(q.preco).toLocaleString('pt-PT')}€ / noite)`;
          selectQuarto.appendChild(option);
        });
        if (quartoParam && quartos.some(q => q.slug === quartoParam)) selectQuarto.value = quartoParam;
      }
    }
  } catch { if (selectQuarto) selectQuarto.innerHTML = '<option value="">Não foi possível carregar os quartos</option>'; }

  const dateISO = d => { const x = new Date(d.getTime() - d.getTimezoneOffset()*60000); return x.toISOString().slice(0,10); };
  const hoje = new Date(); const amanha = new Date(); amanha.setDate(hoje.getDate()+1);
  const depois = new Date(); depois.setDate(hoje.getDate()+2);
  if (inputCheckIn && inputCheckOut) {
    inputCheckIn.min=dateISO(hoje); inputCheckOut.min=dateISO(amanha);
    if(!inputCheckIn.value) inputCheckIn.value=dateISO(amanha);
    if(!inputCheckOut.value) inputCheckOut.value=dateISO(depois);
  }
  function quartoAtual(){ return quartos.find(q=>q.slug===selectQuarto?.value); }
  function noites(){ if(!inputCheckIn?.value||!inputCheckOut?.value)return 0; return Math.round((new Date(inputCheckOut.value+'T00:00:00')-new Date(inputCheckIn.value+'T00:00:00'))/86400000); }
  function validarDatas(){ const ok=!!inputCheckIn?.value&&!!inputCheckOut?.value&&noites()>0; if(erroDatas)erroDatas.classList.toggle('hidden',ok); if(inputCheckOut)inputCheckOut.style.borderColor=ok?'':'#dc2626'; return ok; }
  function atualizarResumo(){
    const q=quartoAtual(); if(!resumoCalculo)return;
    if(!q||noites()<=0){resumoCalculo.innerHTML='';return;}
    const total=noites()*Number(q.preco);
    resumoCalculo.innerHTML=`<div class="rounded-xl bg-emerald-50 border border-emerald-200 p-3.5 text-xs text-emerald-950 flex flex-col gap-1.5"><div class="flex justify-between items-center border-b border-emerald-200 pb-1.5"><span class="font-semibold text-emerald-900">${q.nome}</span><span class="bg-emerald-200 text-emerald-950 px-2 py-0.5 rounded font-bold">${Number(q.preco).toLocaleString('pt-PT')}€ / noite</span></div><div class="flex justify-between items-center text-emerald-800"><span>Estadia: ${noites()} ${noites()===1?'noite':'noites'} · Época ${epoca}</span><span class="text-sm font-extrabold text-[#e13a37]">Total: ${total.toLocaleString('pt-PT')} €</span></div></div>`;
  }
  async function verificarDisponibilidade(){
    if(!quartoAtual()||!validarDatas()){if(disponibilidade)disponibilidade.textContent='';return false;}
    try {const u=new URL('api/disponibilidade.php',location.href);u.searchParams.set('quarto',selectQuarto.value);u.searchParams.set('checkin',inputCheckIn.value);u.searchParams.set('checkout',inputCheckOut.value);const r=await fetch(u);const d=await r.json();if(disponibilidade){disponibilidade.textContent=d.mensagem||d.erro;disponibilidade.classList.toggle('text-red-600',!d.disponivel);disponibilidade.classList.toggle('text-emerald-700',!!d.disponivel);}return !!d.disponivel;}catch{if(disponibilidade)disponibilidade.textContent='Não foi possível verificar a disponibilidade.';return false;}
  }
  selectQuarto?.addEventListener('change',()=>{atualizarResumo();verificarDisponibilidade();});
  inputCheckIn?.addEventListener('change',()=>{if(inputCheckIn.value){const d=new Date(inputCheckIn.value+'T00:00:00');d.setDate(d.getDate()+1);inputCheckOut.min=dateISO(d);if(inputCheckOut.value<=inputCheckIn.value)inputCheckOut.value=dateISO(d);}atualizarResumo();verificarDisponibilidade();});
  inputCheckOut?.addEventListener('change',()=>{atualizarResumo();verificarDisponibilidade();});
  document.querySelectorAll('input[name="metodo_pagamento"]').forEach(r=>r.addEventListener('change',()=>{const v=document.querySelector('input[name="metodo_pagamento"]:checked')?.value;document.querySelector('#bloco-codigo')?.classList.toggle('hidden',v!=='codigo');document.querySelector('#bloco-presencial')?.classList.toggle('hidden',v!=='presencial');}));
  atualizarResumo(); await verificarDisponibilidade();

  formReserva?.addEventListener('submit',async e=>{
    e.preventDefault(); if(!formReserva.checkValidity()){formReserva.reportValidity();return;} if(!validarDatas()){inputCheckOut.focus();return;}
    const btn=formReserva.querySelector('button[type="submit"]'); if(btn){btn.disabled=true;btn.textContent='A processar reserva...';}
    try{
      const resp=await fetch('api/criar_reserva.php',{method:'POST',body:new FormData(formReserva)});
      const respostaTexto=await resp.text();
      let d;
      try { d=JSON.parse(respostaTexto); }
      catch { const detalhe=respostaTexto.replace(/\s+/g,' ').slice(0,220); alert(`Resposta inesperada do servidor (HTTP ${resp.status}). Detalhe: ${detalhe || 'vazia'}`); return; }
      if(!resp.ok||!d.ok){alert(d.erro||'Não foi possível registar a reserva.');await verificarDisponibilidade();return;}
      const r=d.reserva;
      if(mensagemSucesso){
        let extra=r.metodo==='codigo'?`<p class="text-xs mt-3">Código de pagamento: <strong class="text-lg tracking-widest">${r.codigo_pagamento}</strong><br>Introduza este código abaixo para simular a confirmação do pagamento.</p><form id="validar-pagamento" class="mt-3 flex flex-col sm:flex-row gap-2"><input type="hidden" name="codigo_reserva" value="${r.codigo}"><input name="codigo_pagamento" class="campo-input" placeholder="Código de pagamento" maxlength="6" required><button class="btn-vermelho px-4 py-2" type="submit">Validar pagamento</button></form>`:'<p class="text-xs mt-3">Pagamento presencial selecionado. A reserva ficará pendente até o administrador confirmar o pagamento na receção.</p>';
        mensagemSucesso.innerHTML=`<h3 class="font-bold text-base">Reserva ${r.codigo} registada com sucesso</h3><p class="text-xs text-emerald-900 mt-1"><strong>${r.quarto}</strong> (${r.noites} noite(s)) · Total: <strong>${r.total}</strong><br>Estado do pagamento: <strong>pendente</strong></p>${extra}`;
        mensagemSucesso.classList.remove('hidden');mensagemSucesso.scrollIntoView({behavior:'smooth',block:'center'});
        document.querySelector('#validar-pagamento')?.addEventListener('submit',async ev=>{ev.preventDefault();const vr=await fetch('api/validar_pagamento.php',{method:'POST',body:new FormData(ev.currentTarget)});const vd=await vr.json();if(!vr.ok||!vd.ok){alert(vd.erro||'Código inválido.');return;}mensagemSucesso.innerHTML+=`<p class="font-bold text-emerald-800 mt-3">${vd.mensagem}</p>`;ev.currentTarget.remove();});
      }
      formReserva.reset();
      const modo=document.querySelector('input[name="metodo_pagamento"]:checked')?.value;
      document.querySelector('#bloco-codigo')?.classList.toggle('hidden',modo!=='codigo');
      document.querySelector('#bloco-presencial')?.classList.toggle('hidden',modo!=='presencial');
      const tomorrow=new Date();tomorrow.setDate(tomorrow.getDate()+1);const next=new Date(tomorrow);next.setDate(next.getDate()+1);inputCheckIn.value=dateISO(tomorrow);inputCheckOut.value=dateISO(next);atualizarResumo();if(disponibilidade)disponibilidade.textContent='';
    }catch{alert('Erro de comunicação com o servidor PHP.');}finally{if(btn){btn.disabled=false;btn.textContent='Confirmar Pedido de Reserva';}}
  });
});
