/* Sito della memoria: interfaccia. I dati arrivano da index.php (elenco di ARCHIVIO letto dal Drive). */
(function () {
  'use strict';
  var D = JSON.parse(document.getElementById('data').textContent);
  var T = D.tree, DEMO = !!T.demo, FLOORS = T.floors;
  var ITEMS = [];
  FLOORS.forEach(function (f) { f.classes.forEach(function (c) { c.items.forEach(function (it) { ITEMS.push(it); }); }); });

  var KINDS = { img: ['Immagine', 'Immagini'], pdf: ['Documento', 'Documenti'], video: ['Video', 'Video'], audio: ['Audio', 'Audio'], html: ['Pagina web', 'Pagine web'], other: ['Altro file', 'Altro'] };
  var KIND_ORDER = ['img', 'pdf', 'video', 'audio', 'html', 'other'];
  var app = document.getElementById('app');
  var S = { f: 'all', room: '', wy: 0, wt: 'all', q: '', limit: 60, list: [] };

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function hash(s) { var h = 7; s = String(s); for (var i = 0; i < s.length; i++) h = (h * 31 + s.charCodeAt(i)) | 0; return Math.abs(h); }
  function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }
  function floorOf(n) { return FLOORS.filter(function (f) { return f.n === n; })[0]; }
  function classHref(n, name) { return '#/classe/' + n + '/' + encodeURIComponent(name); }
  function fileUrl(it, extra) { return 'file.php?id=' + encodeURIComponent(it.id) + (extra || ''); }
  function ext(name) { var m = /\.([a-z0-9]{2,5})$/i.exec(name || ''); return m ? m[1].toUpperCase() : 'FILE'; }
  function fmtDate(iso) { var d = new Date(iso); return isNaN(d) ? '' : d.toLocaleDateString('it-IT', { day: 'numeric', month: 'long', year: 'numeric' }); }
  function fmtSize(b) { if (!b) return ''; if (b < 1048576) return Math.max(1, Math.round(b / 1024)) + ' KB'; return (b / 1048576).toFixed(b < 10485760 ? 1 : 0).replace('.', ',') + ' MB'; }
  function count(list, k) { return list.filter(function (i) { return i.kind === k; }).length; }

  /* ---------- anteprime ---------- */
  function placeholder(it) {
    var h = hash(it.id), ar = { img: ['3/4', '4/5', '1/1', '4/3'][h % 4], pdf: '4/5', video: '16/9', audio: '2/1', html: '4/3', other: '4/3' }[it.kind];
    var st = 'style="--h:' + (h % 360) + ';--ar:' + ar + '"';
    switch (it.kind) {
      case 'img': return '<div class="th th-img" ' + st + '><div class="poster"><i></i><i></i><i></i></div></div>';
      case 'pdf': return '<div class="th th-pdf" ' + st + '><div class="sheet"><b></b></div><em class="pdf">PDF</em></div>';
      case 'video': return '<div class="th th-video" ' + st + '><span class="play"></span></div>';
      case 'audio':
        var bars = '', x = h;
        for (var i = 0; i < 30; i++) { x = (x * 1103515245 + 12345) & 0x7fffffff; bars += '<span style="height:' + (20 + x % 80) + '%"></span>'; }
        return '<div class="th th-audio" ' + st + '><div class="wave">' + bars + '</div></div>';
      case 'html': return '<div class="th th-html" ' + st + '><div class="win"><i></i><b></b><b></b><b></b></div><em>WEB</em></div>';
      default: return '<div class="th th-other" ' + st + '><span class="fileic">' + esc(ext(it.name)) + '</span></div>';
    }
  }
  function thumb(it) {
    if (DEMO || it.kind === 'audio' || (!it.thumb && it.kind !== 'img')) return placeholder(it);
    var ov = it.kind === 'video' ? '<span class="ov"><span class="play"></span></span>' : it.kind === 'pdf' ? '<em class="pdf">PDF</em>' : '';
    return '<div class="th real' + (it.kind === 'video' ? ' vid' : '') + '" data-id="' + esc(it.id) + '"><img loading="lazy" alt="" src="thumb.php?id=' + encodeURIComponent(it.id) + '">' + ov + '</div>';
  }
  // Se Google non ha un'anteprima: per le foto piccole si usa il file, altrimenti il disegno segnaposto.
  document.addEventListener('error', function (e) {
    var img = e.target, box = img && img.tagName === 'IMG' && img.parentNode;
    if (!box || !box.classList || !box.classList.contains('real')) return;
    var it = byId(box.getAttribute('data-id'));
    if (!it) return;
    if (it.kind === 'img' && !img.dataset.tried && it.size < 8 * 1048576) { img.dataset.tried = '1'; img.src = fileUrl(it); return; }
    box.outerHTML = placeholder(it);
  }, true);
  function byId(id) { for (var i = 0; i < ITEMS.length; i++) if (ITEMS[i].id === id) return ITEMS[i]; return null; }

  function tile(it, showClass) {
    return '<button class="tile" data-open="' + esc(it.id) + '">' + thumb(it) + '<div class="meta">'
      + (showClass ? '<span class="tag">' + esc(it.c) + '</span>' : '')
      + '<span class="badge">' + KINDS[it.kind][0] + '</span><b>' + esc(it.title) + '</b>'
      + (it.sub ? '<span class="sub">' + esc(it.sub) + '</span>' : '') + '</div></button>';
  }
  function chips(key, cur, opts) {
    return '<div class="chips">' + opts.map(function (o) {
      return '<button class="chip' + (String(cur) === String(o[0]) ? ' on' : '') + '" data-key="' + key + '" data-val="' + esc(o[0]) + '">' + esc(o[1]) + '</button>';
    }).join('') + '</div>';
  }
  function kindOpts(list) {
    return [['all', 'Tutto']].concat(KIND_ORDER.filter(function (k) { return count(list, k); }).map(function (k) { return [k, KINDS[k][1]]; }));
  }

  /* ---------- viste ---------- */
  function home() {
    var nClasses = FLOORS.reduce(function (s, f) { return s + f.classes.length; }, 0);
    var floors = FLOORS.slice().reverse().map(function (f) {
      var wins = f.classes.length
        ? f.classes.map(function (c) { return '<i class="lit"><span>' + esc(c.name) + '</span></i>'; }).join('')
        : '<i></i><i></i><i></i><i></i>';
      var inner = '<span class="plaque">' + f.n + '° piano<small>' + esc(f.label) + '</small></span><span class="windows">' + wins + '</span>';
      return f.classes.length
        ? '<a class="floor" href="#/piano/' + f.n + '" aria-label="' + f.n + '° piano, ' + esc(f.label) + ', ' + plural(f.classes.length, 'classe', 'classi') + '">' + inner + '</a>'
        : '<div class="floor empty" title="Ancora nessuna classe">' + inner + '</div>';
    }).join('');
    return '<section class="hero fade"><div>'
      + '<p class="kicker">Il materiale delle classi</p><h1>Una scuola che ricorda</h1>'
      + '<p class="lead">Ogni piano è un anno, ogni porta una classe. Entra e trova lettere, manifesti, video e voci che studenti e studentesse hanno preparato per il 6 dicembre.</p>'
      + '<div class="stats"><div><b>' + FLOORS.length + '</b>piani</div><div><b>' + nClasses + '</b>classi</div><div><b>' + ITEMS.length + '</b>materiali</div></div>'
      + '<p><a href="#/ingresso">Il 6 dicembre 1990: la storia →</a></p></div>'
      + '<div class="scene"><span class="hint">Scegli un piano</span><div class="building"><div class="roof"></div>' + floors
      + '<a class="groundfl" href="#/ingresso"><span class="entrance"></span><span class="lbl">Ingresso<small>La memoria</small></span></a></div>'
      + '<div class="street"></div></div></section>';
  }

  function corridor(n) {
    var f = floorOf(n);
    if (!f) return notFound();
    var doors = f.classes.map(function (c) {
      return '<a class="door" href="' + classHref(n, c.name) + '" aria-label="Classe ' + esc(c.name) + '"><span class="sign">' + esc(c.name) + '</span>'
        + '<span class="frame"><span class="inside" data-n="' + plural(c.items.length, 'materiale', 'materiali') + '"></span>'
        + '<span class="leaf"><span class="pane"></span><span class="knob"></span></span></span></a>';
    }).join('') || '<p class="nodoors">Nessuna classe ha ancora caricato materiale su questo piano.</p>';
    return '<section class="fade"><nav class="crumbs"><a href="#/">La scuola</a>›<span>' + n + '° piano</span></nav>'
      + '<div class="corr-head"><div><p class="kicker">' + esc(f.label) + '</p><h2>' + n + '° piano</h2><p class="muted" style="margin:0">Apri una porta per entrare in classe.</p></div>'
      + '<div class="stairs"><a class="btn' + (n <= 1 ? ' off' : '') + '" href="#/piano/' + (n - 1) + '">↓ ' + (n - 1) + '° piano</a>'
      + '<a class="btn' + (n >= FLOORS.length ? ' off' : '') + '" href="#/piano/' + (n + 1) + '">↑ ' + (n + 1) + '° piano</a></div></div>'
      + '<div class="corridor"><div class="wall">' + doors + '</div><div class="terrazzo"></div></div></section>';
  }

  function room(n, name) {
    var f = floorOf(n), c = f && f.classes.filter(function (x) { return x.name === name; })[0];
    if (!c) return notFound();
    var key = n + '/' + name;
    if (S.room !== key) { S.room = key; S.f = 'all'; }
    var all = c.items, list = S.f === 'all' ? all : all.filter(function (i) { return i.kind === S.f; });
    S.list = list;
    var idx = f.classes.indexOf(c), prev = f.classes[idx - 1], next = f.classes[idx + 1];
    var counts = KIND_ORDER.filter(function (k) { return count(all, k); }).map(function (k) { return '<div><b>' + count(all, k) + '</b>' + KINDS[k][1].toLowerCase() + '</div>'; }).join('');
    return '<section class="fade"><nav class="crumbs"><a href="#/">La scuola</a>›<a href="#/piano/' + n + '">' + n + '° piano</a>›<span>' + esc(name) + '</span></nav>'
      + '<div class="room-head"><div><p class="kicker">' + n + '° piano · ' + esc(f.label) + '</p><h2>Classe ' + esc(name) + '</h2>'
      + (c.intro ? '<p class="intro muted">' + esc(c.intro) + '</p>' : '') + '</div><div class="counts">' + counts + '</div></div>'
      + (all.length ? chips('f', S.f, kindOpts(all)) : '')
      + '<div class="grid">' + (list.map(function (i) { return tile(i, false); }).join('') || '<p class="empty">Questa classe non ha ancora caricato materiale.</p>') + '</div>'
      + '<div class="room-nav">' + (prev ? '<a class="btn" href="' + classHref(n, prev.name) + '">← ' + esc(prev.name) + '</a>' : '<span></span>')
      + (next ? '<a class="btn" href="' + classHref(n, next.name) + '">' + esc(next.name) + ' →</a>' : '<span></span>') + '</div></section>';
  }

  function memoria() {
    var body = T.entrance
      ? '<div class="text">' + esc(T.entrance) + '</div>'
      : '<div class="ph">' + (D.user.admin
        ? 'Qui comparirà il testo dell\'ingresso. Per scriverlo, crea nel Drive, dentro la cartella ARCHIVIO, un Documento Google chiamato <b>INGRESSO</b>: il sito lo mostrerà qui e si aggiornerà da solo quando lo modificate.'
        : 'Il testo di presentazione sarà pubblicato a breve.') + '</div>';
    return '<section class="memoria fade"><nav class="crumbs"><a href="#/">La scuola</a>›<span>Ingresso</span></nav>'
      + '<p class="kicker">Ingresso</p><h1>6 dicembre 1990</h1>' + body + '<p><a class="btn" href="#/">Sali ai piani →</a></p></section>';
  }

  function wallList() {
    var q = S.q.trim().toLowerCase();
    return ITEMS.filter(function (i) {
      return (!S.wy || i.y === S.wy) && (S.wt === 'all' || i.kind === S.wt)
        && (!q || (i.c + ' ' + i.title + ' ' + i.sub).toLowerCase().indexOf(q) !== -1);
    }).sort(function (a, b) { return a.modified < b.modified ? 1 : a.modified > b.modified ? -1 : 0; });
  }
  function masonry() {
    var list = wallList();
    S.list = list;
    if (!list.length) return '<p class="empty">Nessun materiale con questi filtri.</p>';
    var shown = list.slice(0, S.limit);
    return '<div class="masonry">' + shown.map(function (i) { return tile(i, true); }).join('') + '</div>'
      + (list.length > shown.length ? '<p class="more"><button class="btn" data-more>Mostra altri (' + (list.length - shown.length) + ')</button></p>' : '');
  }
  function wall() {
    var years = [[0, 'Tutti']].concat(FLOORS.filter(function (f) { return f.classes.some(function (c) { return c.items.length; }); }).map(function (f) { return [f.n, f.n + '°']; }));
    return '<section class="fade"><div class="wall-head"><div><p class="kicker">Tutto il materiale</p><h1>Il muro della memoria</h1></div>'
      + '<p class="muted" style="margin:0">Tutti i lavori delle classi in un\'unica parete, dal più recente. Filtra per anno o tipo, oppure cerca una classe (es. 3B) o un titolo.</p></div>'
      + '<div class="filters"><span class="grp"><span class="lab">Anno</span>' + chips('wy', S.wy, years) + '</span>'
      + '<span class="grp"><span class="lab">Tipo</span>' + chips('wt', S.wt, kindOpts(ITEMS)) + '</span>'
      + '<input class="search" type="search" placeholder="Cerca classe o titolo" value="' + esc(S.q) + '" aria-label="Cerca"></div>'
      + '<div id="mas">' + masonry() + '</div></section>';
  }
  function notFound() {
    return '<section class="fade"><h2>Qui non c\'è niente</h2><p class="muted">Forse la cartella è stata rinominata nel Drive.</p><p><a class="btn" href="#/">Torna alla scuola</a></p></section>';
  }

  /* ---------- navigazione ---------- */
  function route(keepScroll) {
    var p = location.hash.replace(/^#\/?/, '').split('/').map(function (s) { try { return decodeURIComponent(s); } catch (e) { return s; } });
    var tab = 'school', html;
    if (p[0] === 'piano') html = corridor(+p[1]);
    else if (p[0] === 'classe') html = room(+p[1], p.slice(2).join('/'));
    else if (p[0] === 'ingresso') html = memoria();
    else if (p[0] === 'tutto') { html = wall(); tab = 'all'; }
    else html = home();
    app.innerHTML = html;
    document.querySelectorAll('.tabs a').forEach(function (a) { a.classList.toggle('on', a.getAttribute('data-tab') === tab); });
    if (!keepScroll) { window.scrollTo(0, 0); app.focus({ preventScroll: true }); }
  }
  window.addEventListener('hashchange', function () { closeLb(true); route(false); });

  app.addEventListener('click', function (e) {
    var chip = e.target.closest('[data-key]');
    if (chip) {
      var k = chip.getAttribute('data-key'), v = chip.getAttribute('data-val');
      S[k] = k === 'wy' ? +v : v;
      S.limit = 60;
      route(true);
      return;
    }
    if (e.target.closest('[data-more]')) { S.limit += 60; document.getElementById('mas').innerHTML = masonry(); return; }
    var t = e.target.closest('[data-open]');
    if (t) openLb(t.getAttribute('data-open'));
  });
  app.addEventListener('input', function (e) {
    if (!e.target.classList.contains('search')) return;
    S.q = e.target.value; S.limit = 60;
    document.getElementById('mas').innerHTML = masonry();
  });

  /* ---------- visualizzatore ---------- */
  var lb = document.getElementById('lb'), lbBox = document.getElementById('lbBox'), lbList = [], lbIdx = 0, lbPushed = false;

  // Il materiale si guarda solo dentro il sito: niente pulsanti di download nei lettori,
  // i PDF sono disegnati pagina per pagina (pdf.js) invece che con il lettore del browser.
  function media(it) {
    var src = fileUrl(it);
    if (DEMO) return placeholder(it);
    switch (it.kind) {
      case 'img':
        var big = /heic|heif|tiff/i.test(it.mime) ? 'thumb.php?s=1600&id=' + encodeURIComponent(it.id) : src;
        return '<img src="' + big + '" alt="' + esc(it.title) + '" draggable="false">';
      case 'video': return '<video src="' + src + '" controls controlsList="nodownload" playsinline preload="metadata"></video>';
      case 'audio': return placeholder(it) + '<audio src="' + src + '" controls controlsList="nodownload" preload="metadata"></audio>';
      case 'pdf': return '<div class="pdfv" data-src="' + src + '"><p class="pdf-msg">Caricamento del documento…</p></div>';
      // Finestra isolata: gli script della pagina funzionano ma non raggiungono il sito né l'account di chi guarda.
      case 'html': return '<iframe src="' + src + '" sandbox="allow-scripts" referrerpolicy="no-referrer" title="' + esc(it.title) + '"></iframe>';
      default: return placeholder(it);
    }
  }

  /* ---------- PDF con pdf.js ---------- */
  var PDFJS = 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/';
  var pdfLib = null, pdfDoc = null;
  function loadPdfLib() {
    if (!pdfLib) pdfLib = new Promise(function (ok, ko) {
      var s = document.createElement('script');
      s.src = PDFJS + 'pdf.min.js';
      s.onload = function () { window.pdfjsLib.GlobalWorkerOptions.workerSrc = PDFJS + 'pdf.worker.min.js'; ok(window.pdfjsLib); };
      s.onerror = function () { pdfLib = null; ko(new Error('pdf.js')); };
      document.head.appendChild(s);
    });
    return pdfLib;
  }
  function showPdf(box) {
    var fail = function () { if (box.isConnected) box.innerHTML = '<p class="pdf-msg">Il documento non si riesce a mostrare in questo momento.</p>'; };
    loadPdfLib().then(function (lib) { return lib.getDocument({ url: box.getAttribute('data-src') }).promise; }).then(function (doc) {
      if (!box.isConnected) { doc.destroy(); return; }
      pdfDoc = doc;
      return doc.getPage(1).then(function (p1) {
        var vp = p1.getViewport({ scale: 1 });
        box.innerHTML = '';
        var io = new IntersectionObserver(function (entries) {
          entries.forEach(function (e) {
            if (!e.isIntersecting) return;
            io.unobserve(e.target);
            renderPage(doc, +e.target.getAttribute('data-p'), e.target);
          });
        }, { root: box, rootMargin: '600px 0px' });
        for (var n = 1; n <= doc.numPages; n++) {
          var page = document.createElement('div');
          page.className = 'pdf-page';
          page.setAttribute('data-p', n);
          page.style.aspectRatio = vp.width + ' / ' + vp.height;
          box.appendChild(page);
          io.observe(page);
        }
      });
    }).catch(fail);
  }
  function renderPage(doc, n, holder) {
    doc.getPage(n).then(function (page) {
      var base = page.getViewport({ scale: 1 });
      var px = Math.min(Math.max(holder.clientWidth, 900) * Math.min(window.devicePixelRatio || 1, 2), 2400);
      var vp = page.getViewport({ scale: px / base.width });
      var c = document.createElement('canvas');
      c.width = Math.floor(vp.width);
      c.height = Math.floor(vp.height);
      holder.style.aspectRatio = base.width + ' / ' + base.height;
      holder.appendChild(c);
      page.render({ canvasContext: c.getContext('2d'), viewport: vp });
    });
  }

  /* ---------- schermo intero nella stessa pagina (niente seconda scheda che suona insieme) ---------- */
  function fsElement() { return document.fullscreenElement || document.webkitFullscreenElement; }
  var canFs = !!(document.fullscreenEnabled || document.webkitFullscreenEnabled);
  function toggleFs() {
    var m = lbBox.querySelector('.lb-media');
    if (!m) return;
    if (fsElement()) (document.exitFullscreen || document.webkitExitFullscreen).call(document);
    else (m.requestFullscreen || m.webkitRequestFullscreen).call(m);
  }

  function showLb() {
    var it = lbList[lbIdx];
    var rows = [['Classe', esc(it.c)], it.sub ? ['Cartella', esc(it.sub)] : null, ['Caricato', fmtDate(it.modified)], it.size ? ['Dimensione', fmtSize(it.size)] : null]
      .filter(Boolean).map(function (r) { return '<dt>' + r[0] + '</dt><dd>' + r[1] + '</dd>'; }).join('');
    var nav = lbList.length > 1
      ? '<div class="row"><button class="btn" data-step="-1">← Precedente</button><button class="btn" data-step="1">Successivo →</button><span class="muted small" style="align-self:center">' + (lbIdx + 1) + ' di ' + lbList.length + '</span></div>' : '';
    var full = canFs && it.kind !== 'audio' ? '<div class="row"><button class="btn" data-fs>⛶ Schermo intero</button></div>' : '';
    var note = DEMO ? '<p class="note">Modalità demo: qui comparirà il file vero (foto, PDF da sfogliare, video o audio da ascoltare).</p>' : '';
    if (pdfDoc) { pdfDoc.destroy(); pdfDoc = null; }
    lbBox.innerHTML = '<div class="lb-media">' + media(it) + '</div><div class="lb-info"><span class="badge">' + KINDS[it.kind][0] + '</span>'
      + '<h3>' + esc(it.title) + '</h3><dl>' + rows + '</dl>' + nav + full + note + '</div>';
    var pdf = lbBox.querySelector('.pdfv');
    if (pdf) showPdf(pdf);
  }
  function openLb(id) {
    var list = S.list.length ? S.list : ITEMS;
    lbIdx = Math.max(0, list.map(function (i) { return i.id; }).indexOf(id));
    lbList = list;
    showLb();
    lb.hidden = false;
    document.body.style.overflow = 'hidden';
    if (!lbPushed) { history.pushState({ lb: 1 }, ''); lbPushed = true; } // il tasto "indietro" del telefono chiude il visualizzatore
    lb.querySelector('.lb-close').focus();
  }
  function closeLb(fromHistory) {
    if (lb.hidden) return;
    if (fsElement()) (document.exitFullscreen || document.webkitExitFullscreen).call(document);
    lb.hidden = true;
    lbBox.innerHTML = '';
    if (pdfDoc) { pdfDoc.destroy(); pdfDoc = null; }
    document.body.style.overflow = '';
    if (lbPushed) { lbPushed = false; if (!fromHistory) history.back(); }
  }
  function step(d) { lbIdx = (lbIdx + d + lbList.length) % lbList.length; showLb(); }
  lb.addEventListener('click', function (e) {
    if (e.target === lb || e.target.closest('[data-close]')) { closeLb(false); return; }
    var s = e.target.closest('[data-step]');
    if (s) step(+s.getAttribute('data-step'));
    if (e.target.closest('[data-fs]')) toggleFs();
  });
  // Niente "Salva immagine/video con nome" dal menu del tasto destro.
  document.addEventListener('contextmenu', function (e) {
    if (e.target.closest && e.target.closest('.lb-media, .th')) e.preventDefault();
  });
  window.addEventListener('popstate', function () { if (!lb.hidden) closeLb(true); });
  document.addEventListener('keydown', function (e) {
    if (lb.hidden) return;
    if (e.key === 'Escape') closeLb(false);
    else if (e.key === 'ArrowLeft' && lbList.length > 1) step(-1);
    else if (e.key === 'ArrowRight' && lbList.length > 1) step(1);
  });

  var up = new Date(T.generated);
  document.getElementById('updated').textContent = isNaN(up) ? '' : up.toLocaleString('it-IT', { day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' });
  route(false);
})();
