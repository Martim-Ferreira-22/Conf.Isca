<?php
require __DIR__ . '/includes/funcoes.php';

$admin = db()->prepare('SELECT id_utilizador FROM utilizador WHERE id_utilizador = ? AND tipo_perfil = ?');
$admin->execute([(int)($_SESSION['utilizador_id'] ?? 0), 'administrador']);
$adminId = (int)($admin->fetchColumn() ?: 0);
if (!$adminId) {
    http_response_code(403);
    exit('Acesso reservado a administradores.');
}

$erro = '';
$sucesso = '';
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$csrfToken = $_SESSION['csrf_token'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!isset($_POST['csrf_token']) || !hash_equals($csrfToken, (string)$_POST['csrf_token'])) {
            throw new DomainException(t('Pedido inválido. Atualize a página e tente novamente.', 'Invalid request. Refresh the page and try again.'));
        }

        if (($_POST['acao'] ?? '') !== 'marcar_reembolso') {
            throw new DomainException(t('Ação inválida.', 'Invalid action.'));
        }

        $marcarReembolso = db()->prepare(
            "UPDATE Cancelamentos
             SET estado_reembolso = 'reembolsado', data_reembolso = NOW(), reembolsado_por = ?
             WHERE id_cancelamento = ? AND estado_reembolso = 'pendente'"
        );
        $marcarReembolso->execute([$adminId, (int)($_POST['id_cancelamento'] ?? 0)]);
        if ($marcarReembolso->rowCount() !== 1) {
            throw new DomainException(t('O reembolso já foi tratado ou o cancelamento não existe.', 'The refund has already been processed or the cancellation does not exist.'));
        }
        $sucesso = t('Reembolso marcado como efetuado.', 'Refund marked as completed.');
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    } catch (Throwable $ex) {
        $erro = t('Não foi possível atualizar o estado do reembolso.', 'Could not update the refund status.');
    }
}

$cancelamentos = db()->query(
    'SELECT id_cancelamento, id_inscricao_original, nome_utilizador, email_utilizador,
            nome_conferencia, data_conferencia, tipo_bilhete, preco_bilhete,
            metodo_pagamento, valor_pago, estado_pagamento, estado_reembolso,
            data_cancelamento, data_reembolso
     FROM Cancelamentos
     ORDER BY data_cancelamento DESC'
)->fetchAll();

$titulo = t('Cancelamentos e reembolsos', 'Cancellations and refunds');
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main>
  <h1><?= e(t('Cancelamentos e reembolsos', 'Cancellations and refunds')) ?></h1>
  <p><a class="btn" href="administrador.php">← <?= e(t('Administração', 'Administration')) ?></a></p>
  <?php if ($erro): ?><p class="erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
  <?php if ($sucesso): ?><p class="sucesso" role="status"><?= e($sucesso) ?></p><?php endif; ?>

  <?php if (!$cancelamentos): ?>
    <p><?= e(t('Ainda não existem cancelamentos.', 'There are no cancellations yet.')) ?></p>
  <?php else: ?>
    <div class="tabela-inscritos">
      <table>
        <thead>
          <tr>
            <th><?= e(t('Cancelamento', 'Cancellation')) ?></th>
            <th><?= e(t('Utilizador', 'User')) ?></th>
            <th><?= e(t('Conferência / bilhete', 'Conference / ticket')) ?></th>
            <th><?= e(t('Pagamento', 'Payment')) ?></th>
            <th><?= e(t('Reembolso', 'Refund')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($cancelamentos as $cancelamento): ?>
            <tr>
              <td>
                #<?= (int)$cancelamento['id_inscricao_original'] ?><br>
                <?= e($cancelamento['data_cancelamento']) ?>
              </td>
              <td>
                <?= e($cancelamento['nome_utilizador']) ?><br>
                <?= e($cancelamento['email_utilizador']) ?>
              </td>
              <td>
                <strong><?= e($cancelamento['nome_conferencia']) ?></strong><br>
                <?= e(fmt_data($cancelamento['data_conferencia'])) ?> · <?= e(fmt_hora($cancelamento['data_conferencia'])) ?><br>
                <?= e($cancelamento['tipo_bilhete']) ?> · <?= e(fmt_preco($cancelamento['preco_bilhete'])) ?>
              </td>
              <td>
                <?= $cancelamento['valor_pago'] !== null ? e(fmt_preco($cancelamento['valor_pago'])) : e(t('Sem pagamento confirmado', 'No confirmed payment')) ?><br>
                <?= e($cancelamento['metodo_pagamento'] ?? '—') ?>
              </td>
              <td>
                <?php if ($cancelamento['estado_reembolso'] === 'pendente'): ?>
                  <strong><?= e(t('Pendente', 'Pending')) ?></strong>
                  <form method="post" onsubmit="return confirm('<?= e(t('Confirma que já efetuou o reembolso fora do site?', 'Confirm that you have already issued the refund outside this site?')) ?>');">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="acao" value="marcar_reembolso">
                    <input type="hidden" name="id_cancelamento" value="<?= (int)$cancelamento['id_cancelamento'] ?>">
                    <button class="btn" type="submit"><?= e(t('Marcar reembolso efetuado', 'Mark as refunded')) ?></button>
                  </form>
                <?php elseif ($cancelamento['estado_reembolso'] === 'reembolsado'): ?>
                  <?= e(t('Reembolsado em ', 'Refunded on ')) . e((string)$cancelamento['data_reembolso']) ?>
                <?php else: ?>
                  <?= e(t('Não aplicável', 'Not applicable')) ?>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>
