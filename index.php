<?php
require __DIR__ . '/includes/funcoes.php';
$titulo = t('Conferências ISCA', 'ISCA Conferences'); $logo = true; $mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<style>
  body{height:100vh;height:100dvh}
  main.hero-pleno{position:relative;flex:1 1 0;min-height:240px;padding:0;overflow:hidden;
    display:flex;align-items:flex-end;justify-content:center;background:#000}
  main.hero-pleno > img{position:absolute;top:0;left:0;width:100%;height:100%;object-fit:cover;object-position:center}
  main.hero-pleno::after{content:"";position:absolute;left:0;right:0;bottom:0;height:45%;
    background:linear-gradient(transparent,rgba(0,0,0,.55))}
  main.hero-pleno .botoes{position:relative;z-index:1;display:flex;gap:14px;flex-wrap:wrap;justify-content:center;padding:0 16px 40px}
  main.hero-pleno .btn{border-color:var(--verde)}
  main.hero-pleno .btn.verde{color:#000}
</style>
<main class="hero-pleno">
  <img src="img/imagemhome.png" alt="Pátio com árvores e fachada envidraçada">
  <div class="botoes">
    <a class="btn" href="conferencias.php"><?= e(t('Ver Conferências', 'View conferences')) ?></a>
    <?php if (in_array($tipoUtilizadorAtual, ['professor', 'administrador'], true)): ?>
      <a class="btn verde" href="criar-conferencia.php"><?= e(t('Criar Conferência', 'Create conference')) ?></a>
    <?php endif; ?>
  </div>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>