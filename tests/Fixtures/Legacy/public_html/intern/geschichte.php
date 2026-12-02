<?php
include '../beginn.inc.php';
$browsertitelleiste = 'STVC - Star Trek Voyager Center - Intern';
include $absoluter_pfad.'/kopf.tpl.php';
?>

  <div id="navigationsstatus">
  <h1 class="abschnittsbezeichnungen">Ihr Standort</h1>
    <div class="infos">
      Sie befinden sich hier: <a href="../index.stvc">Startseite</a> &gt; <span class="standort">Intern</span>
    </div>
  </div>

  <div id="basis">
  <div id="inhalt">
    <h1 class="abschnittsbezeichnungen">Focusinhalt</h1>
    <h3>Die Geschichte des Testclubs</h3>
    <p class="einleitung">Gegründet in einer erfundenen Garage, gewachsen über viele Jahre.</p>
    <div class="artikelinhalt">
      <p>Kontakt damals über <a href="mailto:info@example.org">das Postfach</a> oder direkt an chef@example.org schreiben.</p>
      <p><img src="../media/intern/team.jpg" alt="Teamfoto" /></p>
    </div>
  </div>
  </div>

<?php
include $absoluter_pfad.'/fuss.tpl.php';
?>
