<?php
// Accesso con l'account Google della scuola.
require __DIR__ . '/app/lib.php';

if (login_disabled()) {
    header('Location: ./');
    exit;
}

$error = null;
try {
    if (isset($_GET['error'])) {
        throw new RuntimeException('Accesso annullato.');
    }
    if (isset($_GET['code'])) {
        $t = google_exchange_code('login.php');
        $c = $t['claims'];
        start_session();
        session_regenerate_id(true);
        $_SESSION['user'] = ['email' => $c['email'], 'name' => $c['name'] ?? $c['email']];
        header('Location: ./');
        exit;
    }
    if (isset($_GET['go'])) {
        header('Location: ' . google_auth_url('login.php', 'openid email profile', ['prompt' => 'select_account']));
        exit;
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$domain = h(cfg('allowed_domain'));
page('Accesso', '
  <p class="kicker">Area riservata alla scuola</p>
  <h1>Una scuola che ricorda</h1>
  <p class="lead">Il materiale preparato dalle classi per il 6 dicembre è visibile con l\'account Google della scuola (@' . $domain . ').</p>
  ' . ($error ? '<p class="alert">' . h($error) . '</p>' : '') . '
  <p><a class="btn btn-primary" href="login.php?go=1">Entra con l\'account della scuola</a></p>');
