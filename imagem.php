<?php
require __DIR__ . '/includes/funcoes.php';
$s = db()->prepare('SELECT Foto FROM Conferencias WHERE id_conferencia = ?');
$s->execute([(int)($_GET['id'] ?? 0)]);
$foto = $s->fetchColumn();
if (!$foto) { http_response_code(404); exit; }
$mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($foto);
if (strpos($mime, 'image/') !== 0) { http_response_code(404); exit; }
header('Content-Type: ' . $mime);
header('Cache-Control: public, max-age=86400');
echo $foto;
