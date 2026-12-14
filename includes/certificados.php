<?php
require_once __DIR__ . '/funcoes.php';

function validar_certificado_pdf(array $ficheiro): string {
    if (!isset($ficheiro['error'], $ficheiro['tmp_name'], $ficheiro['size'])
        || is_array($ficheiro['error'])) {
        throw new DomainException(t('Ficheiro de certificado inválido.', 'Invalid certificate file.'));
    }

    $erroUpload = (int)$ficheiro['error'];
    if ($erroUpload !== UPLOAD_ERR_OK) {
        $mensagem = in_array($erroUpload, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? t('O certificado excede o limite de 5 MB.', 'The certificate exceeds the 5 MB limit.')
            : ($erroUpload === UPLOAD_ERR_NO_FILE
                ? t('Selecione um certificado PDF.', 'Select a PDF certificate.')
                : t('Não foi possível receber o certificado. Tente novamente.', 'Could not receive the certificate. Please try again.'));
        throw new DomainException($mensagem);
    }

    if ((int)$ficheiro['size'] <= 0 || (int)$ficheiro['size'] > 5 * 1024 * 1024
        || !is_uploaded_file((string)$ficheiro['tmp_name'])) {
        throw new DomainException(t('O certificado deve ser um PDF válido até 5 MB.', 'The certificate must be a valid PDF up to 5 MB.'));
    }

    $conteudo = file_get_contents((string)$ficheiro['tmp_name']);
    if ($conteudo === false || strlen($conteudo) > 5 * 1024 * 1024) {
        throw new DomainException(t('O certificado deve ser um PDF válido até 5 MB.', 'The certificate must be a valid PDF up to 5 MB.'));
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($conteudo);
    if ($mime !== 'application/pdf' || strpos(substr($conteudo, 0, 1024), '%PDF-') === false) {
        throw new DomainException(t('Envie um ficheiro PDF válido.', 'Upload a valid PDF file.'));
    }

    return $conteudo;
}
