<?php
require __DIR__ . '/includes/funcoes.php';

$utilizadorId = (int)($_SESSION['utilizador_id'] ?? 0);
$inscricaoId = (int)($_GET['id'] ?? 0);
if (!$utilizadorId || $inscricaoId <= 0) {
    http_response_code(404);
    exit;
}

$consulta = db()->prepare(
    'SELECT certificado_utilizador FROM `Inscrições`
     WHERE id_inscricoes = ? AND utilizador_id = ?'
);
$consulta->execute([$inscricaoId, $utilizadorId]);
$certificado = $consulta->fetchColumn();
if ($certificado === false || $certificado === '') {
    http_response_code(404);
    exit;
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->buffer((string)$certificado);
if ($mime !== 'application/pdf'
    || strpos(substr((string)$certificado, 0, 1024), '%PDF-') === false) {
    http_response_code(404);
    exit;
}

header('Content-Type: application/pdf');
header('Content-Length: ' . strlen((string)$certificado));
header('Content-Disposition: attachment; filename="certificado-inscricao-' . $inscricaoId . '.pdf"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
echo $certificado;
