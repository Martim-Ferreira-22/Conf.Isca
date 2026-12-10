<?php
require __DIR__ . '/includes/funcoes.php';

$s = db()->prepare('SELECT id_utilizador, nome, email, tipo_perfil FROM utilizador WHERE id_utilizador = ?');
$s->execute([(int)($_SESSION['utilizador_id'] ?? 0)]);
$admin = $s->fetch() ?: null;
if (!$admin || $admin['tipo_perfil'] !== 'administrador') {
    render_acesso_negado(t('Acesso reservado a administradores.', 'Access restricted to administrators.'));
}

$erro = '';
$sucesso = '';
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$csrfToken = $_SESSION['csrf_token'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!isset($_POST['csrf_token']) || !hash_equals($csrfToken, (string)$_POST['csrf_token'])) {
            throw new RuntimeException('Pedido inválido. Atualize a página e tente novamente.');
        }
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
            if ($perfil === 'professor') {
                $pdo->prepare('UPDATE utilizador SET tipo_perfil = ? WHERE id_utilizador = ?')->execute([$perfil, $id]);
            } else {
                $pdo->prepare('UPDATE utilizador SET tipo_perfil = ?, pode_criar_conferencias = 0 WHERE id_utilizador = ?')->execute([$perfil, $id]);
            }
            $sucesso = 'Perfil atualizado.';
        } elseif (($_POST['acao'] ?? '') === 'permissao_conferencias') {
            if ($id === (int)$admin['id_utilizador']) {
                throw new RuntimeException('Não pode modificar as permissões da sua própria conta.');
            }
            $permitir = (string)($_POST['pode_criar_conferencias'] ?? '');
            if (!in_array($permitir, ['0', '1'], true)) {
                throw new RuntimeException('Permissão inválida.');
            }
            $perfilQuery = $pdo->prepare('SELECT tipo_perfil FROM utilizador WHERE id_utilizador = ?');
            $perfilQuery->execute([$id]);
            if ($perfilQuery->fetchColumn() !== 'professor') {
                throw new RuntimeException('Só é possível alterar esta permissão para contas de professor.');
            }
            $pdo->prepare('UPDATE utilizador SET pode_criar_conferencias = ? WHERE id_utilizador = ?')
                ->execute([(int)$permitir, $id]);
            $sucesso = $permitir === '1'
                ? 'Permissão para criar conferências concedida.'
                : 'Permissão para criar conferências retirada.';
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

$utilizadores = db()->query('SELECT id_utilizador, nome, email, tipo_perfil, pode_criar_conferencias FROM utilizador ORDER BY nome')->fetchAll();
$titulo = t('Gerir utilizadores', 'Manage users');
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main>
  <h1><?= e(t('Gerir utilizadores', 'Manage users')) ?></h1>
  <p><a class="btn" href="administrador.php">← <?= e(t('Voltar à administração', 'Back to administration')) ?></a></p>
  <?php if ($erro): ?><p class="erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
  <?php if ($sucesso): ?><p class="sucesso" role="status"><?= e($sucesso) ?></p><?php endif; ?>
  <div class="tabela-admin tabela-admin-utilizadores">
    <?php foreach ($utilizadores as $u): ?>
      <div class="linha-admin linha-utilizador-admin">
        <span class="identidade-utilizador"><strong><?= e($u['nome']) ?></strong><br><?= e($u['email']) ?></span>
        <?php if ((int)$u['id_utilizador'] === (int)$admin['id_utilizador']): ?>
          <span>Administrador atual</span>
        <?php else: ?>
          <div class="acoes-utilizador">
            <form method="post">
              <input type="hidden" name="acao" value="perfil">
              <input type="hidden" name="id_utilizador" value="<?= (int)$u['id_utilizador'] ?>">
              <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
              <select class="campo seletor-perfil-utilizador" name="tipo_perfil" aria-label="Perfil de <?= e($u['nome']) ?>">
                <?php foreach (['estudante'=>'Estudante','professor'=>'Professor','administrador'=>'Administrador'] as $valor => $label): ?>
                  <option value="<?= $valor ?>"<?= $u['tipo_perfil'] === $valor ? ' selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
              </select>
              <button class="btn" type="submit">Guardar</button>
            </form>
            <?php if ($u['tipo_perfil'] === 'professor'): ?>
              <form method="post">
                <input type="hidden" name="acao" value="permissao_conferencias">
                <input type="hidden" name="id_utilizador" value="<?= (int)$u['id_utilizador'] ?>">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <button class="btn <?= !empty($u['pode_criar_conferencias']) ? 'btn-perigo' : 'verde' ?>" type="submit" name="pode_criar_conferencias" value="<?= !empty($u['pode_criar_conferencias']) ? '0' : '1' ?>">
                  <?= !empty($u['pode_criar_conferencias']) ? 'Retirar permissão' : 'Autorizar a criar conferências' ?>
                </button>
              </form>
            <?php endif; ?>
            <form method="post" data-confirm="<?= e(t('Eliminar este utilizador e as suas inscrições?', 'Delete this user and their registrations?')) ?>">
              <input type="hidden" name="acao" value="eliminar">
              <input type="hidden" name="id_utilizador" value="<?= (int)$u['id_utilizador'] ?>">
              <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
              <button class="btn" type="submit">Eliminar</button>
            </form>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>
