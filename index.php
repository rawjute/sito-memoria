<?php
require __DIR__ . '/app/lib.php';
$u = require_login();

// La pagina usa subito l'elenco salvato; se è vecchio, il Drive si rilegge dopo averla consegnata (in fondo).
$refresh = tree_is_stale();
try {
    $tree = cached_tree();
} catch (Throwable $e) {
    error_log('[memoria] ' . $e->getMessage());
    fail_page('Archivio non disponibile', is_admin($u) ? $e->getMessage() : 'Il materiale non si riesce a caricare in questo momento. Riprova tra qualche minuto.', 503);
}
// Al browser vanno solo i dati che servono all'interfaccia:
// niente nomi originali dei file (contengono chi li ha caricati), niente file non visualizzabili
// (Word, PowerPoint...) e niente porte per le classi senza materiale.
foreach ($tree['floors'] as &$fl) {
    unset($fl['folders']);
    $classes = [];
    foreach ($fl['classes'] as $c) {
        $items = [];
        foreach ($c['items'] as $it) {
            $it = visible_item($it);
            if (!$it) continue;
            $it['title'] = pretty_title($it['name']);
            unset($it['name']);
            $items[] = $it;
        }
        if ($items) {
            $c['items'] = $items;
            $classes[] = $c;
        }
    }
    $fl['classes'] = $classes;
}
unset($fl);
$data = [
    'tree' => $tree,
    'user' => ['name' => $u['name'], 'admin' => is_admin($u), 'demo' => !empty($u['demo'])],
];
$site = h(cfg('site_title') ?? 'Per non dimenticare');
$v = (string) filemtime(__DIR__ . '/assets/app.js') . filemtime(__DIR__ . '/assets/app.css');
ob_start();
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $site ?> · 6 dicembre 1990</title>
<link rel="stylesheet" href="assets/app.css?v=<?= $v ?>">
</head>
<body>
<header class="top">
  <a class="brand" href="#/"><span class="date">6 · 12 · 1990</span><span class="sep"></span><span><?= $site ?></span></a>
  <nav class="tabs" aria-label="Viste">
    <a href="#/" data-tab="school">La scuola</a>
    <a href="#/tutto" data-tab="all">Tutto il materiale</a>
  </nav>
  <div class="user">
    <span class="muted"><?= h($u['name']) ?></span>
    <?php if (is_admin($u)): ?><a href="setup.php">Gestione</a><?php endif; ?>
    <?php if (!login_disabled()): ?><a href="logout.php">Esci</a><?php endif; ?>
  </div>
</header>
<?php if (!empty($tree['demo'])): ?><div class="draft">Modalità demo: classi e materiali sono finti. Il sito si collegherà al Drive dopo la configurazione.</div><?php endif; ?>
<main id="app" tabindex="-1"></main>
<footer class="foot">Materiale aggiornato al <span id="updated"></span></footer>
<div class="lb" id="lb" hidden role="dialog" aria-modal="true" aria-label="Materiale">
  <button class="lb-close" aria-label="Chiudi" data-close>✕</button>
  <div class="lb-box" id="lbBox"></div>
</div>
<script id="data" type="application/json"><?= json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<script src="assets/app.js?v=<?= $v ?>"></script>
</body>
</html>
<?php
if ($refresh) {
    finish_response();
    try {
        get_tree(); // rilegge il Drive; chi arriva nel frattempo usa l'elenco salvato
    } catch (Throwable $e) {
        error_log('[memoria] ' . $e->getMessage());
    }
}
