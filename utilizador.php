<?php
require __DIR__ . '/includes/comprovativos.php';

$utilizadorId = (int)($_SESSION['utilizador_id'] ?? 0);
if (!$utilizadorId) {
    header('Location: entrar.php?redirecionar=utilizador.php');
    exit;
}

$estadoContaQuery = db()->prepare('SELECT tipo_perfil FROM utilizador WHERE id_utilizador = ?');
$estadoContaQuery->execute([$utilizadorId]);
$estadoConta = $estadoContaQuery->fetchColumn();
if (!$estadoConta || $estadoConta === 'eliminado') {
    $_SESSION = [];
    session_destroy();
    header('Location: entrar.php');
    exit;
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

        $pdo = db();
        $acao = $_POST['acao'] ?? '';

        if ($acao === 'enviar_comprovativo') {
            $idPagamento = (int)($_POST['id_pagamento'] ?? 0);
            $pdo->beginTransaction();
            $consultaPagamento = $pdo->prepare(
                'SELECT p.id_pagamento, p.metodo_pagamento, p.estado, i.estado AS estado_inscricao
                 FROM Pagamentos p
                 INNER JOIN `Inscrições` i ON i.id_inscricoes = p.inscricao_id
                 WHERE p.id_pagamento = ? AND i.utilizador_id = ?
                 FOR UPDATE'
            );
            $consultaPagamento->execute([$idPagamento, $utilizadorId]);
            $pagamento = $consultaPagamento->fetch();
            if (!$pagamento
                || $pagamento['metodo_pagamento'] !== 'iban_teste'
                || $pagamento['estado'] !== 'aguarda_confirmacao'
                || $pagamento['estado_inscricao'] !== 'pendente') {
                throw new DomainException(t(
                    'Só pode enviar comprovativo para uma transferência de demonstração pendente.',
                    'You can only upload proof for a pending demo transfer.'
                ));
            }

            $comprovativo = validar_comprovativo($_FILES['comprovativo'] ?? []);
            $guardarComprovativo = $pdo->prepare(
                "UPDATE Pagamentos SET comprovativo_ficheiro = ?
                 WHERE id_pagamento = ? AND estado = 'aguarda_confirmacao'
                   AND metodo_pagamento = 'iban_teste'"
            );
            $guardarComprovativo->bindValue(1, $comprovativo, PDO::PARAM_LOB);
            $guardarComprovativo->bindValue(2, $idPagamento, PDO::PARAM_INT);
            $guardarComprovativo->execute();
            if ($guardarComprovativo->rowCount() !== 1) {
                throw new DomainException(t('Não foi possível associar o comprovativo ao pagamento.', 'Could not attach the proof to the payment.'));
            }
            $pdo->commit();
            unset($comprovativo);
            $sucesso = t('Comprovativo enviado. Aguarde a confirmação.', 'Proof uploaded. Please wait for confirmation.');
        } elseif ($acao === 'cancelar') {
            $inscricaoId = (int)($_POST['id_inscricao'] ?? 0);
            $pdo->beginTransaction();
            $dadosCancelamento = $pdo->prepare(
                'SELECT i.id_inscricoes, i.utilizador_id, u.nome AS nome_utilizador, u.email AS email_utilizador,
                        c.nome AS nome_conferencia, c.data_hora AS data_conferencia,
                        c.criado_por AS id_criador_conferencia,
                        t.tipo_bilhete, t.preco AS preco_bilhete,
                        p.metodo_pagamento, p.fatura_total, p.estado AS estado_pagamento
                 FROM `Inscrições` i
                 INNER JOIN utilizador u ON u.id_utilizador = i.utilizador_id
                 INNER JOIN Conferencias c ON c.id_conferencia = i.conferencia_id
                 INNER JOIN `Tipo de bilhete` t ON t.id_bilhete = i.tipo_bilhete_id
                 LEFT JOIN Pagamentos p ON p.inscricao_id = i.id_inscricoes
                 WHERE i.id_inscricoes = ? AND i.utilizador_id = ? AND c.data_hora > NOW()
                 FOR UPDATE'
            );
            $dadosCancelamento->execute([$inscricaoId, $utilizadorId]);
            $inscricao = $dadosCancelamento->fetch();
            if (!$inscricao) {
                throw new DomainException(t('A inscrição não existe ou a conferência já começou.', 'The registration does not exist or the conference has already started.'));
            }

            $estadoPagamento = mb_strtolower(trim((string)($inscricao['estado_pagamento'] ?? '')), 'UTF-8');
            $pagamentoConcluido = $inscricao['fatura_total'] !== null
                && (float)$inscricao['fatura_total'] > 0
                && in_array($estadoPagamento, ['pago', 'paid', 'confirmado', 'confirmed', 'aprovado', 'approved', 'concluido', 'completed'], true);
            $guardarCancelamento = $pdo->prepare(
                'INSERT INTO Cancelamentos
                    (id_inscricao_original, id_utilizador, id_criador_conferencia, nome_utilizador, email_utilizador,
                     nome_conferencia, data_conferencia, tipo_bilhete, preco_bilhete,
                     metodo_pagamento, valor_pago, estado_pagamento, estado_reembolso)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $guardarCancelamento->execute([
                $inscricao['id_inscricoes'],
                $inscricao['utilizador_id'],
                $inscricao['id_criador_conferencia'],
                $inscricao['nome_utilizador'],
                $inscricao['email_utilizador'],
                $inscricao['nome_conferencia'],
                $inscricao['data_conferencia'],
                $inscricao['tipo_bilhete'],
                $inscricao['preco_bilhete'],
                $inscricao['metodo_pagamento'],
                $pagamentoConcluido ? $inscricao['fatura_total'] : null,
                $inscricao['estado_pagamento'],
                $pagamentoConcluido ? 'pendente' : 'nao_aplicavel',
            ]);

            $cancelar = $pdo->prepare('DELETE FROM `Inscrições` WHERE id_inscricoes = ? AND utilizador_id = ?');
            $cancelar->execute([$inscricaoId, $utilizadorId]);
            if ($cancelar->rowCount() !== 1) {
                throw new DomainException(t('Não foi possível cancelar a inscrição.', 'The registration could not be cancelled.'));
            }
            $pdo->commit();
            $sucesso = t('A assistência foi cancelada.', 'Your attendance has been cancelled.');
        } elseif ($acao === 'atualizar_perfil') {
            $nome = trim((string)($_POST['nome'] ?? ''));
            $nif = trim((string)($_POST['nif'] ?? ''));
            if ($nome === '' || mb_strlen($nome) > 50) {
                throw new DomainException(t('O nome é obrigatório e pode ter no máximo 50 caracteres.', 'Name is required and must be at most 50 characters.'));
            }
            if ($nif !== '' && !preg_match('/^\d{9}$/', $nif)) {
                throw new DomainException(t('O NIF deve conter exatamente 9 algarismos.', 'The tax number must contain exactly 9 digits.'));
            }

            $atualizar = $pdo->prepare('UPDATE utilizador SET nome = ?, nif = ? WHERE id_utilizador = ?');
            $atualizar->execute([$nome, $nif !== '' ? $nif : null, $utilizadorId]);
            $_SESSION['utilizador_nome'] = $nome;
            $sucesso = t('Os dados da conta foram atualizados.', 'Your account details have been updated.');
        } elseif ($acao === 'eliminar_conta') {
            $password = (string)($_POST['palavra_passe'] ?? '');
            $credenciais = $pdo->prepare('SELECT palavra_passe FROM utilizador WHERE id_utilizador = ?');
            $credenciais->execute([$utilizadorId]);
            $hash = $credenciais->fetchColumn();
            if (!$hash || !password_verify($password, (string)$hash)) {
                throw new DomainException(t('A palavra-passe está incorreta.', 'The password is incorrect.'));
            }

            $pdo->beginTransaction();
            $bloquearConta = $pdo->prepare('SELECT id_utilizador FROM utilizador WHERE id_utilizador = ? FOR UPDATE');
            $bloquearConta->execute([$utilizadorId]);
            if (!$bloquearConta->fetchColumn()) {
                throw new DomainException(t('A conta já não existe.', 'The account no longer exists.'));
            }

            do {
                $emailAnonimo = 'apagada+' . $utilizadorId . '-' . bin2hex(random_bytes(8)) . '@invalid.invalid';
                $verificarEmail = $pdo->prepare('SELECT 1 FROM utilizador WHERE email = ? AND id_utilizador <> ?');
                $verificarEmail->execute([$emailAnonimo, $utilizadorId]);
            } while ($verificarEmail->fetchColumn());

            $palavraPasseAnonima = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
            $nomeAnonimo = t('Conta eliminada', 'Deleted account');
            $pdo->prepare('UPDATE Conferencias SET criado_por = NULL WHERE criado_por = ?')->execute([$utilizadorId]);
            $pdo->prepare('UPDATE Cancelamentos SET nome_utilizador = ?, email_utilizador = ? WHERE id_utilizador = ?')
                ->execute([$nomeAnonimo, $emailAnonimo, $utilizadorId]);
            $anonimizar = $pdo->prepare(
                'UPDATE utilizador
                 SET tipo_perfil = ?, nome = ?, email = ?, palavra_passe = ?, data_nascimento = NULL, nif = NULL
                 WHERE id_utilizador = ?'
            );
            $anonimizar->execute(['eliminado', $nomeAnonimo, $emailAnonimo, $palavraPasseAnonima, $utilizadorId]);
            if ($anonimizar->rowCount() !== 1) {
                throw new DomainException(t('A conta já não existe.', 'The account no longer exists.'));
            }
            $pdo->commit();
            $_SESSION = [];
            session_destroy();
            header('Location: index.php');
            exit;
        } else {
            throw new DomainException(t('Ação inválida.', 'Invalid action.'));
        }
    } catch (DomainException $ex) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        $erro = $ex->getMessage();
    } catch (Throwable $ex) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        error_log('User account operation failed: ' . get_class($ex));
        $erro = t('Não foi possível concluir a operação.', 'The operation could not be completed.');
    }
}

$dadosQuery = db()->prepare('SELECT nome, nif FROM utilizador WHERE id_utilizador = ?');
$dadosQuery->execute([$utilizadorId]);
$dadosUtilizador = $dadosQuery->fetch();
if (!$dadosUtilizador) {
    header('Location: sair.php');
    exit;
}

$s = db()->prepare(
    "SELECT i.id_inscricoes, i.estado, i.participa_evento_social,
            i.participa_jantar_gala, i.participacao,
            c.id_conferencia, c.nome, c.local, c.data_hora,
            t.tipo_bilhete, t.preco, i.total_a_pagar, p.fatura_total,
            p.id_pagamento, p.metodo_pagamento,
            p.estado AS estado_pagamento, i.codigo_desconto, i.valor_desconto,
            CASE WHEN LOWER(TRIM(i.estado)) IN ('confirmada', 'confirmado')
                 AND (t.preco <= 0
                      OR COALESCE(i.total_a_pagar, GREATEST(t.preco - COALESCE(i.valor_desconto, 0), 0)) <= 0
                      OR p.estado IN ('pago', 'pago_teste'))
                 THEN 1 ELSE 0 END AS qr_disponivel,
            (p.comprovativo_ficheiro IS NOT NULL AND LENGTH(p.comprovativo_ficheiro) > 0) AS tem_comprovativo,
            (i.certificado_utilizador IS NOT NULL AND LENGTH(i.certificado_utilizador) > 0) AS tem_certificado
     FROM `Inscrições` i
     INNER JOIN Conferencias c ON c.id_conferencia = i.conferencia_id
     INNER JOIN `Tipo de bilhete` t ON t.id_bilhete = i.tipo_bilhete_id
     LEFT JOIN Pagamentos p ON p.inscricao_id = i.id_inscricoes
     WHERE i.utilizador_id = ?
     ORDER BY c.data_hora DESC"
);
$s->execute([$utilizadorId]);
$inscricoes = $s->fetchAll();
$cancelamentosQuery = db()->prepare(
    'SELECT nome_conferencia, data_conferencia, tipo_bilhete, preco_bilhete,
            valor_pago, estado_reembolso, data_cancelamento, data_reembolso
     FROM Cancelamentos
     WHERE id_utilizador = ?
     ORDER BY data_cancelamento DESC'
);
$cancelamentosQuery->execute([$utilizadorId]);
$cancelamentos = $cancelamentosQuery->fetchAll();
$agora = time();
$inscricoesProximas = 0;
foreach ($inscricoes as $inscricao) {
    if (strtotime((string)$inscricao['data_hora']) > $agora) {
        $inscricoesProximas++;
    }
}
$partesNome = preg_split('/\s+/u', trim((string)$dadosUtilizador['nome']), -1, PREG_SPLIT_NO_EMPTY) ?: [];
$iniciaisNome = '';
foreach (array_slice($partesNome, 0, 2) as $parteNome) {
    $iniciaisNome .= mb_strtoupper(mb_substr($parteNome, 0, 1, 'UTF-8'), 'UTF-8');
}

$titulo = t('Área do utilizador', 'User area');
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main class="pagina-utilizador">
  <h1><?= e(t('Área do utilizador', 'User area')) ?></h1>
  <?php if ($erro): ?><p class="erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
  <?php if ($sucesso): ?><p class="sucesso" role="status"><?= e($sucesso) ?></p><?php endif; ?>

  <section class="perfil-utilizador" aria-label="<?= e(t('Resumo da conta', 'Account summary')) ?>">
    <span class="avatar-utilizador" aria-hidden="true"><?= e($iniciaisNome) ?></span>
    <div>
      <h2><?= e($dadosUtilizador['nome']) ?></h2>
      <p><?= e(t('NIF para fatura: ', 'Tax number for invoice: ')) ?><?= e($dadosUtilizador['nif'] ?: t('Não indicado', 'Not provided')) ?></p>
    </div>
  </section>

  <section class="estatisticas-utilizador" aria-label="<?= e(t('Resumo das inscrições', 'Registration summary')) ?>">
    <article><strong><?= count($inscricoes) ?></strong><span><?= e(t('Inscrições', 'Registrations')) ?></span></article>
    <article><strong><?= $inscricoesProximas ?></strong><span><?= e(t('Próximas conferências', 'Upcoming conferences')) ?></span></article>
    <article><strong><?= count($inscricoes) - $inscricoesProximas ?></strong><span><?= e(t('Conferências terminadas', 'Past conferences')) ?></span></article>
  </section>

  <section class="bloco-utilizador">
    <div class="cabecalho-bloco-utilizador">
      <h2><?= e(t('Inscrições', 'Registrations')) ?></h2>
      <div class="filtros-inscricoes" role="group" aria-label="<?= e(t('Ver inscrições e cancelamentos', 'View registrations and cancellations')) ?>">
        <button class="chip ativo" type="button" data-filtro-inscricoes="todas" aria-pressed="true"><?= e(t('Todas', 'All')) ?></button>
        <button class="chip" type="button" data-filtro-inscricoes="proximas" aria-pressed="false"><?= e(t('Próximas', 'Upcoming')) ?></button>
        <button class="chip" type="button" data-filtro-inscricoes="terminadas" aria-pressed="false"><?= e(t('Terminadas', 'Past')) ?></button>
        <button class="chip" type="button" data-filtro-inscricoes="cancelamentos" aria-pressed="false"><?= e(t('Cancelamentos', 'Cancellations')) ?></button>
      </div>
    </div>

    <div data-painel-inscricoes="inscricoes">
      <?php if (!$inscricoes): ?>
        <p class="sem-inscricoes"><?= e(t('Ainda não está inscrito em nenhuma conferência.', 'You are not registered for any conference yet.')) ?></p>
      <?php else: ?>
        <div class="lista-inscricoes">
          <?php foreach ($inscricoes as $inscricao): ?>
        <?php $estadoTemporal = strtotime((string)$inscricao['data_hora']) > $agora ? 'proximas' : 'terminadas'; ?>
        <article class="cartao-inscricao" data-estado-inscricao="<?= $estadoTemporal ?>">
          <div class="data-inscricao">
            <strong><?= e(fmt_data($inscricao['data_hora'])) ?></strong>
            <span><?= e(fmt_hora($inscricao['data_hora'])) ?></span>
          </div>
          <div class="detalhes-inscricao">
            <h3><?= e($inscricao['nome']) ?></h3>
            <p><?= e($inscricao['local']) ?></p>
            <div class="etiquetas-inscricao">
              <?php
                $precoOriginalInscricao = $inscricao['total_a_pagar'] !== null
                    ? (float)$inscricao['total_a_pagar'] + (float)$inscricao['valor_desconto']
                    : (float)$inscricao['preco'];
                $totalInscricao = $inscricao['fatura_total'] !== null
                    ? (float)$inscricao['fatura_total']
                    : (float)($inscricao['total_a_pagar']
                        ?? max(0, (float)$inscricao['preco'] - (float)$inscricao['valor_desconto']));
              ?>
              <span><?= e($inscricao['tipo_bilhete']) ?> · <?= e(fmt_preco($precoOriginalInscricao)) ?></span>
              <?php if ((float)$inscricao['valor_desconto'] > 0): ?>
                <span><?= e(t('Total com desconto: ', 'Discounted total: ')) ?><?= e(fmt_preco($totalInscricao)) ?></span>
              <?php endif; ?>
              <?php if ((float)$inscricao['valor_desconto'] > 0): ?>
                <span><?= e(t('Código ', 'Code ') . $inscricao['codigo_desconto']) ?> · <?= e(t('desconto: ', 'discount: ')) ?><?= e(fmt_preco($inscricao['valor_desconto'])) ?></span>
              <?php endif; ?>
              <?php if ($inscricao['participacao']): ?><span><?= e(ucfirst($inscricao['participacao'])) ?></span><?php endif; ?>
              <?php if ($inscricao['participa_evento_social']): ?><span><?= e(t('Evento social', 'Social event')) ?></span><?php endif; ?>
              <?php if ($inscricao['participa_jantar_gala']): ?><span><?= e(t('Jantar de gala', 'Gala dinner')) ?></span><?php endif; ?>
            </div>
          </div>
          <div class="acoes-inscricao">
            <?php if ((int)$inscricao['qr_disponivel'] === 1): ?>
              <button class="btn verde abrir-bilhete-qr" type="button"
                      data-qr-src="qr-inscricao.php?id=<?= (int)$inscricao['id_inscricoes'] ?>"
                      data-qr-titulo="<?= e($inscricao['nome']) ?>">
                <?= e(t('Ver código QR', 'View QR code')) ?>
              </button>
            <?php endif; ?>
            <?php if ($inscricao['tem_certificado']): ?>
              <a class="btn" href="certificado.php?id=<?= (int)$inscricao['id_inscricoes'] ?>"><?= e(t('Descarregar certificado', 'Download certificate')) ?></a>
            <?php endif; ?>
            <?php if ($inscricao['estado'] === 'pendente' && $inscricao['metodo_pagamento'] === 'iban_teste' && $inscricao['estado_pagamento'] === 'aguarda_confirmacao'): ?>
              <div class="comprovativo-upload">
                <?php if ($inscricao['tem_comprovativo']): ?>
                  <p><?= e(t('Comprovativo enviado.', 'Proof uploaded.')) ?>
                    <a href="comprovativo.php?id=<?= (int)$inscricao['id_pagamento'] ?>"><?= e(t('Ver comprovativo', 'View proof')) ?></a>
                  </p>
                <?php endif; ?>
                <form method="post" enctype="multipart/form-data">
                  <input type="hidden" name="acao" value="enviar_comprovativo">
                  <input type="hidden" name="id_pagamento" value="<?= (int)$inscricao['id_pagamento'] ?>">
                  <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                  <input type="hidden" name="MAX_FILE_SIZE" value="5242880">
                  <label>
                    <?= e(t('Comprovativo (JPG, PNG, WEBP ou PDF; máximo 5 MB)', 'Proof (JPG, PNG, WEBP, or PDF; 5 MB maximum)')) ?>
                    <input class="comprovativo-ficheiro" type="file" name="comprovativo" accept="image/jpeg,image/png,image/webp,application/pdf" required>
                  </label>
                  <button class="btn" type="submit"><?= e($inscricao['tem_comprovativo']
                      ? t('Substituir comprovativo', 'Replace proof')
                      : t('Enviar comprovativo', 'Upload proof')) ?></button>
                </form>
              </div>
            <?php endif; ?>
            <?php if ($estadoTemporal === 'proximas'): ?>
              <a class="btn" href="conferencia.php?id=<?= (int)$inscricao['id_conferencia'] ?>"><?= e(t('Ver conferência', 'View conference')) ?></a>
              <form method="post" data-confirm="<?= e(t('Cancelar esta assistência?', 'Cancel this attendance?')) ?>">
                <input type="hidden" name="acao" value="cancelar">
                <input type="hidden" name="id_inscricao" value="<?= (int)$inscricao['id_inscricoes'] ?>">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <button class="btn" type="submit"><?= e(t('Cancelar assistência', 'Cancel attendance')) ?></button>
              </form>
            <?php else: ?>
              <span class="estado-conferencia-terminada"><?= e(t('Conferência terminada', 'Conference ended')) ?></span>
            <?php endif; ?>
          </div>
        </article>
          <?php endforeach; ?>
          <p class="inscricoes-filtradas-vazias" data-inscricoes-vazias hidden>
            <?= e(t('Não há inscrições nesta categoria.', 'There are no registrations in this category.')) ?>
          </p>
        </div>
      <?php endif; ?>
    </div>

    <section class="painel-cancelamentos" data-painel-inscricoes="cancelamentos" hidden>
    <h2><?= e(t('Cancelamentos e reembolsos', 'Cancellations and refunds')) ?></h2>
    <?php if (!$cancelamentos): ?>
      <p><?= e(t('Ainda não existem cancelamentos.', 'There are no cancellations yet.')) ?></p>
    <?php else: ?>
      <div class="tabela-inscritos">
        <table>
          <thead>
            <tr>
              <th><?= e(t('Conferência', 'Conference')) ?></th>
              <th><?= e(t('Bilhete', 'Ticket')) ?></th>
              <th><?= e(t('Data do cancelamento', 'Cancellation date')) ?></th>
              <th><?= e(t('Valor a reembolsar', 'Refund amount')) ?></th>
              <th><?= e(t('Estado do reembolso', 'Refund status')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($cancelamentos as $cancelamento): ?>
              <tr>
                <td>
                  <strong><?= e($cancelamento['nome_conferencia']) ?></strong><br>
                  <?= e(fmt_data($cancelamento['data_conferencia'])) ?> · <?= e(fmt_hora($cancelamento['data_conferencia'])) ?>
                </td>
                <td><?= e($cancelamento['tipo_bilhete']) ?></td>
                <td><?= e((string)$cancelamento['data_cancelamento']) ?></td>
                <td><?= $cancelamento['valor_pago'] !== null
                    ? e(fmt_preco($cancelamento['valor_pago']))
                    : e(t('Não aplicável', 'Not applicable')) ?></td>
                <td>
                  <?php if ($cancelamento['estado_reembolso'] === 'pendente'): ?>
                    <?= e(t('Pendente', 'Pending')) ?>
                  <?php elseif ($cancelamento['estado_reembolso'] === 'reembolsado'): ?>
                    <?= e(t('Reembolsado em ', 'Refunded on ')) ?><?= e((string)$cancelamento['data_reembolso']) ?>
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
    </section>
  </section>

  <section class="cartoes-conta" aria-label="<?= e(t('Gestão da conta', 'Account management')) ?>">
    <form class="cartao-conta" method="post">
      <h2><?= e(t('Dados da conta', 'Account details')) ?></h2>
      <input type="hidden" name="acao" value="atualizar_perfil">
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <div class="campos-conta-utilizador">
        <label>
          <?= e(t('Nome', 'Name')) ?>
          <input class="campo-conta" type="text" name="nome" value="<?= e($dadosUtilizador['nome']) ?>" maxlength="50" required autocomplete="name">
        </label>
        <label>
          <?= e(t('NIF para fatura (opcional)', 'Tax number for invoice (optional)')) ?>
          <input class="campo-conta" type="text" name="nif" value="<?= e($dadosUtilizador['nif'] ?? '') ?>" inputmode="numeric" pattern="[0-9]{9}" maxlength="9" autocomplete="off">
        </label>
      </div>
      <div class="acoes"><button class="btn verde" type="submit"><?= e(t('Guardar dados', 'Save details')) ?></button></div>
    </form>

    <section class="cartao-conta cartao-conta-perigo">
      <h2><?= e(t('Apagar conta', 'Delete account')) ?></h2>
      <p><?= e(t('As inscrições serão mantidas, mas os dados pessoais da conta serão anonimizados. A conta não poderá ser recuperada.', 'Your registrations will be retained, but your account’s personal data will be anonymized. The account cannot be recovered.')) ?></p>
      <form method="post" data-confirm="<?= e(t('Tem a certeza de que pretende apagar a conta? Esta ação é irreversível.', 'Are you sure you want to delete your account? This action cannot be undone.')) ?>">
        <input type="hidden" name="acao" value="eliminar_conta">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <div class="campos-conta-utilizador">
          <label>
            <?= e(t('Confirme a palavra-passe', 'Confirm your password')) ?>
            <input class="campo-conta" type="password" name="palavra_passe" required autocomplete="current-password">
          </label>
        </div>
        <div class="acoes"><button class="btn btn-perigo" type="submit"><?= e(t('Apagar a minha conta', 'Delete my account')) ?></button></div>
      </form>
    </section>
  </section>

  <dialog class="modal-bilhete-qr" id="modal-bilhete-qr" aria-labelledby="modal-bilhete-qr-titulo" aria-describedby="modal-bilhete-qr-descricao">
    <form method="dialog">
      <button class="btn" type="submit"><?= e(t('Fechar', 'Close')) ?></button>
    </form>
    <h2 id="modal-bilhete-qr-titulo"></h2>
    <p id="modal-bilhete-qr-descricao"><?= e(t('Apresente este código QR à entrada da conferência.', 'Show this QR code at the conference entrance.')) ?></p>
    <p class="bilhete-codigo-manual" id="linha-codigo-manual-qr" hidden>
      <strong><?= e(t('Código para introdução manual:', 'Numeric code for manual entry:')) ?></strong>
      <code id="codigo-manual-qr"></code>
    </p>
    <p id="estado-bilhete-qr" role="status" aria-live="polite"></p>
    <img id="imagem-bilhete-qr" alt="<?= e(t('Código QR de entrada', 'Entry QR code')) ?>">
  </dialog>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>