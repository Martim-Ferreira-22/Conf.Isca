<?php
require __DIR__ . '/includes/funcoes.php';

function validar_codigo_desconto_inscricao(PDO $pdo, int $conferenciaId, string $codigo, float $preco, bool $bloquear = false): array {
    if ($preco <= 0) {
        throw new RuntimeException(t('Os códigos de desconto só podem ser aplicados a bilhetes pagos.', 'Discount codes can only be used with paid tickets.'));
    }

    $sql = 'SELECT id_codigo, tipo_desconto, valor
            FROM CodigosDesconto
            WHERE conferencia_id = ? AND codigo = ? AND ativo = 1
              AND (data_validade IS NULL OR data_validade > NOW())';
    if ($bloquear) $sql .= ' FOR UPDATE';
    $codigoQuery = $pdo->prepare($sql);
    $codigoQuery->execute([$conferenciaId, $codigo]);
    $registoCodigo = $codigoQuery->fetch();
    if (!$registoCodigo) {
        throw new RuntimeException(t('O código de desconto é inválido, expirou ou está desativado.', 'The discount code is invalid, expired, or disabled.'));
    }

    $valorDesconto = $registoCodigo['tipo_desconto'] === 'percentagem'
        ? round($preco * (float)$registoCodigo['valor'] / 100, 2)
        : (float)$registoCodigo['valor'];
    $valorDesconto = min($preco, max(0, $valorDesconto));
    if ($valorDesconto <= 0) {
        throw new RuntimeException(t('Este código não gera um desconto para o preço do bilhete.', 'This code does not discount the ticket price.'));
    }

    return ['id' => (int)$registoCodigo['id_codigo'], 'valor' => $valorDesconto];
}

$id = (int)($_GET['id'] ?? 0);
$c = obter_conferencia($id);
if (!$c) http_response_code(404);
$bilhetes = [];
$perfilSessao = '';
$utilizadorSessao = null;
if (!empty($_SESSION['utilizador_id'])) {
    $perfilQuery = db()->prepare('SELECT tipo_perfil FROM utilizador WHERE id_utilizador = ?');
    $perfilQuery->execute([(int)$_SESSION['utilizador_id']]);
    $perfilSessao = mb_strtolower(trim((string)$perfilQuery->fetchColumn()), 'UTF-8');
    $utilizadorQuery = db()->prepare('SELECT id_utilizador, nome, email FROM utilizador WHERE id_utilizador = ?');
    $utilizadorQuery->execute([(int)$_SESSION['utilizador_id']]);
    $utilizadorSessao = $utilizadorQuery->fetch() ?: null;
}
if ($c) {
    $s = db()->prepare('SELECT id_bilhete AS id, tipo_bilhete AS nome, preco FROM `Tipo de bilhete` WHERE conferencia_id = ? ORDER BY preco');
    $s->execute([$id]);
    $bilhetes = $s->fetchAll();
}

$bilhetePerfil = null;
if (in_array($perfilSessao, ['estudante', 'professor'], true)) {
    foreach ($bilhetes as $b) {
        if (mb_strtolower(trim((string)$b['nome']), 'UTF-8') === $perfilSessao) {
            $bilhetePerfil = $b;
            break;
        }
    }
}

$erro = '';
$sucesso = '';
$nomePartes = preg_split('/\s+/', trim((string)($utilizadorSessao['nome'] ?? '')), 2);
$v = [
    'nome' => $nomePartes[0] ?? '',
    'apelido' => $nomePartes[1] ?? '',
    'email' => $utilizadorSessao['email'] ?? '',
    'bilhete'=>0,
    'participacao'=>'presencial',
    'social'=>'0',
    'jantar_gala'=>'0',
    'certificado'=>'1',
    'codigo_desconto'=>''
];

if ($c && $bilhetes && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $acaoInscricao = (string)($_POST['acao'] ?? 'inscrever');
    $v['bilhete'] = $bilhetePerfil ? (int)$bilhetePerfil['id'] : (int)($_POST['bilhete'] ?? 0);
    $v['codigo_desconto'] = strtoupper(trim((string)($_POST['codigo_desconto'] ?? '')));
    $v['certificado'] = ($_POST['certificado'] ?? '1') === '0' ? '0' : '1';
    $v['participacao'] = $c['modo'] === 'hibrida'
        ? (($_POST['participacao'] ?? '') === 'online' ? 'online' : 'presencial')
        : $c['modo'];
    $v['social'] = (isset($_POST['social']) && $c['eventos_sociais'] && $v['participacao'] === 'presencial') ? '1' : '0';
    $v['jantar_gala'] = (isset($_POST['jantar_gala']) && $c['jantar_gala'] && $v['participacao'] !== 'online') ? '1' : '0';

    $bilhete = null;
    foreach ($bilhetes as $b) if ((int)$b['id'] === $v['bilhete']) $bilhete = $b;

    if ($acaoInscricao === 'validar_codigo') {
        if (!$perfilSessao || !$bilhetePerfil || !$bilhete || $bilhete['id'] !== $bilhetePerfil['id']) {
            $erro = t('Não foi possível validar o código para este bilhete.', 'Could not validate the code for this ticket.');
        } elseif ($v['codigo_desconto'] === '') {
            $erro = t('Introduza um código de desconto.', 'Enter a discount code.');
        } else {
            try {
                $pdo = db();
                $precoQuery = $pdo->prepare(
                    'SELECT preco FROM `Tipo de bilhete`
                     WHERE id_bilhete = ? AND conferencia_id = ?'
                );
                $precoQuery->execute([$bilhete['id'], $id]);
                $precoAtual = $precoQuery->fetchColumn();
                if ($precoAtual === false) {
                    throw new RuntimeException(t('O bilhete selecionado já não está disponível.', 'The selected ticket is no longer available.'));
                }
                validar_codigo_desconto_inscricao($pdo, $id, $v['codigo_desconto'], (float)$precoAtual);
                $sucesso = t('Código validado.', 'Code validated.');
            } catch (PDOException $ex) {
                error_log('Discount code validation failed: ' . get_class($ex));
                $erro = t('Não foi possível validar o código. Tente novamente.', 'Could not validate the code. Please try again.');
            } catch (RuntimeException $ex) {
                $erro = $ex->getMessage();
            } catch (Throwable $ex) {
                error_log('Discount code validation failed: ' . get_class($ex));
                $erro = t('Não foi possível validar o código. Tente novamente.', 'Could not validate the code. Please try again.');
            }
        }
    } elseif ($acaoInscricao !== 'inscrever') {
        $erro = t('Ação inválida.', 'Invalid action.');
    } elseif (!$perfilSessao || !$bilhetePerfil) {
        $erro = 'Inicie sessão com um perfil Estudante ou Professor correspondente a um bilhete disponível.';
    } elseif (!$bilhete || $bilhete['id'] !== $bilhetePerfil['id']) {
        $erro = 'O bilhete não corresponde ao seu perfil.';
    } elseif ($v['nome'] === '' || $v['apelido'] === '' || !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $erro = 'Preencha nome, apelido, tipo de utilizador e um e-mail válido.';
    } elseif (mb_strlen($v['nome'] . ' ' . $v['apelido']) > 50) {
        $erro = 'O nome e o apelido juntos não podem ter mais de 50 caracteres.';
    } else {
        $pdo = db();
        try {
            $pdo->beginTransaction();

            $conferenciaBloqueada = $pdo->prepare(
                'SELECT id_conferencia, vagas, vaga_eventos
                 FROM Conferencias WHERE id_conferencia = ? FOR UPDATE'
            );
            $conferenciaBloqueada->execute([$id]);
            $conferenciaBloqueada = $conferenciaBloqueada->fetch();
            if (!$conferenciaBloqueada) {
                throw new RuntimeException(t('Conferência não encontrada.', 'Conference not found.'));
            }

            $n = $pdo->prepare('SELECT COUNT(*) FROM `Inscrições` WHERE conferencia_id = ?');
            $n->execute([$id]);
            if ($conferenciaBloqueada['vagas'] > 0 && (int)$n->fetchColumn() >= (int)$conferenciaBloqueada['vagas'])
                throw new RuntimeException('Esta conferência já não tem vagas disponíveis.');

            if ($v['social'] === '1' && $conferenciaBloqueada['vaga_eventos'] !== null) {
                $n = $pdo->prepare('SELECT COUNT(*) FROM `Inscrições` WHERE conferencia_id = ? AND participa_evento_social = 1');
                $n->execute([$id]);
                if ((int)$n->fetchColumn() >= (int)$conferenciaBloqueada['vaga_eventos'])
                    throw new RuntimeException('O evento social já não tem vagas. Desmarque-o para continuar.');
            }

            $uid = (int)($utilizadorSessao['id_utilizador'] ?? 0);
            if (!$uid) throw new RuntimeException('A sua sessão expirou. Inicie sessão novamente.');

            $d = $pdo->prepare('SELECT COUNT(*) FROM `Inscrições` WHERE utilizador_id = ? AND conferencia_id = ?');
            $d->execute([$uid, $id]);
            if ((int)$d->fetchColumn() > 0) throw new RuntimeException('Já existe uma inscrição com este e-mail nesta conferência.');

            $precoQuery = $pdo->prepare(
                'SELECT preco FROM `Tipo de bilhete`
                 WHERE id_bilhete = ? AND conferencia_id = ? FOR UPDATE'
            );
            $precoQuery->execute([$bilhete['id'], $id]);
            $precoAtual = $precoQuery->fetchColumn();
            if ($precoAtual === false) {
                throw new RuntimeException(t('O bilhete selecionado já não está disponível.', 'The selected ticket is no longer available.'));
            }
            $precoBilhete = (float)$precoAtual;
            $codigoDescontoId = null;
            $valorDesconto = 0.0;
            if ($v['codigo_desconto'] !== '') {
                $desconto = validar_codigo_desconto_inscricao($pdo, $id, $v['codigo_desconto'], $precoBilhete, true);
                $codigoDescontoId = $desconto['id'];
                $valorDesconto = $desconto['valor'];
            }

            $totalAPagar = round(max(0, $precoBilhete - $valorDesconto), 2);
            if ($totalAPagar > 0) {
                $rascunhos = $_SESSION['inscricoes_pendentes_pagamento'] ?? [];
                if (!is_array($rascunhos)) $rascunhos = [];
                foreach ($rascunhos as $tokenRascunho => $rascunho) {
                    if (!is_array($rascunho) || (int)($rascunho['criado_em'] ?? 0) < time() - 1800) {
                        unset($rascunhos[$tokenRascunho]);
                    }
                }

                $pdo->commit();
                $rascunhoToken = bin2hex(random_bytes(16));
                $rascunhos[$rascunhoToken] = [
                    'utilizador_id' => $uid,
                    'conferencia_id' => $id,
                    'tipo_bilhete_id' => (int)$bilhete['id'],
                    'participa_evento_social' => (int)$v['social'],
                    'participa_jantar_gala' => (int)$v['jantar_gala'],
                    'participacao' => $v['participacao'],
                    'certificado' => (int)$v['certificado'],
                    'codigo_desconto_id' => $codigoDescontoId,
                    'codigo_desconto' => $codigoDescontoId ? $v['codigo_desconto'] : null,
                    'valor_desconto' => $valorDesconto,
                    'preco_original' => $precoBilhete,
                    'total_a_pagar' => $totalAPagar,
                    'criado_em' => time(),
                ];
                $_SESSION['inscricoes_pendentes_pagamento'] = $rascunhos;
                unset($_SESSION['ultima_inscricao']);
                header('Location: pagamento.php?novo=' . $rascunhoToken);
                exit;
            }

            $pdo->prepare(
                'INSERT INTO `Inscrições`
                    (utilizador_id, conferencia_id, tipo_bilhete_id, estado,
                     participa_evento_social, participa_jantar_gala, participacao, certificado,
                     codigo_desconto_id, codigo_desconto, valor_desconto, total_a_pagar, certificado_utilizador)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
            )->execute([
                $uid, $id, $bilhete['id'], 'confirmada',
                (int)$v['social'], (int)$v['jantar_gala'], $v['participacao'], (int)$v['certificado'],
                $codigoDescontoId, $codigoDescontoId ? $v['codigo_desconto'] : null, $valorDesconto, $totalAPagar,
                '',
            ]);
            $novaInscricaoId = (int)$pdo->lastInsertId();
            $_SESSION['ultima_inscricao'] = $novaInscricaoId;
            $pdo->commit();
            header('Location: confirmacao.php');
            exit;
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Registration database operation failed: ' . get_class($ex));
            $erro = t('Não foi possível concluir a inscrição. Tente novamente.', 'Could not complete the registration. Please try again.');
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $erro = $ex->getMessage();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Registration operation failed: ' . get_class($ex));
            $erro = t('Não foi possível concluir a inscrição. Tente novamente.', 'Could not complete the registration. Please try again.');
        }
    }
}

$titulo = 'Inscrição';
include __DIR__ . '/includes/cabecalho.php';
?>
<main>
<?php if (!$c): ?>
  <p class="erro">Conferência não encontrada. <a href="conferencias.php">Ver todas as conferências</a></p>
<?php elseif (!$bilhetes): ?>
  <p class="erro">Esta conferência ainda não tem bilhetes disponíveis. <a href="conferencias.php">Voltar às conferências</a></p>
<?php elseif (!$bilhetePerfil): ?>
  <p class="erro">Inicie sessão por favor. <a href="entrar.php?redirecionar=<?= rawurlencode('inscricao.php?id=' . $id) ?>">Entrar</a></p>
<?php else: ?>
  <div class="duas">
    <aside>
      <?= img_html($c) ?>
      <div class="preco" id="preco"><?= e(fmt_preco($bilhetePerfil['preco'])) ?></div>
    </aside>
    <form id="f-inscricao" method="post" action="inscricao.php?id=<?= $id ?>" novalidate>
      <fieldset>
        <legend>Confirmar dados</legend>
        <div class="campos">
          <input type="text" name="nome" placeholder="Nome" value="<?= e($v['nome']) ?>" readonly>
          <input type="text" name="apelido" placeholder="Apelido" value="<?= e($v['apelido']) ?>" readonly>
          <select class="campo" name="bilhete" required disabled>
            <option value="<?= (int)$bilhetePerfil['id'] ?>" data-preco="<?= e($bilhetePerfil['preco']) ?>" selected><?= e($bilhetePerfil['nome']) ?> · <?= e(fmt_preco($bilhetePerfil['preco'])) ?></option>
          </select>
          <input type="hidden" name="bilhete" value="<?= (int)$bilhetePerfil['id'] ?>">
          <input type="email" name="email" placeholder="E-mail" value="<?= e($v['email']) ?>" readonly>
        </div>
      </fieldset>

      <?php if ((float)$bilhetePerfil['preco'] > 0): ?>
      <fieldset>
        <legend><?= e(t('Código de desconto (opcional)', 'Discount code (optional)')) ?></legend>
        <input class="campo-conta" id="codigo-desconto" type="text" name="codigo_desconto" value="<?= e($v['codigo_desconto']) ?>" maxlength="32" autocomplete="off" aria-label="<?= e(t('Código de desconto', 'Discount code')) ?>">
        <div class="acoes acoes-validar-codigo"><button class="btn verde" type="submit" name="acao" value="validar_codigo"><?= e(t('Validar código', 'Validate code')) ?></button></div>
        <?php if ($erro && ($_POST['acao'] ?? '') === 'validar_codigo'): ?><p class="erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
        <?php if ($sucesso): ?><p class="sucesso" role="status"><?= e($sucesso) ?></p><?php endif; ?>
      </fieldset>
      <?php endif; ?>

      <div class="modos">
        <?php foreach (MODOS as $k => $nome): ?>
          <span class="modo-tag <?= $k === $c['modo'] ? 'on' : 'off' ?>"><?= e($nome) ?></span>
        <?php endforeach; ?>
      </div>

      <?php if ($c['modo'] === 'hibrida'): ?>
      <fieldset>
        <legend>Como prefere participar na conferência?</legend>
        <label class="opc"><input type="radio" name="participacao" value="presencial" <?= $v['participacao'] === 'presencial' ? 'checked' : '' ?>> Presencial</label>
        <label class="opc"><input type="radio" name="participacao" value="online" <?= $v['participacao'] === 'online' ? 'checked' : '' ?>> Online</label>
      </fieldset>
      <?php endif; ?>

      <?php if ($c['eventos_sociais'] && $c['modo'] !== 'online'): ?>
      <fieldset id="extras">
        <legend>Em que atividades extra pretende participar?</legend>
        <label class="opc"><input type="checkbox" name="social" value="1" <?= $v['social'] === '1' ? 'checked' : '' ?>> Evento social</label>
      </fieldset>
      <?php endif; ?>

      <?php if ($c['jantar_gala'] && $c['modo'] !== 'online'): ?>
      <fieldset id="jantar-gala">
        <legend>Jantar de gala</legend>
        <label class="opc"><input type="checkbox" name="jantar_gala" value="1" <?= $v['jantar_gala'] === '1' ? 'checked' : '' ?>> Pretendo assistir ao jantar de gala</label>
      </fieldset>
      <?php endif; ?>

      <fieldset>
        <legend>Pretende receber o certificado de assistência via e-mail?</legend>
        <label class="opc"><input type="radio" name="certificado" value="1" <?= $v['certificado'] === '1' ? 'checked' : '' ?>> Sim</label>
        <label class="opc"><input type="radio" name="certificado" value="0" <?= $v['certificado'] === '0' ? 'checked' : '' ?>> Não</label>
      </fieldset>

      <?php if ($erro && ($_POST['acao'] ?? '') !== 'validar_codigo'): ?><p class="erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
      <div class="acoes"><button class="btn" type="submit" name="acao" value="inscrever"><?= e($bilhetePerfil['preco'] > 0 ? t('Avançar para pagamento →', 'Continue to payment →') : t('Confirmar inscrição →', 'Confirm registration →')) ?></button></div>
    </form>
  </div>
<?php endif; ?>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>
