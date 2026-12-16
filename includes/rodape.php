<footer class="rod">
  <div><h4><?= e(t('Endereço ISCA', 'ISCA address')) ?></h4><a class="endereco-mapa" href="https://www.google.com/maps/search/?api=1&amp;query=ISCA-UA%2C+Campus+Universit%C3%A1rio+de+Santiago%2C+Aveiro%2C+Portugal" target="_blank" rel="noopener noreferrer">Campus Universitário de Santiago, Aveiro</a></div>
  <div><h4><?= e(t('Contacte-nos', 'Contact us')) ?></h4><p>conf-isca@ua.pt</p></div>
  <div class="redes">
    <h4><?= e(t('Siga-nos', 'Follow us')) ?></h4>
    <a href="https://www.instagram.com/" target="_blank" rel="noopener noreferrer"><img src="img/instagram.png" alt="Instagram" width="24" height="24"></a>
    <a href="https://www.facebook.com/" target="_blank" rel="noopener noreferrer"><img src="img/facebook.png" alt="Facebook" width="24" height="24"></a>
    <a href="https://www.linkedin.com/" target="_blank" rel="noopener noreferrer"><img src="img/linkedln.png" alt="LinkedIn" width="24" height="24"></a>
  </div>
  <div><a class="btn" href="politica-privacidade.php"><?= e(t('Política de Privacidade', 'Privacy policy')) ?></a><a class="btn" href="politica-privacidade.php#direitos-dos-titulares">RGPD</a></div>
</footer>
<dialog class="modal-confirmacao" id="modal-confirmacao" aria-labelledby="modal-confirmacao-titulo" aria-describedby="modal-confirmacao-mensagem">
  <div>
    <h2 id="modal-confirmacao-titulo"><?= e(t('Confirmar ação', 'Confirm action')) ?></h2>
    <p id="modal-confirmacao-mensagem"></p>
    <div class="modal-confirmacao-acoes">
      <button class="btn" type="button" data-cancelar-confirmacao><?= e(t('Cancelar', 'Cancel')) ?></button>
      <button class="btn verde" type="button" data-aceitar-confirmacao><?= e(t('Confirmar', 'Confirm')) ?></button>
    </div>
  </div>
</dialog>
<script src="js/app.js?v=16"></script>
</body>
</html>
