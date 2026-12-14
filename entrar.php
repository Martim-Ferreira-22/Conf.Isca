<?php
require __DIR__ . '/includes/funcoes.php';

$erro = '';
$v = ['email' => ''];
$redirecionar = '';
$destino = $_POST['redirecionar'] ?? $_GET['redirecionar'] ?? '';
if ($destino === 'criar-conferencia.php'
    || preg_match('/^inscricao\.php\?id=\d+$/', $destino)
    || preg_match('/^pagamento\.php\?id=\d+$/', $destino)
    || preg_match('/^pagamento\.php\?novo=[a-f0-9]{32}$/', $destino)) {
    $redirecionar = $destino;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v['email'] = trim($_POST['email'] ?? '');
    $palavraPasse = (string)($_POST['palavra_passe'] ?? '');

    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || $palavraPasse === '') {
        $erro = 'Indique um e-mail e uma palavra-passe válidos.';
    } else {
        try {
            anonimizar_contas_inativas(db());
            $s = db()->prepare('SELECT id_utilizador, nome, email, palavra_passe, tipo_perfil FROM utilizador WHERE email = ?');
            $s->execute([$v['email']]);
            $utilizador = $s->fetch();

            if (!$utilizador || !password_verify($palavraPasse, $utilizador['palavra_passe'])) {
                $erro = 'O e-mail ou a palavra-passe estão incorretos.';
            } else {
                session_regenerate_id(true);
                $_SESSION['utilizador_id'] = (int)$utilizador['id_utilizador'];
                $_SESSION['utilizador_nome'] = $utilizador['nome'];
                $_SESSION['utilizador_email'] = $utilizador['email'];
                $_SESSION['utilizador_tipo'] = $utilizador['tipo_perfil'];
                atualizar_ultimo_acesso((int)$utilizador['id_utilizador']);
                header('Location: ' . ($redirecionar ?: 'index.php'));
                exit;
            }
        } catch (Throwable $ex) {
            $erro = 'Não foi possível iniciar sessão: ' . $ex->getMessage();
        }
    }
}

$titulo = t('Entrar', 'Log in');
$logo = true;
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main>
  <form class="form-criar" method="post" action="entrar.php" novalidate>
    <h1><?= e(t('Iniciar sessão', 'Log in')) ?></h1>
    <input type="hidden" name="redirecionar" value="<?= e($redirecionar) ?>">
    <fieldset>
      <legend><?= e(t('Dados de acesso', 'Login details')) ?></legend>
      <div class="campos">
        <input class="campo-conta" type="email" name="email" placeholder="E-mail" value="<?= e($v['email']) ?>" required autocomplete="email">
        <input class="campo-conta" type="password" name="palavra_passe" placeholder="Palavra-passe" required autocomplete="current-password">
      </div>
    </fieldset>
    <?php if ($erro): ?><p class="erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
    <div class="acoes"><button class="btn verde" type="submit"><?= e(t('Entrar', 'Log in')) ?></button></div>
    <p><?= e(t('Ainda não tem conta?', "Don't have an account?")) ?> <a href="criarconta.php"><?= e(t('Criar conta', 'Create account')) ?></a></p>
  </form>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>