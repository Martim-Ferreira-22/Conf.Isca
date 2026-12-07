<?php
require __DIR__ . '/includes/funcoes.php';
$c = obter_conferencia((int)($_GET['id'] ?? 0));
$jaInscrito = false;
if ($c && !empty($_SESSION['utilizador_id'])) {
    $inscricao = db()->prepare(
        'SELECT 1 FROM `Inscrições` WHERE conferencia_id = ? AND utilizador_id = ? LIMIT 1'
    );
    $inscricao->execute([(int)$c['id'], (int)$_SESSION['utilizador_id']]);
    $jaInscrito = (bool)$inscricao->fetchColumn();
}
if (!$c) http_response_code(404);
$titulo = $c['titulo'] ?? t('Conferência não encontrada', 'Conference not found');
include __DIR__ . '/includes/cabecalho.php';
?>
<main>
<?php if (!$c): ?>
  <p class="erro"><?= e(t('Conferência não encontrada.', 'Conference not found.')) ?> <a href="conferencias.php"><?= e(t('Ver todas as conferências', 'View all conferences')) ?></a></p>
<?php else: ?>
  <div class="duas">
    <aside>
      <?= img_html($c) ?>
      <div class="preco"><?= e(texto_preco($c)) ?></div>
    </aside>
    <section>
      <h1><?= e($c['titulo']) ?></h1>
      <p class="data"><?= e(fmt_data($c['data_conferencia'])) ?></p>
      <p><?= e($c['local_conf']) ?> · <?= e(fmt_hora($c['data_conferencia'])) ?> · <?= e(MODOS[$c['modo']]) ?></p>
      <?php if ($jaInscrito): ?>
        <span class="btn desativado" aria-disabled="true"><?= e(t('Já está inscrito', 'Already registered')) ?></span>
      <?php else: ?>
        <a class="btn" href="inscricao.php?id=<?= (int)$c['id'] ?>"><?= e(t('Inscrever-se', 'Register')) ?></a>
      <?php endif; ?>
      <?php if (!empty($c['titulo_artigo'])): ?>
        <p class="artigo-conferencia"><strong>Artigo a apresentar:</strong> <?= e($c['titulo_artigo']) ?></p>
      <?php endif; ?>
      <div class="caixa"><?= e($c['descricao']) ?></div>
    </section>
  </div>
<?php endif; ?>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>
