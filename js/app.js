const burger = document.querySelector('.burger'), menu = document.getElementById('menu');
if (burger) burger.onclick = () => burger.setAttribute('aria-expanded', menu.classList.toggle('aberto'));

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

const bilhetes = document.getElementById('bilhetes');
const adicionarBilhete = document.getElementById('add-bilhete');
if (bilhetes && adicionarBilhete) {
  const novaLinhaBilhete = () => {
    const linha = document.createElement('div');
    linha.className = 'linha-bilhete';
    linha.innerHTML = `
      <input type="text" name="bilhete_nome[]" placeholder="Tipo (ex.: Estudante)" maxlength="100">
      <input type="text" name="bilhete_preco[]" inputmode="decimal" placeholder="Preço em € (0 = gratuito)">
      <button type="button" class="btn rm-bilhete" aria-label="Remover bilhete">Remover</button>
    `;
    return linha;
  };

  adicionarBilhete.addEventListener('click', () => {
    bilhetes.appendChild(novaLinhaBilhete());
  });

  bilhetes.addEventListener('click', (evento) => {
    const botao = evento.target.closest('.rm-bilhete');
    if (!botao) return;
    botao.closest('.linha-bilhete').remove();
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
