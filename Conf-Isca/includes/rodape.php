<?php if (!empty($mostrar_rodape)): ?>
<footer class="rod">
  <div><h4><?= e(t('Endereço ISCA', 'ISCA address')) ?></h4><p>Campus Universitário de Santiago, Aveiro</p></div>
  <div><h4><?= e(t('Contacte-nos', 'Contact us')) ?></h4><p>conf-isca@ua.pt</p></div>
  <div class="redes">
    <h4><?= e(t('Siga-nos', 'Follow us')) ?></h4>
    <a href="#"><img src="img/instagram.png" alt="Instagram" width="24" height="24"></a>
    <a href="#"><img src="img/facebook.png" alt="Facebook" width="24" height="24"></a>
    <a href="#"><img src="img/linkedln.png" alt="LinkedIn" width="24" height="24"></a>
  </div>
  <div><a class="btn" href="#"><?= e(t('Política de Privacidade', 'Privacy policy')) ?></a><a class="btn" href="#">RGPD</a></div>
</footer>
<?php endif; ?>
<script src="js/app.js?v=4"></script>
</body>
</html>
