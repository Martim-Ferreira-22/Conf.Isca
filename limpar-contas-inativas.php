<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/includes/funcoes.php';

try {
    $anonimizadas = anonimizar_contas_inativas(db());
    fwrite(STDOUT, "Contas inativas anonimizadas: {$anonimizadas}\n");
} catch (Throwable $ex) {
    fwrite(STDERR, 'Erro ao anonimizar contas inativas: ' . $ex->getMessage() . "\n");
    exit(1);
}
