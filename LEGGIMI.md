# Sito della memoria · 6 dicembre 1990

Il sito mostra il materiale della cartella **ARCHIVIO** del Drive della scuola come un edificio: ogni piano è un anno, ogni porta è una classe. C'è anche la vista "Tutto il materiale", con filtri e ricerca.

- Si entra solo con l'account Google della scuola.
- Si lavora solo nel Drive: il sito rilegge le cartelle da solo.
- Foto, PDF, Documenti e Presentazioni Google, MP3 e MP4 si guardano solo dentro il sito, senza pulsanti per scaricarli. I PDF sono mostrati con pdf.js, caricato da cdn.jsdelivr.net: i browser della scuola devono poter raggiungere quel sito.
- Le pagine web (file `.html`) si aprono in una finestra isolata: animazioni e parti interattive funzionano, ma la pagina non può accedere al sito né all'account di chi la guarda. Vanno bene le pagine fatte di un solo file: immagini o fogli di stile salvati come file separati non si vedono.
- Word, PowerPoint e gli altri formati non vengono mostrati: caricateli in PDF, oppure apriteli in Drive e salvateli come Documento o Presentazione Google.
- Il titolo mostrato è il nome del file senza estensione e senza l'ultima parte dopo il trattino, dove c'è il nome di chi l'ha caricato: "Articolo - Mario Rossi.pdf" diventa "Articolo".
- Le classi senza materiale non hanno la porta.

## Come legge il Drive

```
ARCHIVIO/
├─ INGRESSO                          (Documento Google, facoltativo: testo della pagina "Ingresso")
├─ CLASSI PRIME - PRODOTTI FINALI/   → 1° piano
│  ├─ 1A/                            → porta "1A"
│  │  ├─ PRESENTAZIONE               (Documento Google o .txt, facoltativo: due righe sulla classe)
│  │  ├─ lettera.pdf, video.mp4 ...
│  │  └─ Foto/                       (le sottocartelle vanno bene: i file compaiono in classe)
│  └─ 1B/ ...
├─ CLASSI SECONDE - PRODOTTI FINALI/ → 2° piano
└─ ... fino a CLASSI QUINTE
```

- Il piano si riconosce dalla parola nel nome (PRIME, SECONDE, TERZE, QUARTE, QUINTE). Il resto del nome si può cambiare.
- Le porte hanno il nome della cartella della classe, in ordine alfabetico.
- **Per nascondere** un file o una cartella: fai iniziare il nome con `_` oppure mettici dentro `NON PUBBLICARE`.
- I video vanno caricati in **MP4**. I `.mov` dell'iPhone a volte non partono su Chrome: in quel caso il sito li offre da scaricare.

---

## Installazione (una volta sola)

### 1. Cosa serve sul server

- Apache con PHP 7.4 o successivo e le estensioni `curl`, `openssl` e `json` (in XAMPP sono già attive).
- **Un nome di dominio con HTTPS** (es. `https://memoria.tuascuola.edu.it`). Google non accetta il login su indirizzi `http://` o su indirizzi IP (tranne `localhost`). Il server può essere raggiungibile solo dalla rete della scuola, ma deve poter contattare i server di Google.
- Spazio su disco: il sito tiene una copia dei file per mostrarli velocemente. Calcola almeno quanto pesa la cartella ARCHIVIO (i video sono la parte più pesante).
- `AllowOverride All` (o almeno `AuthConfig Limit Options`) per la cartella del sito: i file `.htaccess` impediscono di aprire dal browser `app/` e `data/`.

### 2. Progetto su Google Cloud (con un account della scuola)

1. Apri <https://console.cloud.google.com> con un account `@tuascuola.edu.it` e crea un progetto (es. "Sito memoria"). Se non ti lascia, chiedi all'amministratore di Google Workspace.
2. **API e servizi → Libreria**: cerca **Google Drive API** e premi *Abilita*.
3. **API e servizi → Schermata di consenso OAuth**: tipo utente **Interno**, nome dell'app "Sito memoria", la tua email come contatto. Con "Interno" possono entrare solo gli account della scuola e Google non chiede altre verifiche.
4. **API e servizi → Credenziali → Crea credenziali → ID client OAuth**:
   - Tipo di applicazione: **Applicazione web**
   - URI di reindirizzamento autorizzati (sostituisci con il tuo indirizzo):
     - `https://memoria.tuascuola.edu.it/login.php`
     - `https://memoria.tuascuola.edu.it/setup.php`
5. Copia **ID client** e **Client secret**.

### 3. Copia e configura il sito

1. Copia la cartella `sito-memoria` sul server (es. `C:\xampp\htdocs\` oppure `/var/www/`). Se il sito sta in una sottocartella, l'indirizzo in `base_url` deve includerla.
2. Copia `app/config.example.php` in `app/config.php` e compila:
   - `demo` → `false`
   - `base_url` → l'indirizzo del sito, senza barra finale
   - `google_client_id`, `google_client_secret` → dal punto 2
   - `allowed_domain` → il dominio della scuola (es. `tuascuola.edu.it`)
   - `admin_emails` → chi gestisce il sito
   - `archive_folder_id` → l'ID della cartella ARCHIVIO (la parte finale dell'indirizzo quando la apri in Drive)
   - `data_dir` → meglio una cartella **fuori** da htdocs, scrivibile da Apache (es. `C:/memoria-dati` o `/var/lib/memoria`)
3. Su Linux, la cartella dati deve appartenere all'utente di Apache: `sudo chown -R www-data /var/lib/memoria`.

### 4. Collega il Drive

1. Apri il sito ed entra con un account presente in `admin_emails`.
2. In alto a destra apri **Gestione** e premi **Collega il Drive**. Google chiede di permettere la *sola lettura* del Drive: accetta. Usa un account che vede la cartella ARCHIVIO.
3. Premi **Aggiorna adesso**. La tabella mostra come il sito ha capito piani, classi e file: controlla che torni.

Le persone che visitano il sito **non** hanno bisogno di accedere alla cartella del Drive: il sito mostra i file con il collegamento dell'amministratore. Quindi la cartella ARCHIVIO può restare visibile solo a chi carica i lavori.

### 5. Aggiornamento automatico (consigliato)

Il sito si aggiorna già da solo: rilegge le cartelle al massimo ogni 5 minuti (`refresh_seconds`) e scarica ogni file la prima volta che qualcuno lo apre. Con un'attività pianificata ogni 10 minuti le pagine restano sempre veloci e i video sono pronti prima che qualcuno li apra.

**Windows (Utilità di pianificazione)**: crea un'attività con ripetizione ogni 10 minuti:
- Programma: `C:\xampp\php\php.exe`
- Argomenti: `C:\xampp\htdocs\sito-memoria\app\sync.php`

**Linux (cron)**, con `crontab -e -u www-data`:
```
*/10 * * * * php /var/www/sito-memoria/app/sync.php > /dev/null
```

Con `--solo-elenco` rilegge solo le cartelle, senza scaricare i file in anticipo.

---

## Provarlo prima di configurare Google (modalità demo)

Con `'demo' => true` il sito mostra classi e materiali finti e non chiede il login. Per provarlo sul tuo PC con XAMPP:

```
C:\xampp\php\php.exe -S localhost:8766 -t sito-memoria
```

poi apri <http://localhost:8766>.

## Problemi frequenti

| Cosa succede | Cosa fare |
|---|---|
| "redirect_uri_mismatch" quando entri | L'indirizzo in `base_url` non coincide con quelli registrati su Google Cloud (attenzione a `https`, `www` e sottocartelle). |
| "Si può entrare solo con un account della scuola" | Hai usato un account personale. Esci da Google e riprova con quello della scuola. |
| Un piano resta vuoto | Il nome della cartella non contiene PRIME/SECONDE/TERZE/QUARTE/QUINTE. Guarda la tabella in Gestione. |
| "Il collegamento al Drive non funziona più" | L'account che l'aveva collegato ha cambiato password o è stato disattivato. Ricollega da Gestione. |
| Un video non parte | Probabilmente non è MP4 (H.264). Convertilo e ricaricalo. |
| Un file nuovo non compare | Aspetta qualche minuto, oppure premi "Aggiorna adesso" in Gestione. |

## File del sito

| File | A cosa serve |
|---|---|
| `index.php`, `assets/` | Il sito: la scuola a piani e "Tutto il materiale" |
| `login.php`, `logout.php` | Accesso con l'account della scuola |
| `setup.php` | Pagina Gestione (solo amministratori) |
| `file.php`, `thumb.php` | Inviano i file e le anteprime, solo a chi ha fatto l'accesso |
| `app/lib.php` | Collegamento a Google e lettura dell'archivio |
| `app/sync.php` | Aggiornamento pianificato |
| `app/config.php` | Configurazione (contiene il segreto: non condividerlo) |
| `data/` | Elenco, copie dei file e collegamento a Google (se non hai spostato `data_dir`) |
