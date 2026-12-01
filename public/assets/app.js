'use strict';

// Ce fichier est le JS légitime de l'interface. Le JS injecté est dans src/payload.php.
const cookieReadout = document.querySelector('[data-cookie-name]');
if (cookieReadout) {
  const name = cookieReadout.dataset.cookieName;
  const cookie = document.cookie.split('; ').find(item => item.startsWith(name + '='));
  cookieReadout.textContent = cookie || 'Cookie inaccessible à JavaScript (HttpOnly).';
}

const journal = document.querySelector('[data-captures]');
if (journal) {
  // Signaler une capture sans réexécuter du HTML reçu du serveur et sans masquer une preuve de rejeu.
  const timer = setInterval(async () => {
    if (document.hidden) return;
    try {
      const response = await fetch('/journal?mode=' + encodeURIComponent(journal.dataset.mode));
      if (!response.ok) return;
      const data = await response.json();
      if (data.last_id > Number(journal.dataset.lastId)) {
        document.querySelector('[data-capture-notice]').hidden = false;
        clearInterval(timer);
      }
    } catch { /* Le serveur peut avoir été arrêté depuis le terminal. */ }
  }, 2000);
}
