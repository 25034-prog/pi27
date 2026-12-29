/* SupNum GPIS — version en ligne : l'hébergeur refuse les envois de plus de 4 Mo.
 * On prévient dès le choix du fichier, au lieu d'une page d'erreur après l'envoi. */
(function () {
  var MAX = 4 * 1000 * 1000;
  function message(champ, texte) {
    var m = champ.parentNode.querySelector('.limite-envoi') || document.createElement('div');
    m.className = 'limite-envoi';
    m.setAttribute('role', 'alert');
    m.style.cssText = 'color:#b91c1c;font-size:13px;font-weight:600;margin-top:6px;';
    m.textContent = texte;
    if (!m.parentNode) champ.parentNode.insertBefore(m, champ.nextSibling);
  }
  document.addEventListener('change', function (e) {
    var champ = e.target;
    if (!champ || champ.type !== 'file') return;
    var total = 0, champs = champ.form ? champ.form.querySelectorAll('input[type=file]') : [champ];
    champs.forEach(function (c) { for (var i = 0; i < c.files.length; i++) total += c.files[i].size; });
    if (total <= MAX) { message(champ, ''); return; }
    e.stopImmediatePropagation();
    champ.value = '';
    message(champ, 'Fichier trop lourd : 4 Mo maximum par envoi sur la version en ligne.');
  }, true);
})();
