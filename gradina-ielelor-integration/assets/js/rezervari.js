/* Zona echipei → Rezervări: calendarele Airbnb și Booking se recitesc din fundal.
   - la deschiderea paginii, dacă sunt citite mai demult de 2 minute (serverul decide ce recitește);
   - apoi la fiecare 2 minute și jumătate, cât timp pagina e deschisă și vizibilă.
   Dacă a apărut ceva nou, pagina se reîncarcă singură (numai dacă nu scrie nimeni într-un câmp). Fără biblioteci, fără alt serviciu. */
(function () {
  'use strict';
  var box = document.querySelector('[data-gi-rz-improspatare]');
  if (!box || !window.fetch || !window.FormData) {
    return;
  }
  var url = box.getAttribute('data-url');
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

  function reload() {
    try {
      window.sessionStorage.setItem(KEY, String(Date.now()));
    } catch (e) { /* fără sessionStorage: se reîncarcă oricum */ }
    window.location.reload();
  }

  function refresh(visible) {
    if (busy || document.hidden) {
      return;
    }
    busy = true;
    if (visible) {
      say('Citesc calendarele Airbnb și Booking…');
    }
    var data = new FormData();
    data.append('gi_actiune', 'improspateaza');
    data.append('_gi_nonce', nonce);
    data.append('ajax', '1');
    window.fetch(url, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        busy = false;
        if (r && r.ok && r.schimbat && !typing() && !recentlyReloaded()) {
          say('Sunt noutăți, reîncarc pagina…');
          reload();
          return;
        }
        if (r && r.ok && r.schimbat) {
          say('Sunt noutăți: reîncarcă pagina ca să le vezi.');
          return;
        }
        say(visible ? (r && r.erori ? 'Unele calendare nu s-au putut citi.' : 'La zi.') : '');
      })
      .catch(function () {
        busy = false;
        say(visible ? 'Nu s-au putut citi acum; încearcă „Actualizează acum”.' : '');
      });
  }

  if (box.getAttribute('data-vechi') === '1') {
    refresh(true);
  }
  window.setInterval(function () { refresh(false); }, 150000);
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) {
      refresh(false);
    }
  });
}());
