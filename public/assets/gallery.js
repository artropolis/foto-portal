(function () {
  'use strict';
  var FP = window.FP, items = FP.items, people = FP.people || [], votes = FP.votes || {}, comments = FP.comments || {};
  var LARGE = FP.large || 'l', THUMB = FP.thumb || 't';
  var $ = function (id) { return document.getElementById(id); };
  var grid = $('grid'), lb = $('lb'), img = $('lb-img'), video = $('lb-video');
  var current = -1, ROW = window.innerWidth < 700 ? 130 : 240;
  var voting = people.length > 0 || !!FP.open, me = null, filter = 'all';

  // ---------- Personen ----------
  var byId = {};
  function setPeople(list) {
    people = list;
    byId = {};
    people.forEach(function (p) { byId[p.id] = p; });
    people.forEach(function (p) {
      var one = p.name.charAt(0).toUpperCase();
      var clash = people.some(function (q) { return q.id !== p.id && q.name.charAt(0).toUpperCase() === one; });
      p.short = clash ? p.name.slice(0, 2) : one;
    });
  }
  setPeople(people);
  var KEY = 'fp-person-' + FP.client;
  var guest = FP.guest || '';
  // Modus der Namensabfrage: feste Namen, freie Eingabe mit Abstimmung, oder nur Name ohne Abstimmung.
  var MODE = FP.open ? 'open' : (people.some(function (p) { return !+p.extra; }) ? 'people' : (people.length ? 'open' : 'guest'));
  function remember(id) { try { if (id) localStorage.setItem(KEY, id); else localStorage.removeItem(KEY); } catch (e) {} }
  if (FP.serverMe && byId[FP.serverMe]) {
    me = FP.serverMe;
  } else if (!guest) {
    try { var saved = parseInt(localStorage.getItem(KEY), 10); if (byId[saved]) { me = saved; post('/who', { person: me, silent: true }); } } catch (e) {}
  }
  function identified() { return !!(me || guest); }
  function myName() { return me ? byId[me].name : guest; }

  function post(path, body) {
    return fetch('/g/' + FP.slug + path, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF': FP.csrf, 'Accept': 'application/json' },
      body: JSON.stringify(body)
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (!r.ok || j.error) throw new Error(j.error || 'Fehler ' + r.status);
        return j;
      });
    });
  }

  // Erklärt oben im Hinweis, was man mit seinem Namen tun kann.
  function showHint() {
    var box = $('vote-hint');
    if (!box) return;
    box.textContent = '';
    var link = document.createElement('button');
    link.className = 'linkbtn';
    link.addEventListener('click', function () { askWho(true); });
    var b = document.createElement('b');
    if (me) {
      b.textContent = 'Du bist als ' + byId[me].name + ' dabei.';
      box.appendChild(b);
      box.appendChild(document.createTextNode(' Mit ♥ markierst du deine Favoriten. Mit ⊘ sperrst du Fotos, auf denen du dir nicht gefällst. Dein Wunsch ist dann für alle sichtbar hinterlegt, und das Foto lässt sich nicht mehr herunterladen. Was vorher schon veröffentlicht wurde, holt das nicht zurück. Beides kannst du jederzeit zurücknehmen. '));
      link.textContent = 'Nicht ' + byId[me].name + '? Namen wechseln';
    } else {
      b.textContent = 'Du schaust als ' + (guest || 'Gast') + ' zu.';
      box.appendChild(b);
      box.appendChild(document.createTextNode(' Favoriten und Sperren setzen nur die Personen, die zu diesem Auftrag gehören. Gehörst du dazu, wähle deinen Namen. '));
      link.textContent = 'Namen wechseln';
    }
    box.appendChild(link);
  }
  function showWho() {
    showHint();
    var who = $('who');
    if (!who) return;
    who.textContent = '';
    if (identified()) {
      var nm = document.createElement('strong');
      nm.textContent = myName() + ' ';
      who.appendChild(nm);
    }
    var b = document.createElement('button');
    b.className = 'linkbtn';
    b.textContent = identified() ? 'wechseln' : 'Namen angeben';
    b.addEventListener('click', function () { askWho(true); });
    who.appendChild(b);
  }
  function done() {
    $('whois').hidden = true;
    $('whois-name').value = '';
    showWho();
    paintAll();
  }
  // Namensabfrage. Ohne Namen geht es nicht weiter; schließen lässt sie sich nur, wenn schon ein Name feststeht.
  function askWho(changing) {
    var list = $('whois-list'), form = $('whois-open'), other = $('whois-other'), note = $('whois-note');
    list.textContent = '';
    if (MODE === 'people') {
      people.forEach(function (p) {
        if (+p.extra && p.id !== me) return;
        var b = document.createElement('button');
        b.className = 'btn' + (p.id === me ? ' primary' : '');
        b.textContent = p.name;
        b.addEventListener('click', function () {
          me = p.id; guest = ''; remember(me);
          post('/who', { person: me }).catch(function () {});
          done();
        });
        list.appendChild(b);
      });
      other.hidden = false;
      form.hidden = true;
      note.textContent = 'Wähle deinen Namen. Steht er nicht dabei, trag ihn unter „Jemand anderes“ selbst ein. Danach kannst du Favoriten markieren, Fotos sperren und herunterladen.';
    } else {
      other.hidden = true;
      form.hidden = false;
      note.textContent = MODE === 'open'
        ? 'Mit deinem Namen kannst du Favoriten markieren und Fotos sperren.'
        : 'Bitte gib deinen Namen an, bevor du dir die Fotos ansiehst und herunterlädst.';
      $('whois-name').value = guest || '';
    }
    $('whois-cancel').hidden = !(changing && identified());
    $('whois').hidden = false;
    if (!form.hidden && window.innerWidth > 700) $('whois-name').focus();
  }
  $('whois-other').addEventListener('click', function () {
    $('whois-other').hidden = true;
    $('whois-open').hidden = false;
    $('whois-name').value = guest || '';
    $('whois-name').focus();
  });
  $('whois-cancel').addEventListener('click', function () { $('whois').hidden = true; });
  $('whois-open').addEventListener('submit', function (e) {
    e.preventDefault();
    var name = $('whois-name').value.trim().replace(/\s+/g, ' ');
    if (name.length < 2) { $('whois-name').focus(); return; }
    var btn = this.querySelector('button');
    btn.disabled = true;
    if (MODE === 'open' || MODE === 'people') {
      post('/join', { name: name }).then(function (j) {
        if (!byId[j.person.id]) setPeople(people.concat([{ id: j.person.id, name: j.person.name, extra: MODE === 'people' ? 1 : 0 }]));
        me = j.person.id; guest = ''; remember(me);
        done();
      }).catch(function (err) { alert(err.message || 'Der Name konnte nicht gespeichert werden.'); })
        .then(function () { btn.disabled = false; });
    } else {
      post('/guest', { name: name }).then(function (j) {
        guest = j.name; me = null; remember(null);
        done();
      }).catch(function (err) { alert(err.message || 'Der Name konnte nicht gespeichert werden.'); })
        .then(function () { btn.disabled = false; });
    }
  });

  // ---------- Stimmen ----------
  function myMark(it) {
    var v = votes[it.t] || [];
    for (var k = 0; k < v.length; k++) { if (v[k][0] === me) return v[k][1]; }
    return null;
  }
  function has(it, mark, person) {
    return (votes[it.t] || []).some(function (v) { return v[1] === mark && (!person || v[0] === person); });
  }
  function names(it, mark) {
    return (votes[it.t] || []).filter(function (v) { return v[1] === mark && byId[v[0]]; })
      .map(function (v) { return byId[v[0]].name; });
  }
  function paint(i) {
    if (!voting) return;
    var it = items[i], a = grid.children[i], box = a.querySelector('.marks'), mine = myMark(it);
    box.textContent = '';
    var list = (votes[it.t] || []).filter(function (v) { return byId[v[0]]; });
    if (list.length > 4) {
      // Viele Abstimmende: Zähler statt einzelner Kürzel.
      ['fav', 'block'].forEach(function (mark) {
        var n = list.filter(function (v) { return v[1] === mark; }).length;
        if (!n) return;
        var c = document.createElement('b');
        c.className = mark + ' count';
        c.textContent = (mark === 'fav' ? '♥ ' : '⊘ ') + n;
        c.title = names(it, mark).join(', ');
        box.appendChild(c);
      });
      list = [];
    }
    list.forEach(function (v) {
      if (!byId[v[0]]) return;
      var c = document.createElement('b');
      c.className = v[1];
      c.textContent = byId[v[0]].short;
      c.title = byId[v[0]].name + ': ' + (v[1] === 'fav' ? 'Favorit' : 'gesperrt');
      box.appendChild(c);
    });
    var nc = (comments[it.t] || []).length;
    if (nc) {
      var cb = document.createElement('b');
      cb.className = 'cmt';
      cb.textContent = '✎ ' + nc;
      cb.title = nc + (nc === 1 ? ' Kommentar' : ' Kommentare');
      box.appendChild(cb);
    }
    var by = names(it, 'block');
    a.classList.toggle('blocked', by.length > 0);
    a.dataset.by = byText(by);
    a.classList.toggle('locked', locked(it));
    if (locked(it) && picked[i]) { delete picked[i]; }
    a.querySelector('.vfav').classList.toggle('on', mine === 'fav');
    a.querySelector('.vblock').classList.toggle('on', mine === 'block');
    if (i === current) paintLightbox();
  }
  function byText(by) {
    if (!by.length) return '';
    return 'Gesperrt von ' + (by.length > 2 ? by.length + ' Personen' : by.join(' und '));
  }
  // Gesperrte Fotos lassen sich nur vom Fotografen selbst herunterladen.
  function locked(it) { return voting && !FP.admin && has(it, 'block'); }
  function paintAll() {
    items.forEach(function (_, i) { paint(i); });
    applyFilter();
    refresh();
    if (current >= 0) downloadButtons(items[current]);
  }
  function paintLightbox() {
    if (!voting || current < 0) return;
    var it = items[current], mine = myMark(it);
    $('lb-fav').classList.toggle('on', mine === 'fav');
    $('lb-block').classList.toggle('on', mine === 'block');
    var fav = names(it, 'fav'), bl = names(it, 'block'), parts = [];
    if (fav.length) parts.push('♥ ' + fav.join(', '));
    if (bl.length) parts.push('Gesperrt von ' + bl.join(', ') + (FP.admin ? '' : ', Download nicht möglich'));
    $('lb-votes').textContent = parts.join('     ');
    var stage = lb.querySelector('.lb-stage');
    stage.classList.toggle('blocked', bl.length > 0);
    stage.dataset.by = byText(bl);
    downloadButtons(it);
    var n = (comments[it.t] || []).length;
    $('lb-cmt').textContent = n ? 'Kommentare (' + n + ')' : 'Kommentieren';
    $('lb-cmt').classList.toggle('has', n > 0);
    if (!$('lb-panel').hidden) paintComments();
  }
  function paintComments() {
    var it = items[current], ul = $('lb-cmts');
    ul.textContent = '';
    (comments[it.t] || []).forEach(function (c) {
      var li = document.createElement('li'), who = document.createElement('b'), when = document.createElement('span');
      who.textContent = byId[c[1]] ? byId[c[1]].name : 'Unbekannt';
      var d = new Date(c[3] * 1000);
      when.textContent = ', ' + d.toLocaleDateString('de-AT', { day: '2-digit', month: '2-digit' }) + ' ' + d.toLocaleTimeString('de-AT', { hour: '2-digit', minute: '2-digit' });
      when.className = 'muted';
      var p = document.createElement('p');
      p.textContent = c[2];
      li.appendChild(who); li.appendChild(when); li.appendChild(p);
      ul.appendChild(li);
    });
    if (!ul.children.length) {
      var e = document.createElement('li');
      e.className = 'muted';
      e.textContent = 'Noch keine Kommentare zu diesem Bild.';
      ul.appendChild(e);
    }
    ul.scrollTop = ul.scrollHeight;
  }
  function sendComment(e) {
    e.preventDefault();
    if (!me) { askWho(true); return; }
    var it = items[current], idx = current, box = $('lb-cmttext'), body = box.value.trim();
    if (!body) return;
    box.disabled = true;
    fetch('/g/' + FP.slug + '/comment', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF': FP.csrf, 'Accept': 'application/json' },
      body: JSON.stringify({ token: it.t, person: me, body: body })
    }).then(function (r) {
      if (!r.ok) throw new Error();
      return r.json();
    }).then(function (j) {
      comments[it.t] = j.comments[it.t] || [];
      box.value = '';
      paint(idx);
    }).catch(function () {
      alert('Der Kommentar konnte nicht gespeichert werden. Bitte erneut versuchen.');
    }).then(function () { box.disabled = false; });
  }
  function vote(i, mark) {
    if (!me) { askWho(true); return; }
    var it = items[i], next = myMark(it) === mark ? null : mark;
    // Sofort anzeigen, bei Fehler zurücknehmen.
    var before = (votes[it.t] || []).slice();
    votes[it.t] = before.filter(function (v) { return v[0] !== me; });
    if (next) votes[it.t].push([me, next]);
    paint(i);
    fetch('/g/' + FP.slug + '/vote', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF': FP.csrf, 'Accept': 'application/json' },
      body: JSON.stringify({ token: it.t, person: me, mark: next })
    }).then(function (r) {
      if (!r.ok) throw new Error();
      return r.json();
    }).then(function (j) {
      votes[it.t] = j.votes[it.t] || [];
      paint(i);
    }).catch(function () {
      votes[it.t] = before;
      paint(i);
      alert('Die Markierung konnte nicht gespeichert werden. Bitte Seite neu laden und erneut versuchen.');
    });
  }
  function poll() {
    if (document.hidden) return;
    fetch('/g/' + FP.slug + '/votes', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) {
        if (!j) return;
        votes = Array.isArray(j.votes) ? {} : j.votes;
        comments = Array.isArray(j.comments) || !j.comments ? {} : j.comments;
        if (j.people && j.people.length !== people.length) setPeople(j.people);
        paintAll();
      })
      .catch(function () {});
  }

  // ---------- Filter ----------
  function visible(i) {
    var it = items[i];
    if (filter === 'mine') return !!me && has(it, 'fav', me);
    if (filter === 'fav') return has(it, 'fav');
    if (filter === 'block') return has(it, 'block');
    if (filter === 'cmt') return (comments[it.t] || []).length > 0;
    return true;
  }
  function applyFilter() {
    items.forEach(function (_, i) { grid.children[i].style.display = visible(i) ? '' : 'none'; });
  }
  if (voting && $('filters')) {
    $('filters').addEventListener('click', function (e) {
      var f = e.target.dataset.f;
      if (!f) return;
      if (f === 'mine' && !me) { askWho(true); return; }
      filter = f;
      [].forEach.call(this.children, function (b) { b.classList.toggle('on', b.dataset.f === f); });
      applyFilter();
    });
  }

  // ---------- Raster ----------
  function mini(cls, label, sign, i, mark) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'vbtn ' + cls;
    b.textContent = sign;
    b.setAttribute('aria-label', label);
    b.title = label;
    b.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); vote(i, mark); });
    return b;
  }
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
      im.src = '/f/' + it.t + '/' + THUMB;
      a.appendChild(im);
    } else {
      var ph = document.createElement('span');
      ph.className = 'ph';
      ph.textContent = it.n + ', ' + it.s;
      a.appendChild(ph);
    }
    if (it.k === 'video') {
      var play = document.createElement('span');
      play.className = 'play';
      play.textContent = '▶';
      a.appendChild(play);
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
    if (voting) {
      var marks = document.createElement('span');
      marks.className = 'marks';
      a.appendChild(marks);
      var vb = document.createElement('span');
      vb.className = 'vbtns';
      vb.appendChild(mini('vfav', 'Favorit', '♥', i, 'fav'));
      vb.appendChild(mini('vblock', 'Sperren', '⊘', i, 'block'));
      a.appendChild(vb);
    }
    a.addEventListener('click', function (e) { e.preventDefault(); open(i); });
    grid.appendChild(a);
  });

  // ---------- Auswahl für den Sammeldownload (wird nirgends gespeichert) ----------
  var picked = {};
  function fmt(bytes) {
    var u = ['B', 'KB', 'MB', 'GB'], i = 0;
    while (bytes >= 1024 && i < 3) { bytes /= 1024; i++; }
    return (i > 1 ? bytes.toFixed(1) : Math.round(bytes)).toString().replace('.', ',') + ' ' + u[i];
  }
  function refresh() {
    if (!FP.download || !$('dl-all')) return;
    var n = 0, bytes = 0, all = 0, raw = $('dl-raw').checked;
    var avail = 0;
    items.forEach(function (it, i) {
      var size = it.b + (raw && it.r ? it.r.b : 0);
      if (!locked(it)) { all += size; avail++; }
      if (picked[i]) { n++; bytes += size; }
      grid.children[i].classList.toggle('sel', !!picked[i]);
    });
    grid.classList.toggle('picking', n > 0);
    $('dl-all').textContent = (avail === 1 ? '1 Bild herunterladen' : (avail === items.length ? 'Alle ' : '') + avail + ' Bilder herunterladen') + '\n' + fmt(all) + ' als ZIP'
      + (avail < items.length ? ', ohne ' + (items.length - avail) + ' gesperrte' : '');
    $('dl-all').disabled = !avail;
    $('dl-all').className = n ? 'btn' : 'btn primary';
    $('dl-sel').hidden = $('dl-clear').hidden = !n;
    $('dl-sel').className = 'btn primary';
    $('dl-sel').textContent = 'Auswahl herunterladen\n' + n + (n === 1 ? ' Bild, ' : ' Bilder, ') + fmt(bytes);
    $('dl-info').textContent = n ? n + ' von ' + items.length + ' ausgewählt'
      : 'Haken auf den Bildern setzen, um nur eine Auswahl zu laden';
    if (current >= 0) {
      $('lb-pick').classList.toggle('on', !!picked[current]);
      $('lb-pick').textContent = picked[current] ? '✓ Ausgewählt' : 'Auswählen';
    }
  }
  function toggle(i) {
    if (locked(items[i])) return;
    if (picked[i]) delete picked[i]; else picked[i] = true;
    refresh();
  }
  function zip(tokens) {
    if (!identified()) { askWho(false); return; }
    $('zipraw').value = $('dl-raw').checked ? '1' : '';
    $('ziptokens').value = tokens.join(',');
    $('zipform').submit();
  }
  if (FP.download && $('dl-all')) {
    $('dl-all').addEventListener('click', function () { zip([]); });
    $('dl-sel').addEventListener('click', function () {
      zip(Object.keys(picked).map(function (i) { return items[i].t; }));
    });
    $('dl-clear').addEventListener('click', function () { picked = {}; refresh(); });
    $('dl-rawbox').hidden = !items.some(function (it) { return !!it.r; });
    $('dl-raw').addEventListener('change', refresh);
    $('lb-pick').addEventListener('click', function () { toggle(current); });
  }

  // ---------- Großansicht ----------
  var canShare = !!(navigator.canShare && window.File &&
    navigator.canShare({ files: [new File([''], 'a.jpg', { type: 'image/jpeg' })] }) &&
    window.matchMedia('(pointer: coarse)').matches);
  var readyBlob = null;

  function step(dir) {
    var i = current + dir;
    while (i >= 0 && i < items.length && !visible(i)) i += dir;
    open(i);
  }
  function open(i) {
    if (i < 0 || i >= items.length) return;
    current = i;
    var it = items[i];
    readyBlob = null;
    $('lb-name').textContent = it.n + '     ' + (i + 1) + ' von ' + items.length;
    $('lb-note').textContent = it.w ? '' : 'Für diese Datei gibt es keine Vorschau (' + it.s + ').';
    stopVideo();
    if (it.k === 'video') {
      img.hidden = true;
      img.removeAttribute('src');
      video.hidden = false;
      if (it.w) video.poster = '/f/' + it.t + '/' + LARGE; else video.removeAttribute('poster');
      video.src = '/f/' + it.t + '/v';
      $('lb-note').textContent = '';
    } else if (it.w) {
      img.hidden = false;
      showLarge(it);
    } else { img.hidden = true; img.removeAttribute('src'); }
    var save = $('lb-save');
    save.textContent = 'Auf dem Handy sichern';
    save.disabled = false;
    downloadButtons(it);
    $('lb-fav').hidden = $('lb-block').hidden = $('lb-cmt').hidden = !voting;
    refresh();
    paintLightbox();
    lb.hidden = false;
    document.body.style.overflow = 'hidden';
    history.replaceState(null, '', '#' + (i + 1));
    // Nachbarn vorladen, damit schnelles Wischen ohne Wartezeit geht.
    [1, 2, -1].forEach(function (d) {
      var j = i + d;
      while (j >= 0 && j < items.length && !visible(j)) j += d > 0 ? 1 : -1;
      preload(items[j]);
    });
  }
  function stopVideo() {
    if (!video.hidden) { video.pause(); video.removeAttribute('src'); video.load(); }
    video.hidden = true;
  }
  video.addEventListener('error', function () {
    if (!video.hidden && video.getAttribute('src')) {
      $('lb-note').textContent = 'Dieses Video kann der Browser nicht abspielen' + (FP.download ? '. Bitte über „Download“ laden.' : '.');
    }
  });
  // Großes Bild laden; bis es da ist, steht sofort die schon geladene Kachel im Bild.
  var loaded = {}, pending = {};
  function preload(it) {
    if (!it || !it.w || it.k === 'video' || loaded[it.t] || pending[it.t]) return;
    var p = new Image();
    pending[it.t] = p;
    p.onload = function () { loaded[it.t] = true; delete pending[it.t]; if (items[current] === it) img.src = p.src; };
    p.onerror = function () { delete pending[it.t]; };
    p.src = '/f/' + it.t + '/' + LARGE;
  }
  function showLarge(it) {
    var url = '/f/' + it.t + '/' + LARGE;
    img.style.transition = 'none';
    img.style.transform = '';
    if (loaded[it.t]) { img.src = url; return; }
    img.src = '/f/' + it.t + '/' + THUMB;
    img.style.width = '100%';
    img.style.height = '100%';
    preload(it);
  }
  img.addEventListener('load', function () {
    if (img.src.slice(-LARGE.length - 1) === '/' + LARGE) { img.style.width = ''; img.style.height = ''; }
  });
  // Download-Knöpfe der Großansicht; bei gesperrten Fotos verschwinden sie für alle außer dem Fotografen.
  function downloadButtons(it) {
    var ok = FP.download && !locked(it);
    var dl = $('lb-dl'), rawBtn = $('lb-raw');
    dl.hidden = !ok;
    dl.href = '/f/' + it.t + '/orig';
    dl.textContent = it.k === 'raw' ? 'RAW laden' : 'Download';
    rawBtn.hidden = !(ok && it.r);
    if (it.r) { rawBtn.href = '/f/' + it.r.t + '/orig'; rawBtn.textContent = 'RAW (' + it.r.s + ')'; }
    $('lb-save').hidden = !(ok && canShare && it.w && it.k !== 'video');
    $('lb-pick').hidden = !(ok && $('dl-all'));
    lb.classList.toggle('locked', locked(it));
  }
  function close() {
    stopVideo();
    $('lb-panel').hidden = true;
    current = -1;
    lb.hidden = true;
    img.removeAttribute('src');
    document.body.style.overflow = '';
    history.replaceState(null, '', location.pathname);
  }
  if (voting) {
    $('lb-fav').addEventListener('click', function () { vote(current, 'fav'); });
    $('lb-block').addEventListener('click', function () { vote(current, 'block'); });
    $('lb-cmt').addEventListener('click', function () {
      var panel = $('lb-panel');
      panel.hidden = !panel.hidden;
      if (!panel.hidden) { paintComments(); if (me && window.innerWidth > 700) $('lb-cmttext').focus(); }
    });
    $('lb-panel-close').addEventListener('click', function () { $('lb-panel').hidden = true; });
    $('lb-cmtform').addEventListener('submit', sendComment);
    $('lb-cmttext').addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && (e.metaKey || e.ctrlKey)) sendComment(e);
    });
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
  $('lb-prev').addEventListener('click', function () { step(-1); });
  $('lb-next').addEventListener('click', function () { step(1); });
  document.addEventListener('keydown', function (e) {
    if (lb.hidden) return;
    if (e.target.tagName === 'TEXTAREA' || e.target.tagName === 'INPUT') {
      if (e.key === 'Escape') e.target.blur();
      return;
    }
    if (e.key === 'Escape') { if (!$('lb-panel').hidden) { $('lb-panel').hidden = true; return; } close(); }
    if (e.key === 'Escape') return;
    if (e.key === 'ArrowLeft') step(-1);
    if (e.key === 'ArrowRight') step(1);
    if (voting && (e.key === 'f' || e.key === 'F')) vote(current, 'fav');
    if (voting && (e.key === 'x' || e.key === 'X')) vote(current, 'block');
  });
  // Wischen: Das Bild folgt dem Finger und gleitet beim Loslassen weiter oder zurück.
  var sx = null, sy = null, st = 0, dragging = false, stage = lb.querySelector('.lb-stage');
  function inPanel(e) { return e.target.closest && e.target.closest('.lb-panel, .lb-top, video'); }
  lb.addEventListener('touchstart', function (e) {
    if (e.touches.length !== 1 || inPanel(e)) { sx = null; return; }
    sx = e.touches[0].clientX; sy = e.touches[0].clientY; st = Date.now(); dragging = false;
    img.style.transition = 'none';
  }, { passive: true });
  lb.addEventListener('touchmove', function (e) {
    if (sx === null || e.touches.length !== 1) { sx = null; img.style.transform = ''; return; }
    var dx = e.touches[0].clientX - sx, dy = e.touches[0].clientY - sy;
    if (!dragging && Math.abs(dx) > 8 && Math.abs(dx) > Math.abs(dy)) dragging = true;
    if (dragging) img.style.transform = 'translateX(' + dx + 'px)';
  }, { passive: true });
  lb.addEventListener('touchend', function (e) {
    if (sx === null) return;
    var dx = e.changedTouches[0].clientX - sx, dy = e.changedTouches[0].clientY - sy;
    var fast = Date.now() - st < 250;
    sx = null;
    if (dragging && (Math.abs(dx) > 70 || (fast && Math.abs(dx) > 25))) {
      var dir = dx < 0 ? 1 : -1, target = current + dir;
      while (target >= 0 && target < items.length && !visible(target)) target += dir;
      if (target < 0 || target >= items.length) { snap(); return; }
      img.style.transition = 'transform .12s ease-out';
      img.style.transform = 'translateX(' + (dir > 0 ? -1 : 1) * stage.clientWidth + 'px)';
      setTimeout(function () { open(target); }, 110);
    } else if (!dragging && dy > 90 && Math.abs(dy) > Math.abs(dx) * 1.5) {
      close();
    } else {
      snap();
    }
  }, { passive: true });
  function snap() {
    img.style.transition = 'transform .15s ease-out';
    img.style.transform = '';
  }
  if (!FP.download) {
    document.addEventListener('contextmenu', function (e) { if (e.target.tagName === 'IMG') e.preventDefault(); });
  }

  if (window.innerWidth <= 900 && $('sidenav')) $('sidenav').removeAttribute('open');
  refresh();
  showWho();
  if (voting) {
    paintAll();
    setInterval(poll, 20000);
  }
  if (!identified() && items.length) askWho(false);
  var start = parseInt(location.hash.slice(1), 10);
  if (start) open(start - 1);
})();
