<?php
require __DIR__ . '/includes/funcoes.php';

$utilizadorId = (int)($_SESSION['utilizador_id'] ?? 0);
if (!$utilizadorId) {
    $destino = 'administrador-codigos-desconto.php?id=' . (int)($_GET['id'] ?? 0);
    header('Location: entrar.php?redirecionar=' . rawurlencode($destino));
    exit;
}

$perfilQuery = db()->prepare('SELECT tipo_perfil FROM utilizador WHERE id_utilizador = ?');
$perfilQuery->execute([$utilizadorId]);
$perfil = $perfilQuery->fetchColumn();
if (!in_array($perfil, ['administrador', 'professor'], true)) {
    render_acesso_negado(t('Apenas professores e administradores podem gerir códigos de desconto.', 'Only professors and administrators can manage discount codes.'));
}

$conferenciaId = (int)($_GET['id'] ?? $_POST['id_conferencia'] ?? 0);
$conferenciaQuery = db()->prepare('SELECT id_conferencia, nome, criado_por FROM Conferencias WHERE id_conferencia = ?');
$conferenciaQuery->execute([$conferenciaId]);
$conferencia = $conferenciaQuery->fetch();
if (!$conferencia) {
    render_pagina_nao_encontrada(t('Conferência não encontrada.', 'Conference not found.'));
}
if ($perfil !== 'administrador' && (int)$conferencia['criado_por'] !== $utilizadorId) {
    render_acesso_negado(t('Não tem permissão para gerir esta conferência.', 'You are not allowed to manage this conference.'));
}

$erro = '';
$sucesso = '';
$novoCodigo = ['codigo' => '', 'tipo_desconto' => 'percentagem', 'valor' => '', 'data_validade' => ''];
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$csrfToken = $_SESSION['csrf_token'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = null;
    try {
        if (!isset($_POST['csrf_token']) || !hash_equals($csrfToken, (string)$_POST['csrf_token'])) {
            throw new DomainException(t('Pedido inválido. Atualize a página e tente novamente.', 'Invalid request. Refresh the page and try again.'));
        }

        $pdo = db();
        $acao = (string)($_POST['acao'] ?? '');
        if ($acao === 'desativar') {
            $desativar = $pdo->prepare(
                'UPDATE CodigosDesconto SET ativo = 0
                 WHERE id_codigo = ? AND conferencia_id = ? AND ativo = 1'
            );
            $desativar->execute([(int)($_POST['id_codigo'] ?? 0), $conferenciaId]);
            if ($desativar->rowCount() !== 1) {
                throw new DomainException(t('O código não existe ou já está desativado.', 'The code does not exist or is already disabled.'));
            }
            $sucesso = t('Código de desconto desativado.', 'Discount code disabled.');
        } elseif ($acao === 'eliminar') {
            $eliminar = $pdo->prepare(
                'DELETE FROM CodigosDesconto WHERE id_codigo = ? AND conferencia_id = ?'
            );
            $eliminar->execute([(int)($_POST['id_codigo'] ?? 0), $conferenciaId]);
            if ($eliminar->rowCount() !== 1) {
                throw new DomainException(t('O código não existe ou já foi apagado.', 'The code does not exist or has already been deleted.'));
            }
            $sucesso = t(
                'Código apagado. Os descontos de inscrições anteriores mantêm-se.',
                'Code deleted. Discounts on previous registrations are retained.'
            );
        } elseif ($acao === 'criar') {
            $novoCodigo['codigo'] = strtoupper(trim((string)($_POST['codigo'] ?? '')));
            $novoCodigo['tipo_desconto'] = (string)($_POST['tipo_desconto'] ?? '');
            $novoCodigo['valor'] = trim(str_replace(',', '.', (string)($_POST['valor'] ?? '')));
            $novoCodigo['data_validade'] = trim((string)($_POST['data_validade'] ?? ''));

            if (!preg_match('/^[A-Z0-9][A-Z0-9-]{2,31}$/', $novoCodigo['codigo'])) {
                throw new DomainException(t('O código deve ter 3 a 32 letras, números ou hífen.', 'The code must contain 3 to 32 letters, numbers, or hyphens.'));
            }
            if (!in_array($novoCodigo['tipo_desconto'], ['percentagem', 'valor_fixo'], true)
                || !is_numeric($novoCodigo['valor'])
                || (float)$novoCodigo['valor'] <= 0
                || (float)$novoCodigo['valor'] > 99999999.99
                || ($novoCodigo['tipo_desconto'] === 'percentagem' && (float)$novoCodigo['valor'] > 100)) {
                throw new DomainException(t('Indique um desconto válido. A percentagem não pode ultrapassar 100%.', 'Enter a valid discount. The percentage cannot exceed 100%.'));
            }

            $dataValidade = null;
            if ($novoCodigo['data_validade'] !== '') {
                $dataValidadeObj = DateTime::createFromFormat('!Y-m-d\TH:i', $novoCodigo['data_validade']);
                $errosData = DateTime::getLastErrors();
                if (!$dataValidadeObj
                    || ($errosData && ($errosData['warning_count'] || $errosData['error_count']))
                    || $dataValidadeObj->format('Y-m-d\TH:i') !== $novoCodigo['data_validade']
                    || $dataValidadeObj <= new DateTime()) {
                    throw new DomainException(t('A data de validade deve ser futura e válida.', 'The expiry date must be valid and in the future.'));
                }
                $dataValidade = $dataValidadeObj->format('Y-m-d H:i:s');
            }

            $criar = $pdo->prepare(
                'INSERT INTO CodigosDesconto (conferencia_id, codigo, tipo_desconto, valor, data_validade)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $criar->execute([
                $conferenciaId,
                $novoCodigo['codigo'],
                $novoCodigo['tipo_desconto'],
                number_format((float)$novoCodigo['valor'], 2, '.', ''),
                $dataValidade,
            ]);
            $novoCodigo = ['codigo' => '', 'tipo_desconto' => 'percentagem', 'valor' => '', 'data_validade' => ''];
            $sucesso = t('Código de desconto criado.', 'Discount code created.');
        } else {
            throw new DomainException(t('Ação inválida.', 'Invalid action.'));
        }
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    } catch (PDOException $ex) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
        if ($ex->getCode() === '23000') {
            $erro = t('Já existe esse código nesta conferência.', 'That code already exists for this conference.');
        } else {
            error_log('Discount code operation failed: ' . get_class($ex));
            $erro = t('Não foi possível atualizar o código de desconto.', 'Could not update the discount code.');
        }
    } catch (Throwable $ex) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
        error_log('Discount code operation failed: ' . get_class($ex));
        $erro = t('Não foi possível atualizar o código de desconto.', 'Could not update the discount code.');
    }
}

$codigosQuery = db()->prepare(
    'SELECT id_codigo, codigo, tipo_desconto, valor, data_validade, ativo
     FROM CodigosDesconto WHERE conferencia_id = ? ORDER BY criado_em DESC, id_codigo DESC'
);
$codigosQuery->execute([$conferenciaId]);
$codigos = $codigosQuery->fetchAll();

$titulo = t('Códigos de desconto', 'Discount codes');
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main>
  <div class="form-criar">
    <p><a class="btn" href="administrador-conferencias.php">← <?= e(t('Voltar às conferências', 'Back to conferences')) ?></a></p>
    <h1><?= e(t('Códigos de desconto', 'Discount codes')) ?></h1>
    <h2><?= e($conferencia['nome']) ?></h2>
    <?php if ($erro): ?><p class="erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
    <?php if ($sucesso): ?><p class="sucesso" role="status"><?= e($sucesso) ?></p><?php endif; ?>

    <form method="post">
      <input type="hidden" name="acao" value="criar">
      <input type="hidden" name="id_conferencia" value="<?= $conferenciaId ?>">
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <fieldset>
        <legend><?= e(t('Criar código', 'Create code')) ?></legend>
        <div class="campos campos-pagamento">
          <label>
            <?= e(t('Código', 'Code')) ?>
            <input class="campo-conta" type="text" name="codigo" value="<?= e($novoCodigo['codigo']) ?>" maxlength="32" pattern="[A-Za-z0-9-]{3,32}" required autocomplete="off">
          </label>
          <label>
            <?= e(t('Tipo de desconto', 'Discount type')) ?>
            <select class="campo" name="tipo_desconto" required>
              <option value="percentagem"<?= $novoCodigo['tipo_desconto'] === 'percentagem' ? ' selected' : '' ?>><?= e(t('Percentagem', 'Percentage')) ?></option>
              <option value="valor_fixo"<?= $novoCodigo['tipo_desconto'] === 'valor_fixo' ? ' selected' : '' ?>><?= e(t('Valor fixo em euros', 'Fixed amount in euros')) ?></option>
            </select>
          </label>
          <label>
            <?= e(t('Valor do desconto', 'Discount value')) ?>
            <input class="campo-conta" type="number" name="valor" value="<?= e($novoCodigo['valor']) ?>" min="0.01" step="0.01" required>
          </label>
          <label>
            <?= e(t('Data de validade (opcional)', 'Expiry date (optional)')) ?>
            <input class="campo-conta" type="datetime-local" name="data_validade" value="<?= e($novoCodigo['data_validade']) ?>">
          </label>
        </div>
      </fieldset>
      <p class="dica"><?= e(t('Os códigos não têm limite de utilizações. Um desconto que cubra o valor total confirma a inscrição sem pagamento.', 'Codes have no usage limit. A discount covering the full price confirms registration without payment.')) ?></p>
      <div class="acoes"><button class="btn verde" type="submit"><?= e(t('Criar código', 'Create code')) ?></button></div>
    </form>

    <h2><?= e(t('Códigos existentes', 'Existing codes')) ?></h2>
    <?php if (!$codigos): ?>
      <p><?= e(t('Ainda não foram criados códigos para esta conferência.', 'No codes have been created for this conference yet.')) ?></p>
    <?php else: ?>
      <div class="tabela-admin">
        <?php foreach ($codigos as $codigo): ?>
          <article class="linha-admin">
            <span>
              <strong><?= e($codigo['codigo']) ?></strong> ·
              <?= e($codigo['tipo_desconto'] === 'percentagem'
                  ? number_format((float)$codigo['valor'], 2, ',', '.') . '%'
                  : fmt_preco($codigo['valor'])) ?><br>
              <?= e($codigo['data_validade']
                  ? t('Válido até ', 'Valid until ') . fmt_data($codigo['data_validade']) . ' ' . fmt_hora($codigo['data_validade'])
                  : t('Sem data de validade', 'No expiry date')) ?>
            </span>
            <?php if ((int)$codigo['ativo'] === 1): ?>
              <form method="post" data-confirm="<?= e(t('Desativar este código de desconto?', 'Disable this discount code?')) ?>">
                <input type="hidden" name="acao" value="desativar">
                <input type="hidden" name="id_conferencia" value="<?= $conferenciaId ?>">
                <input type="hidden" name="id_codigo" value="<?= (int)$codigo['id_codigo'] ?>">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <button class="btn" type="submit"><?= e(t('Desativar', 'Disable')) ?></button>
              </form>
            <?php else: ?>
              <span><?= e(t('Desativado', 'Disabled')) ?></span>
            <?php endif; ?>
            <form method="post" data-confirm="<?= e(t(
                'Apagar permanentemente este código? Os descontos já aplicados em inscrições anteriores não serão alterados.',
                'Permanently delete this code? Discounts already applied to previous registrations will not change.'
            )) ?>">
              <input type="hidden" name="acao" value="eliminar">
              <input type="hidden" name="id_conferencia" value="<?= $conferenciaId ?>">
              <input type="hidden" name="id_codigo" value="<?= (int)$codigo['id_codigo'] ?>">
              <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
              <button class="btn" type="submit"><?= e(t('Apagar', 'Delete')) ?></button>
            </form>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>
