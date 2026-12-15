# Manuale Responsabile azienda (company_admin)

Guida per l’amministratore del **cliente** HostIQ (non Core-One platform, non partner di canale).

---

## 1. Chi sei

Gestisci l’ambiente della tua azienda: sedi, ingressi/totem, badge, anagrafiche, identità (logo/colori), posta aziendale, sale, utenti reception, emergenza, preventivi hardware verso Core-One (o il tuo partner commerciale).

Non vedi: listino SaaS globale, altri tenant, area Platform, pagamenti multi-azienda.

---

## 2. Primo accesso (onboarding)

Se richiesto, il wizard `admin/onboarding.php` chiede:

1. **Identità** — nome azienda (non lasciare «Azienda»), logo/colori  
2. **Sede** — almeno una  
3. **Ingresso / totem** — almeno uno (token kiosk)  
4. **Posta** — link a Autenticazione aziendale (consigliata, non sempre obbligatoria)

Poi entri in **Console azienda**.

---

## 3. Console e menu

| Area | Cosa fa |
|------|---------|
| **Presenti / Registra / Storico** | Operatività quotidiana |
| **Sale** | Prenotazioni (se privilegio / piano) |
| **Emergenza** | Punto di raccolta e notifiche |
| **Console** | Utenti reception + link moduli |
| **Anagrafiche** | Persone (dipendenti, fornitori, …) |
| **Badge** | Stock RFID / permanenti |
| **Ingressi** | Totem, token, sede, fotocamera |
| **Sedi / Sale riunioni** | Struttura |
| **Autenticazione aziendale** | Microsoft / Google / SMTP (un provider attivo) |
| **Identità cliente** | Nome, logo, Pantone/hex + privacy retention |
| **Preventivi hardware** | Richiesta antenne / badge a Core-One |
| **Schermo welcome** | Media kiosk |

I privilegi CSV (`meetings`, `badges`, `company`, `gates`, `media`, `emergency`) limitano cosa vede la **reception**.

---

## 4. Posta aziendale

In **Autenticazione aziendale** scegli **un solo** provider attivo:

| Provider | Tipico uso |
|----------|------------|
| Microsoft 365 | Inviti + (sale) Graph |
| Google Workspace | Gmail via service account |
| SMTP | Server mail generico |

Serve per inviti riunione e **email responsabili emergenza**.  
Stato «Attivo» + eventuale test (`MAIL_TEST_MODE` solo in lab).

---

## 5. Kiosk e badge

- Walk-in / invito QR: check-in ospite con **ack informativa privacy** obbligatorio.  
- RFID **consulente/fornitore**: ingresso permanente.  
- RFID **dipendente**: bloccato al totem (timbratura aziendale).  
- RFID **pool** già in uso: uscita visita.  
- Pulsante **Usa**: codice a mano anche senza fotocamera.

---

## 6. Emergenza

1. Avvia raccolta sul punto configurato.  
2. Segna presenti al sicuro / da recuperare.  
3. **Invia e-mail ai responsabili** → admin azienda + privilegio `emergency`.  

Se fallisce: controlla provider posta e messaggio errore in Autenticazione aziendale.

Export CSV: link in pagina emergenza (raccolta attiva) e presenti dalla home.

---

## 7. Preventivi antenne / badge

**Preventivi hardware**:

1. Indica quantità utenti / antenne / badge + nota.  
2. Invia → stato *Richiesta cliente* (mail a Core-One; se sei sotto partner, anche al partner).  
3. Core-One emette il preventivo e conferma il pagamento (a ogni cambio stato ricevete di nuovo una mail operativa).  
4. Lo stock aziendale si aggiorna quando l’ordine è *Pagato*.

I prezzi in pagina sono **indicativi di listino**.

---

## 8. Privacy

In **Identità cliente**:

- Testo informativa (vuoto = testo predefinito HostIQ, con eventuale menzione partner/Core-One)  
- Giorni di retention e modalità `anonymize` / `delete`  
- Pulsante «Esegui retention ora»  

Da Storico / Anagrafiche: **Anonimizza** su richiesta (diritti interessato).  
CLI (IT): `php scripts/privacy_retention.php [--dry-run]`.

---

## 9. Documenti legali

Footer → **Legale (bozza)**: Termini e DPA.  
Se sei sotto un **partner di canale**, nelle bozze compare il partner come fornitore commerciale e Core-One come infrastruttura.  
Non sono contratti firmati finché non validati legalmente.

---

## 10. Buone pratiche

- Non condividere token kiosk in chiaro fuori dalla sede.  
- Reception con privilegi minimi.  
- Password: rispetta cambio obbligatorio al primo accesso.  
- Dopo variazioni posta o ingressi, fai una prova check-in.  
