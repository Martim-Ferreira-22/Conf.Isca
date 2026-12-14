<?php
require __DIR__ . '/includes/funcoes.php';

function obter_rascunho_inscricao_pagamento(string $token, int $utilizadorId): ?array {
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) return null;
    $rascunhos = $_SESSION['inscricoes_pendentes_pagamento'] ?? [];
    if (!is_array($rascunhos) || !isset($rascunhos[$token]) || !is_array($rascunhos[$token])) return null;

    $rascunho = $rascunhos[$token];
    if ((int)($rascunho['utilizador_id'] ?? 0) !== $utilizadorId) return null;
    if ((int)($rascunho['criado_em'] ?? 0) < time() - 1800) {
        unset($_SESSION['inscricoes_pendentes_pagamento'][$token]);
        return null;
    }
    return $rascunho;
}

$utilizadorId = (int)($_SESSION['utilizador_id'] ?? 0);
if (!$utilizadorId) {
    $destino = isset($_GET['novo'])
        ? 'pagamento.php?novo=' . rawurlencode((string)$_GET['novo'])
        : 'pagamento.php?id=' . (int)($_GET['id'] ?? 0);
    header('Location: entrar.php?redirecionar=' . rawurlencode($destino));
    exit;
}

$inscricaoId = (int)($_GET['id'] ?? $_POST['id_inscricao'] ?? 0);
$rascunhoToken = (string)($_GET['novo'] ?? $_POST['novo'] ?? '');
$rascunho = $rascunhoToken !== ''
    ? obter_rascunho_inscricao_pagamento($rascunhoToken, $utilizadorId)
    : null;
$erro = '';
$metodo = (string)($_POST['metodo'] ?? '');
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$csrfToken = $_SESSION['csrf_token'];
header('Cache-Control: no-store, private');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = null;
    try {
        if (!isset($_POST['csrf_token']) || !hash_equals($csrfToken, (string)$_POST['csrf_token'])) {
            throw new DomainException(t('Pedido inválido. Atualize a página e tente novamente.', 'Invalid request. Refresh the page and try again.'));
        }
        if (!in_array($metodo, ['cartao_teste', 'iban_teste'], true)) {
            throw new DomainException(t('Escolha um método de pagamento.', 'Choose a payment method.'));
        }

        if ($metodo === 'cartao_teste') {
            $numeroCartao = preg_replace('/[\s-]/', '', (string)($_POST['numero_cartao'] ?? ''));
            $validade = (string)($_POST['validade'] ?? '');
            $cvv = (string)($_POST['cvv'] ?? '');
            $validadeValida = preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $validade, $partes) === 1;
            if ($validadeValida) {
                $mesValidade = (int)$partes[1];
                $anoValidade = 2000 + (int)$partes[2];
                $anoAtual = (int)date('Y');
                $mesAtual = (int)date('n');
                $validadeValida = $anoValidade > $anoAtual
                    || ($anoValidade === $anoAtual && $mesValidade >= $mesAtual);
            }

            unset($_POST['numero_cartao'], $_POST['validade'], $_POST['cvv']);
            if ($numeroCartao !== '4242424242424242'
                || $cvv !== '123'
                || !$validadeValida) {
                unset($numeroCartao, $validade, $cvv);
                throw new DomainException(t(
                    'Esta é uma simulação. Use o cartão fictício indicado, CVV 123 e uma validade futura. Não introduza dados reais.',
                    'This is a simulation. Use the displayed fictional card, CVV 123, and a future expiry date. Do not enter real details.'
                ));
            }
            unset($numeroCartao, $validade, $cvv);
        }

        if ($rascunhoToken !== '') {
            $rascunho = obter_rascunho_inscricao_pagamento($rascunhoToken, $utilizadorId);
            if (!$rascunho) {
                throw new DomainException(t('A sessão de inscrição expirou. Volte à conferência e tente novamente.', 'The registration session expired. Return to the conference and try again.'));
            }

            $precoOriginal = (float)($rascunho['preco_original'] ?? 0);
            $valorDesconto = (float)($rascunho['valor_desconto'] ?? 0);
            $totalPagar = round(max(0, $precoOriginal - $valorDesconto), 2);
            if ($precoOriginal <= 0 || $valorDesconto < 0 || $valorDesconto > $precoOriginal
                || $totalPagar <= 0 || abs($totalPagar - (float)($rascunho['total_a_pagar'] ?? -1)) >= 0.001) {
                throw new DomainException(t('Os dados da inscrição são inválidos. Volte à conferência e tente novamente.', 'The registration details are invalid. Return to the conference and try again.'));
            }

            $pdo = db();
            $pdo->beginTransaction();
            $conferenciaQuery = $pdo->prepare(
                'SELECT vagas, vaga_eventos FROM Conferencias WHERE id_conferencia = ? FOR UPDATE'
            );
            $conferenciaQuery->execute([(int)$rascunho['conferencia_id']]);
            $conferencia = $conferenciaQuery->fetch();
            if (!$conferencia) {
                throw new DomainException(t('Conferência não encontrada.', 'Conference not found.'));
            }

            $bilheteQuery = $pdo->prepare(
                'SELECT id_bilhete FROM `Tipo de bilhete`
                 WHERE id_bilhete = ? AND conferencia_id = ? FOR UPDATE'
            );
            $bilheteQuery->execute([(int)$rascunho['tipo_bilhete_id'], (int)$rascunho['conferencia_id']]);
            if (!$bilheteQuery->fetchColumn()) {
                throw new DomainException(t('O bilhete selecionado já não está disponível.', 'The selected ticket is no longer available.'));
            }

            $totalInscricoes = $pdo->prepare('SELECT COUNT(*) FROM `Inscrições` WHERE conferencia_id = ?');
            $totalInscricoes->execute([(int)$rascunho['conferencia_id']]);
            if ((int)$conferencia['vagas'] > 0 && (int)$totalInscricoes->fetchColumn() >= (int)$conferencia['vagas']) {
                throw new DomainException(t('Esta conferência já não tem vagas disponíveis.', 'This conference no longer has available places.'));
            }

            if ((int)$rascunho['participa_evento_social'] === 1 && $conferencia['vaga_eventos'] !== null) {
                $totalEventos = $pdo->prepare(
                    'SELECT COUNT(*) FROM `Inscrições`
                     WHERE conferencia_id = ? AND participa_evento_social = 1'
                );
                $totalEventos->execute([(int)$rascunho['conferencia_id']]);
                if ((int)$totalEventos->fetchColumn() >= (int)$conferencia['vaga_eventos']) {
                    throw new DomainException(t('O evento social já não tem vagas.', 'The social event no longer has available places.'));
                }
            }

            $duplicada = $pdo->prepare(
                'SELECT COUNT(*) FROM `Inscrições` WHERE utilizador_id = ? AND conferencia_id = ?'
            );
            $duplicada->execute([$utilizadorId, (int)$rascunho['conferencia_id']]);
            if ((int)$duplicada->fetchColumn() > 0) {
                throw new DomainException(t('Já existe uma inscrição nesta conferência.', 'A registration for this conference already exists.'));
            }

            $codigoDescontoId = null;
            if (!empty($rascunho['codigo_desconto_id'])) {
                $codigoQuery = $pdo->prepare(
                    'SELECT id_codigo FROM CodigosDesconto
                     WHERE id_codigo = ? AND conferencia_id = ? AND codigo = ? FOR UPDATE'
                );
                $codigoQuery->execute([
                    (int)$rascunho['codigo_desconto_id'],
                    (int)$rascunho['conferencia_id'],
                    (string)$rascunho['codigo_desconto'],
                ]);
                $codigoDescontoId = $codigoQuery->fetchColumn();
                if ($codigoDescontoId === false) $codigoDescontoId = null;
            }

            $estadoInscricao = $metodo === 'cartao_teste' ? 'confirmada' : 'pendente';
            $criarInscricao = $pdo->prepare(
                'INSERT INTO `Inscrições`
                    (utilizador_id, conferencia_id, tipo_bilhete_id, estado,
                     participa_evento_social, participa_jantar_gala, participacao, certificado,
                     codigo_desconto_id, codigo_desconto, valor_desconto, total_a_pagar, certificado_utilizador)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $criarInscricao->execute([
                $utilizadorId,
                (int)$rascunho['conferencia_id'],
                (int)$rascunho['tipo_bilhete_id'],
                $estadoInscricao,
                (int)$rascunho['participa_evento_social'],
                (int)$rascunho['participa_jantar_gala'],
                (string)$rascunho['participacao'],
                (int)$rascunho['certificado'],
                $codigoDescontoId,
                $rascunho['codigo_desconto'],
                $valorDesconto,
                $totalPagar,
                '',
            ]);
            $novaInscricaoId = (int)$pdo->lastInsertId();

            if ($metodo === 'iban_teste') {
                $pdo->prepare(
                    "INSERT INTO Pagamentos (inscricao_id, metodo_pagamento, fatura_total, estado)
                     VALUES (?, 'iban_teste', ?, 'aguarda_confirmacao')"
                )->execute([$novaInscricaoId, $totalPagar]);
            } else {
                $pdo->prepare(
                    "INSERT INTO Pagamentos
                        (inscricao_id, metodo_pagamento, fatura_total, estado, data_confirmacao)
                     VALUES (?, 'cartao_teste', ?, 'pago_teste', NOW())"
                )->execute([$novaInscricaoId, $totalPagar]);
            }

            $pdo->commit();
            $_SESSION['ultima_inscricao'] = $novaInscricaoId;
            unset($_SESSION['inscricoes_pendentes_pagamento'][$rascunhoToken]);
            header('Location: confirmacao.php');
            exit;
        }

        $pdo = db();
        $pdo->beginTransaction();
        $consulta = $pdo->prepare(
            'SELECT i.id_inscricoes, i.estado AS estado_inscricao, i.utilizador_id,
                    i.codigo_desconto, i.valor_desconto, i.total_a_pagar,
                    c.nome AS nome_conferencia, t.tipo_bilhete, t.preco,
                    p.id_pagamento, p.metodo_pagamento, p.estado AS estado_pagamento
             FROM `Inscrições` i
             INNER JOIN Conferencias c ON c.id_conferencia = i.conferencia_id
             INNER JOIN `Tipo de bilhete` t ON t.id_bilhete = i.tipo_bilhete_id
             LEFT JOIN Pagamentos p ON p.inscricao_id = i.id_inscricoes
             WHERE i.id_inscricoes = ? AND i.utilizador_id = ?
             FOR UPDATE'
        );
        $consulta->execute([$inscricaoId, $utilizadorId]);
        $inscricao = $consulta->fetch();
        if (!$inscricao) {
            throw new DomainException(t('Inscrição não encontrada.', 'Registration not found.'));
        }
        if ($inscricao['estado_inscricao'] !== 'pendente') {
            if ($inscricao['estado_inscricao'] === 'confirmada') {
                $pdo->commit();
                $_SESSION['ultima_inscricao'] = $inscricaoId;
                header('Location: confirmacao.php');
                exit;
            }
            throw new DomainException(t('Esta inscrição já não está pendente de pagamento.', 'This registration is no longer awaiting payment.'));
        }
        $totalPagar = $inscricao['total_a_pagar'] !== null
            ? (float)$inscricao['total_a_pagar']
            : round(max(0, (float)$inscricao['preco'] - (float)$inscricao['valor_desconto']), 2);
        if ($totalPagar <= 0) {
            $pdo->prepare("UPDATE `Inscrições` SET estado = 'confirmada' WHERE id_inscricoes = ? AND estado = 'pendente'")
                ->execute([$inscricaoId]);
            $pdo->commit();
            $_SESSION['ultima_inscricao'] = $inscricaoId;
            header('Location: confirmacao.php');
            exit;
        }
        if (in_array($inscricao['estado_pagamento'], ['pago', 'pago_teste'], true)) {
            $pdo->prepare("UPDATE `Inscrições` SET estado = 'confirmada' WHERE id_inscricoes = ?")
                ->execute([$inscricaoId]);
            $pdo->commit();
            $_SESSION['ultima_inscricao'] = $inscricaoId;
            header('Location: confirmacao.php');
            exit;
        }
        if ($inscricao['estado_pagamento'] === 'aguarda_confirmacao') {
            if ($inscricao['metodo_pagamento'] === 'iban_teste' && $metodo === 'iban_teste') {
                $pdo->commit();
                header('Location: pagamento.php?id=' . $inscricaoId . '&estado=aguardar');
                exit;
            }
            throw new DomainException(t(
                'Já existe um pagamento pendente para esta inscrição. Aguarde a confirmação antes de escolher outro método.',
                'A payment is already pending for this registration. Wait for confirmation before choosing another method.'
            ));
        }
        if ($inscricao['estado_pagamento'] === 'a_criar') {
            throw new DomainException(t(
                'Existe um pagamento anterior ainda em preparação. Contacte o administrador antes de tentar novamente.',
                'A previous payment is still being prepared. Contact the administrator before trying again.'
            ));
        }

        if ($metodo === 'iban_teste') {
            if ($inscricao['id_pagamento'] !== null) {
                $guardar = $pdo->prepare(
                    "UPDATE Pagamentos
                     SET metodo_pagamento = 'iban_teste', fatura_total = ?, estado = 'aguarda_confirmacao',
                         data_emissao = NOW(), data_confirmacao = NULL, comprovativo_ficheiro = NULL
                     WHERE id_pagamento = ?"
                );
                $guardar->execute([$totalPagar, $inscricao['id_pagamento']]);
            } else {
                $guardar = $pdo->prepare(
                    "INSERT INTO Pagamentos (inscricao_id, metodo_pagamento, fatura_total, estado)
                     VALUES (?, 'iban_teste', ?, 'aguarda_confirmacao')"
                );
                $guardar->execute([$inscricaoId, $totalPagar]);
            }

            $pdo->commit();
            $_SESSION['ultima_inscricao'] = $inscricaoId;
            header('Location: confirmacao.php');
            exit;
        }

        if ($inscricao['id_pagamento'] !== null) {
            $guardar = $pdo->prepare(
                "UPDATE Pagamentos
                 SET metodo_pagamento = 'cartao_teste', fatura_total = ?, estado = 'pago_teste',
                     data_emissao = NOW(), data_confirmacao = NOW(), comprovativo_ficheiro = NULL
                 WHERE id_pagamento = ?"
            );
            $guardar->execute([$totalPagar, $inscricao['id_pagamento']]);
        } else {
            $guardar = $pdo->prepare(
                "INSERT INTO Pagamentos
                    (inscricao_id, metodo_pagamento, fatura_total, estado, data_confirmacao)
                 VALUES (?, 'cartao_teste', ?, 'pago_teste', NOW())"
            );
            $guardar->execute([$inscricaoId, $totalPagar]);
        }
        $confirmarInscricao = $pdo->prepare(
            "UPDATE `Inscrições` SET estado = 'confirmada'
             WHERE id_inscricoes = ? AND estado = 'pendente'"
        );
        $confirmarInscricao->execute([$inscricaoId]);
        if ($confirmarInscricao->rowCount() !== 1) {
            throw new DomainException(t('Não foi possível confirmar a inscrição.', 'Could not confirm the registration.'));
        }
        $pdo->commit();
        $_SESSION['ultima_inscricao'] = $inscricaoId;
        header('Location: confirmacao.php');
        exit;
    } catch (DomainException $ex) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
        $erro = $ex->getMessage();
    } catch (Throwable $ex) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
        error_log('Payment flow failed: ' . get_class($ex));
        $erro = t('Não foi possível iniciar o pagamento. Verifique a configuração ou tente novamente.', 'Could not start the payment. Check the configuration or try again.');
    }
}

$inscricao = null;
if ($rascunhoToken !== '') {
    $rascunho = obter_rascunho_inscricao_pagamento($rascunhoToken, $utilizadorId);
    if (!$rascunho) {
        $erro = $erro ?: t('A sessão de inscrição expirou. Volte à conferência e tente novamente.', 'The registration session expired. Return to the conference and try again.');
    } else {
        $consulta = db()->prepare(
            'SELECT c.nome AS nome_conferencia, c.data_hora, t.tipo_bilhete
             FROM Conferencias c
             INNER JOIN `Tipo de bilhete` t ON t.conferencia_id = c.id_conferencia
             WHERE c.id_conferencia = ? AND t.id_bilhete = ?'
        );
        $consulta->execute([(int)$rascunho['conferencia_id'], (int)$rascunho['tipo_bilhete_id']]);
        $dadosPagamento = $consulta->fetch();
        if ($dadosPagamento) {
            $inscricao = array_merge($dadosPagamento, [
                'id_inscricoes' => 0,
                'estado_inscricao' => 'rascunho',
                'codigo_desconto' => $rascunho['codigo_desconto'],
                'valor_desconto' => (float)$rascunho['valor_desconto'],
                'total_a_pagar' => (float)$rascunho['total_a_pagar'],
                'fatura_total' => null,
                'preco' => (float)$rascunho['preco_original'],
                'metodo_pagamento' => null,
                'estado_pagamento' => null,
            ]);
        } else {
            $erro = t('A conferência ou o bilhete já não estão disponíveis.', 'The conference or ticket is no longer available.');
        }
    }
} else {
    $consulta = db()->prepare(
        'SELECT i.id_inscricoes, i.estado AS estado_inscricao, i.codigo_desconto,
                i.valor_desconto, i.total_a_pagar, p.fatura_total,
                c.nome AS nome_conferencia,
                c.data_hora, t.tipo_bilhete, t.preco, p.metodo_pagamento,
                p.estado AS estado_pagamento
         FROM `Inscrições` i
         INNER JOIN Conferencias c ON c.id_conferencia = i.conferencia_id
         INNER JOIN `Tipo de bilhete` t ON t.id_bilhete = i.tipo_bilhete_id
         LEFT JOIN Pagamentos p ON p.inscricao_id = i.id_inscricoes
         WHERE i.id_inscricoes = ? AND i.utilizador_id = ?'
    );
    $consulta->execute([$inscricaoId, $utilizadorId]);
    $inscricao = $consulta->fetch() ?: null;
}
if (!$inscricao) {
    http_response_code($rascunhoToken !== '' ? 400 : 404);
} elseif ($inscricao['estado_inscricao'] === 'confirmada' || in_array($inscricao['estado_pagamento'], ['pago', 'pago_teste'], true)) {
    $_SESSION['ultima_inscricao'] = $inscricaoId;
    header('Location: confirmacao.php');
    exit;
}
$totalApresentado = $inscricao
    ? (float)($inscricao['fatura_total']
        ?? $inscricao['total_a_pagar']
        ?? max(0, (float)$inscricao['preco'] - (float)$inscricao['valor_desconto']))
    : 0;
$precoOriginal = $inscricao && $inscricao['total_a_pagar'] !== null
    ? (float)$inscricao['total_a_pagar'] + (float)$inscricao['valor_desconto']
    : (float)($inscricao['preco'] ?? 0);

$titulo = t('Pagamento', 'Payment');
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main>
  <?php if (!$inscricao): ?>
    <p class="erro"><?= e($erro ?: t('Inscrição não encontrada.', 'Registration not found.')) ?></p>
  <?php else: ?>
    <div class="form-criar">
      <h1><?= e(t('Pagamento', 'Payment')) ?></h1>
      <h2><?= e($inscricao['nome_conferencia']) ?></h2>
      <p><?= e(fmt_data($inscricao['data_hora'])) ?> · <?= e(fmt_hora($inscricao['data_hora'])) ?></p>
      <p><?= e($inscricao['tipo_bilhete']) ?> · <?= e(fmt_preco($precoOriginal)) ?></p>
      <?php if ((float)$inscricao['valor_desconto'] > 0): ?>
        <p class="sucesso" role="status"><?= e(t('Código aplicado: ', 'Code applied: ')) ?><?= e($inscricao['codigo_desconto']) ?></p>
      <?php endif; ?>
      <p><strong><?= e(t('Total a pagar:', 'Total due:')) ?> <?= e(fmt_preco($totalApresentado)) ?></strong></p>
      <?php if ($erro): ?><p class="erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
      <?php if ($inscricao['estado_pagamento'] === 'aguarda_confirmacao' && $inscricao['metodo_pagamento'] === 'iban_teste'): ?>
        <p class="sucesso" role="status"><?= e(t('A aguardar confirmação do pagamento pelo administrador.', 'Waiting for the administrator to confirm payment.')) ?></p>
        <p><strong><?= e(t('IBAN fictício (inválido; não efetue transferências):', 'Fictional IBAN (invalid; do not make a transfer):')) ?></strong><br>PT00 0000 0000 0000 0000 0000 0</p>
      <?php else: ?>
        <p class="dica" role="note"><?= e(t(
            'Simulação: não introduza dados reais. Use o cartão fictício 4242 4242 4242 4242, CVV 123 e uma validade futura. Os dados do formulário não são guardados.',
            'Simulation: do not enter real details. Use fictional card 4242 4242 4242 4242, CVV 123, and a future expiry date. Form data is not stored.'
        )) ?></p>
        <form method="post" autocomplete="off">
          <?php if ($rascunhoToken !== ''): ?>
            <input type="hidden" name="novo" value="<?= e($rascunhoToken) ?>">
          <?php else: ?>
            <input type="hidden" name="id_inscricao" value="<?= (int)$inscricao['id_inscricoes'] ?>">
          <?php endif; ?>
          <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
          <input type="hidden" name="metodo" value="cartao_teste">
          <fieldset>
            <legend><?= e(t('Dados do cartão fictício', 'Fictional card details')) ?></legend>
            <div class="campos campos-pagamento">
              <label>
                <?= e(t('Número do cartão de demonstração', 'Demo card number')) ?>
                <input class="campo-conta" type="text" name="numero_cartao" inputmode="numeric" maxlength="23" placeholder="4242 4242 4242 4242" autocomplete="off" required>
              </label>
              <label>
                <?= e(t('Validade', 'Expiry date')) ?>
                <input class="campo-conta" type="text" name="validade" inputmode="numeric" maxlength="5" pattern="(0[1-9]|1[0-2])/[0-9]{2}" placeholder="MM/YY" autocomplete="off" required>
              </label>
              <label>
                CVV
                <input class="campo-conta" type="password" name="cvv" inputmode="numeric" maxlength="3" placeholder="123" autocomplete="new-password" required>
              </label>
            </div>
          </fieldset>
          <div class="acoes-impressao">
            <button class="btn verde" type="submit"><?= e(t('Simular pagamento com cartão', 'Simulate card payment')) ?></button>
          </div>
        </form>
        <form method="post">
          <?php if ($rascunhoToken !== ''): ?>
            <input type="hidden" name="novo" value="<?= e($rascunhoToken) ?>">
          <?php else: ?>
            <input type="hidden" name="id_inscricao" value="<?= (int)$inscricao['id_inscricoes'] ?>">
          <?php endif; ?>
          <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
          <input type="hidden" name="metodo" value="iban_teste">
          <button class="btn" type="submit"><?= e(t('Usar IBAN de demonstração', 'Use demo IBAN')) ?></button>
        </form>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>
