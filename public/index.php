<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/app.php';

[$cfg] = boot();

$stylesVersion = (string) (filemtime(__DIR__ . '/assets/styles.css') ?: time());
$appJsVersion = (string) (filemtime(__DIR__ . '/assets/app.js') ?: time());

if (route_api($cfg)) {
    exit;
}
?>
<!doctype html>
<html lang="it">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Foto di Classe - Selezione Stampe</title>
  <link rel="stylesheet" href="assets/styles.css?ver=<?= rawurlencode($stylesVersion) ?>">
</head>
<body>
  <main class="layout">
    <header class="header">
      <h1>Foto di Classe</h1>
      <p>Seleziona il nominativo e indica quante stampe vuoi per ogni foto.</p>
    </header>

    <section id="family-login" class="card">
      <h2>Accesso Evento</h2>
      <div class="row">
        <input id="pin-input" type="password" placeholder="Inserisci PIN">
        <button id="pin-btn">Entra</button>
      </div>
      <p id="pin-msg" class="msg"></p>
    </section>

    <section id="session-bar" class="card hidden">
      <div class="toolbar">
        <div>
          <h2 id="event-title">Evento</h2>
          <p id="session-meta" class="msg"></p>
        </div>
        <div class="session-actions">
          <button id="return-global-admin-btn" class="secondary hidden">Torna ad admin globale</button>
          <button id="logout-btn" class="secondary">Logout</button>
        </div>
      </div>
    </section>

    <section id="family-app" class="hidden">
      <div class="card">
        <h2>1) Scegli il nominativo</h2>
        <select id="child-select"></select>
        <p id="child-msg" class="msg"></p>
        <p id="child-lock-msg" class="msg"></p>
      </div>

      <div class="card">
        <div class="toolbar">
          <h2>2) Scegli il <u>numero di stampe</u> per ogni foto</h2>
          <button id="reload-btn" class="secondary">Ricarica</button>
        </div>
        <p id="order-state" class="msg order-state"></p>
        <p class="msg">Per scaricare i file clicca sulla foto e seleziona "Scarica File".</p>
        <div id="autosave-panel" class="autosave-panel is-idle" role="status" aria-live="polite">
          <strong>Salvataggio automatico</strong>
          <span id="autosave-panel-text">Modifica le copie: l'ordine si salva da solo, senza pulsante Salva.</span>
        </div>
        <br />
        <p id="save-status" class="msg save-status-toast hidden" aria-live="polite"></p>
        <br />
        <div id="gallery" class="gallery"></div>
      </div>

      <div class="card">
        <div class="summary-heading">
          <h2 id="summary-title">Riepilogo ordine</h2>
        </div>
        <p class="summary-note">Quando il salvataggio va a buon fine, questo riepilogo mostra ci&ograve; che risulta registrato per il nominativo selezionato.</p>
        <div id="summary"></div>
        <div class="summary-save-footer">
          <span class="summary-saved-badge">Ordine salvato automaticamente</span>
        </div>
      </div>
    </section>

    <section id="admin-section" class="card admin hidden">
      <h2>Admin</h2>
      <p id="admin-msg" class="msg"></p>

      <div id="admin-panel" class="hidden">
        <h3>Nominativi (TXT, una riga per entry)</h3>
        <textarea id="children-content" rows="8"></textarea>
        <div class="row">
          <button id="children-save-btn">Salva nominativi</button>
          <button id="children-load-btn" class="secondary">Ricarica nominativi</button>
        </div>

        <h3>Stato ordine</h3>
        <div class="row">
          <label>
            Chiusura (YYYY-MM-DD HH:MM)
            <input id="deadline-input" type="text" placeholder="2026-06-15 23:59">
          </label>
          <label class="switch">
            <input id="open-input" type="checkbox">
            Ordini aperti
          </label>
        </div>
        <div class="row">
          <button id="settings-save-btn">Salva impostazioni</button>
          <button id="settings-load-btn" class="secondary">Ricarica impostazioni</button>
        </div>

        <h3>Foto in cartella FTP</h3>
        <div class="row">
          <button id="photos-check-btn" class="secondary">Controlla cartella foto</button>
          <span id="photos-count"></span>
        </div>

        <h3>Export</h3>
        <a href="api/admin/export?format=csv" target="_blank" rel="noopener">Scarica CSV selezioni</a><br>
        <a href="api/admin/export?format=script" target="_blank" rel="noopener">Scarica script ordine (hardlink con fallback copia)</a>
      </div>
    </section>

    <section id="global-admin-section" class="card admin hidden">
      <h2>Admin Generale</h2>
      <p class="msg">Riepilogo rapido degli ordini per evento.</p>
      <p id="global-admin-msg" class="msg"></p>
      <div id="global-admin-summary" class="global-admin-grid"></div>
    </section>

    <dialog id="image-dialog" class="image-dialog">
      <form method="dialog" class="image-dialog-inner">
        <button class="image-dialog-close" value="close" aria-label="Chiudi">&times;</button>
        <p id="image-dialog-save-status" class="msg save-status-toast hidden" aria-live="polite"></p>
        <div id="image-dialog-media" class="image-dialog-media is-loading">
          <div id="image-dialog-loading" class="image-dialog-loading" aria-live="polite">Caricamento immagine HD...</div>
          <img id="image-dialog-img" alt="Foto a schermo intero">
        </div>
        <p id="image-dialog-caption"></p>
        <div id="image-dialog-controls" class="image-dialog-controls">
          <div class="dialog-controls-left">
            <button type="button" id="image-prev-btn" class="secondary">&larr; Precedente</button>
            <button type="button" id="image-next-btn" class="secondary">Successiva &rarr;</button>
          </div>
          <div class="dialog-controls-center">
            <label for="image-qty-input">Copie da stampare</label>
            <input id="image-qty-input" type="number" min="0" max="99">
          </div>
          <div class="dialog-controls-right">
            <a id="image-download-link" class="download-btn" href="#" download>Scarica File</a>
          </div>
        </div>
      </form>
    </dialog>
  </main>

  <p class="footer"><b><a href="https://www.github.com/daelmaselli/foto-di-classe" target="_blank" rel="noopener">Foto di Classe</a></b> &egrave; un software sviluppato da Dael Maselli... con l'aiuto di GitHub Copilot 😉</p>

  <script src="assets/app.js?ver=<?= rawurlencode($appJsVersion) ?>"></script>
</body>
</html>
