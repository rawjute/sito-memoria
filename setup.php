<?php
// Pagina "Gestione": collegamento al Drive, stato dell'archivio, aggiornamento manuale.
require __DIR__ . '/app/lib.php';
$u = require_login();
if (!is_admin($u)) fail_page('Pagina riservata', 'Questa pagina è solo per gli amministratori del sito.', 403);

$msg = null;
$err = null;
try {
    // 1. Collegamento del Drive: l'amministratore autorizza la sola lettura e il sito salva il permesso.
    if (isset($_GET['connect']) && !is_demo()) {
        header('Location: ' . google_auth_url('setup.php', 'openid email ' . DRIVE_SCOPE, [
            'access_type' => 'offline', 'prompt' => 'consent', 'login_hint' => $u['email'],
        ]));
        exit;
    }
    if (isset($_GET['code'])) {
        $t = google_exchange_code('setup.php');
        if (!is_admin(['email' => $t['claims']['email']])) throw new RuntimeException('Il Drive va collegato con un account amministratore del sito.');
        if (empty($t['refresh_token'])) throw new RuntimeException('Google non ha concesso l\'accesso permanente. Riprova da "Collega il Drive".');
        write_json(token_file(), [
            'email' => $t['claims']['email'], 'refresh_token' => $t['refresh_token'],
            'access_token' => $t['access_token'] ?? '', 'expires_at' => time() + (int) ($t['expires_in'] ?? 0),
            'connected_at' => date('c'),
        ]);
        @unlink(data_path('tree.json'));
        header('Location: setup.php?ok=1');
        exit;
    }
    if (isset($_GET['ok'])) $msg = 'Drive collegato. Ora premi "Aggiorna adesso" per leggere l\'archivio.';
    if (isset($_GET['error'])) $err = 'Collegamento annullato.';

    // 2. Aggiornamento manuale dell'elenco.
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_csrf();
        $t0 = microtime(true);
        get_tree(true);
        $msg = 'Archivio riletto in ' . number_format(microtime(true) - $t0, 1, ',', '') . ' secondi.';
    }
} catch (Throwable $e) {
    $err = $e->getMessage();
}

// Stato attuale.
$token = is_demo() ? null : read_json(token_file());
$treeFile = data_path('tree.json');
$tree = is_demo() ? demo_tree() : read_json($treeFile);
$rows = '';
$totFiles = 0;
if ($tree) {
    foreach ($tree['floors'] as $fl) {
        $n = 0;
        foreach ($fl['classes'] as $c) $n += count($c['items']);
        $totFiles += $n;
        $folders = $fl['folders'] ? h(implode(', ', $fl['folders'])) : '<span class="warn">nessuna cartella riconosciuta</span>';
        $classes = $fl['classes'] ? h(implode(', ', array_column($fl['classes'], 'name'))) : '—';
        $rows .= "<tr><td>{$fl['n']}° piano</td><td>$folders</td><td>$classes</td><td>$n</td></tr>";
    }
}
$check = function (bool $ok, string $label, string $detail = '') {
    return '<li class="' . ($ok ? 'ok' : 'no') . '"><b>' . ($ok ? '✓' : '✗') . ' ' . h($label) . '</b>' . ($detail ? ' <span class="muted">' . $detail . '</span>' : '') . '</li>';
};

$body = '<p class="kicker">Gestione</p><h1>Collegamento all\'archivio</h1>';
if (is_demo()) $body .= '<p class="alert">Il sito è in <b>modalità demo</b>: mostra dati finti. Per collegarlo al Drive segui LEGGIMI.md e metti <code>\'demo\' => false</code> in config.php.</p>';
if ($msg) $body .= '<p class="notice">' . h($msg) . '</p>';
if ($err) $body .= '<p class="alert">' . h($err) . '</p>';

$body .= '<ul class="checks">'
    . $check((bool) cfg('google_client_id'), 'Client Google configurato')
    . $check((bool) cfg('archive_folder_id'), 'Cartella ARCHIVIO indicata')
    . $check((bool) $token, 'Drive collegato', $token ? 'da ' . h($token['email']) . ' il ' . h(date('d/m/Y', strtotime($token['connected_at']))) : '')
    . $check((bool) $tree, 'Archivio letto', $tree ? 'ultimo aggiornamento ' . h(date('d/m/Y H:i', strtotime($tree['generated']))) . ' · ' . $totFiles . ' file' : '')
    . '</ul>';

if (!is_demo()) {
    $body .= '<p class="actions"><a class="btn" href="setup.php?connect=1">' . ($token ? 'Ricollega il Drive' : 'Collega il Drive') . '</a>'
        . '<form method="post" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrf_token()) . '"><button class="btn btn-primary"' . ($token ? '' : ' disabled') . '>Aggiorna adesso</button></form></p>'
        . '<p class="muted small">Il collegamento usa il tuo account solo in lettura: il sito vede le cartelle e i file, non può modificarli né cancellarli. Il sito rilegge comunque l\'archivio da solo ogni ' . (int) round(cfg('refresh_seconds') / 60) . ' minuti.</p>';
}
if ($rows) {
    $body .= '<h2>Come il sito vede l\'archivio</h2><table class="tbl"><thead><tr><th>Piano</th><th>Cartella nel Drive</th><th>Classi (porte)</th><th>File</th></tr></thead><tbody>' . $rows . '</tbody></table>';
}
$body .= '<p><a href="./">← Torna al sito</a></p>';
page('Gestione', $body);
