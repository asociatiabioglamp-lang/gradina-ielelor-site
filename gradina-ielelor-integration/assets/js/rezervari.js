/* Zona echipei → Rezervări: pagina se ține la zi singură, fără alt serviciu și fără biblioteci.
   - din 2 minute și jumătate în 2 minute și jumătate (și când revii la pagină), întreabă serverul „s-a schimbat ceva?”: numai citire
     din baza de date (rezervările la telefon, calendarele deja citite, comenzile de pe site); nu cere nimic de la Airbnb sau Booking;
   - la deschidere, numai pentru cine vede rezervările întregi și numai pe site-ul principal: o singură cerere care recitește calendarele
     citite mai demult de 5 minute (serverul decide ce și cât, cel mult ~10 secunde);
   - dacă s-a schimbat ceva, pagina se reîncarcă singură (numai dacă nu scrie nimeni într-un câmp și cel mult o dată pe minut). */
(function () {
  'use strict';
  var box = document.querySelector('[data-gi-rz-live]');
  if (!box || !window.fetch) {
    return;
  }
  var url = box.getAttribute('data-url');
  var version = box.getAttribute('data-versiune');
  var nonce = box.getAttribute('data-nonce');
  var msg = box.querySelector('[data-gi-rz-msg]');
  var busy = false;
  var KEY = 'gi-rz-reincarcat';

  function say(text) {
    if (msg) {
      msg.textContent = text;
    }
  }

  function typing() {
    var el = document.activeElement;
    return !!(el && /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName) && el.type !== 'submit' && el.type !== 'button');
  }

  function recentlyReloaded() {
    try {
      var t = parseInt(window.sessionStorage.getItem(KEY) || '0', 10);
      return Date.now() - t < 60000;
    } catch (e) {
      return false;
    }
  }

  function news() {
    if (!typing() && !recentlyReloaded()) {
      say('Sunt noutăți, reîncarc pagina…');
      try {
        window.sessionStorage.setItem(KEY, String(Date.now()));
      } catch (e) { /* fără sessionStorage: se reîncarcă oricum */ }
      window.location.reload();
      return;
    }
    say('Sunt noutăți: reîncarcă pagina ca să le vezi.');
  }

  function changed(r) {
    return !!(r && r.ok && r.versiune && r.versiune !== version);
  }

  // Numai citire: „s-a schimbat ceva?”
  function poll() {
    if (busy || document.hidden) {
      return;
    }
    busy = true;
    window.fetch(url + (url.indexOf('?') < 0 ? '?' : '&') + 'gi_rz_versiune=1', { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        busy = false;
        if (changed(r)) {
          news();
        }
      })
      .catch(function () { busy = false; });
  }

  // La deschidere: o singură recitire a calendarelor vechi (numai cine are codul de siguranță în pagină).
  function refreshOnce() {
    if (!nonce || box.getAttribute('data-vechi') !== '1' || !window.FormData) {
      return;
    }
    busy = true;
    say('Citesc calendarele Airbnb și Booking…');
    var data = new FormData();
    data.append('gi_actiune', 'improspateaza');
    data.append('_gi_nonce', nonce);
    data.append('ajax', '1');
    window.fetch(url, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        busy = false;
        if (changed(r)) {
          news();
          return;
        }
        say(r && r.erori ? 'Unele calendare nu s-au putut citi.' : 'La zi.');
      })
      .catch(function () {
        busy = false;
        say('Nu s-au putut citi acum; încearcă „Actualizează acum”.');
      });
  }

  refreshOnce();
  window.setInterval(poll, 150000);
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) {
      poll();
    }
  });
}());
