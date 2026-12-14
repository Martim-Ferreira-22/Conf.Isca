const burger = document.querySelector('.burger'), menu = document.getElementById('menu');
if (burger) burger.onclick = () => burger.setAttribute('aria-expanded', menu.classList.toggle('aberto'));

const formCriarConta = document.getElementById('form-criar-conta');
if (formCriarConta) {
  const aceitePolitica = formCriarConta.querySelector('input[name="aceitacao_politica"]');
  const erroAceitacaoPolitica = document.getElementById('erro-aceitacao-politica');
  if (aceitePolitica && erroAceitacaoPolitica) {
    formCriarConta.addEventListener('submit', (evento) => {
      if (aceitePolitica.checked) {
        erroAceitacaoPolitica.hidden = true;
        return;
      }

      evento.preventDefault();
      erroAceitacaoPolitica.hidden = false;
      aceitePolitica.focus();
    });
    aceitePolitica.addEventListener('change', () => {
      if (aceitePolitica.checked) erroAceitacaoPolitica.hidden = true;
    });
  }
}

const form = document.getElementById('f-inscricao');
if (form) {
  const extras = document.getElementById('extras');
  const jantarGala = document.getElementById('jantar-gala');
  if (extras && form.elements['participacao']) {
    const atualizar = () => {
      const presencial = form.elements['participacao'].value === 'presencial';
      extras.hidden = !presencial;
      if (jantarGala) jantarGala.hidden = !presencial;
    };
    form.addEventListener('change', atualizar);
    atualizar();
  }
  const sel = form.querySelector('select[name="bilhete"]'), box = document.getElementById('preco');
  if (sel && box) {
    const atualizarPreco = () => {
    const o = sel.selectedOptions[0];
    if (!o || o.dataset.preco === undefined) return;
    const p = parseFloat(o.dataset.preco);
    box.textContent = p > 0 ? p.toLocaleString('pt-PT', {style: 'currency', currency: 'EUR'}) : 'Gratuito';
    };
    sel.addEventListener('change', atualizarPreco);
    atualizarPreco();
  }
}

const validadeCartao = document.querySelector('input[name="validade"]');
if (validadeCartao) {
  validadeCartao.addEventListener('input', () => {
    const cursor = validadeCartao.selectionStart ?? validadeCartao.value.length;
    const digitosAntesDoCursor = validadeCartao.value.slice(0, cursor).replace(/\D/g, '').length;
    const digitos = validadeCartao.value.replace(/\D/g, '').slice(0, 4);
    validadeCartao.value = digitos.length >= 2
      ? `${digitos.slice(0, 2)}/${digitos.slice(2)}`
      : digitos;
    const novoCursor = digitosAntesDoCursor + (digitosAntesDoCursor >= 2 ? 1 : 0);
    validadeCartao.setSelectionRange(novoCursor, novoCursor);
  });
}

const palavraPasse = document.getElementById('palavra-passe');
const forcaPasse = document.getElementById('forca-passe');
if (palavraPasse && forcaPasse) {
  palavraPasse.addEventListener('input', () => {
    const valor = palavraPasse.value;
    const pontos = Number(valor.length >= 8) + Number(/[A-Z]/.test(valor)) +
      Number(/[a-z]/.test(valor)) + Number(/\d/.test(valor)) + Number(/[^A-Za-z0-9]/.test(valor));
    forcaPasse.textContent = valor ? `Força da palavra-passe: ${pontos < 3 ? 'fraca' : pontos < 5 ? 'média' : 'forte'}` : '';
  });
}

const modalComprovativo = document.getElementById('modal-comprovativo');
if (modalComprovativo) {
  const imagemComprovativo = document.getElementById('imagem-comprovativo');
  document.querySelectorAll('.abrir-comprovativo').forEach((link) => {
    link.addEventListener('click', (evento) => {
      if (typeof modalComprovativo.showModal !== 'function') return;
      evento.preventDefault();
      imagemComprovativo.src = link.href;
      modalComprovativo.showModal();
    });
  });
  modalComprovativo.addEventListener('click', (evento) => {
    if (evento.target === modalComprovativo) modalComprovativo.close();
  });
  modalComprovativo.addEventListener('close', () => imagemComprovativo.removeAttribute('src'));
}

const modalBilheteQr = document.getElementById('modal-bilhete-qr');
if (modalBilheteQr) {
  const imagemBilheteQr = document.getElementById('imagem-bilhete-qr');
  const tituloBilheteQr = document.getElementById('modal-bilhete-qr-titulo');
  const codigoManualQr = document.getElementById('codigo-manual-qr');
  const linhaCodigoManualQr = document.getElementById('linha-codigo-manual-qr');
  const estadoBilheteQr = document.getElementById('estado-bilhete-qr');
  let urlImagemBilheteQr = null;
  let pedidoBilheteQr = 0;

  document.querySelectorAll('.abrir-bilhete-qr').forEach((botao) => {
    botao.addEventListener('click', async () => {
      const pedidoAtual = ++pedidoBilheteQr;
      tituloBilheteQr.textContent = botao.dataset.qrTitulo;
      codigoManualQr.textContent = '';
      linhaCodigoManualQr.hidden = true;
      estadoBilheteQr.textContent = document.documentElement.lang === 'en'
        ? 'Loading ticket code...'
        : 'A carregar o código do bilhete...';
      modalBilheteQr.showModal();

      try {
        const resposta = await fetch(botao.dataset.qrSrc, {credentials: 'same-origin'});
        if (!resposta.ok) throw new Error('QR request failed.');
        const codigo = resposta.headers.get('X-Codigo-Entrada');
        if (!codigo) throw new Error('Manual ticket code is missing.');
        const imagem = await resposta.blob();
        if (pedidoAtual !== pedidoBilheteQr || !modalBilheteQr.open) return;

        if (urlImagemBilheteQr) URL.revokeObjectURL(urlImagemBilheteQr);
        urlImagemBilheteQr = URL.createObjectURL(imagem);
        imagemBilheteQr.src = urlImagemBilheteQr;
        codigoManualQr.textContent = codigo;
        linhaCodigoManualQr.hidden = false;
        estadoBilheteQr.textContent = '';
      } catch (erro) {
        if (pedidoAtual === pedidoBilheteQr && modalBilheteQr.open) {
          estadoBilheteQr.textContent = document.documentElement.lang === 'en'
            ? 'Could not load the ticket code. Please try again.'
            : 'Não foi possível carregar o código do bilhete. Tente novamente.';
        }
      }
    });
  });
  modalBilheteQr.addEventListener('click', (evento) => {
    if (evento.target === modalBilheteQr) modalBilheteQr.close();
  });
  modalBilheteQr.addEventListener('close', () => {
    pedidoBilheteQr++;
    imagemBilheteQr.removeAttribute('src');
    codigoManualQr.textContent = '';
    linhaCodigoManualQr.hidden = true;
    estadoBilheteQr.textContent = '';
    if (urlImagemBilheteQr) URL.revokeObjectURL(urlImagemBilheteQr);
    urlImagemBilheteQr = null;
  });
}

const modalConfirmacao = document.getElementById('modal-confirmacao');
if (modalConfirmacao) {
  const mensagemConfirmacao = document.getElementById('modal-confirmacao-mensagem');
  const botaoCancelarConfirmacao = modalConfirmacao.querySelector('[data-cancelar-confirmacao]');
  const botaoAceitarConfirmacao = modalConfirmacao.querySelector('[data-aceitar-confirmacao]');
  let formularioPendente = null;
  let botaoSubmeterPendente = null;

  document.querySelectorAll('form[data-confirm]').forEach((formulario) => {
    formulario.addEventListener('submit', (evento) => {
      if (formulario.dataset.confirmado === 'true') {
        delete formulario.dataset.confirmado;
        return;
      }

      if (typeof modalConfirmacao.showModal !== 'function') {
        if (window.confirm(formulario.dataset.confirm)) {
          formulario.dataset.confirmado = 'true';
          if (formulario.requestSubmit) {
            if (evento.submitter) formulario.requestSubmit(evento.submitter);
            else formulario.requestSubmit();
            delete formulario.dataset.confirmado;
          } else formulario.submit();
        }
        evento.preventDefault();
        return;
      }

      evento.preventDefault();
      formularioPendente = formulario;
      botaoSubmeterPendente = evento.submitter;
      mensagemConfirmacao.textContent = formulario.dataset.confirm;
      modalConfirmacao.showModal();
    });
  });

  botaoCancelarConfirmacao.addEventListener('click', () => modalConfirmacao.close());
  botaoAceitarConfirmacao.addEventListener('click', () => {
    if (!formularioPendente) return;
    const formulario = formularioPendente;
    const botao = botaoSubmeterPendente;
    formularioPendente = null;
    botaoSubmeterPendente = null;
    formulario.dataset.confirmado = 'true';
    modalConfirmacao.close();
    if (formulario.requestSubmit) {
      if (botao) formulario.requestSubmit(botao);
      else formulario.requestSubmit();
      delete formulario.dataset.confirmado;
    } else formulario.submit();
  });
  modalConfirmacao.addEventListener('click', (evento) => {
    if (evento.target === modalConfirmacao) modalConfirmacao.close();
  });
  modalConfirmacao.addEventListener('close', () => {
    formularioPendente = null;
    botaoSubmeterPendente = null;
  });
}

const filtrosInscricoes = document.querySelectorAll('[data-filtro-inscricoes]');
const cartoesInscricoes = document.querySelectorAll('[data-estado-inscricao]');
const paineisInscricoes = document.querySelectorAll('[data-painel-inscricoes]');
if (filtrosInscricoes.length && paineisInscricoes.length) {
  const mensagemInscricoesVazias = document.querySelector('[data-inscricoes-vazias]');
  filtrosInscricoes.forEach((botao) => {
    botao.addEventListener('click', () => {
      const filtro = botao.dataset.filtroInscricoes;
      let visiveis = 0;
      const mostrarCancelamentos = filtro === 'cancelamentos';
      filtrosInscricoes.forEach((outroBotao) => {
        const ativo = outroBotao === botao;
        outroBotao.classList.toggle('ativo', ativo);
        outroBotao.setAttribute('aria-pressed', String(ativo));
      });
      paineisInscricoes.forEach((painel) => {
        painel.hidden = painel.dataset.painelInscricoes === 'cancelamentos'
          ? !mostrarCancelamentos
          : mostrarCancelamentos;
      });
      cartoesInscricoes.forEach((cartao) => {
        cartao.hidden = filtro !== 'todas' && cartao.dataset.estadoInscricao !== filtro;
        if (!cartao.hidden) visiveis++;
      });
      if (mensagemInscricoesVazias) mensagemInscricoesVazias.hidden = visiveis > 0;
    });
  });
}
