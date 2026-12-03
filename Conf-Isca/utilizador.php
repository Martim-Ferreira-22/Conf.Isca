<?php
require __DIR__ . '/includes/funcoes.php';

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

        if ($acao === 'cancelar') {
            $inscricaoId = (int)($_POST['id_inscricao'] ?? 0);
            $pdo->beginTransaction();
            $dadosCancelamento = $pdo->prepare(
                'SELECT i.id_inscricoes, i.utilizador_id, u.nome AS nome_utilizador, u.email AS email_utilizador,
                        c.nome AS nome_conferencia, c.data_hora AS data_conferencia,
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
                    (id_inscricao_original, id_utilizador, nome_utilizador, email_utilizador,
                     nome_conferencia, data_conferencia, tipo_bilhete, preco_bilhete,
                     metodo_pagamento, valor_pago, estado_pagamento, estado_reembolso)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $guardarCancelamento->execute([
                $inscricao['id_inscricoes'],
                $inscricao['utilizador_id'],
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
    'SELECT i.id_inscricoes, i.estado, i.data_inscricao, i.participa_evento_social,
            i.participa_jantar_gala, i.participacao,
            c.id_conferencia, c.nome, c.local, c.data_hora,
            t.tipo_bilhete, t.preco
     FROM `Inscrições` i
     INNER JOIN Conferencias c ON c.id_conferencia = i.conferencia_id
     INNER JOIN `Tipo de bilhete` t ON t.id_bilhete = i.tipo_bilhete_id
     WHERE i.utilizador_id = ?
     ORDER BY c.data_hora DESC'
);
$s->execute([$utilizadorId]);
$inscricoes = $s->fetchAll();

$titulo = t('Área do utilizador', 'User area');
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main>
  <h1><?= e(t('Área do utilizador', 'User area')) ?></h1>
  <?php if ($erro): ?><p class="erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
  <?php if ($sucesso): ?><p class="sucesso" role="status"><?= e($sucesso) ?></p><?php endif; ?>

  <form class="form-criar" method="post">
    <h2><?= e(t('Dados da conta', 'Account details')) ?></h2>
    <input type="hidden" name="acao" value="atualizar_perfil">
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
    <fieldset>
      <div class="campos">
        <label>
          <?= e(t('Nome', 'Name')) ?><br>
          <input class="campo-conta" type="text" name="nome" value="<?= e($dadosUtilizador['nome']) ?>" maxlength="50" required autocomplete="name">
        </label>
        <label>
          <?= e(t('NIF para fatura (opcional)', 'Tax number for invoice (optional)')) ?><br>
          <input class="campo-conta" type="text" name="nif" value="<?= e($dadosUtilizador['nif'] ?? '') ?>" inputmode="numeric" pattern="[0-9]{9}" maxlength="9" autocomplete="off">
        </label>
      </div>
    </fieldset>
    <div class="acoes"><button class="btn verde" type="submit"><?= e(t('Guardar dados', 'Save details')) ?></button></div>
  </form>

  <section class="form-criar apagar-conta">
    <h2><?= e(t('Apagar conta', 'Delete account')) ?></h2>
    <p><?= e(t('As inscrições serão mantidas, mas os dados pessoais da conta serão anonimizados. A conta não poderá ser recuperada.', 'Your registrations will be retained, but your account’s personal data will be anonymized. The account cannot be recovered.')) ?></p>
    <form method="post" onsubmit="return confirm('<?= e(t('Tem a certeza de que pretende apagar a conta? Esta ação é irreversível.', 'Are you sure you want to delete your account? This action cannot be undone.')) ?>');">
      <input type="hidden" name="acao" value="eliminar_conta">
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <div class="campos">
        <label>
          <?= e(t('Confirme a palavra-passe', 'Confirm your password')) ?><br>
          <input class="campo-conta" type="password" name="palavra_passe" required autocomplete="current-password">
        </label>
      </div>
      <div class="acoes"><button class="btn" type="submit"><?= e(t('Apagar a minha conta', 'Delete my account')) ?></button></div>
    </form>
  </section>

  <?php if (!$inscricoes): ?>
    <p><?= e(t('Ainda não está inscrito em nenhuma conferência.', 'You are not registered for any conference yet.')) ?></p>
  <?php else: ?>
    <div class="tabela-admin">
      <?php foreach ($inscricoes as $inscricao): ?>
        <article class="linha-admin">
          <span>
            <strong><?= e($inscricao['nome']) ?></strong><br>
            <?= e(fmt_data($inscricao['data_hora'])) ?> · <?= e(fmt_hora($inscricao['data_hora'])) ?><br>
            <?= e($inscricao['local']) ?><br>
            <?= e($inscricao['tipo_bilhete']) ?> · <?= e(fmt_preco($inscricao['preco'])) ?>
            <?php if ($inscricao['participacao']): ?><br><?= e(ucfirst($inscricao['participacao'])) ?><?php endif; ?>
            <?php if ($inscricao['participa_evento_social']): ?><br><?= e(t('Evento social', 'Social event')) ?><?php endif; ?>
            <?php if ($inscricao['participa_jantar_gala']): ?><br><?= e(t('Jantar de gala', 'Gala dinner')) ?><?php endif; ?>
          </span>
          <?php if (strtotime($inscricao['data_hora']) > time()): ?>
            <a class="btn" href="conferencia.php?id=<?= (int)$inscricao['id_conferencia'] ?>"><?= e(t('Ver conferência', 'View conference')) ?></a>
            <form method="post" onsubmit="return confirm('<?= e(t('Cancelar esta assistência?', 'Cancel this attendance?')) ?>');">
              <input type="hidden" name="acao" value="cancelar">
              <input type="hidden" name="id_inscricao" value="<?= (int)$inscricao['id_inscricoes'] ?>">
              <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
              <button class="btn" type="submit"><?= e(t('Cancelar assistência', 'Cancel attendance')) ?></button>
            </form>
          <?php else: ?>
            <span><?= e(t('Conferência terminada', 'Conference ended')) ?></span>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>