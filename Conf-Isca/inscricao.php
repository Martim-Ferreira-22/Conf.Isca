<?php
require __DIR__ . '/includes/funcoes.php';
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
$nomePartes = preg_split('/\s+/', trim((string)($utilizadorSessao['nome'] ?? '')), 2);
$v = [
    'nome' => $nomePartes[0] ?? '',
    'apelido' => $nomePartes[1] ?? '',
    'email' => $utilizadorSessao['email'] ?? '',
    'bilhete'=>0,
    'participacao'=>'presencial',
    'social'=>'0',
    'jantar_gala'=>'0',
    'certificado'=>'1'
];

if ($c && $bilhetes && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $v['bilhete'] = $bilhetePerfil ? (int)$bilhetePerfil['id'] : (int)($_POST['bilhete'] ?? 0);
    $v['certificado'] = ($_POST['certificado'] ?? '1') === '0' ? '0' : '1';
    $v['participacao'] = $c['modo'] === 'hibrida'
        ? (($_POST['participacao'] ?? '') === 'online' ? 'online' : 'presencial')
        : $c['modo'];
    $v['social'] = (isset($_POST['social']) && $c['eventos_sociais'] && $v['participacao'] === 'presencial') ? '1' : '0';
    $v['jantar_gala'] = (isset($_POST['jantar_gala']) && $c['jantar_gala'] && $v['participacao'] !== 'online') ? '1' : '0';

    $bilhete = null;
    foreach ($bilhetes as $b) if ((int)$b['id'] === $v['bilhete']) $bilhete = $b;

    if (!$perfilSessao || !$bilhetePerfil) {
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

            $n = $pdo->prepare('SELECT COUNT(*) FROM `Inscrições` WHERE conferencia_id = ?');
            $n->execute([$id]);
            if ($c['vagas'] > 0 && (int)$n->fetchColumn() >= (int)$c['vagas'])
                throw new RuntimeException('Esta conferência já não tem vagas disponíveis.');

            if ($v['social'] === '1' && $c['vaga_eventos'] !== null) {
                $n = $pdo->prepare('SELECT COUNT(*) FROM `Inscrições` WHERE conferencia_id = ? AND participa_evento_social = 1');
                $n->execute([$id]);
                if ((int)$n->fetchColumn() >= (int)$c['vaga_eventos'])
                    throw new RuntimeException('O evento social já não tem vagas. Desmarque-o para continuar.');
            }

            $uid = (int)($utilizadorSessao['id_utilizador'] ?? 0);
            if (!$uid) throw new RuntimeException('A sua sessão expirou. Inicie sessão novamente.');

            $d = $pdo->prepare('SELECT COUNT(*) FROM `Inscrições` WHERE utilizador_id = ? AND conferencia_id = ?');
            $d->execute([$uid, $id]);
            if ((int)$d->fetchColumn() > 0) throw new RuntimeException('Já existe uma inscrição com este e-mail nesta conferência.');

            $pdo->prepare('INSERT INTO `Inscrições` (utilizador_id, conferencia_id, tipo_bilhete_id, estado, participa_evento_social, participa_jantar_gala, participacao, certificado) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$uid, $id, $bilhete['id'], $bilhete['preco'] > 0 ? 'pendente' : 'confirmada', (int)$v['social'], (int)$v['jantar_gala'], $v['participacao'], (int)$v['certificado']]);
            $_SESSION['ultima_inscricao'] = (int)$pdo->lastInsertId();
            $pdo->commit();
            header('Location: confirmacao.php');
            exit;
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $erro = $ex->getMessage();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $erro = 'Não foi possível concluir a inscrição: ' . $ex->getMessage();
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

      <p class="erro" role="alert"><?= e($erro) ?></p>
      <div class="acoes"><button class="btn" type="submit">Confirmar inscrição →</button></div>
    </form>
  </div>
<?php endif; ?>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>
