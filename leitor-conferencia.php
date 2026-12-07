<?php
require __DIR__ . '/includes/funcoes.php';

$utilizadorId = (int)($_SESSION['utilizador_id'] ?? 0);
$perfilQuery = db()->prepare('SELECT tipo_perfil FROM utilizador WHERE id_utilizador = ?');
$perfilQuery->execute([$utilizadorId]);
$perfil = $perfilQuery->fetchColumn();
if (!in_array($perfil, ['administrador', 'professor'], true)) {
    render_acesso_negado(t('Acesso reservado ao administrador ou criador da conferência.', 'Access is restricted to the administrator or conference creator.'));
}
$ehAdministrador = $perfil === 'administrador';
$conferenciaId = (int)($_GET['id'] ?? 0);
$conferenciaQuery = db()->prepare(
    'SELECT id_conferencia, nome, data_hora, local, criado_por
     FROM Conferencias
     WHERE id_conferencia = ? AND (criado_por = ? OR ? = 1)'
);
$conferenciaQuery->execute([$conferenciaId, $utilizadorId, $ehAdministrador ? 1 : 0]);
$conferencia = $conferenciaQuery->fetch();
if (!$conferencia) {
    render_pagina_nao_encontrada(t('Conferência não encontrada.', 'Conference not found.'));
}

$contagensQuery = db()->prepare(
    "SELECT COUNT(DISTINCT i.id_inscricoes) AS total,
            COUNT(DISTINCT CASE WHEN q.data_entrada IS NOT NULL THEN i.id_inscricoes END) AS entradas
     FROM `Inscrições` i
     INNER JOIN `Tipo de bilhete` t ON t.id_bilhete = i.tipo_bilhete_id
     LEFT JOIN Pagamentos p ON p.inscricao_id = i.id_inscricoes
     LEFT JOIN CredenciaisConferencia q ON q.id_inscricao = i.id_inscricoes
     WHERE i.conferencia_id = ?
       AND LOWER(TRIM(i.estado)) IN ('confirmada', 'confirmado')
       AND (t.preco <= 0
            OR COALESCE(i.total_a_pagar, GREATEST(t.preco - COALESCE(i.valor_desconto, 0), 0)) <= 0
            OR p.estado IN ('pago', 'pago_teste'))"
);
$contagensQuery->execute([$conferenciaId]);
$contagens = $contagensQuery->fetch();

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$titulo = t('Leitor QR', 'QR scanner') . ' - ' . $conferencia['nome'];
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main class="pagina-leitor-qr">
  <p><a class="btn" href="administrador-conferencias.php">← <?= e(t('Voltar às conferências', 'Back to conferences')) ?></a></p>
  <h1><?= e($conferencia['nome']) ?></h1>
  <p><?= e(fmt_data($conferencia['data_hora'])) ?> · <?= e(fmt_hora($conferencia['data_hora'])) ?> · <?= e($conferencia['local']) ?></p>
  <section class="leitor-qr" id="leitor-qr"
           data-conferencia="<?= (int)$conferenciaId ?>"
           data-csrf="<?= e($_SESSION['csrf_token']) ?>">
    <h2><?= e(t('Validar entradas', 'Check in attendees')) ?></h2>
    <p class="contador-entradas">
      <?= e(t('Pessoas que já entraram:', 'People checked in:')) ?>
      <strong id="contador-entradas"><?= (int)$contagens['entradas'] ?></strong> /
      <span id="contador-total"><?= (int)$contagens['total'] ?></span>
    </p>
    <div id="qr-reader" aria-label="<?= e(t('Leitor de códigos QR', 'QR code scanner')) ?>"></div>
    <div class="acoes">
      <button class="btn verde" id="iniciar-leitor-qr" type="button"><?= e(t('Ativar câmara', 'Start camera')) ?></button>
      <button class="btn" id="parar-leitor-qr" type="button" disabled><?= e(t('Parar câmara', 'Stop camera')) ?></button>
    </div>
    <p id="estado-leitor-qr" role="status" aria-live="polite"><?= e(t('Ative a câmara ou introduza o código numérico de 16 dígitos.', 'Start the camera or enter the 16-digit numeric code.')) ?></p>
    <form id="form-codigo-manual" class="form-codigo-manual">
      <label for="codigo-manual"><?= e(t('Código numérico do bilhete (16 dígitos)', 'Numeric ticket code (16 digits)')) ?></label>
      <input class="campo-conta" id="codigo-manual" name="codigo" type="text" inputmode="numeric" maxlength="16" pattern="[0-9]{16}" required autocomplete="off">
      <button class="btn" type="submit"><?= e(t('Validar código', 'Validate code')) ?></button>
    </form>
  </section>
</main>
<script src="js/vendor/html5-qrcode.min.js"></script>
<script src="js/leitor-qr.js?v=2"></script>
<?php include __DIR__ . '/includes/rodape.php'; ?>
