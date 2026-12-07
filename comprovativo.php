<?php
require __DIR__ . '/includes/comprovativos.php';

$utilizadorId = (int)($_SESSION['utilizador_id'] ?? 0);
if (!$utilizadorId) {
    http_response_code(403);
    exit;
}

$idPagamento = (int)($_GET['id'] ?? 0);
$consulta = db()->prepare(
    'SELECT i.utilizador_id, c.criado_por
     FROM Pagamentos p
     INNER JOIN `Inscrições` i ON i.id_inscricoes = p.inscricao_id
     INNER JOIN Conferencias c ON c.id_conferencia = i.conferencia_id
     WHERE p.id_pagamento = ?'
);
$consulta->execute([$idPagamento]);
$pagamento = $consulta->fetch();
if (!$pagamento) {
    http_response_code(404);
    exit;
}

$perfilQuery = db()->prepare('SELECT tipo_perfil FROM utilizador WHERE id_utilizador = ?');
$perfilQuery->execute([$utilizadorId]);
$perfil = $perfilQuery->fetchColumn();
$temAcesso = $perfil === 'administrador'
    || ($perfil === 'professor' && (int)$pagamento['criado_por'] === $utilizadorId)
    || (int)$pagamento['utilizador_id'] === $utilizadorId;
if (!$temAcesso) {
    http_response_code(404);
    exit;
}

$consultaComprovativo = db()->prepare('SELECT comprovativo_ficheiro FROM Pagamentos WHERE id_pagamento = ?');
$consultaComprovativo->execute([$idPagamento]);
$conteudo = $consultaComprovativo->fetchColumn();
if ($conteudo === false || $conteudo === null || $conteudo === '') {
    http_response_code(404);
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->buffer((string)$conteudo);
$imagem = @getimagesizefromstring($conteudo);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
    || !$imagem
    || ($imagem['mime'] ?? '') !== $mime) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen((string)$conteudo));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
echo $conteudo;
