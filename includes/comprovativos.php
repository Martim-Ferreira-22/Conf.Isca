<?php
require_once __DIR__ . '/funcoes.php';

function validar_comprovativo(array $ficheiro): string {
    if (!isset($ficheiro['error'], $ficheiro['tmp_name'], $ficheiro['size'])
        || is_array($ficheiro['error'])) {
        throw new DomainException(t('Ficheiro de comprovativo inválido.', 'Invalid proof file.'));
    }
    if ((int)$ficheiro['error'] !== UPLOAD_ERR_OK) {
        $mensagem = (int)$ficheiro['error'] === UPLOAD_ERR_INI_SIZE
            || (int)$ficheiro['error'] === UPLOAD_ERR_FORM_SIZE
            ? t('O comprovativo excede o limite de 5 MB.', 'The proof exceeds the 5 MB limit.')
            : t('Não foi possível receber o comprovativo. Tente novamente.', 'Could not receive the proof. Please try again.');
        throw new DomainException($mensagem);
    }
    if ((int)$ficheiro['size'] <= 0 || (int)$ficheiro['size'] > 5 * 1024 * 1024
        || !is_uploaded_file((string)$ficheiro['tmp_name'])) {
        throw new DomainException(t('O comprovativo deve ser um ficheiro JPG, PNG, WEBP ou PDF válido até 5 MB.', 'The proof must be a valid JPG, PNG, WEBP, or PDF file up to 5 MB.'));
    }

    $conteudo = file_get_contents((string)$ficheiro['tmp_name']);
    if ($conteudo === false || strlen($conteudo) > 5 * 1024 * 1024) {
        throw new DomainException(t('O comprovativo deve ser um ficheiro JPG, PNG, WEBP ou PDF válido até 5 MB.', 'The proof must be a valid JPG, PNG, WEBP, or PDF file up to 5 MB.'));
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->buffer($conteudo);
    if ($mime === 'application/pdf') {
        if (strpos(substr($conteudo, 0, 1024), '%PDF-') === false) {
            throw new DomainException(t('Envie um ficheiro PDF válido.', 'Upload a valid PDF file.'));
        }
    } else {
        $informacaoImagem = @getimagesizefromstring($conteudo);
        if (!$informacaoImagem
            || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
            || ($informacaoImagem['mime'] ?? '') !== $mime
            || (int)$informacaoImagem[0] <= 0
            || (int)$informacaoImagem[1] <= 0
            || (int)$informacaoImagem[0] * (int)$informacaoImagem[1] > 20000000) {
            throw new DomainException(t('Envie uma imagem JPG, PNG ou WEBP válida, com no máximo 20 megapíxeis, ou um PDF válido.', 'Upload a valid JPG, PNG, or WEBP image up to 20 megapixels, or a valid PDF.'));
        }
    }

    return $conteudo;
}
