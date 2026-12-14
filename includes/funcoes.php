<?php
ini_set('display_errors', '1');
error_reporting(E_ALL);

session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

if (isset($_GET['lang']) && in_array($_GET['lang'], ['pt', 'en'], true)) {
    $_SESSION['idioma'] = $_GET['lang'];
}

function idioma(): string {
    return $_SESSION['idioma'] ?? 'pt';
}

function t(string $portugues, string $ingles): string {
    return idioma() === 'en' ? $ingles : $portugues;
}

function url_idioma(string $novo): string {
    $parametros = $_GET;
    $parametros['lang'] = $novo;
    return $_SERVER['PHP_SELF'] . '?' . http_build_query($parametros);
}

const DB_HOST = 'localhost';
const DB_NOME = 'ConfIsca';
const DB_USER = 'root';
const DB_PASS = '';

function db(): PDO {
    static $pdo = null;
    if (!$pdo) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NOME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

function anonimizar_conta(PDO $pdo, int $utilizadorId): bool {
    $contaQuery = $pdo->prepare('SELECT id_utilizador FROM utilizador WHERE id_utilizador = ? FOR UPDATE');
    $contaQuery->execute([$utilizadorId]);
    if (!$contaQuery->fetchColumn()) {
        return false;
    }

    do {
        $emailAnonimo = 'apagada+' . $utilizadorId . '-' . bin2hex(random_bytes(8)) . '@invalid.invalid';
        $verificarEmail = $pdo->prepare('SELECT 1 FROM utilizador WHERE email = ? AND id_utilizador <> ?');
        $verificarEmail->execute([$emailAnonimo, $utilizadorId]);
    } while ($verificarEmail->fetchColumn());

    $nomeAnonimo = 'Conta eliminada';
    $pdo->prepare('UPDATE Conferencias SET criado_por = NULL WHERE criado_por = ?')->execute([$utilizadorId]);
    $pdo->prepare('UPDATE Cancelamentos SET nome_utilizador = ?, email_utilizador = ? WHERE id_utilizador = ?')
        ->execute([$nomeAnonimo, $emailAnonimo, $utilizadorId]);
    $anonimizar = $pdo->prepare(
        'UPDATE utilizador
         SET tipo_perfil = ?, nome = ?, email = ?, palavra_passe = ?,
             data_nascimento = NULL, nif = NULL, pode_criar_conferencias = 0
         WHERE id_utilizador = ?'
    );
    $anonimizar->execute([
        'eliminado',
        $nomeAnonimo,
        $emailAnonimo,
        password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
        $utilizadorId,
    ]);

    return $anonimizar->rowCount() === 1;
}

function anonimizar_contas_inativas(PDO $pdo): int {
    $pdo->beginTransaction();
    try {
        $contasQuery = $pdo->query(
            "SELECT id_utilizador FROM utilizador
             WHERE tipo_perfil IN ('estudante', 'professor')
               AND ultimo_acesso < DATE_SUB(NOW(), INTERVAL 24 MONTH)
             FOR UPDATE"
        );
        $ids = $contasQuery->fetchAll(PDO::FETCH_COLUMN);
        if (!$ids) {
            $pdo->commit();
            return 0;
        }

        $anonimizadas = 0;
        foreach ($ids as $id) {
            if (anonimizar_conta($pdo, (int)$id)) {
                $anonimizadas++;
            }
        }

        $pdo->commit();
        return $anonimizadas;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
}

function atualizar_ultimo_acesso(int $utilizadorId): void {
    db()->prepare('UPDATE utilizador SET ultimo_acesso = NOW() WHERE id_utilizador = ?')
        ->execute([$utilizadorId]);
}

if (!empty($_SESSION['utilizador_id'])) {
    atualizar_ultimo_acesso((int)$_SESSION['utilizador_id']);
}

const MODOS = ['online' => 'Online', 'presencial' => 'Presencial', 'hibrida' => 'Híbrida'];

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function render_pagina_erro(int $status, string $titulo, string $mensagem): void {
    http_response_code($status);
    $mostrar_rodape = true;
    include __DIR__ . '/cabecalho.php';
    ?>
    <main class="pagina-erro">
      <section class="cartao-erro" role="alert">
        <p class="codigo-erro"><?= e((string)$status) ?></p>
        <h1><?= e($titulo) ?></h1>
        <p><?= e($mensagem) ?></p>
        <a class="btn verde" href="index.php"><?= e(t('Voltar ao início', 'Back to home')) ?></a>
      </section>
    </main>
    <?php
    include __DIR__ . '/rodape.php';
    exit;
}

function render_acesso_negado(string $mensagem): void {
    render_pagina_erro(403, t('Acesso não autorizado', 'Access denied'), $mensagem);
}

function render_pagina_nao_encontrada(string $mensagem): void {
    render_pagina_erro(404, t('Página não encontrada', 'Page not found'), $mensagem);
}

function fmt_data(string $d): string {
    $m = idioma() === 'en'
        ? [1=>'January','February','March','April','May','June','July','August','September','October','November','December']
        : [1=>'janeiro','fevereiro','março','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro'];
    $t = strtotime($d);
    return idioma() === 'en'
        ? date('F d, Y', $t)
        : date('d', $t) . ' de ' . $m[(int)date('n', $t)] . ' de ' . date('Y', $t);
}
function fmt_hora(string $d): string { return date('H:i', strtotime($d)); }
function fmt_preco($p): string { return $p > 0 ? number_format((float)$p, 2, idioma() === 'en' ? '.' : ',', idioma() === 'en' ? ',' : '.') . ' €' : t('Gratuito', 'Free'); }

function modo_de(string $tipo): string {
    $t = strtr(mb_strtolower($tipo, 'UTF-8'), ['í'=>'i','é'=>'e','ê'=>'e','á'=>'a','ã'=>'a','ç'=>'c']);
    $on = str_contains($t, 'online') || str_contains($t, 'remot') || str_contains($t, 'distancia');
    $pr = str_contains($t, 'pres');
    if (str_contains($t, 'hib') || ($on && $pr)) return 'hibrida';
    return $on ? 'online' : 'presencial';
}

const CONF_SELECT = "SELECT c.id_conferencia AS id, c.nome AS titulo, c.`local` AS local_conf,
    c.data_hora AS data_conferencia, c.tipo_conferencia, c.Eventos_sociais AS eventos_sociais,
    c.jantar_gala,
    c.vagas, c.vaga_eventos, c.`Descrição` AS descricao, c.titulo_artigo,
    (LENGTH(c.Foto) > 0) AS tem_foto,
    (SELECT MIN(t.preco) FROM `Tipo de bilhete` t WHERE t.conferencia_id = c.id_conferencia) AS preco_min,
    (SELECT MIN(t.preco) FROM `Tipo de bilhete` t WHERE t.conferencia_id = c.id_conferencia AND LOWER(TRIM(t.tipo_bilhete)) = 'estudante') AS preco_estudante,
    (SELECT MIN(t.preco) FROM `Tipo de bilhete` t WHERE t.conferencia_id = c.id_conferencia AND LOWER(TRIM(t.tipo_bilhete)) = 'professor') AS preco_professor,
    (SELECT COUNT(*) FROM `Tipo de bilhete` t WHERE t.conferencia_id = c.id_conferencia) AS n_bilhetes
    FROM Conferencias c";

function normalizar_conferencia(array $c): array {
    $c['modo'] = modo_de((string)$c['tipo_conferencia']);
    return $c;
}

function conferencias_todas(): array {
    $linhas = db()->query(CONF_SELECT . ' WHERE c.data_hora >= NOW() ORDER BY c.data_hora')->fetchAll();
    return array_map('normalizar_conferencia', $linhas);
}

function obter_conferencia(int $id): ?array {
    $s = db()->prepare(CONF_SELECT . ' WHERE c.id_conferencia = ?');
    $s->execute([$id]);
    $c = $s->fetch();
    return $c ? normalizar_conferencia($c) : null;
}

function texto_preco(array $c): string {
    $perfil = mb_strtolower(trim((string)($_SESSION['utilizador_tipo'] ?? '')), 'UTF-8');
    $precoPerfil = $perfil === 'estudante' ? $c['preco_estudante'] : ($perfil === 'professor' ? $c['preco_professor'] : null);
    if ($precoPerfil !== null) return fmt_preco($precoPerfil);
    if ($c['preco_min'] === null) return 'Preço por definir';
    
    $preco = (float)$c['preco_min'];
    $prefixo = ($c['n_bilhetes'] > 1 && $preco > 0) ? 'Desde ' : '';
    
    return $prefixo . fmt_preco($c['preco_min']);

}

function img_html(array $c): string {
    return '<div class="imagem">' . (!empty($c['tem_foto']) ? '<img src="imagem.php?id=' . (int)$c['id'] . '" alt="">' : '🖼') . '</div>';
}
