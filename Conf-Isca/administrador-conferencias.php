<?php
require __DIR__ . '/includes/funcoes.php';

$s = db()->prepare('SELECT id_utilizador, tipo_perfil FROM utilizador WHERE id_utilizador = ?');
$s->execute([(int)($_SESSION['utilizador_id'] ?? 0)]);
$utilizadorAtual = $s->fetch();
if (!$utilizadorAtual || !in_array($utilizadorAtual['tipo_perfil'], ['administrador', 'professor'], true)) {
    http_response_code(403);
    exit('Acesso reservado a administradores e criadores de conferências.');
}
$ehAdministrador = $utilizadorAtual['tipo_perfil'] === 'administrador';

$erro = '';
$sucesso = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'eliminar' && $ehAdministrador) {
    try {
        $id = (int)($_POST['id_conferencia'] ?? 0);
        $pdo = db();
        $pdo->beginTransaction();
        $pdo->prepare('DELETE p FROM Pagamentos p INNER JOIN `Inscrições` i ON i.id_inscricoes = p.inscricao_id WHERE i.conferencia_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM `Inscrições` WHERE conferencia_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM `Tipo de bilhete` WHERE conferencia_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM Conferencias WHERE id_conferencia = ?')->execute([$id]);
        $pdo->commit();
        $sucesso = 'Conferência eliminada.';
    } catch (Throwable $ex) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        $erro = 'Não foi possível eliminar a conferência: ' . $ex->getMessage();
    }
}

if ($ehAdministrador) {
    $conferencias = db()->query('SELECT id_conferencia, nome, data_hora, tipo_conferencia FROM Conferencias ORDER BY data_hora DESC')->fetchAll();
} else {
    $conferenciasQuery = db()->prepare(
        'SELECT id_conferencia, nome, data_hora, tipo_conferencia
         FROM Conferencias WHERE criado_por = ? ORDER BY data_hora DESC'
    );
    $conferenciasQuery->execute([(int)$utilizadorAtual['id_utilizador']]);
    $conferencias = $conferenciasQuery->fetchAll();
}
$titulo = t('Gerir conferências', 'Manage conferences');
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main>
  <h1><?= e(t('Gerir conferências', 'Manage conferences')) ?></h1>
  <?php if ($ehAdministrador): ?>
    <p><a href="administrador.php">← Administração</a></p>
  <?php endif; ?>
  <?php if ($erro): ?><p class="erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
  <?php if ($sucesso): ?><p class="sucesso" role="status"><?= e($sucesso) ?></p><?php endif; ?>
  <div class="tabela-admin">
    <?php foreach ($conferencias as $c): ?>
      <div class="linha-admin">
        <span><strong><?= e($c['nome']) ?></strong><br><?= e($c['data_hora']) ?> · <?= e($c['tipo_conferencia']) ?></span>
        <a class="btn" href="conferencia.php?id=<?= (int)$c['id_conferencia'] ?>">Ver</a>
        <a class="btn" href="administrador-inscritos.php?id=<?= (int)$c['id_conferencia'] ?>">Inscritos</a>
        <a class="btn" href="editar-conferencia.php?id=<?= (int)$c['id_conferencia'] ?>">Editar</a>
        <?php if ($ehAdministrador): ?>
          <form method="post" onsubmit="return confirm('Eliminar esta conferência, bilhetes e inscrições?');">
            <input type="hidden" name="acao" value="eliminar">
            <input type="hidden" name="id_conferencia" value="<?= (int)$c['id_conferencia'] ?>">
            <button class="btn" type="submit">Eliminar</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>
