# Contesto del progetto

Foto di Classe raccoglie gli ordini di stampe fotografiche per più eventi scolastici. Una famiglia entra con il PIN dell'evento, sceglie un nominativo e indica le copie desiderate; gli amministratori consultano ed esportano gli ordini.

## Vincoli funzionali e architetturali

- Backend PHP semplice senza framework; frontend senza compilazione; dati delle selezioni in SQLite.
- Ogni evento ha una cartella con `config/event.json`, `config/children.txt` e `photos/`; può avere `thumbnails/` con file omonimi.
- Nominativi e foto sono letti dal filesystem: nessuna tabella bambini o foto nel database. Le selezioni identificano i nominativi con stringhe e sono separate per evento.
- L'accesso usa PIN distinti per famiglia e amministratore dell'evento; è previsto anche un PIN amministratore globale opzionale.
- La scelta del nominativo è obbligatoria e resta bloccata fino al logout. Le famiglie possono modificare le quantità finché l'evento è aperto.
- La gallery mostra le foto, le quantità e un'anteprima ingrandita con navigazione e download; il riepilogo mostra le selezioni. Gli amministratori possono esportare gli ordini.
- Foto e nominativi vengono predisposti sul filesystem; nominativi identici rappresentano la stessa selezione.

`README.md` è il riferimento operativo per configurazione, avvio e test; `AGENTS.md` contiene le regole di lavoro. Aggiornare questo file quando cambiano obiettivi o vincoli.
