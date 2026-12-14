<?php
require __DIR__ . '/includes/funcoes.php';

if (empty($_SESSION['utilizador_id'])) {
    header('Location: entrar.php?redirecionar=criar-conferencia.php');
    exit;
}
$perfilCriador = db()->prepare('SELECT tipo_perfil, pode_criar_conferencias FROM utilizador WHERE id_utilizador = ?');
$perfilCriador->execute([(int)$_SESSION['utilizador_id']]);
$dadosPerfilCriador = $perfilCriador->fetch();
if (!$dadosPerfilCriador || (
    $dadosPerfilCriador['tipo_perfil'] !== 'administrador'
    && !($dadosPerfilCriador['tipo_perfil'] === 'professor' && !empty($dadosPerfilCriador['pode_criar_conferencias']))
)) {
    render_acesso_negado(t('A criação de conferências requer autorização de um administrador.', 'Creating conferences requires administrator approval.'));
}

$tipos = ['Online', 'Presencial', 'Híbrida'];
$erro = '';
$v = ['nome'=>'','local'=>'','data'=>'','tipo'=>'Presencial','social'=>'0','jantar_gala'=>'0','vagas'=>'','vaga_eventos'=>'','descricao'=>'','titulo_artigo'=>'',
      'bilhetes'=>[['nome'=>'','preco'=>'']]];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['nome','local','data','tipo','descricao','titulo_artigo','vagas','vaga_eventos'] as $k) $v[$k] = trim($_POST[$k] ?? '');
    $v['social'] = isset($_POST['social']) ? '1' : '0';
    $v['jantar_gala'] = isset($_POST['jantar_gala']) ? '1' : '0';

    $bilhetes = [];
    foreach ((array)($_POST['bilhete_nome'] ?? []) as $i => $n) {
        $n = trim((string)$n);
        $p = trim(str_replace(',', '.', (string)($_POST['bilhete_preco'][$i] ?? '')));
        if ($n !== '' || $p !== '') $bilhetes[] = ['nome' => $n, 'preco' => $p];
    }
    $v['bilhetes'] = $bilhetes ?: [['nome'=>'','preco'=>'']];

    $foto = null;
    $f = $_FILES['foto'] ?? null;

    if ($v['nome'] === '' || $v['local'] === '' || $v['descricao'] === '') {
        $erro = 'Preencha o nome, o local e a descrição.';
    } elseif (mb_strlen($v['nome']) > 200 || mb_strlen($v['local']) > 200) {
        $erro = 'O nome e o local podem ter no máximo 200 caracteres.';
    } elseif (mb_strlen($v['descricao']) > 5000) {
        $erro = 'A descrição pode ter no máximo 5000 caracteres.';
    } elseif (mb_strlen($v['titulo_artigo']) > 300) {
        $erro = 'O título do artigo pode ter no máximo 300 caracteres.';
    } elseif (!in_array($v['tipo'], $tipos, true)) {
        $erro = 'Escolha o tipo de conferência.';
    } elseif (!$v['data'] || !strtotime($v['data'])) {
        $erro = 'Indique uma data e hora válidas.';
    } elseif (!ctype_digit($v['vagas']) || (int)$v['vagas'] < 1) {
        $erro = 'Indique o número de vagas (pelo menos 1).';
    } elseif ($v['social'] === '1' && $v['vaga_eventos'] !== '' && !ctype_digit($v['vaga_eventos'])) {
        $erro = 'As vagas do evento social têm de ser um número.';
    } elseif (!$bilhetes) {
        $erro = 'Acrescente pelo menos um tipo de bilhete.';
    } else {
        foreach ($bilhetes as $b) {
            if ($b['nome'] === '' || mb_strlen($b['nome']) > 100 || !is_numeric($b['preco']) || (float)$b['preco'] < 0) {
                $erro = 'Cada bilhete precisa de um nome (até 100 caracteres) e de um preço válido (0 para gratuito).';
                break;
            }
        }
    }

    if (!$erro) {
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) {
            $erro = 'Escolha uma imagem para a conferência.';
        } elseif ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5 * 1024 * 1024) {
            $erro = 'A imagem é demasiado grande (máximo 2 MB).';
        } elseif (!in_array((new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']), ['image/jpeg','image/png','image/webp','image/gif'], true)) {
            $erro = 'A imagem tem de ser JPG, PNG, WEBP ou GIF.';
        } else {
            $foto = file_get_contents($f['tmp_name']);
        }
    }

    if (!$erro) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare('INSERT INTO Conferencias (criado_por, nome, `local`, data_hora, tipo_conferencia, Eventos_sociais, jantar_gala, vagas, vaga_eventos, `Descrição`, titulo_artigo, Foto) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
            $st->bindValue(1, (int)$_SESSION['utilizador_id'], PDO::PARAM_INT);
            $st->bindValue(2, $v['nome']);
            $st->bindValue(3, $v['local']);
            $st->bindValue(4, date('Y-m-d H:i:s', strtotime($v['data'])));
            $st->bindValue(5, $v['tipo']);
            $st->bindValue(6, (int)$v['social'], PDO::PARAM_INT);
            $st->bindValue(7, (int)$v['jantar_gala'], PDO::PARAM_INT);
            $st->bindValue(8, (int)$v['vagas'], PDO::PARAM_INT);
            $ve = ($v['social'] === '1' && $v['vaga_eventos'] !== '') ? (int)$v['vaga_eventos'] : null;
            $st->bindValue(9, $ve, $ve === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $st->bindValue(10, $v['descricao']);
            $st->bindValue(11, $v['titulo_artigo'] !== '' ? $v['titulo_artigo'] : null, $v['titulo_artigo'] !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $st->bindValue(12, $foto, PDO::PARAM_LOB);
            $st->execute();
            $cid = (int)$pdo->lastInsertId();

            $tb = $pdo->prepare('INSERT INTO `Tipo de bilhete` (conferencia_id, tipo_bilhete, preco) VALUES (?,?,?)');
            foreach ($bilhetes as $b) $tb->execute([$cid, $b['nome'], number_format((float)$b['preco'], 2, '.', '')]);

            $pdo->commit();
            header('Location: conferencia.php?id=' . $cid);
            exit;
        } catch (Throwable $ex) {
            $mensagem = $ex->getMessage();
            try {
                if ($pdo->inTransaction()) $pdo->rollBack();
            } catch (Throwable $rollbackEx) {
                error_log('Não foi possível fazer rollback: ' . $rollbackEx->getMessage());
            }
            $erro = 'Não foi possível guardar a conferência: ' . $mensagem;
        }
    }
}

$titulo = 'Criar conferência';
include __DIR__ . '/includes/cabecalho.php';
?>
<main>
  <form id="f-criar" class="form-criar" method="post" action="criar-conferencia.php" enctype="multipart/form-data" novalidate>
    <h1>Criar conferência</h1>

    <fieldset>
      <legend>Dados da conferência</legend>
      <div class="campos">
        <input type="text" name="nome" placeholder="Título da conferência" value="<?= e($v['nome']) ?>" maxlength="200" required style="flex:1 1 100%">
        <input type="text" name="local" placeholder="Local" value="<?= e($v['local']) ?>" maxlength="200" required>
        <input type="datetime-local" name="data" value="<?= e($v['data']) ?>" required aria-label="Data e hora">
        <select class="campo" name="tipo" aria-label="Tipo de conferência">
          <?php foreach ($tipos as $t): ?>
            <option<?= $v['tipo'] === $t ? ' selected' : '' ?>><?= e($t) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </fieldset>

    <fieldset>
      <legend>Imagem</legend>
      <input type="file" name="foto" accept="image/jpeg,image/png,image/webp,image/gif" required>
      <p class="dica">Recomendamos imagens com 900x1200 px. JPG, PNG, WEBP ou GIF até 2 MB.</p>
    </fieldset>

    <fieldset>
      <legend>Descrição</legend>
      <textarea name="descricao" maxlength="5000" placeholder="Informação sobre a conferência (até 5000 caracteres)" required><?= e($v['descricao']) ?></textarea>
    </fieldset>

    <fieldset>
      <legend>Artigo a apresentar (opcional)</legend>
      <input type="text" name="titulo_artigo" placeholder="Título do artigo" value="<?= e($v['titulo_artigo']) ?>" maxlength="300">
    </fieldset>

    <fieldset>
      <legend>Vagas</legend>
      <div class="campos">
        <input type="number" name="vagas" min="1" placeholder="Vagas" value="<?= e($v['vagas']) ?>" required>
      </div>
      <label class="opc"><input type="checkbox" name="social" value="1" <?= $v['social'] === '1' ? 'checked' : '' ?>> Tem evento social</label>
      <label class="opc"><input type="checkbox" name="jantar_gala" value="1" <?= $v['jantar_gala'] === '1' ? 'checked' : '' ?>> Tem jantar de gala</label>
      <div id="vaga-eventos" class="campos">
        <input type="number" name="vaga_eventos" min="0" placeholder="Vagas do evento social (vazio = sem limite)" value="<?= e($v['vaga_eventos']) ?>" style="min-width:320px">
      </div>
    </fieldset>

    <fieldset>
      <legend>Tipos de bilhete e preços</legend>
      <div id="bilhetes">
        <?php foreach ($v['bilhetes'] as $b): ?>
          <div class="linha-bilhete">
            <input type="text" name="bilhete_nome[]" placeholder="Tipo (ex.: Estudante)" value="<?= e($b['nome']) ?>" maxlength="100">
            <input type="text" name="bilhete_preco[]" inputmode="decimal" placeholder="Preço em € (0 = gratuito)" value="<?= e($b['preco']) ?>">
            <button type="button" class="btn rm-bilhete" aria-label="Remover bilhete">Remover</button>
          </div>
        <?php endforeach; ?>
      </div>
      <button type="button" class="btn" id="add-bilhete">Adicionar bilhete</button>
    </fieldset>

    <p class="erro" role="alert"><?= e($erro) ?></p>
    <div class="acoes"><button class="btn verde" type="submit">Guardar conferência →</button></div>
  </form>
</main>
<script>

(function () {
  const f = document.getElementById('f-criar');
  if (!f) return;
  const lista = document.getElementById('bilhetes');
  document.getElementById('add-bilhete').onclick = function () {
    const linha = lista.firstElementChild.cloneNode(true);
    linha.querySelectorAll('input').forEach(function (i) { i.value = ''; });
    lista.appendChild(linha);
  };
  lista.onclick = function (e) {
    if (e.target.classList.contains('rm-bilhete') && lista.children.length > 1) e.target.closest('.linha-bilhete').remove();
  };
  const social = f.elements['social'], vagas = document.getElementById('vaga-eventos');
  const mostrar = function () { vagas.hidden = !social.checked; };
  social.onchange = mostrar;
  mostrar();
})();
</script>
<?php include __DIR__ . '/includes/rodape.php'; ?>