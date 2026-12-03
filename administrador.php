<?php
require __DIR__ . '/includes/funcoes.php';

$s = db()->prepare('SELECT tipo_perfil FROM utilizador WHERE id_utilizador = ?');
$s->execute([(int)($_SESSION['utilizador_id'] ?? 0)]);
if ($s->fetchColumn() !== 'administrador') {
    http_response_code(403);
    exit('Acesso reservado a administradores.');
}

$nUtilizadores = (int)db()->query('SELECT COUNT(*) FROM utilizador')->fetchColumn();
$nConferencias = (int)db()->query('SELECT COUNT(*) FROM Conferencias')->fetchColumn();
$nReembolsosPendentes = (int)db()->query("SELECT COUNT(*) FROM Cancelamentos WHERE estado_reembolso = 'pendente'")->fetchColumn();
$titulo = t('Administração', 'Administration');
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main>
  <h1><?= e(t('Administração', 'Administration')) ?></h1>
  <div class="tabela-admin">
    <div class="linha-admin">
      <span><strong><?= e(t('Utilizadores', 'Users')) ?></strong><br><?= $nUtilizadores ?> <?= e(t('utilizadores registados', 'registered users')) ?></span>
      <a class="btn verde" href="administrador-utilizadores.php"><?= e(t('Gerir utilizadores', 'Manage users')) ?></a>
    </div>
    <div class="linha-admin">
      <span><strong><?= e(t('Conferências', 'Conferences')) ?></strong><br><?= $nConferencias ?> <?= e(t('conferências registadas', 'registered conferences')) ?></span>
      <a class="btn verde" href="administrador-conferencias.php"><?= e(t('Gerir conferências', 'Manage conferences')) ?></a>
    </div>
    <div class="linha-admin">
      <span><strong><?= e(t('Cancelamentos e reembolsos', 'Cancellations and refunds')) ?></strong><br><?= $nReembolsosPendentes ?> <?= e(t('reembolsos pendentes', 'pending refunds')) ?></span>
      <a class="btn verde" href="administrador-cancelamentos.php"><?= e(t('Ver cancelamentos', 'View cancellations')) ?></a>
    </div>
  </div>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>
