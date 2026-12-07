<?php
require __DIR__ . '/includes/funcoes.php';
$i = null; $c = null;
$aguardaPagamento = false;
if (!empty($_SESSION['ultima_inscricao'])) {
    $s = db()->prepare('SELECT i.conferencia_id, i.estado, i.participacao,
            i.codigo_desconto, i.valor_desconto, i.total_a_pagar,
            p.metodo_pagamento, p.estado AS estado_pagamento, p.fatura_total,
            t.tipo_bilhete, t.preco, u.nome, u.email
        FROM `Inscrições` i
        JOIN utilizador u ON u.id_utilizador = i.utilizador_id
        JOIN `Tipo de bilhete` t ON t.id_bilhete = i.tipo_bilhete_id
        LEFT JOIN Pagamentos p ON p.inscricao_id = i.id_inscricoes
        WHERE i.id_inscricoes = ?');
    $s->execute([(int)$_SESSION['ultima_inscricao']]);
    $i = $s->fetch() ?: null;
    $aguardaPagamento = $i
        && $i['estado'] === 'pendente'
        && $i['metodo_pagamento'] === 'iban_teste'
        && $i['estado_pagamento'] === 'aguarda_confirmacao';
    if ($i && $i['estado'] === 'pendente' && !$aguardaPagamento) {
        header('Location: pagamento.php?id=' . (int)$_SESSION['ultima_inscricao']);
        exit;
    }
    if ($i) $c = obter_conferencia((int)$i['conferencia_id']);
}
$pagamentoConfirmado = $i && in_array($i['estado_pagamento'] ?? '', ['pago', 'pago_teste'], true);
$precoFinal = $i
    ? (float)($i['fatura_total'] ?? $i['total_a_pagar'] ?? max(0, (float)$i['preco'] - (float)$i['valor_desconto']))
    : 0;
$precoOriginal = $i && $i['total_a_pagar'] !== null
    ? (float)$i['total_a_pagar'] + (float)$i['valor_desconto']
    : (float)($i['preco'] ?? 0);
$semPagamentoPorDesconto = $i
    && $i['estado'] === 'confirmada'
    && !($i['fatura_total'] !== null)
    && (float)$i['valor_desconto'] > 0
    && $precoFinal <= 0;
$titulo = $aguardaPagamento ? t('Pagamento a aguardar confirmação', 'Payment awaiting confirmation')
    : ($pagamentoConfirmado ? t('Pagamento confirmado', 'Payment confirmed') : t('Inscrição confirmada', 'Registration confirmed'));
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main>
<?php if (!$i || !$c): ?>
  <p class="erro">Não há nenhuma inscrição para mostrar. <a href="conferencias.php">Ver conferências</a></p>
<?php else: ?>
  <div class="conf">
    <?= img_html($c) ?>
    <div class="conf-quadro">
      <div class="conf-info">
      <h1><?= e($c['titulo']) ?></h1>
      <p><strong><?= e(t('Data:', 'Date:')) ?></strong> <?= e(fmt_data($c['data_conferencia'])) ?></p>
      <p><strong><?= e(t('Hora:', 'Time:')) ?></strong> <?= e(fmt_hora($c['data_conferencia'])) ?></p>
      <p><strong><?= e(t('Local:', 'Location:')) ?></strong> <?= e($c['local_conf']) ?></p>
      </div>
      <?php if (mb_strtolower(trim((string)$i['participacao']), 'UTF-8') === 'online'): ?>
        <div class="aviso-email-conferencia" role="status">
          <strong><?= e(t('Informação para participação online', 'Online attendance information')) ?></strong>
          <p><?= e($aguardaPagamento
              ? t('Depois da confirmação do pagamento, o link de acesso à conferência será enviado para este e-mail:', 'After payment is confirmed, the conference access link will be sent to this email:')
              : t('O link de acesso à conferência online será enviado para este e-mail:', 'The online conference access link will be sent to this email:')) ?></p>
          <strong><?= e($i['email']) ?></strong>
        </div>
      <?php endif; ?>
      <div class="linha">
        <div class="nome"><?= e($i['nome'] ?: $i['email']) ?></div>
        <div>
        <?php if ($aguardaPagamento): ?>
          <p class="dica" role="status"><?= e(t('A aguardar confirmação do pagamento pelo administrador.', 'Waiting for the administrator to confirm payment.')) ?></p>
          <p><strong><?= e(t('IBAN fictício (inválido; não efetue transferências):', 'Fictional IBAN (invalid; do not make a transfer):')) ?></strong><br>PT00 0000 0000 0000 0000 0000 0</p>
        <?php elseif ($pagamentoConfirmado): ?>
          <p class="ok"><?= e(t('Pagamento confirmado. Inscrição realizada com sucesso.', 'Payment confirmed. Registration successful.')) ?> <b>✔</b></p>
        <?php elseif ($semPagamentoPorDesconto): ?>
          <p class="ok"><?= e(t('Inscrição confirmada com o código de desconto. Não é necessário efetuar pagamento.', 'Registration confirmed with the discount code. No payment is due.')) ?> <b>✔</b></p>
        <?php else: ?>
          <p class="ok"><?= e(t('Inscrição realizada com sucesso.', 'Registration successful.')) ?> <b>✔</b></p>
        <?php endif; ?>
        <p><?= e($i['tipo_bilhete']) ?> · <?= e(fmt_preco($precoOriginal)) ?></p>
        <?php if ((float)$i['valor_desconto'] > 0): ?>
          <p class="sucesso" role="status"><?= e(t('Código aplicado: ', 'Code applied: ')) ?><?= e($i['codigo_desconto']) ?></p>
        <?php endif; ?>
        <p><strong><?= e(t('Total a pagar:', 'Total due:')) ?> <?= e(fmt_preco($precoFinal)) ?></strong></p>
        <a class="btn" href="utilizador.php"><?= e(t('Ir para a área do utilizador', 'Go to user area')) ?></a>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>
