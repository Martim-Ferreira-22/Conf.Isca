<?php
require __DIR__ . '/includes/funcoes.php';
$titulo = t('Conferências ISCA', 'ISCA Conferences'); $logo = true; $mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<style>
  main.hero-pleno{position:relative;flex:0 0 auto;height:90vh;height:90dvh;min-height:360px;padding:0;overflow:hidden;
    display:flex;align-items:flex-end;justify-content:center;background:#000}
  main.hero-pleno > img{position:absolute;top:0;left:0;width:100%;height:100%;object-fit:cover;object-position:center}
  main.hero-pleno::after{content:"";position:absolute;left:0;right:0;bottom:0;height:45%;
    background:linear-gradient(transparent,rgba(0,0,0,.55))}
  main.hero-pleno .botoes{position:relative;z-index:1;display:flex;gap:14px;flex-wrap:wrap;justify-content:center;padding:0 16px 40px}
  main.hero-pleno .btn{border-color:var(--verde)}
  main.hero-pleno .btn.verde{color:var(--texto-botao-azul)}
  .passo-a-passo{padding:96px clamp(16px,6vw,90px) 52px;background:#000;color:#fff}
  .conteudo-home{max-width:1120px;margin:0 auto}
  .rotulo-home{margin:0 0 8px;color:#D7EB4C;font-size:.78rem;font-weight:700;letter-spacing:.16em;text-transform:uppercase}
  .passo-a-passo h1,.faq-home h2{margin:0 0 8px;font-size:clamp(1.7rem,4vw,2.2rem);font-weight:700}
  .introducao-home{margin:0 0 26px;color:#c5ccdc;font-size:.95rem}
  .passos-home{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}
  .passo-home{padding:16px;border:1px solid var(--verde);border-radius:12px;background:#000}
  .numero-passo{display:grid;place-items:center;width:28px;height:28px;margin-bottom:10px;border-radius:50%;background:#D7EB4C;color:#0b142d;font-weight:700}
  .passo-home h2{margin:0 0 8px;font-size:.95rem}
  .passo-home p{margin:0;color:#c5ccdc;font-size:.82rem;line-height:1.5}
  .faq-home{padding:52px clamp(16px,6vw,90px);background:#000;color:#fff}
  .faq-conteudo{max-width:1120px;margin:0 auto}
  .faq-home details{margin-top:8px;padding:14px;border:1px solid #222;border-radius:10px;background:#111}
  .faq-home summary{cursor:pointer;font-size:.9rem;font-weight:700}
  .faq-home details p{margin:10px 0 0;color:#c5c5c5;font-size:.82rem;line-height:1.5}
  @media(max-width:760px){
    .passo-a-passo{padding-top:64px}
    .faq-home{padding-top:38px;padding-bottom:38px}
    .passos-home{grid-template-columns:repeat(2,minmax(0,1fr))}
  }
  @media(max-width:420px){.passos-home{grid-template-columns:1fr}}
</style>
<main class="hero-pleno">
  <img src="img/imagemhome.png" alt="Pátio com árvores e fachada envidraçada">
  <div class="botoes">
    <a class="btn" href="conferencias.php"><?= e(t('Ver Conferências', 'View conferences')) ?></a>
    <?php if ($podeCriarConferencias): ?>
      <a class="btn verde" href="criar-conferencia.php"><?= e(t('Criar Conferência', 'Create conference')) ?></a>
    <?php endif; ?>
  </div>
</main>
<section class="passo-a-passo" aria-labelledby="titulo-como-funciona">
  <div class="conteudo-home">
    <p class="rotulo-home"><?= e(t('Passo a passo', 'Step by step')) ?></p>
    <h1 id="titulo-como-funciona"><?= e(t('Como funciona', 'How it works')) ?></h1>
    <p class="introducao-home"><?= e(t('Da inscrição ao certificado, tudo acontece na plataforma.', 'From registration to certificate, everything happens on the platform.')) ?></p>
    <div class="passos-home">
      <article class="passo-home">
        <span class="numero-passo">1</span>
        <h2><?= e(t('Escolhe a conferência', 'Choose a conference')) ?></h2>
        <p><?= e(t('Presencial, online ou híbrida, com o teu perfil de inscrição: estudante, docente ou externo.', 'In person, online, or hybrid, with the registration profile that suits you.')) ?></p>
      </article>
      <article class="passo-home">
        <span class="numero-passo">2</span>
        <h2><?= e(t('Inscreve-te e paga', 'Register and pay')) ?></h2>
        <p><?= e(t('Cartão ou IBAN. Se escolhes pagar com IBAN poderas submeter o comprovativo na área de utilizador.', 'Pay by card or IBAN. If you choose to pay by IBAN, you can upload the payment receipt in your user area.')) ?></p>
      </article>
      <article class="passo-home">
        <span class="numero-passo">3</span>
        <h2><?= e(t('Recebe o bilhete ou o link', 'Get your ticket or link')) ?></h2>
        <p><?= e(t('Bilhete QR para a entrada ou link da transmissão em direto.', 'A QR ticket for entry or a link to the live stream.')) ?></p>
      </article>
      <article class="passo-home">
        <span class="numero-passo">4</span>
        <h2><?= e(t('Descarrega o certificado', 'Download your certificate')) ?></h2>
        <p><?= e(t('Depois da conferência, pede-o no teu histórico, na área de utilizador.', 'After the conference, request it from your history in the user area.')) ?></p>
      </article>
    </div>
  </div>
</section>
<section class="faq-home" aria-labelledby="titulo-faq">
  <div class="faq-conteudo">
    <p class="rotulo-home"><?= e(t('Dúvidas', 'Questions')) ?></p>
    <h2 id="titulo-faq"><?= e(t('Perguntas frequentes', 'Frequently asked questions')) ?></h2>
    <details>
      <summary><?= e(t('Posso inscrever-me com um email que não seja da UA?', 'Can I register with an email address not from the University of Aveiro?')) ?></summary>
      <p><?= e(t('Sim. Participantes internos e externos podem criar o perfil com qualquer email.', 'Yes. Internal and external participants can create a profile with any email address.')) ?></p>
    </details>
    <details>
      <summary><?= e(t('Quando recebo o link da transmissão online?', 'When will I receive the online streaming link?')) ?></summary>
      <p><?= e(t('O link é enviado para o email associado à inscrição. Se o pagamento precisar de confirmação, o link é enviado após essa confirmação.', 'The link is sent to the email address used for registration. If payment needs confirmation, the link is sent after it is confirmed.')) ?></p>
    </details>
    <details>
      <summary><?= e(t('Posso cancelar a inscrição e pedir reembolso?', 'Can I cancel my registration and request a refund?')) ?></summary>
      <p><?= e(t('Podes cancelar a assistência na área de utilizador 24 horas antes da conferência. A organização acompanha qualquer reembolso aplicável.', 'You can cancel your attendance in your user area up to 24 hours before the conference. The organizers handle any applicable refund.')) ?></p>
    </details>
    <details>
      <summary><?= e(t('Como obtenho o certificado de presença?', 'How do I get my attendance certificate?')) ?></summary>
      <p><?= e(t('A emissão do certificado depende da conferência. Para mais informações, contacta a organização através dos contactos indicados no site.', 'Certificate availability depends on the conference. For details, contact the organizers using the contact information on the site.')) ?></p>
    </details>
  </div>
</section>
<?php include __DIR__ . '/includes/rodape.php'; ?>