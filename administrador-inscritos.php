<?php
require __DIR__ . '/includes/funcoes.php';

$admin = db()->prepare('SELECT id_utilizador, tipo_perfil FROM utilizador WHERE id_utilizador = ?');
$admin->execute([(int)($_SESSION['utilizador_id'] ?? 0)]);
$utilizadorAtual = $admin->fetch();
if (!$utilizadorAtual || !in_array($utilizadorAtual['tipo_perfil'], ['administrador', 'professor'], true)) {
    render_acesso_negado(t('Acesso reservado a administradores e criadores de conferências.', 'Access is restricted to administrators and conference creators.'));
}

$id = (int)($_GET['id'] ?? 0);
$conferenciaQuery = db()->prepare(
    'SELECT id_conferencia, nome, data_hora, local, tipo_conferencia, criado_por
     FROM Conferencias
     WHERE id_conferencia = ?
       AND (criado_por = ? OR ? = 1)'
);
$conferenciaQuery->execute([
    $id,
    (int)$utilizadorAtual['id_utilizador'],
    $utilizadorAtual['tipo_perfil'] === 'administrador' ? 1 : 0
]);
$conferencia = $conferenciaQuery->fetch();

if (!$conferencia) {
    render_pagina_nao_encontrada(t('Conferência não encontrada.', 'Conference not found.'));
}

$inscritosQuery = db()->prepare(
    'SELECT u.nome, u.email, i.estado, i.participacao, i.participa_evento_social,
            i.participa_jantar_gala, t.tipo_bilhete
     FROM `Inscrições` i
     INNER JOIN utilizador u ON u.id_utilizador = i.utilizador_id
     INNER JOIN `Tipo de bilhete` t ON t.id_bilhete = i.tipo_bilhete_id
     WHERE i.conferencia_id = ?
     ORDER BY u.nome'
);
$inscritosQuery->execute([$id]);
$inscritos = $inscritosQuery->fetchAll();

if (($_GET['exportar'] ?? '') === 'csv') {
    $saida = fopen('php://output', 'wb');
    if ($saida === false) {
        render_pagina_erro(500, t('Erro interno', 'Internal error'), t('Não foi possível gerar o ficheiro CSV.', 'Could not generate the CSV file.'));
    }

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="inscritos-conferencia-' . $id . '.csv"');
    fwrite($saida, "\xEF\xBB\xBF");
    fputcsv($saida, ['N.º', 'Nome', 'E-mail', 'Bilhete', 'Participação', 'Extras', 'Estado'], ';', '"', '');

    $protegerCelulaCsv = static function (string $valor): string {
        return preg_match('/^[\x00-\x20]*[=+\-@]/', $valor) === 1 ? "'" . $valor : $valor;
    };

    foreach ($inscritos as $numero => $inscrito) {
        $extras = [];
        if ($inscrito['participa_evento_social']) $extras[] = 'Evento social';
        if ($inscrito['participa_jantar_gala']) $extras[] = 'Jantar de gala';

        fputcsv($saida, [
            $numero + 1,
            $protegerCelulaCsv((string)$inscrito['nome']),
            $protegerCelulaCsv((string)$inscrito['email']),
            $protegerCelulaCsv((string)$inscrito['tipo_bilhete']),
            $protegerCelulaCsv(ucfirst((string)$inscrito['participacao'])),
            $protegerCelulaCsv($extras ? implode(' · ', $extras) : '—'),
            $protegerCelulaCsv((string)$inscrito['estado']),
        ], ';', '"', '');
    }

    fclose($saida);
    exit;
}

$titulo = 'Inscritos - ' . $conferencia['nome'];
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main class="pagina-inscritos">
  <div class="acoes-impressao">
    <a class="btn" href="administrador-conferencias.php">← Voltar às conferências</a>
    <div class="acoes-exportacao">
      <a class="btn" href="administrador-inscritos.php?id=<?= (int)$conferencia['id_conferencia'] ?>&amp;exportar=csv">Baixar CSV</a>
      <button class="btn" type="button" onclick="window.print()">Imprimir / guardar PDF</button>
    </div>
  </div>
  <h1><?= e($conferencia['nome']) ?></h1>
  <p class="dados-conferencia">
    <?= e(fmt_data($conferencia['data_hora'])) ?> ·
    <?= e(fmt_hora($conferencia['data_hora'])) ?> ·
    <?= e($conferencia['local']) ?> ·
    <?= e($conferencia['tipo_conferencia']) ?>
  </p>
  <h2>Lista de inscritos (<?= count($inscritos) ?>)</h2>
  <?php if (!$inscritos): ?>
    <p>Não existem pessoas inscritas nesta conferência.</p>
  <?php else: ?>
    <div class="tabela-inscritos">
      <table>
        <thead>
          <tr>
            <th>ID</th>
            <th>Nome</th>
            <th>E-mail</th>
            <th>Bilhete</th>
            <th>Participação</th>
            <th>Extras</th>
            <th>Estado</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($inscritos as $numero => $inscrito): ?>
            <tr>
              <td><?= $numero + 1 ?></td>
              <td><?= e($inscrito['nome']) ?></td>
              <td><?= e($inscrito['email']) ?></td>
              <td><?= e($inscrito['tipo_bilhete']) ?></td>
              <td><?= e(ucfirst((string)$inscrito['participacao'])) ?></td>
              <td>
                <?= $inscrito['participa_evento_social'] ? 'Evento social' : '' ?>
                <?= $inscrito['participa_jantar_gala'] ? ($inscrito['participa_evento_social'] ? ' · ' : '') . 'Jantar de gala' : '' ?>
                <?= (!$inscrito['participa_evento_social'] && !$inscrito['participa_jantar_gala']) ? '—' : '' ?>
              </td>
              <td><?= e($inscrito['estado']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>
