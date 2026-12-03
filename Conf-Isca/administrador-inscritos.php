<?php
require __DIR__ . '/includes/funcoes.php';

$admin = db()->prepare('SELECT id_utilizador, tipo_perfil FROM utilizador WHERE id_utilizador = ?');
$admin->execute([(int)($_SESSION['utilizador_id'] ?? 0)]);
$utilizadorAtual = $admin->fetch();
if (!$utilizadorAtual || !in_array($utilizadorAtual['tipo_perfil'], ['administrador', 'professor'], true)) {
    http_response_code(403);
    exit('Acesso reservado a administradores e criadores de conferências.');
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
    http_response_code(404);
    exit('Conferência não encontrada.');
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

$titulo = 'Inscritos - ' . $conferencia['nome'];
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main class="pagina-inscritos">
  <div class="acoes-impressao">
    <a class="btn" href="administrador-conferencias.php">← Voltar</a>
    <button class="btn" type="button" onclick="window.print()">Imprimir / guardar PDF</button>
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
