(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var root = document.documentElement;
  var RM = root.classList.contains('rm');      // pengguna mematikan animasi
  var LITE = root.classList.contains('lite');  // HP spesifikasi rendah
  var EASE = 'cubic-bezier(.22,1,.36,1)';
  var hasIO = 'IntersectionObserver' in window;

  function animate(el, frames, opts) {
    if (RM || !el.animate) return;
    try { el.animate(frames, opts); } catch (e) {}
  }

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
      if (target) target.scrollIntoView({ behavior: RM ? 'auto' : 'smooth' });
    });
  }
  if (musicBtn) {
    if (!openBtn || !document.body.classList.contains('locked')) musicBtn.hidden = false;
    musicBtn.addEventListener('click', function () {
      if (audio.paused) playMusic(); else { audio.pause(); setPlaying(false); }
    });
  }

  /* Hentikan animasi sampul saat tidak terlihat (hemat baterai) */
  var cover = $('.cover');
  if (cover && hasIO) {
    new IntersectionObserver(function (en) {
      cover.classList.toggle('is-off', !en[0].isIntersecting);
    }).observe(cover);
  }

  /* ---------- Animasi muncul saat digulir ---------- */
  $$('[data-stagger]').forEach(function (group) {
    $$('[data-anim]', group).forEach(function (el, i) {
      el.style.setProperty('--d', Math.min(i * 0.12, 0.6) + 's');
    });
  });
  var animEls = $$('[data-anim]');
  if (RM || !hasIO) {
    animEls.forEach(function (el) { el.classList.add('in'); });
  } else {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); }
      });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0 });
    animEls.forEach(function (el) { io.observe(el); });
  }

  /* ---------- Hitung mundur ---------- */
  var cd = $('.countdown');
  if (cd) {
    var target = new Date(cd.getAttribute('data-target')).getTime();
    var units = { d: $('[data-u=d]', cd), h: $('[data-u=h]', cd), m: $('[data-u=m]', cd), s: $('[data-u=s]', cd) };
    var setUnit = function (el, val, first) {
      if (el.textContent === val) return;
      el.textContent = val;
      if (!first) animate(el, [{ transform: 'translate3d(0,-40%,0)', opacity: 0.15 }, { transform: 'none', opacity: 1 }], { duration: 450, easing: EASE });
    };
    var tick = function (first) {
      var diff = Math.max(0, Math.floor((target - Date.now()) / 1000));
      setUnit(units.d, String(Math.floor(diff / 86400)), first);
      setUnit(units.h, String(Math.floor(diff % 86400 / 3600)).padStart(2, '0'), first);
      setUnit(units.m, String(Math.floor(diff % 3600 / 60)).padStart(2, '0'), first);
      setUnit(units.s, String(diff % 60).padStart(2, '0'), first);
    };
    if (!isNaN(target)) { tick(true); setInterval(function () { if (!document.hidden) tick(false); }, 1000); }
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

  /* ---------- Layar penuh (bisa digeser) ---------- */
  var lb = $('#lightbox'), openLightbox = null;
  if (lb) {
    var lbTrack = $('.lb-track', lb), lbSlides = $$('.lb-slide', lb), lbCount = $('.lb-count', lb);
    var lbClose = $('.lb-close', lb), lbIndex = 0, lbOpen = false, pushed = false, lastFocus = null, lbRaf;

    var load = function (i) {
      var img = lbSlides[i] && $('img', lbSlides[i]);
      if (!img || img.getAttribute('src')) return;
      img.addEventListener('load', function () { img.classList.add('loaded'); }, { once: true });
      img.src = img.getAttribute('data-src');
    };
    var update = function (i) {
      lbIndex = i;
      if (lbCount) lbCount.textContent = (i + 1) + ' / ' + lbSlides.length;
      load(i); load(i + 1); load(i - 1);
    };
    var lbGo = function (i) {
      i = (i + lbSlides.length) % lbSlides.length;
      lbTrack.scrollTo({ left: lbSlides[i].offsetLeft, behavior: RM ? 'auto' : 'smooth' });
    };
    var close = function (fromHistory) {
      if (!lbOpen) return;
      lbOpen = false;
      lb.classList.remove('show');
      document.body.classList.remove('lb-open');
      setTimeout(function () { if (!lbOpen) lb.hidden = true; }, RM ? 0 : 350);
      if (pushed && !fromHistory) { pushed = false; history.back(); } else pushed = false;
      if (lastFocus) lastFocus.focus({ preventScroll: true });
    };
    openLightbox = function (i, from) {
      lastFocus = from || null;
      lb.hidden = false;
      document.body.classList.add('lb-open');
      lbTrack.scrollLeft = lbSlides[i].offsetLeft;
      update(i);
      lbOpen = true;
      requestAnimationFrame(function () { requestAnimationFrame(function () { lb.classList.add('show'); }); });
      try { history.pushState({ lightbox: 1 }, ''); pushed = true; } catch (e) {}
      lbClose.focus({ preventScroll: true });
    };

    lbTrack.addEventListener('scroll', function () {
      cancelAnimationFrame(lbRaf);
      lbRaf = requestAnimationFrame(function () {
        var i = Math.round(lbTrack.scrollLeft / lbTrack.clientWidth);
        if (i !== lbIndex && lbSlides[i]) update(i);
      });
    }, { passive: true });
    lbClose.addEventListener('click', function () { close(false); });
    lb.addEventListener('click', function (e) { if (e.target.classList.contains('lb-slide')) close(false); });
    var p = $('.lb-prev', lb), n = $('.lb-next', lb);
    if (p) p.addEventListener('click', function () { lbGo(lbIndex - 1); });
    if (n) n.addEventListener('click', function () { lbGo(lbIndex + 1); });
    document.addEventListener('keydown', function (e) {
      if (!lbOpen) return;
      if (e.key === 'Escape') close(false);
      if (e.key === 'ArrowRight') lbGo(lbIndex + 1);
      if (e.key === 'ArrowLeft') lbGo(lbIndex - 1);
    });
    // Tombol "kembali" di HP menutup foto, bukan keluar dari undangan
    window.addEventListener('popstate', function () { if (lbOpen) close(true); });
  }

  /* ---------- Slider galeri ---------- */
  $$('[data-carousel]').forEach(function (car) {
    var track = $('.c-track', car), slides = $$('.c-slide', car), dots = $$('.c-dot', car);
    var counter = $('.c-count', car), hint = $('.c-hint', car);

    $$('.g-item', car).forEach(function (b) {
      b.addEventListener('click', function () {
        if (openLightbox) openLightbox(parseInt(b.getAttribute('data-index'), 10) || 0, b);
      });
    });
    if (slides.length < 2) return;
    if (slides[1]) slides[1].classList.add('is-next');

    var current = 0, raf, auto = null, touched = false, inView = false;

    function setActive(i) {
      current = i;
      slides.forEach(function (s, k) {
        s.classList.toggle('is-active', k === i);
        s.classList.toggle('is-prev', k === i - 1);
        s.classList.toggle('is-next', k === i + 1);
      });
      dots.forEach(function (d, k) { d.setAttribute('aria-current', k === i ? 'true' : 'false'); });
      if (counter) counter.textContent = (i + 1) + ' / ' + slides.length;
    }
    function offsetFor(i) {
      var s = slides[i];
      return s.offsetLeft - (track.clientWidth - s.offsetWidth) / 2;
    }
    function goTo(i, instant) {
      i = (i + slides.length) % slides.length;
      track.scrollTo({ left: offsetFor(i), behavior: instant || RM ? 'auto' : 'smooth' });
    }
    function nearest() {
      var center = track.scrollLeft + track.clientWidth / 2, best = 0, bestDist = Infinity;
      slides.forEach(function (s, k) {
        var d = Math.abs(s.offsetLeft + s.offsetWidth / 2 - center);
        if (d < bestDist) { bestDist = d; best = k; }
      });
      return best;
    }

    track.addEventListener('scroll', function () {
      cancelAnimationFrame(raf);
      raf = requestAnimationFrame(function () { var n = nearest(); if (n !== current) setActive(n); });
    }, { passive: true });
    dots.forEach(function (d, k) { d.addEventListener('click', function () { goTo(k); }); });
    $('.c-prev', car).addEventListener('click', function () { goTo(current - 1); });
    $('.c-next', car).addEventListener('click', function () { goTo(current + 1); });
    track.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowRight') { e.preventDefault(); goTo(current + 1); }
      if (e.key === 'ArrowLeft') { e.preventDefault(); goTo(current - 1); }
    });
    var lastW = track.clientWidth;
    window.addEventListener('resize', function () {
      if (track.clientWidth === lastW) return; // abaikan perubahan bilah alamat HP
      lastW = track.clientWidth;
      goTo(current, true);
    });

    /* Geser otomatis pelan selama galeri terlihat; berhenti begitu tamu menyentuhnya */
    function stopAuto() { clearInterval(auto); auto = null; }
    function startAuto() {
      if (RM || touched || auto || !inView || document.hidden) return;
      auto = setInterval(function () { goTo(current + 1); }, LITE ? 5000 : 4200);
    }
    function userTouched() {
      touched = true; stopAuto();
      if (hint) hint.classList.add('gone');
    }
    ['pointerdown', 'touchstart', 'wheel', 'keydown'].forEach(function (ev) {
      car.addEventListener(ev, userTouched, { passive: true });
    });
    if (hasIO) {
      new IntersectionObserver(function (en) {
        inView = en[0].isIntersecting;
        if (inView) startAuto(); else stopAuto();
      }, { threshold: 0.6 }).observe(car);
    }
    document.addEventListener('visibilitychange', function () { if (document.hidden) stopAuto(); else startAuto(); });
  });

  /* ---------- RSVP & ucapan ---------- */
  var form = $('#rsvp-form');
  if (form) {
    var paxWrap = $('#pax-wrap'), msgEl = $('#form-msg');
    var syncPax = function () {
      var c = $('input[name=attendance]:checked', form);
      var show = !!(c && c.value === 'hadir');
      if (paxWrap.hidden === !show) return;
      paxWrap.hidden = !show;
      if (show) animate(paxWrap, [{ opacity: 0, transform: 'translate3d(0,-8px,0)' }, { opacity: 1, transform: 'none' }], { duration: 350, easing: EASE });
    };
    $$('input[name=attendance]', form).forEach(function (r) { r.addEventListener('change', syncPax); });
    var chk = $('input[name=attendance]:checked', form);
    paxWrap.hidden = !(chk && chk.value === 'hadir');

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
          animate(msgEl, [{ opacity: 0 }, { opacity: 1 }], { duration: 400 });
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
            list.scrollTop = 0;
            animate(art, [{ opacity: 0, transform: 'translate3d(0,16px,0) scale(.97)' }, { opacity: 1, transform: 'none' }], { duration: 600, easing: EASE });
            var c = $('#wish-count'); c.textContent = parseInt(c.textContent, 10) + 1;
          }
        })
        .catch(function () { msgEl.textContent = 'Gagal mengirim. Periksa koneksi lalu coba lagi.'; })
        .then(function () { btn.disabled = false; btn.textContent = 'KIRIM'; });
    });
  }
})();
