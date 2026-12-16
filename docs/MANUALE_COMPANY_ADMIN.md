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
2. **Sede** — almeno una (tipo **Ufficio**, **Magazzino** o **Cantiere**)  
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
| **Anagrafiche** | Persone (dipendenti, fornitori, …) + ruoli sicurezza (RLS/RSPP/…) e accesso app |
| **Badge** | Stock RFID / permanenti |
| **Ingressi** | Totem, token, sede, fotocamera |
| **Sedi / Sale riunioni** | Struttura |
| **Zone** | Aree **ufficio / magazzino / cantiere**: dove si trova l’ospite (check-in, presenti, emergenza) |
| **Badge** | RFID: stock da badge acquistati; ospite/dipendente/consulente/fornitore/cliente |
| **Autenticazione aziendale** | Posta (Microsoft / Google / SMTP) + **WhatsApp** allerte emergenza |
| **Identità aziendale** | Nome, logo, Pantone/hex + privacy retention |
| **Preventivi hardware** | Richiesta antenne / badge a Core-One |
| **Schermo welcome** | Media kiosk |

I privilegi CSV (`meetings`, `badges`, `company`, `gates`, `media`, `emergency`) limitano cosa vede la **reception**.

In **Anagrafiche** puoi anche:
- assegnare **ruoli sicurezza** (RSPP, ASPP, RLS, preposto, addetti antincendio / primo soccorso / evacuazione);
- creare/aggiornare l’**accesso HostIQ** collegato all’email: Amministratore azienda oppure Receptionist + moduli (prenotazione sale, badge, emergenza, …) come in Console.

---

## 4. Autenticazione aziendale (posta + WhatsApp)

### 4.1 Posta

Scegli **un solo** provider posta attivo:

| Provider | Tipico uso |
|----------|------------|
| Microsoft 365 | Inviti + (sale) Graph |
| Google Workspace | Gmail via service account |
| SMTP | Server mail generico |

Serve per inviti riunione e **email responsabili emergenza**.  
Stato «Attivo» + eventuale test (`MAIL_TEST_MODE` solo in lab).

### 4.2 WhatsApp (allerta presenti)

Tab **WhatsApp** in Autenticazione aziendale (Meta Cloud API):

1. Phone Number ID + Access Token (system user) + nome template approvato Meta.  
2. Template consigliato: header **immagine** + body con `{{1}}` = messaggio pericolo, `{{2}}` = punto di raccolta.  
3. **Salva e verifica** / **Attiva**.

Senza template Meta approvato l’invio business-initiated non parte.

---

## 5. Kiosk e badge

- Walk-in / invito QR: check-in ospite con **ack informativa privacy** obbligatorio.  
- RFID **consulente/fornitore/cliente**: ingresso permanente (**referente interno obbligatorio**, scelto da menù dipendenti; email/telefono dal referente).  
- RFID **dipendente**: bloccato al totem ospiti (timbratura aziendale); selezioni il dipendente dall’anagrafica; **referente interno opzionale** (H&S / sicurezza).  
- RFID **ospite**: nome e cognome titolare, email, telefono, azienda + **referente aziendale** (menù referenti).  
- RFID **pool** già in uso: uscita visita.  
- Pulsante **Usa**: codice a mano anche senza fotocamera.

In **Badge** vedi: **acquistati** (billing) · **registrati** · **liberi** (acquistati − registrati) · pool ospiti disponibili.  
Crea badge fisici fino agli slot liberi; associali a dipendenti / ospiti / consulenti / fornitori / clienti e al referente.  
**Unicità in azienda:** numero badge, codice RFID e QR non si ripetono nello stesso tenant (vale per tutte le sedi, filiali e cantieri). Una persona = un solo badge RFID attivo.

---

## 5b. Modalità cantiere (RSPP)

HostIQ gestisce **ufficio, magazzino e cantiere** con gli stessi flussi. In **Sedi** imposta **Tipo sede** (un’azienda può avere HQ ufficio + magazzini + cantieri).

| Esigenza tipica RSPP | Come in HostIQ |
|----------------------|----------------|
| Ingresso con badge RFID | Badge permanenti / pool + totem |
| Fornitori / riunioni | Inviti e check-in con referente |
| Avviso a chi accoglie | Email automatica al responsabile (`notify_host`) — testo «Ospite in cantiere» |
| Criticità e punti di raccolta | Emergenza **per sede** (testo + foto) + WhatsApp/email + export CSV |

Cosa cambia sul cantiere: **lessico** (in cantiere / persone in cantiere) e **tema grafico totem**. In **Schermo welcome** carica foto reali del cantiere.  
Fuori scope in questa versione: checklist DPI, formatori obbligatori, app mobile capo cantiere.

---

## 5c. Sedi: punto di raccolta e allerta

In **Sedi → Modifica**, per **ogni** sede (ufficio, magazzino o cantiere):

| Campo | Uso |
|-------|-----|
| **Punto di raccolta (testo)** | Indicazione di *questa* sede (non riusare un testo unico per tutte) |
| **Messaggio di pericolo** | Testo WhatsApp ai presenti (`{{1}}`) |
| **Foto punto di raccolta** | Mappa/foto inviata come header template WhatsApp |
| **Allerta WhatsApp** | **Con tasto** (default, consigliato per i test) oppure **Automatico** all’avvio raccolta |

I presenti ricevono solo i contenuti della **sede della raccolta**, così non si mescolano messaggi tra sedi diverse.

Assicurati che in **Anagrafiche** / check-in i cellulari siano valorizzati: senza telefono valido il destinatario viene saltato.

---

## 6. Emergenza

1. Configura WhatsApp (se usi l’allerta) e, per la sede, messaggio + foto + modalità (§5c).  
2. Avvia raccolta sulla sede corretta.  
3. Segna presenti al sicuro / da recuperare.  
4. **Invia e-mail ai responsabili** → admin azienda + privilegio `emergency` (posta aziendale).  
5. **Invia allerta WhatsApp ai presenti** (se modalità *Con tasto*) → cellulare dei presenti nello snapshot.  
   Se la sede è in modalità *Automatico*, il broadcast parte già all’avvio (soft-fail: la raccolta resta attiva anche se WhatsApp fallisce).

Se fallisce: controlla Autenticazione aziendale (posta e/o WhatsApp) e i numeri in anagrafica.

Export CSV: link in pagina emergenza (raccolta attiva) e presenti dalla home.

---

## 7. Preventivi antenne / badge

**Preventivi hardware**:

1. Indica quantità utenti / antenne / badge + nota.  
2. Invia → stato *Richiesta cliente* (mail a Core-One; se sei sotto partner, anche al partner).  
3. Core-One o il partner emette il preventivo: **acquisto one-shot** oppure **noleggio operativo** (rate sull’HW + canone SaaS). A ogni cambio stato ricevete una mail.  
4. Lo stock aziendale si aggiorna quando l’ordine è *Pagato*.

I prezzi in pagina sono **indicativi di listino**.

---

## 8. Privacy

In **Identità aziendale**:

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
