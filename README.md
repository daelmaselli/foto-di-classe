# Foto di Classe (PHP + SQLite)

App semplice per raccolta ordini stampa foto scuola:
- eventi multipli selezionati dal PIN inserito
- PIN utente e PIN admin per ogni evento
- selezione nominativo da `config/children.txt`
- tutte le foto lette dalla cartella `photos/` dell'evento
- miniature opzionali da cartella `thumbnails/` (stesso nome file di `photos/`)
- varianti WebP cacheate on-demand per `thumb` e `display` (bounding box + qualità configurabili)
- quantità per foto salvate nel DB
- riepilogo con immagini visibili e aggiornamento in tempo reale
- anteprima full-screen delle foto
- dalla vista full-screen si può scaricare il file ad alta risoluzione
- ripristino automatico sessione famiglia via cookie (PIN + bambino)
- logout per cambiare evento o passare all'admin dello stesso evento
- dopo la selezione del bambino, nominativo bloccato fino al logout
- nel full-screen della gallery: navigazione avanti/indietro e modifica copie
- nel full-screen il textbox quantita diventa verde quando copie > 0
- nel riepilogo immagini non ingrandibili
- foto con almeno una copia evidenziate in verde nella selezione

## Requisiti implementati
- Nel DB ci sono solo le selezioni (`event_key`, `child_name`, `photo_filename`, `quantity`).
- Niente tabella alunni e niente tabella file.
- Ogni evento vive in `storage/events/<nomeevento>/`.
- Ogni evento ha `config/event.json`, `config/children.txt` e `photos/`.
- Ogni evento può avere facoltativamente `thumbnails/` con file omonimi alle foto originali.
- Il PIN selezionato determina l'evento e il ruolo (`family` o `admin`).
- Dropdown bambino con voce iniziale obbligatoria `(SELEZIONA BAMBINO)`.
- Se non viene selezionato un bambino viene mostrato errore e non si puo operare.
- PIN famiglia e bambino selezionato sono salvati in cookie (`SameSite=Lax`) per riaprire/reload.

## Avvio locale con Docker
Da questa cartella:

```bash
docker compose up --build
```

### Profilo low-memory (~495 MB RAM)

L'immagine include un profilo conservativo per server con RAM ridotta:
- Apache prefork limitato a `MaxRequestWorkers 3`
- PHP `memory_limit=128M`
- OPcache ridotto (`memory_consumption=32`)

File di tuning:
- `docker/apache/low-memory.conf`
- `docker/php/performance.ini`

Se hai errori di memoria durante resize immagini, aumenta `memory_limit` (es. `160M`).
Se vuoi piu concorrenza, aumenta `MaxRequestWorkers` sapendo che cresce la RAM totale usata.

Il compose e configurato in modalita restrittiva:
- filesystem del container in sola lettura (`read_only: true`)
- codice applicativo montato in sola lettura
- scrittura consentita solo su `storage/data/` (DB SQLite)
- `storage/events/` montata in sola lettura
- path runtime (`/tmp`, `/run`, sessioni PHP) in `tmpfs` interno al container

Nota: in questa modalita le API admin che modificano file evento (es. salvataggio `children.txt` o `event.json`) non possono scrivere su disco.

Apri:
- App: http://localhost:43180

Credenziali di default (modificabili in `docker-compose.yml`):
- evento `default`: `user_pin: 1234`, `admin_pin: 9999` in `storage/events/default/config/event.json`
- admin generale: `GLOBAL_ADMIN_PIN` in `docker-compose.yml` (cambialo subito in produzione)

## Deploy dietro Apache HTTPS su `/foto-di-classe`
Se sul server hai gia Apache esposto in HTTPS, puoi mettere questa app dietro reverse proxy su path.

1. Avvia il container su loopback (non esporre pubblicamente la porta):

```yaml
services:
   app:
      ports:
         - "127.0.0.1:43180:80"
```

2. Abilita i moduli Apache necessari sul server host:

```bash
sudo a2enmod proxy proxy_http proxy_wstunnel headers rewrite
sudo systemctl reload apache2
```

3. Nel VirtualHost HTTPS del sito aggiungi:

```apache
# Redirect comodo senza slash finale
RedirectMatch 302 ^/foto-di-classe$ /foto-di-classe/

# Reverse proxy verso il container
ProxyPass        /foto-di-classe/ http://127.0.0.1:43180/
ProxyPassReverse /foto-di-classe/ http://127.0.0.1:43180/

# Header opzionali ma utili
RequestHeader set X-Forwarded-Proto "https"
RequestHeader set X-Forwarded-Prefix "/foto-di-classe"
```

Con questa configurazione l'app risponde su:
- `https://miosito/foto-di-classe/`

## Dove mettere i dati
- Eventi: `storage/events/<nomeevento>/`
- Config evento: `storage/events/<nomeevento>/config/event.json`
- Nominativi: `storage/events/<nomeevento>/config/children.txt`
- Foto (jpg/jpeg/png/webp): `storage/events/<nomeevento>/photos/`
- Miniature opzionali: `storage/events/<nomeevento>/thumbnails/`
- Database SQLite per evento: `storage/data/<nomeevento>.sqlite` (es. `storage/data/default.sqlite`, `storage/data/2C.sqlite`)

## Generazione thumbnail (idempotente)
Esempio per evento `default` (richiede `magick`, ImageMagick):

```bash
EVENT=default && SRC="storage/events/$EVENT/photos" && DST="storage/events/$EVENT/thumbnails" && mkdir -p "$DST" && \
find "$SRC" -type f \( -iname '*.jpg' -o -iname '*.jpeg' -o -iname '*.png' -o -iname '*.webp' \) -print0 | \
while IFS= read -r -d '' f; do
   rel="${f#$SRC/}"; out="$DST/$rel"; mkdir -p "$(dirname "$out")"
   [ -f "$out" ] && continue
   magick "$f" -auto-orient -thumbnail '1200x1200>' -strip -quality 82 "$out"
done
```

Il comando e idempotente: se la thumbnail esiste gia, viene lasciata invariata.

## Varianti immagini WebP generate in cache

L'endpoint `api/photo` supporta varianti generate al volo e cacheate su disco:
- `variant=thumb` (usata in gallery/summary)
- `variant=display` (usata nella modale ingrandita)
- `variant=original` (default, file originale)

La configurazione e in testa a `src/app.php` nella costante `IMAGE_VARIANTS`:
- `max_width`
- `max_height`
- `quality`

Le varianti sono salvate in `storage/data/image-cache/<evento>/<variant>_w...h..._q..._webp/`.
Se cambi dimensioni o qualità, verra usata automaticamente una nuova sottocartella cache.

## Flusso rapido test
1. Copia qualche immagine in `storage/events/default/photos/`.
2. Avvia i container.
3. Entra con PIN in area famiglie.
4. Seleziona esplicitamente un nominativo (nessun default) e imposta quantità.
5. Se vuoi cambiare evento o entrare come admin, fai logout e inserisci il PIN giusto.
6. Area admin:
    - aggiorna nominativi
    - verifica conteggio foto
      - scarica CSV da `Export`
      - scarica script ordine da `Export`.

## Admin generale

Impostando `GLOBAL_ADMIN_PIN` puoi accedere a una dashboard admin generale che mostra, per ogni evento:
- numero di foto ordinate
- totale copie
- riepilogo rapido quantita per nominativo
- link per scaricare CSV e script ordine per quello specifico evento

L'accesso admin generale e separato dagli admin dei singoli eventi e non dipende dai PIN definiti in `event.json`.

## Export script ordine stampe

L'admin puo scaricare uno script shell da:
- `api/admin/export?format=script`

Lo script:
- legge lo snapshot corrente delle selezioni (`quantity > 0`)
- crea una cartella output in `storage/data/order-exports/<evento>/<timestamp>/`
- genera un file per ogni copia richiesta con nome:
   - `nomebambino_nomefileoriginale_copianumero.ext`
- prova prima a creare hardlink (`ln`) e, se non possibile, fa fallback automatico a copia (`cp -p`)

Uso tipico:

```bash
chmod +x export-ordine-*.sh
./export-ordine-*.sh
```

Opzionale (override percorsi):

```bash
SOURCE_DIR="/percorso/foto" OUTPUT_DIR="/percorso/output" ./export-ordine-*.sh
```

## Struttura evento
Esempio:

```text
storage/
   events/
      default/
         config/
            event.json
            children.txt
         photos/
```

`event.json` contiene almeno:
- `title`
- `user_pin`
- `admin_pin`
- `open`
- `deadline` (formato consigliato: `YYYY-MM-DD HH:MM`, per esempio `2026-06-10 23:00`)

Opzionale in `event.json`:
- `thumbnails_dir` (default: `thumbnails`)

## Note
- Se due righe in `children.txt` hanno lo stesso nome, condividono le stesse selezioni.
- Per evitare collisioni usa una stringa unica, es. `Rossi - Marco`.
- Non c'e piu retrocompatibilita con `storage/config` e `storage/photos`: vengono ignorate.
