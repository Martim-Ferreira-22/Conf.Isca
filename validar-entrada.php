<?php
require __DIR__ . '/includes/funcoes.php';

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function responder_qr(int $status, array $dados): void {
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    responder_qr(405, ['ok' => false, 'mensagem' => t('Método não permitido.', 'Method not allowed.')]);
}

$utilizadorId = (int)($_SESSION['utilizador_id'] ?? 0);
if (!$utilizadorId) {
    responder_qr(401, ['ok' => false, 'mensagem' => t('Inicie sessão novamente.', 'Please sign in again.')]);
}
if (!isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals((string)$_SESSION['csrf_token'], (string)$_POST['csrf_token'])) {
    responder_qr(403, ['ok' => false, 'mensagem' => t('Pedido inválido. Atualize a página.', 'Invalid request. Refresh the page.')]);
}

$codigo = (string)($_POST['codigo'] ?? '');
$conferenciaId = (int)($_POST['id_conferencia'] ?? 0);
if ((!preg_match('/^[A-Za-z0-9_-]{43}$/', $codigo)
        && !preg_match('/^[0-9]{16}$/', $codigo))
    || $conferenciaId <= 0) {
    responder_qr(400, ['ok' => false, 'mensagem' => t('Código de bilhete inválido.', 'Invalid ticket code.')]);
}

$perfilQuery = db()->prepare('SELECT tipo_perfil FROM utilizador WHERE id_utilizador = ?');
$perfilQuery->execute([$utilizadorId]);
$perfil = $perfilQuery->fetchColumn();
if (!in_array($perfil, ['administrador', 'professor'], true)) {
    responder_qr(403, ['ok' => false, 'mensagem' => t('Não tem permissão para validar entradas.', 'You are not allowed to check in attendees.')]);
}
$ehAdministrador = $perfil === 'administrador';

$pdo = db();
try {
    $pdo->beginTransaction();
    $consulta = $pdo->prepare(
        "SELECT q.id_inscricao, q.data_entrada, u.nome, t.tipo_bilhete
         FROM CredenciaisConferencia q
         INNER JOIN `Inscrições` i ON i.id_inscricoes = q.id_inscricao
         INNER JOIN Conferencias c ON c.id_conferencia = i.conferencia_id
         INNER JOIN utilizador u ON u.id_utilizador = i.utilizador_id
         INNER JOIN `Tipo de bilhete` t ON t.id_bilhete = i.tipo_bilhete_id
         LEFT JOIN Pagamentos p ON p.inscricao_id = i.id_inscricoes
         WHERE (q.codigo_qr = ? OR q.codigo_manual = ?) AND i.conferencia_id = ?
           AND (c.criado_por = ? OR ? = 1)
           AND LOWER(TRIM(i.estado)) IN ('confirmada', 'confirmado')
           AND (t.preco <= 0
                OR COALESCE(i.total_a_pagar, GREATEST(t.preco - COALESCE(i.valor_desconto, 0), 0)) <= 0
                OR p.estado IN ('pago', 'pago_teste'))
         FOR UPDATE"
    );
    $consulta->execute([$codigo, $codigo, $conferenciaId, $utilizadorId, $ehAdministrador ? 1 : 0]);
    $inscricao = $consulta->fetch();
    if (!$inscricao) {
        $pdo->rollBack();
        responder_qr(404, ['ok' => false, 'mensagem' => t('Este código não é válido para esta conferência.', 'This code is not valid for this conference.')]);
    }

    if ($inscricao['data_entrada'] !== null) {
        $pdo->rollBack();
        $contagem = $pdo->prepare(
            'SELECT COUNT(*) FROM CredenciaisConferencia q
             INNER JOIN `Inscrições` i ON i.id_inscricoes = q.id_inscricao
             WHERE i.conferencia_id = ? AND q.data_entrada IS NOT NULL'
        );
        $contagem->execute([$conferenciaId]);
        responder_qr(409, [
            'ok' => false,
            'duplicado' => true,
            'mensagem' => t('Este bilhete já foi utilizado.', 'This ticket has already been used.'),
            'entradas' => (int)$contagem->fetchColumn(),
        ]);
    }

    $marcarEntrada = $pdo->prepare(
        'UPDATE CredenciaisConferencia SET data_entrada = NOW()
         WHERE id_inscricao = ? AND data_entrada IS NULL'
    );
    $marcarEntrada->execute([(int)$inscricao['id_inscricao']]);
    if ($marcarEntrada->rowCount() !== 1) {
        $pdo->rollBack();
        responder_qr(409, ['ok' => false, 'duplicado' => true, 'mensagem' => t('Este bilhete já foi utilizado.', 'This ticket has already been used.')]);
    }

    $contagem = $pdo->prepare(
        'SELECT COUNT(*) FROM CredenciaisConferencia q
         INNER JOIN `Inscrições` i ON i.id_inscricoes = q.id_inscricao
         WHERE i.conferencia_id = ? AND q.data_entrada IS NOT NULL'
    );
    $contagem->execute([$conferenciaId]);
    $entradas = (int)$contagem->fetchColumn();
    $pdo->commit();
    responder_qr(200, [
        'ok' => true,
        'mensagem' => t('Entrada validada.', 'Check-in successful.'),
        'nome' => $inscricao['nome'],
        'bilhete' => $inscricao['tipo_bilhete'],
        'entradas' => $entradas,
    ]);
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Conference QR check-in failed: ' . get_class($ex));
    responder_qr(500, ['ok' => false, 'mensagem' => t('Não foi possível validar a entrada.', 'Could not validate check-in.')]);
}
