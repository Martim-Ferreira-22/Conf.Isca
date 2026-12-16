<?php
require __DIR__ . '/includes/funcoes.php';

$utilizadorQuery = db()->prepare('SELECT id_utilizador, tipo_perfil FROM utilizador WHERE id_utilizador = ?');
$utilizadorQuery->execute([(int)($_SESSION['utilizador_id'] ?? 0)]);
$utilizadorAtual = $utilizadorQuery->fetch();
if (!$utilizadorAtual || !in_array($utilizadorAtual['tipo_perfil'], ['administrador', 'professor'], true)) {
    render_acesso_negado(t('Acesso reservado a administradores e professores.', 'Access is restricted to administrators and professors.'));
}
$utilizadorId = (int)$utilizadorAtual['id_utilizador'];
$ehAdministrador = $utilizadorAtual['tipo_perfil'] === 'administrador';

$erro = '';
$sucesso = '';
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$csrfToken = $_SESSION['csrf_token'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = null;
    try {
        if (!isset($_POST['csrf_token']) || !hash_equals($csrfToken, (string)$_POST['csrf_token'])) {
            throw new DomainException(t('Pedido inválido. Atualize a página e tente novamente.', 'Invalid request. Refresh the page and try again.'));
        }
        if (($_POST['acao'] ?? '') !== 'confirmar_iban') {
            throw new DomainException(t('Ação inválida.', 'Invalid action.'));
        }

        $pdo = db();
        $pdo->beginTransaction();
        $sqlPagamento = 
            'SELECT p.id_pagamento, p.inscricao_id, p.metodo_pagamento, p.estado,
                    (p.comprovativo_ficheiro IS NOT NULL AND LENGTH(p.comprovativo_ficheiro) > 0) AS tem_comprovativo,
                    i.estado AS estado_inscricao, c.criado_por
             FROM Pagamentos p
             INNER JOIN `Inscrições` i ON i.id_inscricoes = p.inscricao_id
             INNER JOIN Conferencias c ON c.id_conferencia = i.conferencia_id
             WHERE p.id_pagamento = ?';
        $parametrosPagamento = [(int)($_POST['id_pagamento'] ?? 0)];
        if (!$ehAdministrador) {
            $sqlPagamento .= ' AND c.criado_por = ?';
            $parametrosPagamento[] = $utilizadorId;
        }
        $sqlPagamento .= ' FOR UPDATE';
        $consulta = $pdo->prepare($sqlPagamento);
        $consulta->execute($parametrosPagamento);
        $pagamento = $consulta->fetch();
        if (!$pagamento || $pagamento['metodo_pagamento'] !== 'iban_teste' || $pagamento['estado'] !== 'aguarda_confirmacao') {
            throw new DomainException(t('Este pagamento já foi tratado ou não pode ser confirmado manualmente.', 'This payment has already been processed or cannot be manually confirmed.'));
        }
        if (!$pagamento['tem_comprovativo']) {
            throw new DomainException(t('Ainda não foi enviado um comprovativo para este pagamento.', 'No proof has been uploaded for this payment yet.'));
        }

        $pdo->prepare(
            "UPDATE Pagamentos SET estado = 'pago_teste', data_confirmacao = NOW()
             WHERE id_pagamento = ? AND estado = 'aguarda_confirmacao'"
        )->execute([(int)$pagamento['id_pagamento']]);
        $confirmarInscricao = $pdo->prepare(
            "UPDATE `Inscrições` SET estado = 'confirmada'
             WHERE id_inscricoes = ? AND estado = 'pendente'"
        );
        $confirmarInscricao->execute([(int)$pagamento['inscricao_id']]);
        if ($confirmarInscricao->rowCount() !== 1) {
            throw new DomainException(t('Não foi possível confirmar a inscrição.', 'Could not confirm the registration.'));
        }

        $pdo->commit();
        $sucesso = t('Pagamento de demonstração confirmado.', 'Demo payment confirmed.');
    } catch (DomainException $ex) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
        $erro = $ex->getMessage();
    } catch (Throwable $ex) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
        error_log('Manual payment confirmation failed: ' . get_class($ex));
        $erro = t('Não foi possível confirmar o pagamento.', 'Could not confirm the payment.');
    }
}

$sqlPagamentos = 
    "SELECT p.id_pagamento, p.inscricao_id, p.metodo_pagamento, p.fatura_total, p.estado,
            (p.comprovativo_ficheiro IS NOT NULL AND LENGTH(p.comprovativo_ficheiro) > 0) AS tem_comprovativo,
            p.data_emissao, u.nome, u.email, c.nome AS conferencia, c.data_hora, t.tipo_bilhete
     FROM Pagamentos p
     INNER JOIN `Inscrições` i ON i.id_inscricoes = p.inscricao_id
     INNER JOIN utilizador u ON u.id_utilizador = i.utilizador_id
     INNER JOIN Conferencias c ON c.id_conferencia = i.conferencia_id
     INNER JOIN `Tipo de bilhete` t ON t.id_bilhete = i.tipo_bilhete_id
     WHERE p.estado = 'aguarda_confirmacao'";
$parametrosLista = [];
if (!$ehAdministrador) {
    $sqlPagamentos .= ' AND c.criado_por = ?';
    $parametrosLista[] = $utilizadorId;
}
$sqlPagamentos .= ' ORDER BY p.data_emissao';
$consultaPagamentos = db()->prepare($sqlPagamentos);
$consultaPagamentos->execute($parametrosLista);
$pagamentos = $consultaPagamentos->fetchAll();

$titulo = t('Pagamentos pendentes', 'Pending payments');
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main>
  <h1><?= e(t('Pagamentos pendentes', 'Pending payments')) ?></h1>
  <p><a class="btn" href="<?= $ehAdministrador ? 'administrador.php' : 'administrador-conferencias.php' ?>">← <?= e($ehAdministrador ? t('Administração', 'Administration') : t('Minhas conferências', 'My conferences')) ?></a></p>
  <?php if (!$ehAdministrador): ?>
    <p><?= e(t('São apresentados apenas pagamentos pendentes das conferências criadas por si.', 'Only pending payments for conferences you created are shown.')) ?></p>
  <?php endif; ?>
  <?php if ($erro): ?><p class="erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
  <?php if ($sucesso): ?><p class="sucesso" role="status"><?= e($sucesso) ?></p><?php endif; ?>
  <?php if (!$pagamentos): ?>
    <p><?= e(t('Não existem pagamentos a aguardar confirmação.', 'There are no payments awaiting confirmation.')) ?></p>
  <?php else: ?>
    <div class="tabela-inscritos">
      <table>
        <thead>
          <tr>
            <th><?= e(t('Utilizador', 'User')) ?></th>
            <th><?= e(t('Conferência / bilhete', 'Conference / ticket')) ?></th>
            <th><?= e(t('Valor', 'Amount')) ?></th>
            <th><?= e(t('Método / estado', 'Method / status')) ?></th>
            <th><?= e(t('Ação', 'Action')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($pagamentos as $pagamento): ?>
            <tr>
              <td><?= e($pagamento['nome']) ?><br><?= e($pagamento['email']) ?></td>
              <td>
                <strong><?= e($pagamento['conferencia']) ?></strong><br>
                <?= e(fmt_data($pagamento['data_hora'])) ?> · <?= e($pagamento['tipo_bilhete']) ?>
              </td>
              <td><?= e(fmt_preco($pagamento['fatura_total'])) ?></td>
              <td>
                <?= e($pagamento['metodo_pagamento'] === 'iban_teste'
                    ? t('IBAN de demonstração', 'Demo IBAN')
                    : t('Cartão de demonstração', 'Demo card')) ?><br>
                <?= e(t('A aguardar confirmação', 'Awaiting confirmation')) ?>
              </td>
              <td>
                <?php if ($pagamento['metodo_pagamento'] === 'iban_teste'): ?>
                  <?php if ($pagamento['tem_comprovativo']): ?>
                    <div class="acoes-comprovativo">
                      <a class="btn abrir-comprovativo" href="comprovativo.php?id=<?= (int)$pagamento['id_pagamento'] ?>"><?= e(t('Ver comprovativo', 'View proof')) ?></a>
                      <form method="post" data-confirm="<?= e(t('Confirmar que verificou o comprovativo e o pagamento?', 'Confirm that you verified the proof and payment?')) ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="acao" value="confirmar_iban">
                        <input type="hidden" name="id_pagamento" value="<?= (int)$pagamento['id_pagamento'] ?>">
                        <button class="btn" type="submit"><?= e(t('Confirmar pagamento', 'Confirm payment')) ?></button>
                      </form>
                    </div>
                  <?php else: ?>
                    <?= e(t('À espera do comprovativo', 'Waiting for proof')) ?>
                  <?php endif; ?>
                <?php else: ?>
                  <?= e(t('Confirmação automática do cartão de demonstração', 'Demo card is confirmed automatically')) ?>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
  <dialog class="modal-comprovativo" id="modal-comprovativo" aria-label="<?= e(t('Comprovativo de pagamento', 'Payment proof')) ?>">
    <form method="dialog">
      <button class="btn" type="submit"><?= e(t('Fechar', 'Close')) ?></button>
    </form>
    <iframe id="visualizador-comprovativo" title="<?= e(t('Comprovativo de pagamento', 'Payment proof')) ?>"></iframe>
  </dialog>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>
