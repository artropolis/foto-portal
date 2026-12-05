(function () {
  'use strict';
  var CHUNK = 4 * 1024 * 1024;
  var FP = window.FP;
  var $ = function (id) { return document.getElementById(id); };
  var list = $('files'), drop = $('drop'), pick = $('pick');
  var PARALLEL = 3;
  var queue = [], running = 0, totalBytes = 0, doneBytes = 0, failed = 0, skipped = 0;

  function tile(f) {
    var li = document.createElement('li');
    li.dataset.name = f.name;
    var ph = document.createElement('div');
    ph.className = 'ph';
    if (f.preview) {
      var img = new Image();
      img.loading = 'lazy';
      img.alt = '';
      img.src = '/f/' + f.token + '/t';
      ph.appendChild(img);
    } else {
      ph.textContent = (f.name.split('.').pop() || '').toUpperCase();
    }
    var cap = document.createElement('div');
    cap.className = 'cap';
    var b = document.createElement('b');
    b.textContent = f.name;
    cap.appendChild(b);
    cap.appendChild(document.createTextNode(f.size));
    if (f.note) {
      var n = document.createElement('div');
      n.className = 'warnnote';
      n.textContent = f.note;
      cap.appendChild(n);
    }
    var del = document.createElement('button');
    del.type = 'button';
    del.textContent = '✕';
    del.title = 'Datei löschen';
    del.setAttribute('aria-label', f.name + ' löschen');
    del.onclick = function () {
      if (!confirm('„' + f.name + '“ endgültig löschen?')) return;
      api('/admin/api/file/delete?id=' + f.id, null).then(function () {
        li.remove();
        count();
      }).catch(function (e) { alert(e.message); });
    };
    li.appendChild(ph); li.appendChild(cap); li.appendChild(del);
    return li;
  }

  function count() { $('count').textContent = list.children.length; }

  function addTile(f) {
    Array.prototype.forEach.call(list.children, function (li) {
      if (li.dataset.name === f.name) li.remove();
    });
    var li = tile(f), placed = false;
    for (var i = 0; i < list.children.length; i++) {
      if (list.children[i].dataset.name.toLowerCase() > f.name.toLowerCase()) {
        list.insertBefore(li, list.children[i]);
        placed = true;
        break;
      }
    }
    if (!placed) list.appendChild(li);
    count();
  }

  function api(url, body, raw) {
    var headers = { 'X-CSRF': FP.csrf, 'Accept': 'application/json' };
    if (!raw && body !== null) headers['Content-Type'] = 'application/json';
    if (raw) headers['Content-Type'] = 'application/octet-stream';
    return fetch(url, {
      method: 'POST', headers: headers, credentials: 'same-origin',
      body: body === null ? '' : (raw ? body : JSON.stringify(body))
    }).then(function (r) {
      return r.json().catch(function () { return { error: 'Unerwartete Antwort des Servers (' + r.status + ')' }; })
        .then(function (j) {
          if (!r.ok || j.error) {
            var err = new Error(j.error || 'Fehler ' + r.status);
            err.status = r.status;
            throw err;
          }
          return j;
        });
    });
  }

  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

  // Wiederholt bei Verbindungsproblemen mit wachsender Pause. Fachliche Fehler (4xx) brechen sofort ab.
  function retry(fn, label) {
    var attempt = 0;
    function run() {
      return fn().catch(function (e) {
        var fatal = e.status && e.status >= 400 && e.status < 500 && e.status !== 408 && e.status !== 429;
        if (fatal || ++attempt > 12) throw e;
        $('qstat').textContent = 'Verbindung unterbrochen, neuer Versuch … (' + label + ')';
        return sleep(Math.min(30000, 1000 * Math.pow(2, attempt - 1))).then(run);
      });
    }
    return run();
  }

  function uploadOne(item) {
    var file = item.file, id, pos;
    return retry(function () {
      return api('/admin/api/upload/start', { gallery: FP.gallery, name: file.name, size: file.size });
    }, file.name).then(function (r) {
      id = r.id;
      pos = r.received;
      doneBytes += pos;
      if (r.done) { item.already = true; return; }
      function next() {
        if (pos >= file.size) return;
        var end = Math.min(pos + CHUNK, file.size);
        return retry(function () {
          return api('/admin/api/upload/chunk?id=' + id + '&offset=' + pos, file.slice(pos, end), true);
        }, file.name).then(function (r) {
          doneBytes += r.received - pos;
          pos = r.received;
          progress(item, Math.round(pos / file.size * 100) + ' %');
          return next();
        });
      }
      return next();
    }).then(function () {
      if (item.already) { var skip = new Error('skip'); skip.skip = true; throw skip; }
      return retry(function () { return api('/admin/api/upload/finish?id=' + id, null); }, file.name);
    }).then(function () {
      progress(item, 'Vorschau …');
      return retry(function () { return api('/admin/api/process?id=' + id, null); }, file.name);
    }).then(function (r) {
      if (r.file.kind === 'video' && !r.file.preview) {
        progress(item, 'Standbild …');
        return poster(file).then(function (blob) {
          return api('/admin/api/poster?id=' + id, blob, true);
        }).catch(function () { return r; });
      }
      return r;
    }).then(function (r) {
      addTile(r.file);
      item.li.className = 'done';
      progress(item, r.file.preview ? 'fertig' : 'fertig, ohne Vorschau');
    }, function (e) {
      if (!e.skip) throw e;
      skipped++;
      item.li.remove();
    });
  }

  // Standbild eines Videos direkt im Browser erzeugen; der Server braucht dafür kein Videoprogramm.
  function poster(file) {
    return new Promise(function (resolve, reject) {
      var v = document.createElement('video'), url = URL.createObjectURL(file);
      var timer = setTimeout(function () { done(new Error('timeout')); }, 15000);
      function done(err, blob) {
        clearTimeout(timer);
        URL.revokeObjectURL(url);
        v.removeAttribute('src');
        if (err) reject(err); else resolve(blob);
      }
      v.muted = true;
      v.playsInline = true;
      v.preload = 'auto';
      v.onerror = function () { done(new Error('nicht lesbar')); };
      v.onloadeddata = function () { v.currentTime = Math.min(1, (v.duration || 2) / 2); };
      v.onseeked = function () {
        try {
          var scale = Math.min(1, 2400 / Math.max(v.videoWidth, v.videoHeight));
          var c = document.createElement('canvas');
          c.width = Math.round(v.videoWidth * scale);
          c.height = Math.round(v.videoHeight * scale);
          if (!c.width || !c.height) throw new Error('leer');
          c.getContext('2d').drawImage(v, 0, 0, c.width, c.height);
          c.toBlob(function (b) { if (b) done(null, b); else done(new Error('leer')); }, 'image/jpeg', 0.85);
        } catch (e) { done(e); }
      };
      v.src = url;
    });
  }

  function progress(item, text) {
    if (text) item.li.lastChild.textContent = text;
    $('qbar').style.width = (totalBytes ? Math.min(100, doneBytes / totalBytes * 100) : 0) + '%';
    var left = queue.filter(function (q) { return !q.finished; }).length;
    $('qstat').textContent = left ? 'noch ' + left + ' Datei' + (left === 1 ? '.' : 'en.') + already() : '';
  }

  function already() {
    return skipped ? ' ' + skipped + (skipped === 1 ? ' Datei war' : ' Dateien waren') + ' schon oben und wurden übersprungen.' : '';
  }

  // Bis zu drei Dateien gleichzeitig.
  function pump() {
    while (running < PARALLEL) {
      var item = queue.filter(function (q) { return !q.started; })[0];
      if (!item) break;
      start(item);
    }
    if (!running && !queue.some(function (q) { return !q.finished; })) {
      $('qtitle').textContent = failed ? 'Fertig, ' + failed + ' Datei(en) fehlgeschlagen' : 'Alle Dateien sind oben';
      $('qstat').textContent = (failed ? 'Dieselben Dateien erneut auswählen, um fortzusetzen.' : '') + already();
      $('qbar').style.width = '100%';
    }
  }
  function start(item) {
    running++;
    item.started = true;
    $('qtitle').textContent = 'Upload läuft';
    uploadOne(item).catch(function (e) {
      failed++;
      item.li.className = 'err';
      item.li.lastChild.textContent = e.message;
    }).then(function () {
      item.finished = true;
      running--;
      progress(item);
      pump();
    });
  }

  // Erst in einem Rutsch fragen, was schon oben ist. Nur der Rest kommt in die Warteschlange.
  function add(files) {
    files = Array.prototype.slice.call(files).filter(function (f) { return f.size > 0; });
    if (!files.length) return;
    $('queue').hidden = false;
    if (!queue.some(function (q) { return !q.finished; })) { totalBytes = 0; doneBytes = 0; failed = 0; skipped = 0; $('qlist').textContent = ''; $('qbar').style.width = '0'; }
    $('qtitle').textContent = 'Prüfe, was schon oben ist …';
    // Am Handy liegt der Fortschritt unter dem Menü: dorthin scrollen, damit man ihn sieht.
    if (window.innerWidth <= 900) $('queue').scrollIntoView({ behavior: 'smooth', block: 'start' });
    api('/admin/api/upload/check', { gallery: FP.gallery, files: files.map(function (f) { return { n: f.name, s: f.size }; }) })
      .then(function (r) { return r.done || []; }, function () { return []; })
      .then(function (done) {
        var have = {};
        done.forEach(function (i) { have[i] = true; });
        var rest = files.filter(function (f, i) { return !have[i]; });
        skipped += files.length - rest.length;
        if (!rest.length) {
          $('qtitle').textContent = 'Alle ' + files.length + ' Dateien sind schon oben';
          $('qstat').textContent = 'Es gab nichts hochzuladen.';
          $('qbar').style.width = '100%';
          return;
        }
        $('qstat').textContent = already();
        enqueue(rest);
      });
  }
  function enqueue(files) {
    files.sort(function (a, b) { return a.name.localeCompare(b.name); }).forEach(function (f) {
      var li = document.createElement('li');
      var a = document.createElement('span'); a.textContent = f.name;
      var b = document.createElement('span'); b.textContent = 'wartet';
      li.appendChild(a); li.appendChild(b);
      $('qlist').appendChild(li);
      totalBytes += f.size;
      queue.push({ file: f, li: li });
    });
    pump();
  }

  pick.addEventListener('change', function () { add(pick.files); pick.value = ''; });
  ['dragenter', 'dragover'].forEach(function (ev) {
    drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); });
  });
  ['dragleave', 'drop'].forEach(function (ev) {
    drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('over'); });
  });
  drop.addEventListener('drop', function (e) { add(e.dataTransfer.files); });
  window.addEventListener('beforeunload', function (e) {
    if (queue.some(function (q) { return !q.finished; })) { e.preventDefault(); e.returnValue = ''; }
  });
  $('copy').addEventListener('click', function () {
    var input = $('link');
    input.select();
    (navigator.clipboard ? navigator.clipboard.writeText(input.value) : Promise.reject()).catch(function () {
      document.execCommand('copy');
    });
    var label = $('copytext') || $('copy');
    label.textContent = 'Kopiert';
    setTimeout(function () { label.textContent = 'Link kopieren'; }, 1500);
  });

  FP.files.forEach(function (f) { list.appendChild(tile(f)); });

  // Dateien, die vollständig oben sind, deren Vorschau aber fehlt (Seite wurde vorher verlassen): jetzt nachholen.
  var stuck = FP.files.filter(function (f) { return f.status === 'processing'; });
  (function finishNext() {
    var f = stuck.shift();
    if (!f) return;
    api('/admin/api/process?id=' + f.id, null).then(function (r) { addTile(r.file); }, function () {}).then(finishNext);
  })();
})();
