<?php
require __DIR__ . '/includes/funcoes.php';
$i = null; $c = null;
if (!empty($_SESSION['ultima_inscricao'])) {
    $s = db()->prepare('SELECT i.conferencia_id, u.nome, u.email
        FROM `Inscrições` i JOIN utilizador u ON u.id_utilizador = i.utilizador_id WHERE i.id_inscricoes = ?');
    $s->execute([(int)$_SESSION['ultima_inscricao']]);
    $i = $s->fetch() ?: null;
    if ($i) $c = obter_conferencia((int)$i['conferencia_id']);
}
$titulo = 'Inscrição confirmada';
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main>
<?php if (!$i || !$c): ?>
  <p class="erro">Não há nenhuma inscrição para mostrar. <a href="conferencias.php">Ver conferências</a></p>
<?php else: ?>
  <div class="conf">
    <?= img_html($c) ?>
    <div class="conf-quadro">
      <div class="conf-info">
      <h1><?= e($c['titulo']) ?></h1>
      <p><strong><?= e(t('Data:', 'Date:')) ?></strong> <?= e(fmt_data($c['data_conferencia'])) ?></p>
      <p><strong><?= e(t('Hora:', 'Time:')) ?></strong> <?= e(fmt_hora($c['data_conferencia'])) ?></p>
      <p><strong><?= e(t('Local:', 'Location:')) ?></strong> <?= e($c['local_conf']) ?></p>
      </div>
      <div class="linha">
        <div class="nome"><?= e($i['nome'] ?: $i['email']) ?></div>
        <div>
        <p class="ok">Inscrição realizada com sucesso <b>✔</b></p>
        <a class="btn" href="utilizador.php">Ir para a área do utilizador</a>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>
