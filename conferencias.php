<?php
require __DIR__ . '/includes/funcoes.php';
$modo = $_GET['modo'] ?? '';
if (!isset(MODOS[$modo])) $modo = '';

$lista = [];
$erro_bd = '';
try {
    $lista = conferencias_todas();
    if ($modo) $lista = array_values(array_filter($lista, fn($c) => $c['modo'] === $modo));
} catch (Throwable $ex) {
    $erro_bd = $ex->getMessage();
}

$filtros = ['' => t('Todas', 'All'), 'online' => 'Online', 'presencial' => t('Presencial', 'In person'), 'hibrida' => t('Híbrido', 'Hybrid')];
$titulo = t('Conferências', 'Conferences');
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main>
  <div class="filtros">
    <?php foreach ($filtros as $v => $t): ?>
      <a class="chip<?= $v === $modo ? ' ativo' : '' ?>" href="conferencias.php<?= $v ? '?modo=' . $v : '' ?>"><?= e($t) ?></a>
    <?php endforeach; ?>
  </div>
  <div class="grelha">
    <?php if ($erro_bd): ?>
      <p class="erro">Não foi possível ler as conferências da base de dados:<br><?= e($erro_bd) ?></p>
    <?php elseif (!$lista): ?>
      <p>Não há conferências neste tipo. Experimente outro filtro.</p>
    <?php endif; ?>
    <?php foreach ($lista as $c): ?>
      <a class="cartao" href="conferencia.php?id=<?= (int)$c['id'] ?>">
        <?= img_html($c) ?>
        <div class="corpo">
          <h3><?= e($c['titulo']) ?></h3>
          <div class="data"><?= e(fmt_data($c['data_conferencia'])) ?></div>
          <div class="modo"><?= e(MODOS[$c['modo']]) ?> · ⓘ</div>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>
