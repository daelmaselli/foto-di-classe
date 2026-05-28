# AI Context

## Obiettivo del progetto
Web app multi-evento per permettere ai genitori di scegliere quante stampe vogliono per ogni foto scolastica, usando un link unico e PIN diversi per evento.

Flusso richiesto:
1. La famiglia apre una URL unica.
2. Inserisce un PIN che seleziona automaticamente evento e ruolo.
3. Se il PIN è utente, seleziona il nominativo del figlio da un elenco predefinito (senza default, con placeholder iniziale).
4. Vede tutte le foto disponibili dell'evento.
5. Per ogni foto imposta il numero di stampe desiderate.
6. Le quantità si aggiornano in tempo reale anche nel riepilogo, che mostra le immagini.
7. Le foto si possono aprire a tutto schermo.
8. L'utente può fare logout per cambiare evento o rientrare come admin.
9. L'admin esporta poi un ordine unico aggregato.
10. Dopo la scelta del bambino, il campo resta bloccato fino al logout.
11. Nel full-screen della selezione si possono cambiare le copie e scorrere avanti/indietro.
12. Nel riepilogo le immagini sono solo visualizzazione (niente ingrandimento).
13. Le foto con almeno una stampa sono evidenziate in verde nella gallery.
14. Nel full-screen è disponibile il download del file ad alta risoluzione.
15. Le miniature in gallery/riepilogo possono arrivare da `thumbnails/` se presenti.

## Vincoli decisi con l'utente
- Backend in PHP semplice, senza framework.
- Frontend lato client, senza build step.
- Test locale con Docker Compose.
- Database SQLite.
- Nel database devono esserci solo le selezioni dei genitori, separate per `event_key`.
- Nessuna tabella per alunni.
- Nessuna tabella per file/foto.
- Ogni evento deve stare in `storage/events/<nomeevento>/` con `config/event.json`, `config/children.txt` e `photos/`.
- Opzionale: cartella `thumbnails/` nello stesso evento con stessi filename delle foto originali.
- Nessuna retrocompatibilita con `storage/config` e `storage/photos`.
- I nominativi devono stare in un file TXT, una riga per entry.
- Nel DB i nominativi sono salvati come stringa pura, non come ID/label.
- Le foto devono essere lette direttamente dal filesystem.
- Le foto vengono caricate via FTP nella cartella dedicata.
- Le famiglie possono modificare le quantità fino alla scadenza.
- Accesso famiglie con PIN unico per evento.
- Accesso admin con PIN admin per evento.
- Selezione bambino obbligatoria: prima voce `(SELEZIONA BAMBINO)`, errore se non scelta.
- PIN famiglia e bambino selezionato persistiti in cookie lato browser per riaprire/reload.

## Struttura dati attuale
### File esterni runtime
- `storage/events/<nomeevento>/config/event.json`: PIN utente/admin, stato evento, scadenza.
- `storage/events/<nomeevento>/config/children.txt`: nominativi, una riga per nome.
- `storage/events/<nomeevento>/photos/`: immagini disponibili.
- `storage/events/<nomeevento>/thumbnails/` (opzionale): miniature con filename identico a `photos/`.

### Database SQLite
Tabella unica: `selections`
Campi:
- `id`
- `event_key`
- `child_name`
- `photo_filename`
- `quantity`
- `updated_at`

Vincolo unico:
- `(event_key, child_name, photo_filename)`

## File principali creati
- `docker-compose.yml`: ambiente locale di test.
- `docker/nginx/`: configurazione nginx ufficiale.
- `docker/php-fpm/`: pool php-fpm low-memory con `pm=ondemand`.
- `docker/php/Dockerfile`: immagine PHP custom con estensioni e tuning inclusi a build-time.
- `public/index.php`: front controller + UI HTML.
- `public/.htaccess`: rewrite verso `index.php`.
- `public/assets/app.js`: logica client-side famiglia/admin.
- `public/assets/styles.css`: stile UI.
- `src/app.php`: configurazione, bootstrap SQLite, routing API, logica backend.
- `db/schema.sql`: schema minimale della tabella `selections`.
- `storage/events/default/config/event.json`: evento di default con pin utente/admin.
- `storage/events/default/config/children.txt`: file test nominativi.
- `README.md`: istruzioni di avvio e uso.

## Endpoint attuali
### Famiglia
- `GET /api/config`
- `POST /api/login`
- `POST /api/logout`
- `GET /api/children`
- `GET /api/photos`
- `GET /api/photo?file=...`
- `GET /api/selections?child_name=...`
- `POST /api/selections`
- `GET /api/summary?child_name=...`

### Admin
- `POST /api/admin/logout`
- `GET /api/admin/session`
- `GET /api/admin/children`
- `POST /api/admin/children`
- `GET /api/admin/photos`
- `GET /api/admin/settings`
- `POST /api/admin/settings`
- `GET /api/admin/export?format=csv`

## Stato attuale
MVP iniziale creato in `/Users/dmaselli/tmp/foto-di-classe`.

Implementato:
- struttura progetto
- docker compose
- backend PHP
- frontend base
- eventi multipli basati sul PIN inserito
- lettura nominativi da TXT per evento
- lettura foto da cartella per evento
- persistenza selezioni in SQLite con `event_key`
- area admin minima
- export CSV
- selezione bambino obbligatoria senza default
- aggiornamento riepilogo in tempo reale
- immagini apribili a tutto schermo
- logout per cambiare evento o ruolo
- ripristino accesso famiglia tramite cookie PIN+bambino
- blocco del nominativo dopo selezione fino al logout
- modifica copie direttamente nella modal full-screen con navigazione prev/next
- nella modal full-screen il textbox copie e evidenziato in verde quando il valore e > 0
- download HD dalla modal full-screen
- miniature opzionali da cartella `thumbnails/` per alleggerire gallery/riepilogo
- riepilogo non interattivo per ingrandimento immagini
- evidenziazione verde delle foto con quantità > 0

## Limiti noti / attenzioni
- PIN admin/famiglia sono ancora confrontati in chiaro nei file evento; non sono ancora hashati.
- Non c'è ancora rate limiting.
- Se nel TXT ci sono omonimi identici, condividono le stesse selezioni.
- Nessun upload foto da web: solo via FTP/cartella.
- Nessuna validazione avanzata del formato data deadline.
- Se non esiste almeno un `storage/events/<nomeevento>/config/event.json` valido, il login non puo funzionare.

## Test locale previsti
Comando atteso:
```bash
docker compose up --build
```
Poi aprire:
- `http://localhost:8080`

Credenziali di default attuali:
- PIN famiglia evento default: `1234`
- PIN admin evento default: `9999`

## Prossimi passi consigliati
1. Avviare il container e verificare che la home risponda.
2. Mettere alcune immagini reali in `storage/events/default/photos/` o in un nuovo evento sotto `storage/events/<nomeevento>/photos/`.
3. Verificare il flusso famiglia completo.
4. Verificare l'export CSV admin.
5. Migliorare sicurezza minima:
   - hash password/PIN
   - rate limiting
   - migliore validazione input
6. Valutare separazione di sessioni o codice famiglia se servono omonimi.

## Nota per IA futura
Non reintrodurre tabelle `children` o `photos` nel DB: l'utente ha chiesto esplicitamente di evitare anagrafiche DB e di usare solo stringhe pure dentro `selections`.
