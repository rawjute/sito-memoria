<?php
// Anteprima di un file (prima pagina dei PDF, fotogramma dei video, foto ridotte).
require __DIR__ . '/app/lib.php';
require_login(true);

$id = (string) ($_GET['id'] ?? '');
$size = (int) ($_GET['s'] ?? 480) >= 1000 ? 1600 : 480;
if (is_demo()) {
    http_response_code(404);
    exit;
}
try {
    $it = find_item(cached_tree(), $id);
    $path = $it ? cached_thumb($it, $size) : null;
} catch (Throwable $e) {
    error_log('[memoria] anteprima ' . $id . ': ' . $e->getMessage());
    $path = null;
}
if (!$path) {
    http_response_code(404);
    exit;
}
$info = @getimagesize($path);
send_file($path, $info['mime'] ?? 'image/jpeg');
