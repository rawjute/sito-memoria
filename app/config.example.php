<?php
// Copia questo file in "config.php" (nella stessa cartella) e compila i valori.
// config.php contiene il segreto di Google: non va condiviso né messo online altrove.

return [
    // true = il sito mostra dati finti e non si collega a Google (utile per provarlo).
    // Mettere false quando login e Drive sono configurati.
    'demo' => true,

    // Indirizzo pubblico del sito, senza barra finale.
    // Deve coincidere con quello registrato su Google Cloud (vedi LEGGIMI.md).
    'base_url' => 'https://memoria.tuascuola.edu.it',

    // Dalla console Google Cloud: API e servizi > Credenziali > ID client OAuth.
    'google_client_id'     => '',
    'google_client_secret' => '',

    // Solo gli account di questo dominio possono entrare.
    'allowed_domain' => 'tuascuola.edu.it',

    // Chi può aprire la pagina "Gestione" e collegare il Drive.
    'admin_emails' => [
        'nome.cognome@tuascuola.edu.it',
    ],

    // ID della cartella ARCHIVIO: è la parte finale dell'indirizzo quando la apri in Drive
    // https://drive.google.com/drive/folders/QUESTO_E_L_ID
    'archive_folder_id' => '',

    // Dove il sito tiene elenco, copie dei file e anteprime. Deve essere scrivibile da Apache.
    // Meglio una cartella fuori da htdocs, es. 'C:/memoria-dati' o '/var/lib/memoria'.
    'data_dir' => __DIR__ . '/../data',

    // Ogni quanti secondi, al massimo, il sito rilegge le cartelle del Drive.
    'refresh_seconds' => 300,

    // File e cartelle con questi nomi vengono ignorati (es. "_bozze", "NON PUBBLICARE").
    'skip_pattern' => '/^_|NON PUBBLICARE/i',

    // Titolo nella barra in alto.
    'site_title' => 'Per non dimenticare',
];
