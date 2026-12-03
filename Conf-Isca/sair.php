<?php
require __DIR__ . '/includes/funcoes.php';

$_SESSION = [];
session_destroy();

$parametros = session_get_cookie_params();
setcookie(session_name(), '', time() - 42000, $parametros['path'], $parametros['domain'], $parametros['secure'], $parametros['httponly']);
header('Location: index.php');
exit;
