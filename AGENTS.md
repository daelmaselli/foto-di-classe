# Indicazioni per lavorare su Foto di Classe

- Leggere `README.md` per configurazione, avvio e test; `AI_CONTEXT.md` riassume obiettivi e vincoli funzionali.
- Per ogni modifica di comportamento aggiungere o aggiornare test significativi, includendo i casi di errore e le regressioni rilevanti. Eseguire almeno i test descritti nel README quando applicabili e comunicare eventuali verifiche non eseguite.
- Mantenere aggiornato il README quando cambiano configurazione, dipendenze, avvio, deploy, procedure di test o funzionalità documentate. Aggiornare `AI_CONTEXT.md` se cambiano obiettivi o vincoli; evitare di duplicare istruzioni operative.
- I test devono usare dati fittizi e isolati, senza modificare eventi, foto, ordini o configurazioni reali. Non includere PIN reali o dati personali nei test e nei log.
- Conservare l'architettura concordata: PHP senza framework, SQLite solo per le selezioni, nominativi e foto su filesystem; non introdurre tabelle per bambini o foto senza una richiesta esplicita.
- Le configurazioni locali e le credenziali non vanno versionate. Non avviare, ricreare o interrompere servizi in produzione senza autorizzazione esplicita.
