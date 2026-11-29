(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  /* ---------- Toast ---------- */
  var toastEl = $('#toast'), toastTimer;
  function toast(msg) {
    if (!toastEl) return;
    toastEl.textContent = msg;
    toastEl.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { toastEl.classList.remove('show'); }, 2200);
  }

  /* ---------- Sampul & musik ---------- */
  var openBtn = $('#open-invite');
  var audio = $('#bgm');
  var musicBtn = $('#music-btn');
  var params = new URLSearchParams(location.search);

  if (openBtn && !location.hash && !params.has('terkirim')) {
    document.body.classList.add('locked');
    window.scrollTo(0, 0);
  }

  function setPlaying(on) {
    if (!musicBtn) return;
    musicBtn.classList.toggle('playing', on);
    musicBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
  }
  function playMusic() {
    if (!audio) return;
    var p = audio.play();
    if (p && p.then) p.then(function () { setPlaying(true); }).catch(function () { setPlaying(false); });
    else setPlaying(true);
  }

  if (openBtn) {
    openBtn.addEventListener('click', function (ev) {
      ev.preventDefault();
      document.body.classList.remove('locked');
      if (musicBtn) musicBtn.hidden = false;
      playMusic();
      var target = $('#mempelai');
      if (target) target.scrollIntoView({ behavior: 'smooth' });
    });
  }
  if (musicBtn) {
    if (!openBtn || !document.body.classList.contains('locked')) musicBtn.hidden = false;
    musicBtn.addEventListener('click', function () {
      if (audio.paused) playMusic(); else { audio.pause(); setPlaying(false); }
    });
  }

  /* ---------- Hitung mundur ---------- */
  var cd = $('.countdown');
  if (cd) {
    var target = new Date(cd.getAttribute('data-target')).getTime();
    var units = { d: $('[data-u=d]', cd), h: $('[data-u=h]', cd), m: $('[data-u=m]', cd), s: $('[data-u=s]', cd) };
    var tick = function () {
      var diff = Math.max(0, Math.floor((target - Date.now()) / 1000));
      units.d.textContent = Math.floor(diff / 86400);
      units.h.textContent = String(Math.floor(diff % 86400 / 3600)).padStart(2, '0');
      units.m.textContent = String(Math.floor(diff % 3600 / 60)).padStart(2, '0');
      units.s.textContent = String(diff % 60).padStart(2, '0');
    };
    if (!isNaN(target)) { tick(); setInterval(tick, 1000); }
  }

  /* ---------- Salin ---------- */
  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
    return new Promise(function (resolve, reject) {
      var ta = document.createElement('textarea');
      ta.value = text; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.opacity = '0';
      document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy') ? resolve() : reject(); } catch (e) { reject(e); }
      document.body.removeChild(ta);
    });
  }
  $$('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      copyText(b.getAttribute('data-copy')).then(function () { toast('Berhasil disalin'); }, function () { toast('Gagal menyalin, silakan salin manual'); });
    });
  });

  /* ---------- Animasi muncul ---------- */
  var rev = $$('.reveal');
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); } });
    }, { threshold: 0.12 });
    rev.forEach(function (el) { io.observe(el); });
  } else {
    rev.forEach(function (el) { el.classList.add('in'); });
  }

  /* ---------- Galeri ---------- */
  var lb = $('#lightbox');
  if (lb) {
    var lbImg = $('img', lb), lastFocus;
    var close = function () { lb.hidden = true; lbImg.src = ''; if (lastFocus) lastFocus.focus(); };
    $$('.g-item').forEach(function (b) {
      b.addEventListener('click', function () { lastFocus = b; lbImg.src = b.getAttribute('data-full'); lb.hidden = false; $('.lb-close', lb).focus(); });
    });
    lb.addEventListener('click', function (e) { if (e.target !== lbImg) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !lb.hidden) close(); });
  }

  /* ---------- RSVP & ucapan ---------- */
  var form = $('#rsvp-form');
  if (form) {
    var paxWrap = $('#pax-wrap'), msgEl = $('#form-msg');
    var syncPax = function () {
      var c = $('input[name=attendance]:checked', form);
      paxWrap.hidden = !(c && c.value === 'hadir');
    };
    $$('input[name=attendance]', form).forEach(function (r) { r.addEventListener('change', syncPax); });
    syncPax();

    var labels = { hadir: 'Hadir', tidak: 'Tidak hadir', ragu: 'Masih ragu' };
    form.addEventListener('submit', function (ev) {
      if (!window.fetch) return;
      ev.preventDefault();
      var btn = $('button[type=submit]', form);
      btn.disabled = true; btn.textContent = 'MENGIRIM…';
      fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          msgEl.textContent = res.message || '';
          if (!res.ok) return;
          $('#r-msg').value = '';
          if (res.wish) {
            var list = $('#wishes');
            var art = document.createElement('article'); art.className = 'wish';
            var n = document.createElement('p'); n.className = 'w-name cz'; n.textContent = res.wish.name;
            if (labels[res.wish.attendance]) {
              var bd = document.createElement('span'); bd.className = 'badge b-' + res.wish.attendance; bd.textContent = labels[res.wish.attendance]; n.appendChild(bd);
            }
            var m = document.createElement('p'); m.className = 'w-msg'; m.textContent = res.wish.message;
            var d = document.createElement('p'); d.className = 'w-date'; d.textContent = 'Baru saja';
            art.appendChild(n); art.appendChild(m); art.appendChild(d);
            var countP = $('.wish-count', list);
            list.insertBefore(art, countP.nextSibling);
            var c = $('#wish-count'); c.textContent = parseInt(c.textContent, 10) + 1;
          }
        })
        .catch(function () { msgEl.textContent = 'Gagal mengirim. Periksa koneksi lalu coba lagi.'; })
        .then(function () { btn.disabled = false; btn.textContent = 'KIRIM'; });
    });
  }
})();
