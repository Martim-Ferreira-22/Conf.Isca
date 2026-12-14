<?php
require __DIR__ . '/includes/funcoes.php';

$erro = '';
$sucesso = '';
$v = ['nome' => '', 'email' => '', 'tipo_perfil' => '', 'data_nascimento' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v['nome'] = trim($_POST['nome'] ?? '');
    $v['email'] = trim($_POST['email'] ?? '');
    $v['tipo_perfil'] = $_POST['tipo_perfil'] ?? '';
    $v['data_nascimento'] = $_POST['data_nascimento'] ?? '';
    $palavraPasse = (string)($_POST['palavra_passe'] ?? '');
    $confirmacao = (string)($_POST['confirmacao'] ?? '');
    $aceitouPolitica = ($_POST['aceitacao_politica'] ?? '') === '1';

    if ($v['nome'] === '' || $v['email'] === '' || $v['tipo_perfil'] === '' || $v['data_nascimento'] === '' || $palavraPasse === '') {
        $erro = 'Preencha todos os campos.';
    } elseif (!$aceitouPolitica) {
        $erro = 'Tem de aceitar a política de privacidade.';
    } elseif (!in_array($v['tipo_perfil'], ['estudante', 'professor'], true)) {
        $erro = 'Escolha Estudante ou Professor.';
    } elseif (mb_strlen($v['nome']) > 50) {
        $erro = 'O nome pode ter no máximo 50 caracteres.';
    } elseif (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $erro = 'Indique um e-mail válido.';
    } elseif (!DateTime::createFromFormat('!Y-m-d', $v['data_nascimento']) || DateTime::createFromFormat('!Y-m-d', $v['data_nascimento'])->format('Y-m-d') !== $v['data_nascimento'] || $v['data_nascimento'] > date('Y-m-d')) {
        $erro = 'Indique uma data de nascimento válida.';
    } elseif (mb_strlen($palavraPasse) < 8) {
        $erro = 'A palavra-passe deve ter pelo menos 8 caracteres.';
    } elseif ($palavraPasse !== $confirmacao) {
        $erro = 'As palavras-passe não coincidem.';
    } else {
        try {
            $pdo = db();
            $verificar = $pdo->prepare('SELECT COUNT(*) FROM utilizador WHERE email = ?');
            $verificar->execute([$v['email']]);

            if ((int)$verificar->fetchColumn() > 0) {
                $erro = 'Já existe uma conta com este e-mail.';
            } else {
                $guardar = $pdo->prepare(
                    'INSERT INTO utilizador
                        (tipo_perfil, email, palavra_passe, data_nascimento, nome, ultimo_acesso, aceitacao_politica)
                     VALUES (?,?,?,?,?,NOW(),?)'
                );
                $guardar->execute([
                    $v['tipo_perfil'],
                    $v['email'],
                    password_hash($palavraPasse, PASSWORD_DEFAULT),
                    $v['data_nascimento'],
                    $v['nome'],
                    'Sim aceita a nossa política de privacidade',
                ]);
                $sucesso = 'Conta criada com sucesso.';
                $v = ['nome' => '', 'email' => '', 'tipo_perfil' => '', 'data_nascimento' => ''];
            }
        } catch (Throwable $ex) {
            $erro = 'Não foi possível criar a conta: ' . $ex->getMessage();
        }
    }
}

$titulo = t('Criar conta', 'Create account'); $logo = true; $mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?> 
<main>
  <form id="form-criar-conta" class="form-criar" method="post" action="criarconta.php" novalidate>
    <h1><?= e(t('Criar conta', 'Create account')) ?></h1>
    <fieldset>
      <legend>Dados da conta</legend>
      <div class="campos">
        <input class="campo-conta" type="text" name="nome" placeholder="Nome" value="<?= e($v['nome']) ?>" maxlength="50" required autocomplete="name">
        <input class="campo-conta" type="email" name="email" placeholder="E-mail" value="<?= e($v['email']) ?>" required autocomplete="email">
        <label class="campo-data-nascimento">
          Data de nascimento
          <input class="campo-conta" type="date" name="data_nascimento" value="<?= e($v['data_nascimento']) ?>" max="<?= date('Y-m-d') ?>" required autocomplete="bday">
        </label>
      </div>
      <fieldset>
        <legend> Tipo de perfil</legend>
        <label class="opc"><input type="radio" name="tipo_perfil" value="estudante" <?= $v['tipo_perfil'] === 'estudante' ? 'checked' : '' ?> required> Estudante</label>
        <label class="opc"><input type="radio" name="tipo_perfil" value="professor" <?= $v['tipo_perfil'] === 'professor' ? 'checked' : '' ?>> Professor</label>
        <p class="dica">Contas de professor precisam de autorização do administrador para criar conferências.</p>
      </fieldset>
      <div class="password-field">
        <input class="campo-conta" id="palavra-passe" type="password" name="palavra_passe" placeholder="Definir palavra-passe" minlength="8" required autocomplete="new-password">
      </div>
      <div class="password-field">
        <input class="campo-conta" id="confirmacao" type="password" name="confirmacao" placeholder="Confirmar palavra-passe" minlength="8" required autocomplete="new-password">
      </div>
      <p id="forca-passe" class="dica" aria-live="polite"></p>
    </fieldset>
    <?php if ($erro): ?><p class="erro" role="alert"><?= e($erro) ?></p><?php endif; ?>
    <?php if ($sucesso): ?><p class="sucesso" role="status"><?= e($sucesso) ?></p><?php endif; ?>
    <label class="opc">
      <input class="checkbox-politica" type="checkbox" name="aceitacao_politica" value="1" required <?= ($_POST['aceitacao_politica'] ?? '') === '1' ? 'checked' : '' ?>>
      <?= e(t('Li e aceito a', 'I have read and accept the')) ?>
      <a href="politica-privacidade.php" target="_blank" rel="noopener noreferrer"><?= e(t('política de privacidade', 'privacy policy')) ?></a>.
    </label>
    <p id="erro-aceitacao-politica" class="erro" role="alert" hidden><?= e(t('Tem de aceitar a política de privacidade.', 'You must accept the privacy policy.')) ?></p>
    <div class="acoes"><button class="btn verde" type="submit">Criar conta</button></div>
  </form>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>