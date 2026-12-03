<?php
require __DIR__ . '/includes/funcoes.php';

$s = db()->prepare('SELECT id_utilizador, nome, email, tipo_perfil FROM utilizador WHERE id_utilizador = ?');
$s->execute([(int)($_SESSION['utilizador_id'] ?? 0)]);
$admin = $s->fetch() ?: null;
if (!$admin || $admin['tipo_perfil'] !== 'administrador') {
    http_response_code(403);
    exit('Acesso reservado a administradores.');
}

$erro = '';
$sucesso = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $id = (int)($_POST['id_utilizador'] ?? 0);
        $pdo = db();
        if (($_POST['acao'] ?? '') === 'perfil') {
            $perfil = $_POST['tipo_perfil'] ?? '';
            if ($id === (int)$admin['id_utilizador']) {
                throw new RuntimeException('Não pode modificar o seu próprio perfil.');
            }
            if (!in_array($perfil, ['estudante', 'professor', 'administrador'], true)) {
                throw new RuntimeException('Perfil inválido.');
            }
            $pdo->prepare('UPDATE utilizador SET tipo_perfil = ? WHERE id_utilizador = ?')->execute([$perfil, $id]);
            $sucesso = 'Perfil atualizado.';
        } elseif (($_POST['acao'] ?? '') === 'eliminar') {
            if ($id === (int)$admin['id_utilizador']) {
                throw new RuntimeException('Não pode eliminar a sua própria conta.');
            }
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE Cancelamentos SET nome_utilizador = ?, email_utilizador = ? WHERE id_utilizador = ?')
                ->execute(['Conta eliminada', 'apagada-' . $id . '@invalid.invalid', $id]);
            $pdo->prepare('DELETE p FROM Pagamentos p INNER JOIN `Inscrições` i ON i.id_inscricoes = p.inscricao_id WHERE i.utilizador_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM `Inscrições` WHERE utilizador_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM utilizador WHERE id_utilizador = ?')->execute([$id]);
            $pdo->commit();
            $sucesso = 'Utilizador eliminado.';
        } else {
            throw new RuntimeException('Ação inválida.');
        }
    } catch (Throwable $ex) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        $erro = 'Não foi possível concluir a operação: ' . $ex->getMessage();
    }
}

$utilizadores = db()->query('SELECT id_utilizador, nome, email, tipo_perfil FROM utilizador ORDER BY nome')->fetchAll();
$titulo = t('Gerir utilizadores', 'Manage users');
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main>
  <h1><?= e(t('Gerir utilizadores', 'Manage users')) ?></h1>
  <p><a href="administrador.php">← Administração</a></p>
  <?php if ($erro): ?><p class="erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
  <?php if ($sucesso): ?><p class="sucesso" role="status"><?= e($sucesso) ?></p><?php endif; ?>
  <div class="tabela-admin">
    <?php foreach ($utilizadores as $u): ?>
      <div class="linha-admin">
        <span><strong><?= e($u['nome']) ?></strong><br><?= e($u['email']) ?></span>
        <?php if ((int)$u['id_utilizador'] === (int)$admin['id_utilizador']): ?>
          <span>Administrador atual</span>
        <?php else: ?>
          <form method="post">
            <input type="hidden" name="acao" value="perfil">
            <input type="hidden" name="id_utilizador" value="<?= (int)$u['id_utilizador'] ?>">
            <select class="campo" name="tipo_perfil" aria-label="Perfil de <?= e($u['nome']) ?>">
              <?php foreach (['estudante'=>'Estudante','professor'=>'Professor','administrador'=>'Administrador'] as $valor => $label): ?>
                <option value="<?= $valor ?>"<?= $u['tipo_perfil'] === $valor ? ' selected' : '' ?>><?= $label ?></option>
              <?php endforeach; ?>
            </select>
            <button class="btn" type="submit">Guardar</button>
          </form>
          <form method="post" onsubmit="return confirm('Eliminar este utilizador e as suas inscrições?');">
            <input type="hidden" name="acao" value="eliminar">
            <input type="hidden" name="id_utilizador" value="<?= (int)$u['id_utilizador'] ?>">
            <button class="btn" type="submit">Eliminar</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>
