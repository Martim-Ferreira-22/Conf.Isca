<?php
$logo = $logo ?? true;
$tipoUtilizadorAtual = '';
$podeCriarConferencias = false;
if (!empty($_SESSION['utilizador_id'])) {
    $perfilAtual = db()->prepare('SELECT tipo_perfil, pode_criar_conferencias FROM utilizador WHERE id_utilizador = ?');
    $perfilAtual->execute([(int)$_SESSION['utilizador_id']]);
    $dadosPerfilAtual = $perfilAtual->fetch();
    $tipoUtilizadorAtual = mb_strtolower(trim((string)($dadosPerfilAtual['tipo_perfil'] ?? '')), 'UTF-8');
    $podeCriarConferencias = $tipoUtilizadorAtual === 'administrador'
        || ($tipoUtilizadorAtual === 'professor' && !empty($dadosPerfilAtual['pode_criar_conferencias']));
}
?><!DOCTYPE html>
<html lang="<?= idioma() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($titulo ?? 'Conferências ISCA') ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="css/estilo.css?v=30">
</head>
<body>
<header class="cab">
  <div class="esq">
    <button class="burger" aria-label="Menu" aria-expanded="false"><span></span><span></span><span></span></button>
    <a class="logo-link" href="index.php"><img class="logo-img" src="img/logo_mobile.svg" alt="Conferências ISCA"></a>
  </div>
  <?= $logo ? '<a class="logo" href="index.php"><img src="img/logo1.png" alt="Conferências ISCA"></a>' : '<span></span>' ?>
  <div class="dir">
    <?php if (!empty($_SESSION['utilizador_id'])): ?>
      <a class="btn" href="utilizador.php"><?= e(t('Olá, ', 'Hello, ')) . e($_SESSION['utilizador_nome'] ?? t('Utilizador', 'User')) ?></a>
      <a class="btn" href="sair.php"><?= e(t('Sair', 'Log out')) ?></a>
    <?php else: ?>
      <a class="btn" href="criarconta.php"><?= e(t('Criar Conta', 'Create account')) ?></a>
      <a class="btn" href="entrar.php"><?= e(t('Entrar', 'Log in')) ?></a>
    <?php endif; ?>
    <a class="btn" href="<?= e(url_idioma(idioma() === 'pt' ? 'en' : 'pt')) ?>"><?= idioma() === 'pt' ? 'EN' : 'PT' ?></a>
  </div>
</header>
<nav class="menu" id="menu">
  <a href="index.php"><?= e(t('Início', 'Home')) ?></a><a href="conferencias.php"><?= e(t('Conferências', 'Conferences')) ?></a>
  <?php if ($podeCriarConferencias): ?>
    <a href="criar-conferencia.php"><?= e(t('Criar Conferência', 'Create conference')) ?></a>
  <?php endif; ?>
  <?php if (mb_strtolower($tipoUtilizadorAtual, 'UTF-8') === 'professor'): ?>
    <a href="administrador-conferencias.php"><?= e(t('Minhas conferências', 'My conferences')) ?></a>
    <a href="administrador-pagamentos.php"><?= e(t('Pagamentos', 'Payments')) ?></a>
    <a href="administrador-cancelamentos.php"><?= e(t('Reembolsos', 'Refunds')) ?></a>
  <?php endif; ?>
  <?php if ($tipoUtilizadorAtual === 'administrador'): ?>
    <a href="administrador.php"><?= e(t('Administração', 'Administration')) ?></a><a href="administrador-utilizadores.php"><?= e(t('Utilizadores', 'Users')) ?></a><a href="administrador-conferencias.php"><?= e(t('Conferências', 'Conferences')) ?></a>
  <?php endif; ?>
</nav>