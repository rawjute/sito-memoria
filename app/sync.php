<?php
/**
 * Aggiornamento da riga di comando (da pianificare ogni 5-10 minuti, vedi LEGGIMI.md):
 *   php app/sync.php               rilegge l'archivio e scarica in anticipo file e anteprime nuovi
 *   php app/sync.php --solo-elenco rilegge solo l'elenco (i file si scaricano alla prima apertura)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/lib.php';

if (is_demo()) {
    echo "Modalità demo attiva: niente da sincronizzare.\n";
    exit(0);
}
$onlyList = in_array('--solo-elenco', $argv, true);

try {
    $t0 = microtime(true);
    $tree = get_tree(true);
    $items = all_items($tree);
    printf("Elenco aggiornato: %d file in %.1f s\n", count($items), microtime(true) - $t0);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRORE: ' . $e->getMessage() . "\n");
    exit(1);
}
if ($onlyList) exit(0);

$keep = [];
$errors = 0;
foreach ($items as $it) {
    if (!visible_item($it)) continue; // Word, PowerPoint...: il sito non li mostra, inutile scaricarli
    $key = version_key($it);
    $keep[$key] = true;
    try {
        if (!is_file(data_path('cache/' . $key))) {
            echo "  scarico {$it['c']} / {$it['name']}\n";
            cached_file($it);
        }
        if ($it['thumb'] && $it['kind'] !== 'audio') cached_thumb($it, 480);
    } catch (Throwable $e) {
        $errors++;
        fwrite(STDERR, "  non riuscito: {$it['name']} ({$e->getMessage()})\n");
    }
}

// Elimina le copie di file tolti dal Drive.
foreach (['cache', 'thumbs'] as $dir) {
    $path = data_path($dir);
    foreach ((array) scandir($path) as $f) {
        if (!preg_match('/^([A-Za-z0-9_-]+-[0-9a-f]{8})(-s\d+)?$/', (string) $f, $m)) continue;
        if (!isset($keep[$m[1]])) @unlink("$path/$f");
    }
}
echo $errors ? "Finito con $errors errori.\n" : "Finito.\n";
exit($errors ? 2 : 0);
