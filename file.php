<?php
// Invia un file dell'archivio. Solo file presenti nell'elenco di ARCHIVIO, solo a utenti della scuola.
require __DIR__ . '/app/lib.php';
require_login(true);

$id = (string) ($_GET['id'] ?? '');
if (is_demo()) {
    http_response_code(404);
    exit;
}
try {
    $it = find_item(cached_tree(), $id);
    $it = $it ? visible_item($it) : null;
    if (!$it) {
        http_response_code(404);
        exit;
    }
    [$path, $mime] = cached_file($it);
} catch (Throwable $e) {
    error_log('[memoria] file ' . $id . ': ' . $e->getMessage());
    http_response_code(502);
    exit('File non disponibile al momento.');
}

// Il materiale si guarda solo dentro il sito: nessun invio come download,
// e il nome del file è il titolo (senza chi l'ha caricato).
if ($it['kind'] === 'html') $mime = html_page_headers($path);
send_file($path, $mime, pretty_title($it['name']) . '.' . file_ext($it), false);
