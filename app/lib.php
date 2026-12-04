<?php
/**
 * Sito della memoria: funzioni comuni.
 * - configurazione e sessione
 * - login con account Google della scuola (OAuth, dominio controllato)
 * - lettura della cartella ARCHIVIO da Google Drive con il collegamento salvato dall'amministratore
 * - copia locale dei file e invio al browser (anche a pezzi, per i video)
 * Compatibile con PHP 7.4 e successivi; servono le estensioni curl e json.
 */
declare(strict_types=1);

const APP_DIR = __DIR__;
const DRIVE_API = 'https://www.googleapis.com/drive/v3/';
const GOOGLE_AUTH = 'https://accounts.google.com/o/oauth2/v2/auth';
const GOOGLE_TOKEN = 'https://oauth2.googleapis.com/token';
const FOLDER_MIME = 'application/vnd.google-apps.folder';
const SHORTCUT_MIME = 'application/vnd.google-apps.shortcut';
const DRIVE_SCOPE = 'https://www.googleapis.com/auth/drive.readonly';

// File Google (Documenti, Presentazioni...) convertiti per mostrarli nel sito.
const GOOGLE_EXPORT = [
    'application/vnd.google-apps.document'     => 'application/pdf',
    'application/vnd.google-apps.presentation' => 'application/pdf',
    'application/vnd.google-apps.spreadsheet'  => 'application/pdf',
    'application/vnd.google-apps.drawing'      => 'image/png',
];

// Dal nome della cartella-anno al piano: "CLASSI PRIME - PRODOTTI FINALI" -> 1.
const FLOOR_WORDS = ['PRIM' => 1, 'SECOND' => 2, 'TERZ' => 3, 'QUART' => 4, 'QUINT' => 5];
const FLOOR_LABELS = [1 => 'Classi prime', 2 => 'Classi seconde', 3 => 'Classi terze', 4 => 'Classi quarte', 5 => 'Classi quinte'];

/* ------------------------------------------------------------------ configurazione */

function cfg(?string $key = null)
{
    static $c = null;
    if ($c === null) {
        $file = APP_DIR . '/config.php';
        if (!is_file($file)) {
            fail_page('Sito non ancora configurato', 'Manca il file app/config.php: copia app/config.example.php in app/config.php e compilalo (vedi LEGGIMI.md).');
        }
        $c = require $file;
    }
    return $key === null ? $c : ($c[$key] ?? null);
}

function is_demo(): bool
{
    return (bool) cfg('demo');
}

function data_path(string $rel = ''): string
{
    $dir = rtrim((string) cfg('data_dir'), '/\\');
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        fail_page('Cartella dati non scrivibile', 'Il sito non riesce a creare la cartella dati indicata in config.php (data_dir).');
    }
    if ($rel === '') return $dir;
    $path = $dir . '/' . $rel;
    $parent = dirname($path);
    if (!is_dir($parent)) @mkdir($parent, 0775, true);
    return $path;
}

function write_json(string $file, $data): void
{
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    rename($tmp, $file);
}

function read_json(string $file): ?array
{
    if (!is_file($file)) return null;
    $j = json_decode((string) file_get_contents($file), true);
    return is_array($j) ? $j : null;
}

function h($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/* ------------------------------------------------------------------ pagine semplici */

function page(string $title, string $body, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    $site = h(cfg('site_title') ?? 'Per non dimenticare');
    echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . h($title) . ' · ' . $site . '</title><link rel="stylesheet" href="assets/app.css"></head>'
        . '<body class="simple"><header class="top"><a class="brand" href="./"><span class="date">6 · 12 · 1990</span><span class="sep"></span><span>' . $site . '</span></a></header>'
        . '<main class="simple-main">' . $body . '</main></body></html>';
}

function fail_page(string $title, string $message, int $status = 500): void
{
    page($title, '<p class="kicker">Attenzione</p><h1>' . h($title) . '</h1><p>' . h($message) . '</p><p><a class="btn" href="./">Torna al sito</a></p>', $status);
    exit;
}

/* ------------------------------------------------------------------ sessione e utenti */

/**
 * $readOnly: legge la sessione e la chiude subito. PHP blocca la sessione finché è aperta, quindi
 * con una sessione aperta le anteprime e i file dello stesso utente arriverebbero uno alla volta.
 */
function start_session(bool $readOnly = false): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('memoria');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
    $readOnly ? session_start(['read_and_close' => true]) : session_start();
}

function login_disabled(): bool
{
    // In demo, finché non c'è un client Google, si entra senza login.
    return is_demo() && !cfg('google_client_id');
}

function current_user(): ?array
{
    if (login_disabled()) return ['email' => 'demo@' . cfg('allowed_domain'), 'name' => 'Modalità demo', 'demo' => true];
    if (session_status() !== PHP_SESSION_ACTIVE && !isset($_SESSION)) start_session(true);
    return $_SESSION['user'] ?? null;
}

/** Ferma la richiesta se non c'è un utente della scuola. $api = risponde 401 invece di mandare al login. */
function require_login(bool $api = false): array
{
    $u = current_user();
    if ($u) return $u;
    if ($api) {
        http_response_code(401);
        exit;
    }
    header('Location: login.php');
    exit;
}

function is_admin(array $u): bool
{
    if (!empty($u['demo'])) return true;
    $admins = array_map('strtolower', (array) cfg('admin_emails'));
    return in_array(strtolower($u['email']), $admins, true);
}

function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}

function check_csrf(): void
{
    start_session();
    if (empty($_POST['csrf']) || !hash_equals($_SESSION['csrf'] ?? '', (string) $_POST['csrf'])) {
        fail_page('Richiesta scaduta', 'Ricarica la pagina e riprova.', 400);
    }
}

/* ------------------------------------------------------------------ HTTP */

/** @return array{0:int,1:string} codice HTTP e corpo della risposta */
function http(string $method, string $url, array $opt = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT        => $opt['timeout'] ?? 60,
        CURLOPT_HTTPHEADER     => $opt['headers'] ?? [],
    ]);
    if (isset($opt['form'])) curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($opt['form']));
    if (isset($opt['file'])) {
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
        curl_setopt($ch, CURLOPT_FILE, $opt['file']);
    }
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false) throw new RuntimeException('Errore di rete verso Google: ' . $err);
    return [$code, is_string($body) ? $body : ''];
}

/* ------------------------------------------------------------------ login Google */

function redirect_uri(string $page): string
{
    return rtrim((string) cfg('base_url'), '/') . '/' . $page;
}

function google_auth_url(string $page, string $scope, array $extra = []): string
{
    start_session();
    $state = bin2hex(random_bytes(16));
    $_SESSION['oauth_state'] = $state;
    $params = array_merge([
        'client_id'     => cfg('google_client_id'),
        'redirect_uri'  => redirect_uri($page),
        'response_type' => 'code',
        'scope'         => $scope,
        'state'         => $state,
        'hd'            => cfg('allowed_domain'),
    ], $extra);
    return GOOGLE_AUTH . '?' . http_build_query($params);
}

/** Scambia il codice ricevuto da Google; restituisce i token e i dati dell'utente già controllati. */
function google_exchange_code(string $page): array
{
    start_session();
    $state = (string) ($_GET['state'] ?? '');
    if ($state === '' || !hash_equals($_SESSION['oauth_state'] ?? '', $state)) {
        throw new RuntimeException('La richiesta di accesso è scaduta. Riprova.');
    }
    unset($_SESSION['oauth_state']);
    [$code, $body] = http('POST', GOOGLE_TOKEN, ['form' => [
        'code'          => (string) ($_GET['code'] ?? ''),
        'client_id'     => cfg('google_client_id'),
        'client_secret' => cfg('google_client_secret'),
        'redirect_uri'  => redirect_uri($page),
        'grant_type'    => 'authorization_code',
    ]]);
    $j = json_decode($body, true) ?: [];
    if ($code !== 200 || empty($j['id_token'])) {
        throw new RuntimeException('Google non ha confermato l\'accesso (' . ($j['error_description'] ?? $j['error'] ?? $code) . ').');
    }
    $j['claims'] = check_id_token((string) $j['id_token']);
    return $j;
}

function b64url_decode(string $s): string
{
    return (string) base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4));
}

/**
 * Il token arriva direttamente da Google su HTTPS (scambio del codice lato server),
 * quindi basta controllarne i campi; la firma non va verificata in questo caso.
 */
function check_id_token(string $jwt): array
{
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) throw new RuntimeException('Risposta di Google non valida.');
    $c = json_decode(b64url_decode($parts[1]), true) ?: [];
    if (($c['aud'] ?? '') !== cfg('google_client_id')) throw new RuntimeException('Risposta di Google destinata a un\'altra applicazione.');
    if (!in_array($c['iss'] ?? '', ['https://accounts.google.com', 'accounts.google.com'], true)) throw new RuntimeException('Risposta di Google non valida.');
    if ((int) ($c['exp'] ?? 0) < time()) throw new RuntimeException('Accesso scaduto, riprova.');
    if (empty($c['email_verified'])) throw new RuntimeException('L\'indirizzo email dell\'account non è verificato.');
    $domain = strtolower((string) cfg('allowed_domain'));
    if (strtolower((string) ($c['hd'] ?? '')) !== $domain) {
        throw new RuntimeException('Si può entrare solo con un account della scuola (@' . $domain . ').');
    }
    return $c;
}

/* ------------------------------------------------------------------ collegamento al Drive */

function token_file(): string
{
    return data_path('google-token.json');
}

function drive_token(): string
{
    static $mem = null;
    if ($mem && $mem['exp'] > time() + 60) return $mem['access'];
    $saved = read_json(token_file());
    if (!$saved || empty($saved['refresh_token'])) {
        throw new RuntimeException('Il Drive non è ancora collegato: un amministratore deve aprire la pagina Gestione e premere "Collega il Drive".');
    }
    if (!empty($saved['access_token']) && (int) ($saved['expires_at'] ?? 0) > time() + 60) {
        $mem = ['access' => $saved['access_token'], 'exp' => (int) $saved['expires_at']];
        return $mem['access'];
    }
    [$code, $body] = http('POST', GOOGLE_TOKEN, ['form' => [
        'client_id'     => cfg('google_client_id'),
        'client_secret' => cfg('google_client_secret'),
        'refresh_token' => $saved['refresh_token'],
        'grant_type'    => 'refresh_token',
    ]]);
    $j = json_decode($body, true) ?: [];
    if ($code !== 200 || empty($j['access_token'])) {
        throw new RuntimeException('Il collegamento al Drive non funziona più (' . ($j['error'] ?? $code) . '): ricollegalo dalla pagina Gestione.');
    }
    $saved['access_token'] = $j['access_token'];
    $saved['expires_at'] = time() + (int) ($j['expires_in'] ?? 3600);
    write_json(token_file(), $saved);
    $mem = ['access' => $saved['access_token'], 'exp' => $saved['expires_at']];
    return $mem['access'];
}

function drive_get(string $path, array $query = []): array
{
    $query += ['supportsAllDrives' => 'true'];
    [$code, $body] = http('GET', DRIVE_API . $path . '?' . http_build_query($query), ['headers' => ['Authorization: Bearer ' . drive_token()]]);
    $j = json_decode($body, true) ?: [];
    if ($code !== 200) throw new RuntimeException('Errore di Google Drive (' . $code . '): ' . ($j['error']['message'] ?? 'risposta inattesa'));
    return $j;
}

function drive_text(string $url): string
{
    [$code, $body] = http('GET', $url, ['headers' => ['Authorization: Bearer ' . drive_token()]]);
    return $code === 200 ? $body : '';
}

function drive_download(string $url, string $dest, bool $auth = true): bool
{
    $tmp = $dest . '.part' . bin2hex(random_bytes(3));
    $fh = fopen($tmp, 'wb');
    $headers = $auth ? ['Authorization: Bearer ' . drive_token()] : [];
    try {
        [$code] = http('GET', $url, ['headers' => $headers, 'file' => $fh, 'timeout' => 0]);
    } finally {
        fclose($fh);
    }
    if ($code !== 200 || filesize($tmp) === 0) {
        @unlink($tmp);
        return false;
    }
    rename($tmp, $dest);
    return true;
}

const FILE_FIELDS = 'id,name,mimeType,size,modifiedTime,hasThumbnail,shortcutDetails';

function drive_children(string $folderId): array
{
    $out = [];
    $page = null;
    do {
        $q = [
            'q'                         => "'" . str_replace("'", "\\'", $folderId) . "' in parents and trashed=false",
            'fields'                    => 'nextPageToken,files(' . FILE_FIELDS . ')',
            'pageSize'                  => 1000,
            'orderBy'                   => 'name_natural',
            'includeItemsFromAllDrives' => 'true',
        ];
        if ($page) $q['pageToken'] = $page;
        $j = drive_get('files', $q);
        $out = array_merge($out, $j['files'] ?? []);
        $page = $j['nextPageToken'] ?? null;
    } while ($page);
    return $out;
}

/** Le scorciatoie di Drive vengono sostituite dal file a cui puntano (tenendo il nome della scorciatoia). */
function resolve_shortcut(array $f): ?array
{
    if ($f['mimeType'] !== SHORTCUT_MIME) return $f;
    $target = $f['shortcutDetails']['targetId'] ?? null;
    if (!$target) return null;
    try {
        $t = drive_get('files/' . rawurlencode($target), ['fields' => FILE_FIELDS]);
    } catch (Throwable $e) {
        return null;
    }
    $t['name'] = $f['name'];
    return $t;
}

/* ------------------------------------------------------------------ lettura dell'archivio */

function floor_number(string $name): ?int
{
    $u = strtoupper($name);
    foreach (FLOOR_WORDS as $word => $n) {
        if (strpos($u, $word) !== false) return $n;
    }
    if (preg_match('/(?<!\d)([1-5])(?!\d)/', $u, $m)) return (int) $m[1];
    return null;
}

function file_kind(string $mime): ?string
{
    if ($mime === 'application/vnd.google-apps.drawing') return 'img';
    if (isset(GOOGLE_EXPORT[$mime])) return 'pdf';
    if (strpos($mime, 'application/vnd.google-apps.') === 0) return null; // moduli, siti, mappe: non mostrabili
    if (strpos($mime, 'image/') === 0) return 'img';
    if (strpos($mime, 'video/') === 0) return 'video';
    if (strpos($mime, 'audio/') === 0) return 'audio';
    if ($mime === 'application/pdf') return 'pdf';
    if ($mime === 'text/html') return 'html';
    return 'other';
}

/**
 * Titolo da mostrare: senza estensione e senza il nome di chi ha caricato il file,
 * che nell'archivio è in fondo dopo un trattino ("Articolo - Mario Rossi.pdf" -> "Articolo").
 */
function pretty_title(string $name): string
{
    $t = (string) preg_replace('/\.[A-Za-z0-9]{2,5}$/', '', $name);
    $t = trim((string) preg_replace('/[_]+/', ' ', $t));
    $t = trim((string) preg_replace('/\s+[-–—]\s+[^-–—]*$/u', '', $t));
    return $t === '' ? 'Senza titolo' : $t;
}

/** Estensione del file, per il nome con cui il browser lo riceve. */
function file_ext(array $it): string
{
    if (isset(GOOGLE_EXPORT[$it['mime']])) return GOOGLE_EXPORT[$it['mime']] === 'image/png' ? 'png' : 'pdf';
    return preg_match('/\.([A-Za-z0-9]{2,5})$/', $it['name'], $m) ? strtolower($m[1]) : 'bin';
}

function skipped(string $name): bool
{
    $p = (string) cfg('skip_pattern');
    return $p !== '' && preg_match($p, $name) === 1;
}

/** Testo di un file di presentazione (Documento Google o .txt), per "INGRESSO" e "PRESENTAZIONE". */
function text_of(array $f): ?string
{
    if ($f['mimeType'] === 'application/vnd.google-apps.document') {
        $t = drive_text(DRIVE_API . 'files/' . rawurlencode($f['id']) . '/export?mimeType=text%2Fplain');
    } elseif ($f['mimeType'] === 'text/plain') {
        $t = drive_text(DRIVE_API . 'files/' . rawurlencode($f['id']) . '?alt=media&supportsAllDrives=true');
    } else {
        return null;
    }
    $t = preg_replace('/^\xEF\xBB\xBF/', '', $t); // BOM
    return trim((string) $t);
}

function collect_items(string $folderId, int $floor, string $class, array &$items, ?string &$intro, string $sub = '', int $depth = 0): void
{
    foreach (drive_children($folderId) as $f) {
        if (skipped($f['name'])) continue;
        $f = resolve_shortcut($f);
        if (!$f) continue;
        if ($f['mimeType'] === FOLDER_MIME) {
            if ($depth < 3) collect_items($f['id'], $floor, $class, $items, $intro, ltrim($sub . ' / ' . trim($f['name']), ' /'), $depth + 1);
            continue;
        }
        if ($depth === 0 && preg_match('/^PRESENTAZIONE/i', $f['name'])) {
            $t = text_of($f);
            if ($t !== null) {
                $intro = $t;
                continue;
            }
        }
        $kind = file_kind($f['mimeType']);
        if ($kind === null) continue;
        $items[] = [
            'id'       => $f['id'],
            'title'    => pretty_title($f['name']),
            'name'     => $f['name'],
            'mime'     => $f['mimeType'],
            'kind'     => $kind,
            'size'     => (int) ($f['size'] ?? 0),
            'modified' => $f['modifiedTime'] ?? '',
            'thumb'    => !empty($f['hasThumbnail']),
            'y'        => $floor,
            'c'        => $class,
            'sub'      => $sub,
        ];
    }
}

function empty_floors(): array
{
    $floors = [];
    foreach (FLOOR_LABELS as $n => $label) $floors[$n] = ['n' => $n, 'label' => $label, 'folders' => [], 'classes' => []];
    return $floors;
}

function build_tree(): array
{
    $root = (string) cfg('archive_folder_id');
    if ($root === '') throw new RuntimeException('Manca l\'ID della cartella ARCHIVIO in config.php.');
    $floors = empty_floors();
    $entrance = null;
    foreach (drive_children($root) as $f) {
        if (skipped($f['name'])) continue;
        if ($f['mimeType'] !== FOLDER_MIME) {
            if (preg_match('/^INGRESSO/i', $f['name'])) $entrance = text_of($f);
            continue;
        }
        $n = floor_number($f['name']);
        if (!$n) continue;
        $floors[$n]['folders'][] = $f['name'];
        foreach (drive_children($f['id']) as $c) {
            if ($c['mimeType'] !== FOLDER_MIME || skipped($c['name'])) continue;
            $items = [];
            $intro = null;
            collect_items($c['id'], $n, trim($c['name']), $items, $intro);
            $floors[$n]['classes'][] = ['name' => trim($c['name']), 'intro' => $intro, 'items' => $items];
        }
    }
    foreach ($floors as &$fl) {
        usort($fl['classes'], function ($a, $b) { return strnatcasecmp($a['name'], $b['name']); });
    }
    unset($fl);
    return ['generated' => date('c'), 'entrance' => $entrance, 'floors' => array_values($floors)];
}

/** Elenco aggiornato dell'archivio: lo rilegge dal Drive se è più vecchio di refresh_seconds. */
function get_tree(bool $force = false): array
{
    if (is_demo()) return demo_tree();
    $file = data_path('tree.json');
    $cached = read_json($file);
    $age = is_file($file) ? time() - filemtime($file) : PHP_INT_MAX;
    if (!$force && $cached && $age < (int) cfg('refresh_seconds')) return $cached;

    $lock = fopen(data_path('tree.lock'), 'c');
    // Se c'è già un elenco, chi arriva mentre un altro lo sta aggiornando usa quello vecchio.
    if (!flock($lock, $cached && !$force ? LOCK_EX | LOCK_NB : LOCK_EX)) {
        fclose($lock);
        return $cached;
    }
    try {
        clearstatcache();
        $age = is_file($file) ? time() - filemtime($file) : PHP_INT_MAX;
        if ($force || $age >= (int) cfg('refresh_seconds')) {
            $cached = build_tree();
            write_json($file, $cached);
        } else {
            $cached = read_json($file);
        }
    } catch (Throwable $e) {
        error_log('[memoria] aggiornamento elenco fallito: ' . $e->getMessage());
        if (!$cached) throw $e;
        @touch($file); // riprova al prossimo intervallo, intanto si usa l'elenco vecchio
        if ($force) throw $e;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    return $cached;
}

/**
 * Elenco per pagine, anteprime e file: quello salvato, anche se un po' vecchio, così nessuno aspetta il Drive.
 * Solo la primissima volta (nessun elenco salvato) si aspetta la lettura completa.
 */
function cached_tree(): array
{
    if (is_demo()) return demo_tree();
    return read_json(data_path('tree.json')) ?: get_tree();
}

function tree_is_stale(): bool
{
    if (is_demo()) return false;
    $file = data_path('tree.json');
    return !is_file($file) || time() - filemtime($file) >= (int) cfg('refresh_seconds');
}

/**
 * Consegna al browser la pagina già pronta e chiude la risposta; lo script può continuare
 * (per esempio per rileggere il Drive) senza far aspettare chi guarda.
 */
function finish_response(): void
{
    ignore_user_abort(true);
    @set_time_limit(300);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if (ob_get_level() > 0) {
        if (!headers_sent()) {
            header('Content-Length: ' . ob_get_length());
            header('Connection: close');
        }
        while (ob_get_level() > 0) ob_end_flush();
    }
    flush();
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
}

function find_item(array $tree, string $id): ?array
{
    foreach ($tree['floors'] as $fl) {
        foreach ($fl['classes'] as $c) {
            foreach ($c['items'] as $it) {
                if ($it['id'] === $id) return $it;
            }
        }
    }
    return null;
}

/**
 * Come il sito mostra un file, o null se non può mostrarlo (Word, PowerPoint...).
 * Vale anche per gli elenchi letti prima che il sito riconoscesse le pagine HTML.
 */
function visible_item(array $it): ?array
{
    if ($it['kind'] === 'other' && $it['mime'] === 'text/html') $it['kind'] = 'html';
    return $it['kind'] === 'other' ? null : $it;
}

/**
 * Intestazioni per una pagina HTML caricata dalle classi. La pagina gira isolata (sandbox):
 * i suoi script funzionano, ma non vedono il sito, la sessione né i file di chi la guarda.
 */
function html_page_headers(string $path): string
{
    header("Content-Security-Policy: sandbox allow-scripts; frame-ancestors 'self'");
    header('Referrer-Policy: no-referrer');
    $head = (string) file_get_contents($path, false, null, 0, 4096);
    $declared = preg_match('/<meta[^>]+charset/i', $head) === 1;
    // Senza dichiarazione, i file in UTF-8 mostrerebbero le lettere accentate sbagliate.
    if (!$declared && preg_match('//u', (string) file_get_contents($path)) === 1) return 'text/html; charset=utf-8';
    return 'text/html';
}

function all_items(array $tree): array
{
    $out = [];
    foreach ($tree['floors'] as $fl) foreach ($fl['classes'] as $c) foreach ($c['items'] as $it) $out[] = $it;
    return $out;
}

/* ------------------------------------------------------------------ copie locali e invio file */

function safe_id(string $id): string
{
    return preg_replace('/[^A-Za-z0-9_-]/', '', $id);
}

function version_key(array $it): string
{
    return safe_id($it['id']) . '-' . substr(md5($it['modified'] . '|' . $it['size']), 0, 8);
}

/** Copia locale del file (la scarica dal Drive la prima volta). @return array{0:string,1:string} percorso e tipo */
function cached_file(array $it): array
{
    $export = GOOGLE_EXPORT[$it['mime']] ?? null;
    $path = data_path('cache/' . version_key($it));
    if (!is_file($path)) {
        $lock = fopen($path . '.lock', 'c');
        flock($lock, LOCK_EX);
        try {
            if (!is_file($path)) {
                $id = rawurlencode($it['id']);
                $url = $export
                    ? DRIVE_API . "files/$id/export?mimeType=" . rawurlencode($export)
                    : DRIVE_API . "files/$id?alt=media&supportsAllDrives=true";
                if (!drive_download($url, $path)) throw new RuntimeException('Il file non si scarica dal Drive.');
                remove_old_versions(dirname($path), $it['id'], basename($path));
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
            @unlink($path . '.lock');
        }
    }
    return [$path, $export ?: $it['mime']];
}

function remove_old_versions(string $dir, string $id, string $keep): void
{
    $re = '/^' . preg_quote(safe_id($id), '/') . '-[0-9a-f]{8}$/';
    foreach ((array) scandir($dir) as $f) {
        if ($f !== $keep && preg_match($re, (string) $f)) @unlink("$dir/$f");
    }
}

/** Anteprima (immagine) generata da Google per qualsiasi file che ce l'ha. */
function cached_thumb(array $it, int $size): ?string
{
    $path = data_path('thumbs/' . version_key($it) . '-s' . $size);
    if (is_file($path)) return $path;
    if (empty($it['thumb'])) return null;
    $meta = drive_get('files/' . rawurlencode($it['id']), ['fields' => 'thumbnailLink']);
    if (empty($meta['thumbnailLink'])) return null;
    $link = preg_replace('/=s\d+$/', '=s' . $size, $meta['thumbnailLink']);
    if (drive_download($link, $path) || drive_download($link, $path, false)) return $path;
    return null;
}

/** Invia un file locale, rispettando le richieste a pezzi (Range) che i browser fanno per audio e video. */
function send_file(string $path, string $mime, string $name = '', bool $attachment = false): void
{
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $size = (int) filesize($path);
    $start = 0;
    $end = $size - 1;
    header('Content-Type: ' . $mime);
    header('Accept-Ranges: bytes');
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    if (stripos($mime, 'svg') !== false) header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
    if ($name !== '' || $attachment) {
        $fallback = preg_replace('/[^A-Za-z0-9._-]/', '_', $name ?: 'file');
        header('Content-Disposition: ' . ($attachment ? 'attachment' : 'inline') . '; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($name));
    }
    if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', (string) $_SERVER['HTTP_RANGE'], $m)) {
        if ($m[1] === '') {
            $start = max(0, $size - (int) $m[2]);
        } else {
            $start = (int) $m[1];
            if ($m[2] !== '') $end = min((int) $m[2], $size - 1);
        }
        if ($start > $end || $start >= $size) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            return;
        }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Length: ' . max(0, $end - $start + 1));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') return;
    @set_time_limit(0);
    while (ob_get_level()) ob_end_clean();
    $fh = fopen($path, 'rb');
    fseek($fh, $start);
    $left = $end - $start + 1;
    while ($left > 0 && !feof($fh) && !connection_aborted()) {
        $chunk = (string) fread($fh, min(1 << 20, $left));
        echo $chunk;
        flush();
        $left -= strlen($chunk);
    }
    fclose($fh);
}

/* ------------------------------------------------------------------ dati finti (demo) */

function demo_tree(): array
{
    // Come nell'archivio vero: tante seconde, qualche classe ancora vuota (E), nomi "Titolo - Autore.ext".
    $classes = [1 => 'ABCDE', 2 => 'ABCDEFGHILMNOPQ', 3 => 'ABCDE', 4 => 'ABCD', 5 => 'ABC'];
    $authors = ['Mario Rossi', 'Giulia Bianchi', 'Luca Verdi', 'Sara Neri'];
    $exts = ['img' => 'jpg', 'pdf' => 'pdf', 'video' => 'mp4', 'audio' => 'mp3', 'html' => 'html'];
    $titles = [
        'img'   => ['Cartellone della classe', 'Manifesto', 'Disegno', 'Foto del lavoro in aula', 'Collage', 'Striscione'],
        'pdf'   => ['Lettera', 'Poesia', 'Ricerca storica', 'Riflessione scritta', 'Giornalino di classe', 'Diario'],
        'video' => ['Video della classe', 'Cortometraggio', 'Intervista video', 'Lettura collettiva'],
        'audio' => ['Intervista audio', 'Podcast', 'Lettura ad alta voce', 'Brano musicale'],
        'html'  => ['Pagina web della classe', 'Linea del tempo interattiva', 'Mappa della memoria'],
    ];
    $mimes = ['img' => 'image/jpeg', 'pdf' => 'application/pdf', 'video' => 'video/mp4', 'audio' => 'audio/mpeg', 'html' => 'text/html'];
    mt_srand(1990);
    $floors = empty_floors();
    $day = strtotime('2026-11-10');
    foreach ($classes as $n => $letters) {
        $floors[$n]['folders'][] = 'CLASSI ' . strtoupper(explode(' ', FLOOR_LABELS[$n])[1]) . ' - PRODOTTI FINALI';
        foreach (str_split($letters) as $L) {
            $items = [];
            $count = $L === 'E' ? 0 : mt_rand(4, 10);
            for ($i = 0; $i < $count; $i++) {
                $x = mt_rand(0, 99);
                $k = $x < 35 ? 'img' : ($x < 62 ? 'pdf' : ($x < 80 ? 'video' : ($x < 93 ? 'audio' : 'html')));
                $t = $titles[$k][mt_rand(0, count($titles[$k]) - 1)];
                $name = $t . ' - ' . $authors[mt_rand(0, 3)] . '.' . $exts[$k];
                $items[] = [
                    'id' => "demo-$n$L-$i", 'title' => pretty_title($name), 'name' => $name, 'mime' => $mimes[$k], 'kind' => $k,
                    'size' => mt_rand(200, 90000) * 1024, 'modified' => date('c', $day + mt_rand(0, 20 * 86400)),
                    'thumb' => false, 'y' => $n, 'c' => "$n$L", 'sub' => '',
                ];
            }
            $floors[$n]['classes'][] = ['name' => "$n$L", 'intro' => null, 'items' => $items];
        }
    }
    return ['generated' => date('c'), 'entrance' => null, 'floors' => array_values($floors), 'demo' => true];
}
