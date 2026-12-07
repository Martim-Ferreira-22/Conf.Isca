<?php
require __DIR__ . '/includes/funcoes.php';

if (empty($_SESSION['utilizador_id'])) {
    header('Location: entrar.php?redirecionar=editar-conferencia.php');
    exit;
}

$id = (int)($_GET['id'] ?? $_POST['id_conferencia'] ?? 0);
$utilizador = db()->prepare('SELECT tipo_perfil FROM utilizador WHERE id_utilizador = ?');
$utilizador->execute([(int)$_SESSION['utilizador_id']]);
$perfil = $utilizador->fetchColumn();
if (!in_array($perfil, ['professor', 'administrador'], true)) {
    render_acesso_negado(t('Apenas professores e administradores podem editar conferências.', 'Only professors and administrators can edit conferences.'));
}

$consulta = db()->prepare('SELECT * FROM Conferencias WHERE id_conferencia = ?');
$consulta->execute([$id]);
$conferencia = $consulta->fetch();
if (!$conferencia) {
    render_pagina_nao_encontrada(t('Conferência não encontrada.', 'Conference not found.'));
}
if ($perfil !== 'administrador' && (int)$conferencia['criado_por'] !== (int)$_SESSION['utilizador_id']) {
    render_acesso_negado(t('Não tem permissão para editar esta conferência.', 'You are not allowed to edit this conference.'));
}

$bilhetesQuery = db()->prepare('SELECT id_bilhete, tipo_bilhete, preco FROM `Tipo de bilhete` WHERE conferencia_id = ? ORDER BY id_bilhete');
$bilhetesQuery->execute([$id]);
$bilhetesOriginais = $bilhetesQuery->fetchAll();
$tipos = ['Online', 'Presencial', 'Híbrida'];
$erro = '';
$v = [
    'nome' => $conferencia['nome'], 'local' => $conferencia['local'],
    'data' => date('Y-m-d\TH:i', strtotime($conferencia['data_hora'])),
    'tipo' => $conferencia['tipo_conferencia'], 'social' => (int)$conferencia['Eventos_sociais'],
    'jantar_gala' => (int)$conferencia['jantar_gala'], 'vagas' => $conferencia['vagas'],
    'vaga_eventos' => $conferencia['vaga_eventos'] ?? '', 'descricao' => $conferencia['Descrição'],
    'titulo_artigo' => $conferencia['titulo_artigo'] ?? '',
    'bilhetes' => array_map(static function (array $b): array {
        return ['id' => $b['id_bilhete'], 'nome' => $b['tipo_bilhete'], 'preco' => $b['preco']];
    }, $bilhetesOriginais),
];
if (!$v['bilhetes']) $v['bilhetes'] = [['id' => '', 'nome' => '', 'preco' => '']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['nome', 'local', 'data', 'tipo', 'descricao', 'titulo_artigo', 'vagas', 'vaga_eventos'] as $k) $v[$k] = trim($_POST[$k] ?? '');
    $v['social'] = isset($_POST['social']) ? 1 : 0;
    $v['jantar_gala'] = isset($_POST['jantar_gala']) ? 1 : 0;
    $v['bilhetes'] = [];
    foreach ((array)($_POST['bilhete_nome'] ?? []) as $i => $nome) {
        $v['bilhetes'][] = [
            'id' => (int)($_POST['bilhete_id'][$i] ?? 0),
            'nome' => trim((string)$nome),
            'preco' => trim(str_replace(',', '.', (string)($_POST['bilhete_preco'][$i] ?? ''))),
        ];
    }

    if ($v['nome'] === '' || $v['local'] === '' || $v['descricao'] === '') $erro = 'Preencha o nome, o local e a descrição.';
    elseif (mb_strlen($v['nome']) > 200 || mb_strlen($v['local']) > 200) $erro = 'O nome e o local podem ter no máximo 200 caracteres.';
    elseif (mb_strlen($v['descricao']) > 5000) $erro = 'A descrição pode ter no máximo 5000 caracteres.';
    elseif (mb_strlen($v['titulo_artigo']) > 300) $erro = 'O título do artigo pode ter no máximo 300 caracteres.';
    elseif (!in_array($v['tipo'], $tipos, true)) $erro = 'Escolha o tipo de conferência.';
    elseif (!$v['data'] || !strtotime($v['data'])) $erro = 'Indique uma data e hora válidas.';
    elseif (!ctype_digit($v['vagas']) || (int)$v['vagas'] < 1) $erro = 'Indique o número de vagas (pelo menos 1).';
    elseif ($v['social'] && $v['vaga_eventos'] !== '' && !ctype_digit($v['vaga_eventos'])) $erro = 'As vagas do evento social têm de ser um número.';
    elseif (!$v['bilhetes']) $erro = 'Acrescente pelo menos um tipo de bilhete.';
    else {
        foreach ($v['bilhetes'] as $b) {
            if ($b['nome'] === '' || mb_strlen($b['nome']) > 100 || !is_numeric($b['preco']) || (float)$b['preco'] < 0) {
                $erro = 'Cada bilhete precisa de um nome (até 100 caracteres) e de um preço válido (0 para gratuito).';
                break;
            }
        }
    }

    $foto = null;
    $f = $_FILES['foto'] ?? null;
    if (!$erro && $f && $f['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5 * 1024 * 1024) $erro = 'A imagem é demasiado grande (máximo 2 MB).';
        elseif (!in_array((new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']), ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) $erro = 'A imagem tem de ser JPG, PNG, WEBP ou GIF.';
        else $foto = file_get_contents($f['tmp_name']);
    }

    if (!$erro) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $sql = 'UPDATE Conferencias SET nome=?, `local`=?, data_hora=?, tipo_conferencia=?, Eventos_sociais=?, jantar_gala=?, vagas=?, vaga_eventos=?, `Descrição`=?, titulo_artigo=?';
            $params = [$v['nome'], $v['local'], date('Y-m-d H:i:s', strtotime($v['data'])), $v['tipo'], $v['social'], $v['jantar_gala'], (int)$v['vagas'], ($v['social'] && $v['vaga_eventos'] !== '') ? (int)$v['vaga_eventos'] : null, $v['descricao'], $v['titulo_artigo'] !== '' ? $v['titulo_artigo'] : null];
            if ($foto !== null) {
                $sql .= ', Foto=?';
                $params[] = $foto;
            }
            $sql .= ' WHERE id_conferencia=?';
            $params[] = $id;
            $pdo->prepare($sql)->execute($params);

            $originaisPorId = [];
            foreach ($bilhetesOriginais as $b) $originaisPorId[(int)$b['id_bilhete']] = $b;
            $mantidos = [];
            foreach ($v['bilhetes'] as $b) {
                if ($b['id'] && isset($originaisPorId[$b['id']])) {
                    $pdo->prepare('UPDATE `Tipo de bilhete` SET tipo_bilhete=?, preco=? WHERE id_bilhete=? AND conferencia_id=?')
                        ->execute([$b['nome'], number_format((float)$b['preco'], 2, '.', ''), $b['id'], $id]);
                    $mantidos[] = $b['id'];
                } else {
                    $pdo->prepare('INSERT INTO `Tipo de bilhete` (conferencia_id, tipo_bilhete, preco) VALUES (?,?,?)')
                        ->execute([$id, $b['nome'], number_format((float)$b['preco'], 2, '.', '')]);
                }
            }
            foreach ($bilhetesOriginais as $b) {
                if (!in_array((int)$b['id_bilhete'], $mantidos, true)) {
                    $check = $pdo->prepare('SELECT COUNT(*) FROM `Inscrições` WHERE tipo_bilhete_id = ?');
                    $check->execute([(int)$b['id_bilhete']]);
                    if ((int)$check->fetchColumn() > 0) throw new RuntimeException('Não é possível remover um bilhete com inscrições. Mantenha-o ou altere apenas o preço.');
                    $pdo->prepare('DELETE FROM `Tipo de bilhete` WHERE id_bilhete=? AND conferencia_id=?')->execute([(int)$b['id_bilhete'], $id]);
                }
            }
            $pdo->commit();
            header('Location: conferencia.php?id=' . $id);
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $erro = 'Não foi possível atualizar a conferência: ' . $ex->getMessage();
        }
    }
}

$titulo = 'Editar conferência';
include __DIR__ . '/includes/cabecalho.php';
?>
<main>
  <p><a class="btn" href="administrador-conferencias.php">← <?= e(t('Voltar às conferências', 'Back to conferences')) ?></a></p>
  <form class="form-criar" method="post" enctype="multipart/form-data" novalidate>
    <input type="hidden" name="id_conferencia" value="<?= $id ?>">
    <h1>Editar conferência</h1>
    <?php if ($erro): ?><p class="erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
    <fieldset><legend>Dados da conferência</legend><div class="campos">
      <input type="text" name="nome" placeholder="Título da conferência" value="<?= e($v['nome']) ?>" maxlength="200" required style="flex:1 1 100%">
      <input type="text" name="local" placeholder="Local" value="<?= e($v['local']) ?>" maxlength="200" required>
      <input type="datetime-local" name="data" value="<?= e($v['data']) ?>" required>
      <select class="campo" name="tipo"><?php foreach ($tipos as $t): ?><option<?= $v['tipo'] === $t ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select>
    </div></fieldset>
    <fieldset><legend>Imagem</legend><input type="file" name="foto" accept="image/jpeg,image/png,image/webp,image/gif"><p class="dica">Escolha apenas se quiser substituir a imagem atual. JPG, PNG e WEBP até 5 MB.</p></fieldset>
    <fieldset><legend>Descrição</legend><textarea name="descricao" maxlength="5000" required><?= e($v['descricao']) ?></textarea></fieldset>
    <fieldset><legend>Artigo a apresentar (opcional)</legend><input type="text" name="titulo_artigo" placeholder="Título do artigo" value="<?= e($v['titulo_artigo']) ?>" maxlength="300"></fieldset>
    <fieldset><legend>Vagas</legend><div class="campos"><input type="number" name="vagas" min="1" value="<?= e($v['vagas']) ?>" required></div>
      <label class="opc"><input type="checkbox" name="social" value="1" <?= $v['social'] ? 'checked' : '' ?>> Tem evento social</label>
      <label class="opc"><input type="checkbox" name="jantar_gala" value="1" <?= $v['jantar_gala'] ? 'checked' : '' ?>> Tem jantar de gala</label>
      <div class="campos"><input type="number" name="vaga_eventos" min="0" placeholder="Vagas do evento social" value="<?= e($v['vaga_eventos']) ?>"></div>
    </fieldset>
    <fieldset><legend>Tipos de bilhete e preços</legend><div id="bilhetes"><?php foreach ($v['bilhetes'] as $b): ?><div class="linha-bilhete">
      <input type="hidden" name="bilhete_id[]" value="<?= (int)$b['id'] ?>">
      <input type="text" name="bilhete_nome[]" placeholder="Tipo (ex.: Estudante)" value="<?= e($b['nome']) ?>" maxlength="100">
      <input type="text" name="bilhete_preco[]" inputmode="decimal" placeholder="Preço em €" value="<?= e($b['preco']) ?>">
      <button type="button" class="btn rm-bilhete">Remover</button>
    </div><?php endforeach; ?></div><button type="button" class="btn" id="add-bilhete">Adicionar bilhete</button></fieldset>
    <div class="acoes"><button class="btn verde" type="submit">Guardar alterações →</button></div>
  </form>
</main>
<script>
(function () {
  const lista = document.getElementById('bilhetes');
  document.getElementById('add-bilhete').onclick = function () {
    const linha = lista.firstElementChild.cloneNode(true);
    linha.querySelector('input[type=hidden]').value = '';
    linha.querySelectorAll('input:not([type=hidden])').forEach(i => i.value = '');
    lista.appendChild(linha);
  };
  lista.onclick = function (e) {
    if (e.target.classList.contains('rm-bilhete') && lista.children.length > 1) e.target.closest('.linha-bilhete').remove();
  };
})();
</script>
<?php include __DIR__ . '/includes/rodape.php'; ?>
