const leitorQr = document.getElementById('leitor-qr');
if (leitorQr) {
  const ingles = document.documentElement.lang === 'en';
  const texto = (pt, en) => ingles ? en : pt;
  const estado = document.getElementById('estado-leitor-qr');
  const contador = document.getElementById('contador-entradas');
  const botaoIniciar = document.getElementById('iniciar-leitor-qr');
  const botaoParar = document.getElementById('parar-leitor-qr');
  const formularioManual = document.getElementById('form-codigo-manual');
  const scanner = new Html5Qrcode('qr-reader');
  let scannerAtivo = false;
  let validando = false;
  let ultimoCodigo = '';

  const validarCodigo = async (codigo) => {
    codigo = codigo.trim();
    if (!/^[A-Za-z0-9_-]{43}$/.test(codigo) && !/^[0-9]{16}$/.test(codigo)) {
      estado.textContent = texto('Código de bilhete inválido.', 'Invalid ticket code.');
      return;
    }
    if (validando || codigo === ultimoCodigo) return;

    validando = true;
    ultimoCodigo = codigo;
    estado.textContent = texto('A validar bilhete...', 'Validating ticket...');
    try {
      const dados = new URLSearchParams({
        codigo,
        id_conferencia: leitorQr.dataset.conferencia,
        csrf_token: leitorQr.dataset.csrf
      });
      const resposta = await fetch('validar-entrada.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        credentials: 'same-origin',
        body: dados
      });
      const resultado = await resposta.json();
      if (Number.isInteger(resultado.entradas)) contador.textContent = resultado.entradas;
      if (!resposta.ok || !resultado.ok) {
        estado.textContent = resultado.mensagem || texto('Não foi possível validar o bilhete.', 'Could not validate the ticket.');
        return;
      }
      estado.textContent = `${resultado.mensagem} ${resultado.nome} · ${resultado.bilhete}`;
    } catch (erro) {
      ultimoCodigo = '';
      estado.textContent = texto('Falha de comunicação com o servidor. Tente novamente.', 'Could not reach the server. Please try again.');
    } finally {
      validando = false;
    }
  };

  botaoIniciar.addEventListener('click', async () => {
    if (scannerAtivo) return;
    try {
      await scanner.start(
        {facingMode: 'environment'},
        {fps: 10, qrbox: {width: 240, height: 240}},
        (codigo) => validarCodigo(codigo),
        () => {}
      );
      scannerAtivo = true;
      botaoIniciar.disabled = true;
      botaoParar.disabled = false;
      estado.textContent = texto('Câmara ativa. Aponte para o código QR do bilhete.', 'Camera active. Point it at the ticket QR code.');
    } catch (erro) {
      estado.textContent = texto(
        'Não foi possível iniciar a câmara. Verifique as permissões ou introduza o código manualmente.',
        'Could not start the camera. Check permissions or enter the code manually.'
      );
    }
  });

  botaoParar.addEventListener('click', async () => {
    if (!scannerAtivo) return;
    try {
      await scanner.stop();
      scannerAtivo = false;
      botaoIniciar.disabled = false;
      botaoParar.disabled = true;
      estado.textContent = texto('Câmara parada.', 'Camera stopped.');
    } catch (erro) {
      estado.textContent = texto('Não foi possível parar a câmara.', 'Could not stop the camera.');
    }
  });

  formularioManual.addEventListener('submit', (evento) => {
    evento.preventDefault();
    validarCodigo(new FormData(formularioManual).get('codigo').toString());
  });
}
