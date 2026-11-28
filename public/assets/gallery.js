(function () {
  'use strict';
  var FP = window.FP, items = FP.items;
  var $ = function (id) { return document.getElementById(id); };
  var grid = $('grid'), lb = $('lb'), img = $('lb-img');
  var current = -1, ROW = window.innerWidth < 700 ? 130 : 240;

  items.forEach(function (it, i) {
    var ratio = it.w && it.h ? it.w / it.h : 1.5;
    var a = document.createElement('a');
    a.href = '#' + (i + 1);
    a.style.flexGrow = ratio * 100;
    a.style.flexBasis = ratio * ROW + 'px';
    var spacer = document.createElement('i');
    spacer.style.paddingBottom = 100 / ratio + '%';
    a.appendChild(spacer);
    if (it.w) {
      var im = new Image();
      im.loading = 'lazy';
      im.decoding = 'async';
      im.alt = it.n;
      im.src = '/f/' + it.t + '/t';
      a.appendChild(im);
    } else {
      var ph = document.createElement('span');
      ph.className = 'ph';
      ph.textContent = it.n + ' · ' + it.s;
      a.appendChild(ph);
    }
    if (FP.download) {
      var pk = document.createElement('button');
      pk.type = 'button';
      pk.className = 'pick';
      pk.textContent = '✓';
      pk.setAttribute('aria-label', it.n + ' auswählen');
      pk.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); toggle(i); });
      a.appendChild(pk);
    }
    a.addEventListener('click', function (e) { e.preventDefault(); open(i); });
    grid.appendChild(a);
  });

  // Auswahl für den Sammeldownload. Lebt nur in dieser Ansicht und wird nirgends gespeichert.
  var picked = {};
  function fmt(bytes) {
    var u = ['B', 'KB', 'MB', 'GB'], i = 0;
    while (bytes >= 1024 && i < 3) { bytes /= 1024; i++; }
    return (i > 1 ? bytes.toFixed(1) : Math.round(bytes)).toString().replace('.', ',') + ' ' + u[i];
  }
  function refresh() {
    if (!FP.download || !$('dl-all')) return;
    var n = 0, bytes = 0, all = 0;
    items.forEach(function (it, i) {
      all += it.b;
      if (picked[i]) { n++; bytes += it.b; }
      grid.children[i].classList.toggle('sel', !!picked[i]);
    });
    grid.classList.toggle('picking', n > 0);
    $('dl-all').textContent = 'Alle laden (' + items.length + ' · ' + fmt(all) + ')';
    $('dl-all').className = n ? 'btn' : 'btn primary';
    $('dl-sel').hidden = $('dl-clear').hidden = !n;
    $('dl-sel').className = 'btn primary';
    $('dl-sel').textContent = 'Auswahl laden (' + n + ' · ' + fmt(bytes) + ')';
    $('dl-info').textContent = n ? n + ' von ' + items.length + ' ausgewählt'
      : 'Bilder antippen zum Ansehen, Haken setzen für eine Auswahl';
    if (current >= 0) {
      $('lb-pick').classList.toggle('on', !!picked[current]);
      $('lb-pick').textContent = picked[current] ? '✓ Ausgewählt' : 'Auswählen';
    }
  }
  function toggle(i) {
    if (picked[i]) delete picked[i]; else picked[i] = true;
    refresh();
  }
  function zip(tokens) {
    $('ziptokens').value = tokens.join(',');
    $('zipform').submit();
  }
  if (FP.download && $('dl-all')) {
    $('dl-all').addEventListener('click', function () { zip([]); });
    $('dl-sel').addEventListener('click', function () {
      zip(Object.keys(picked).map(function (i) { return items[i].t; }));
    });
    $('dl-clear').addEventListener('click', function () { picked = {}; refresh(); });
    $('lb-pick').addEventListener('click', function () { toggle(current); });
  }

  var canShare = !!(navigator.canShare && window.File &&
    navigator.canShare({ files: [new File([''], 'a.jpg', { type: 'image/jpeg' })] }) &&
    window.matchMedia('(pointer: coarse)').matches);
  var readyBlob = null;

  function open(i) {
    if (i < 0 || i >= items.length) return;
    current = i;
    var it = items[i];
    readyBlob = null;
    $('lb-name').textContent = it.n + '  ·  ' + (i + 1) + ' / ' + items.length;
    $('lb-note').textContent = it.w ? (it.note || '') : 'Für diese Datei gibt es keine Vorschau (' + it.s + ').';
    if (it.w) { img.hidden = false; img.src = '/f/' + it.t + '/l'; } else { img.hidden = true; img.removeAttribute('src'); }
    var dl = $('lb-dl'), save = $('lb-save');
    dl.hidden = !FP.download;
    dl.href = '/f/' + it.t + '/orig';
    dl.textContent = it.k === 'raw' ? 'RAW laden' : 'Download';
    save.hidden = !(FP.download && canShare && it.w);
    save.textContent = 'Auf dem Handy sichern';
    save.disabled = false;
    $('lb-pick').hidden = !FP.download;
    refresh();
    lb.hidden = false;
    document.body.style.overflow = 'hidden';
    history.replaceState(null, '', '#' + (i + 1));
    var nx = items[i + 1];
    if (nx && nx.w) { new Image().src = '/f/' + nx.t + '/l'; }
  }

  function close() {
    current = -1;
    lb.hidden = true;
    img.removeAttribute('src');
    document.body.style.overflow = '';
    history.replaceState(null, '', location.pathname);
  }

  // Öffnet das Teilen-Menü des Telefons; dort steht „Bild sichern“ bzw. die Galerie-App.
  $('lb-save').addEventListener('click', function () {
    var it = items[current], btn = this;
    var name = it.n.replace(/\.[^.]+$/, '') + '.jpg';
    function share(blob) {
      var file = new File([blob], name, { type: 'image/jpeg' });
      return navigator.share({ files: [file] }).then(function () {
        btn.textContent = 'Auf dem Handy sichern';
      }).catch(function (e) {
        if (e.name === 'AbortError') { btn.textContent = 'Auf dem Handy sichern'; return; }
        // Manche Telefone verlangen einen frischen Fingertipp nach dem Laden.
        readyBlob = blob;
        btn.textContent = 'Jetzt sichern';
      });
    }
    if (readyBlob) { var b = readyBlob; readyBlob = null; share(b); return; }
    btn.disabled = true;
    btn.textContent = 'Lädt …';
    fetch('/f/' + it.t + '/share', { credentials: 'same-origin' }).then(function (r) {
      if (!r.ok) throw new Error();
      return r.blob();
    }).then(function (blob) {
      btn.disabled = false;
      return share(blob);
    }).catch(function () {
      btn.disabled = false;
      btn.textContent = 'Fehlgeschlagen, erneut tippen';
    });
  });

  $('lb-close').addEventListener('click', close);
  $('lb-prev').addEventListener('click', function () { open(current - 1); });
  $('lb-next').addEventListener('click', function () { open(current + 1); });
  document.addEventListener('keydown', function (e) {
    if (lb.hidden) return;
    if (e.key === 'Escape') close();
    if (e.key === 'ArrowLeft') open(current - 1);
    if (e.key === 'ArrowRight') open(current + 1);
  });
  var sx = null, sy = null;
  lb.addEventListener('touchstart', function (e) {
    if (e.touches.length === 1) { sx = e.touches[0].clientX; sy = e.touches[0].clientY; } else { sx = null; }
  }, { passive: true });
  lb.addEventListener('touchend', function (e) {
    if (sx === null) return;
    var dx = e.changedTouches[0].clientX - sx, dy = e.changedTouches[0].clientY - sy;
    sx = null;
    if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.5) open(current + (dx < 0 ? 1 : -1));
    else if (dy > 90 && Math.abs(dy) > Math.abs(dx) * 1.5) close();
  }, { passive: true });
  if (!FP.download) {
    document.addEventListener('contextmenu', function (e) { if (e.target.tagName === 'IMG') e.preventDefault(); });
  }

  refresh();
  var start = parseInt(location.hash.slice(1), 10);
  if (start) open(start - 1);
})();
