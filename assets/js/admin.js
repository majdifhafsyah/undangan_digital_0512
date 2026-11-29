(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  var toastEl = $('#toast'), tt;
  function toast(msg) {
    toastEl.textContent = msg; toastEl.classList.add('show');
    clearTimeout(tt); tt = setTimeout(function () { toastEl.classList.remove('show'); }, 2200);
  }

  /* Salin */
  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
    return new Promise(function (ok, fail) {
      var ta = document.createElement('textarea');
      ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
      document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy') ? ok() : fail(); } catch (e) { fail(e); }
      document.body.removeChild(ta);
    });
  }
  $$('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      copyText(b.getAttribute('data-copy')).then(function () { toast('Disalin'); }, function () { toast('Gagal menyalin'); });
    });
  });

  /* Konfirmasi hapus */
  $$('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!confirm(f.getAttribute('data-confirm'))) e.preventDefault(); });
  });

  /* Tandai terkirim saat tombol Kirim WA ditekan */
  var markForm = $('#mark-form');
  $$('[data-mark]').forEach(function (a) {
    a.addEventListener('click', function () {
      if (!markForm) return;
      markForm.elements.id.value = a.getAttribute('data-mark');
      var body = new FormData(markForm);
      fetch(markForm.action, { method: 'POST', body: body, keepalive: true, credentials: 'same-origin' }).catch(function () {});
      var card = a.closest('.guest');
      if (card) {
        card.classList.add('sent');
        var pill = $('.pill', card);
        if (pill) { pill.textContent = 'Terkirim'; pill.classList.add('on'); }
      }
    });
  });

  /* Titik fokus foto: ketuk / geser pada foto utuh, pratinjau langsung */
  $$('[data-focus]').forEach(function (wrap) {
    var pick = $('.focus-pick', wrap), img = $('img', pick), dot = $('.focus-dot', wrap);
    var prev = $('.focus-prev-box img', wrap), input = $('input[type=hidden]', wrap), dragging = false;
    function set(ev) {
      var r = img.getBoundingClientRect();
      if (!r.width || !r.height) return;
      var x = Math.round(Math.min(100, Math.max(0, (ev.clientX - r.left) / r.width * 100)));
      var y = Math.round(Math.min(100, Math.max(0, (ev.clientY - r.top) / r.height * 100)));
      input.value = x + ' ' + y;
      prev.style.objectPosition = x + '% ' + y + '%';
      place();
    }
    function place() {
      // posisikan titik di atas foto (foto ditampilkan utuh di dalam kotak)
      var p = input.value.split(' '), r = img.getBoundingClientRect(), b = pick.getBoundingClientRect();
      if (!r.width) return;
      dot.style.left = (r.left - b.left + r.width * p[0] / 100) + 'px';
      dot.style.top = (r.top - b.top + r.height * p[1] / 100) + 'px';
    }
    pick.addEventListener('pointerdown', function (ev) { dragging = true; pick.setPointerCapture(ev.pointerId); set(ev); });
    pick.addEventListener('pointermove', function (ev) { if (dragging) set(ev); });
    pick.addEventListener('pointerup', function () { dragging = false; });
    pick.addEventListener('pointercancel', function () { dragging = false; });
    if (img.complete) place(); else img.addEventListener('load', place);
    window.addEventListener('resize', place);
    var card = wrap.closest('.photo');
    if (card) $$('[data-fit]', card).forEach(function (r) {
      r.addEventListener('change', function () { wrap.classList.toggle('is-contain', r.value === 'contain' && r.checked); });
    });
  });

  /* Perkecil foto sebelum upload agar cepat & tidak melebihi batas hosting */
  function resize(file, max) {
    return new Promise(function (resolve) {
      if (!/^image\/(jpeg|png|webp)$/.test(file.type) || !window.createImageBitmap) return resolve(file);
      createImageBitmap(file).then(function (bmp) {
        var scale = Math.min(1, max / Math.max(bmp.width, bmp.height));
        if (scale === 1 && file.size < 900000) return resolve(file);
        var c = document.createElement('canvas');
        c.width = Math.round(bmp.width * scale); c.height = Math.round(bmp.height * scale);
        c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
        c.toBlob(function (blob) {
          if (!blob) return resolve(file);
          resolve(new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }));
        }, 'image/jpeg', 0.85);
      }).catch(function () { resolve(file); });
    });
  }
  $$('input[type=file][data-resize]').forEach(function (input) {
    input.addEventListener('change', function () {
      if (!input.files.length || typeof DataTransfer === 'undefined') return;
      var form = input.form, btns = $$('button[type=submit]', form);
      btns.forEach(function (b) { b.disabled = true; b.dataset.t = b.textContent; b.textContent = 'Memproses foto…'; });
      var max = parseInt(input.getAttribute('data-resize'), 10) || 1600;
      Promise.all(Array.prototype.map.call(input.files, function (f) { return resize(f, max); })).then(function (files) {
        var dt = new DataTransfer();
        files.forEach(function (f) { dt.items.add(f); });
        input.files = dt.files;
      }).catch(function () {}).then(function () {
        btns.forEach(function (b) { b.disabled = false; b.textContent = b.dataset.t; });
      });
    });
  });
})();
