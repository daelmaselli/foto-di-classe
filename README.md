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
cp .env.sample .env
docker compose up -d
```

Per configurazioni specifiche della macchina, come Traefik, usa il file
`docker-compose.override.yml`: Docker Compose lo carica automaticamente insieme
al file base e Git lo ignora. Se imposti `COMPOSE_FILE`, includi esplicitamente
anche l'override desiderato. Per rimuovere le porte del file base nell'override
si può usare `ports: !reset []` (richiede Docker Compose 2.24.4 o successivo).

Stack di default:
- `php` da build locale (`docker/php/Dockerfile`) basata su `php:8.6-fpm-alpine`
- `nginx` su `nginx:1.27-alpine`

### Configurazione `.env`

Il compose usa variabili da `.env`:
- `GLOBAL_ADMIN_PIN`: PIN admin globale (opzionale)
- `COMPOSE_FILE`: opzionale, per aggiungere override compose

Senza file `.env` vengono avviati sia `php` sia `nginx`.

Se vuoi avviare solo `php-fpm` (es. Apache host esistente), crea `.env` con:

```dotenv
COMPOSE_FILE=docker-compose.yml:docker-compose.no-nginx.yml
```

Nota sul build: le estensioni PHP (`gd`, `pdo_sqlite`) e la configurazione runtime (`logging.ini`, `performance.ini`, `zz-pool.conf`) sono integrate nell'immagine custom. Al primo `docker compose up --build` il build puo richiedere qualche minuto; poi i riavvii non reinstallano nulla.

### Profilo low-memory (~495 MB RAM)

Il compose include un profilo conservativo per server con RAM ridotta:
- PHP-FPM `pm=ondemand` (processi creati solo quando servono)
- `pm.max_children=8` con timeout idle breve
- PHP `memory_limit=128M`
- OPcache ridotto (`memory_consumption=32`)

File di tuning principali:
- `docker/php-fpm/zz-pool.conf`
- `docker/php/performance.ini`
- `docker/nginx/nginx.conf`

Se hai errori di memoria durante resize immagini, aumenta `memory_limit` (es. `160M`).
Se vuoi piu concorrenza, aumenta `pm.max_children` sapendo che cresce la RAM totale usata.

Modalita runtime del compose:
- codice applicativo montato in sola lettura
- scrittura DB solo su `storage/data/`
- `storage/events/` montata in sola lettura
- `nginx` in `read_only: true` con `tmpfs` per cache/runtime

Nota: in questa modalita le API admin che modificano file evento (es. salvataggio `children.txt` o `event.json`) non possono scrivere su disco.

Apri:
- App: http://localhost:43180

Credenziali di default (modificabili in `docker-compose.yml`):
- evento `default`: `user_pin: 1234`, `admin_pin: 9999` in `storage/events/default/config/event.json`
- admin generale: `GLOBAL_ADMIN_PIN` in `.env` (cambialo subito in produzione)

## Uso con Apache esistente (senza nginx)
Se vuoi usare un Apache gia installato, puoi tenere acceso solo `php-fpm` nel compose.

1. Configura `.env` per disattivare il servizio nginx:

```dotenv
COMPOSE_FILE=docker-compose.yml:docker-compose.no-nginx.yml
```

2. Avvia il compose:

```bash
docker compose up -d
```

`php-fpm` resta esposto solo in loopback host su `127.0.0.1:9000`.

3. Abilita i moduli Apache necessari sul server host:

```bash
sudo a2enmod proxy_fcgi rewrite alias headers
sudo systemctl reload apache2
```

4. Esempio configurazione Apache su path `/foto-di-classe/`:

```apache
# File applicazione presenti sul server host
Alias /foto-di-classe /var/www/foto-di-classe/public

<Directory /var/www/foto-di-classe/public>
    Require all granted
    Options FollowSymLinks
    AllowOverride None

    RewriteEngine On
    RewriteBase /foto-di-classe/
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule ^ /foto-di-classe/index.php [QSA,L]
</Directory>

# PHP verso il container php-fpm
ProxyPassMatch ^/foto-di-classe/(.*\.php(/.*)?)$ fcgi://127.0.0.1:9000/var/www/html/public/$1
```

Con questa modalita:
- Apache serve gli asset statici
- tutte le richieste PHP passano a `php-fpm` Docker

## Deploy dietro Apache HTTPS con nginx attivo su `/foto-di-classe`
Se preferisci mantenere `nginx` nel compose, Apache puo fare da reverse proxy HTTP verso `http://127.0.0.1:43180`.

1. Configura `.env` con profilo nginx attivo:

```dotenv
COMPOSE_PROFILES=nginx
```

2. Avvia stack completo:

```bash
docker compose up -d
```

3. Abilita moduli Apache:

```bash
sudo a2enmod proxy proxy_http headers rewrite
sudo systemctl reload apache2
```

4. Nel VirtualHost HTTPS aggiungi:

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

### Test automatici

Per compilare l'immagine ed eseguire i test di integrazione in un container
temporaneo, dalla cartella del progetto:

```bash
docker compose build php
docker run --rm -v "$PWD:/app:ro" -w /app foto-di-classe-php sh tests/run.sh
```

I test creano un evento, foto e database temporanei nel container; non usano
né modificano i dati reali. Verificano accesso, nominativi UTF-8, foto,
salvataggio, riepilogo ed export admin. Non sostituiscono una prova manuale
dell'interfaccia e dei percorsi di deploy.

### Prova manuale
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
