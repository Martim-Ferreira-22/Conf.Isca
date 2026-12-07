<?php
require __DIR__ . '/includes/funcoes.php';
require __DIR__ . '/vendor/autoload.php';

use Endroid\QrCode\Color\Color;
use Endroid\QrCode\ErrorCorrectionLevel\ErrorCorrectionLevelMedium;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode\RoundBlockSizeModeMargin;
use Endroid\QrCode\Writer\PngWriter;

header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$utilizadorId = (int)($_SESSION['utilizador_id'] ?? 0);
$inscricaoId = (int)($_GET['id'] ?? 0);
if (!$utilizadorId || $inscricaoId <= 0) {
    http_response_code(403);
    exit;
}

$pdo = db();
try {
    $pdo->beginTransaction();
    $consulta = $pdo->prepare(
        "        SELECT i.id_inscricoes
         FROM `Inscrições` i
         INNER JOIN `Tipo de bilhete` t ON t.id_bilhete = i.tipo_bilhete_id
         LEFT JOIN Pagamentos p ON p.inscricao_id = i.id_inscricoes
         WHERE i.id_inscricoes = ? AND i.utilizador_id = ?
           AND LOWER(TRIM(i.estado)) IN ('confirmada', 'confirmado')
           AND (t.preco <= 0
                OR COALESCE(i.total_a_pagar, GREATEST(t.preco - COALESCE(i.valor_desconto, 0), 0)) <= 0
                OR p.estado IN ('pago', 'pago_teste'))
         FOR UPDATE"
    );
    $consulta->execute([$inscricaoId, $utilizadorId]);
    if (!$consulta->fetch()) {
        $pdo->rollBack();
        http_response_code(404);
        exit;
    }

    $consultaCodigo = $pdo->prepare(
        'SELECT codigo_qr, codigo_manual FROM CredenciaisConferencia WHERE id_inscricao = ?'
    );
    $consultaCodigo->execute([$inscricaoId]);
    $credencial = $consultaCodigo->fetch();
    $codigo = $credencial ? $credencial['codigo_qr'] : null;
    $codigoManual = $credencial ? $credencial['codigo_manual'] : null;
    if (!$credencial) {
        $codigo = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $codigoManual = (string)random_int(1000000000000000, 9999999999999999);
        $guardar = $pdo->prepare(
            'INSERT INTO CredenciaisConferencia (id_inscricao, codigo_qr, codigo_manual) VALUES (?, ?, ?)'
        );
        $guardar->execute([$inscricaoId, $codigo, $codigoManual]);
    } elseif ($codigoManual === null) {
        $codigoManual = (string)random_int(1000000000000000, 9999999999999999);
        $atualizar = $pdo->prepare(
            'UPDATE CredenciaisConferencia SET codigo_manual = ? WHERE id_inscricao = ? AND codigo_manual IS NULL'
        );
        $atualizar->execute([$codigoManual, $inscricaoId]);
    }
    $pdo->commit();

    $qrCode = QrCode::create((string)$codigo)
        ->setErrorCorrectionLevel(new ErrorCorrectionLevelMedium())
        ->setSize(280)
        ->setMargin(12)
        ->setRoundBlockSizeMode(new RoundBlockSizeModeMargin())
        ->setForegroundColor(new Color(0, 0, 0))
        ->setBackgroundColor(new Color(255, 255, 255));
    $resultado = (new PngWriter())->write($qrCode);
    header('Content-Type: ' . $resultado->getMimeType());
    header('X-Codigo-Entrada: ' . $codigoManual);
    echo $resultado->getString();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Conference QR generation failed: ' . get_class($ex));
    http_response_code(500);
    exit;
}
