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
4. **Posta** — link a Autenticazione aziendale (consigliata, **non obbligatoria**)

Non appena identità + sede + ingresso sono ok, la **console si sblocca da sola** (non serve un secondo click «Completa» se i tre pezzi ci sono già, es. cliente creato dal partner). La posta resta opzionale in un secondo momento.

---

## 3. Console e menu

| Area | Cosa fa | Chi la vede |
|------|---------|-------------|
| **Presenti / Registra / Storico** | Operatività quotidiana | Tutti gli utenti login del tenant |
| **Sale** | Prenotazioni e inviti (interni + esterni) | Admin, oppure reception con privilegio `meetings` |
| **Eventi** | Open day / convention: inviti QR, CSV, report | Admin, oppure reception con privilegio `meetings` |
| **Emergenza** | Punto di raccolta e notifiche | Admin, oppure reception con privilegio `emergency` |
| **Console** | Utenti login + link moduli | Solo **amministratore azienda** |
| **Anagrafiche** | Persone + ruoli H&S + (opzionale) accesso app | Solo admin |
| **Sedi** | Linguette **Sedi / Ingressi / Zone / Badge / Antenne Edge**. Sequenza sede → ingresso → badge. In Antenne Edge la sezione Collocazione indica azienda, sede e posizione di montaggio | Admin vede tutte le linguette. Reception vede solo **Ingressi** con `gates` e **Badge** con `badges` |
| **Sale riunioni** (config catalogo) | Sale per sede / calendario sala | Admin, oppure `meetings` |
| **Autenticazione aziendale** | Posta + WhatsApp | **Solo admin** (non basta `meetings`) |
| **Identità aziendale** | Nome, logo, Pantone/hex + privacy. Non crea utenti | Admin, oppure `company` |
| **Preventivi hardware** | Richiesta utenti / antenne / badge | Solo admin |
| **Schermo welcome** | Playlist media **solo di questa azienda** | Admin, oppure `media` |

In basso nella barra laterale c’è **Lingua**: Italiano, English, Français, Deutsch, Español. Il cinese non compare nell’app: vale solo sul totem.

### 3.1 Anagrafica ≠ utente di login

| Concetto | Dove | Cosa è |
|----------|------|--------|
| **Anagrafica** | Anagrafiche | Persona in sede (dipendente, fornitore, …): badge, presenti, ruoli H&S, lingua predefinita |
| **Accesso app** | Stesso form, sezione *Permessi app* | Crea/aggiorna l’account in `users` (Receptionist o Amministratore) |
| **Utenti** | Console → Utenti e privilegi | Solo chi ha un **login** |
| **Simula utenti** (Platform) | `platform/impersonate.php` | Solo account login attivi |

Il login reception si crea da **Anagrafiche → Permessi app**, non da Identità aziendale.  
Se la tipologia è **Dipendente**, **Azienda / ente** si compila da solo con il nome dell’azienda. Per visitatori, fornitori e altri l’ente si scrive a mano, se serve.  
La **lingua predefinita** dell’anagrafica è quella che il totem usa quando la persona inquadra il QR o il badge.

«Addetto evacuazione» (e gli altri ruoli sicurezza) **non** creano il login.  
Senza accesso app l’elenco Anagrafiche mostra **Senza login**: quella persona non compare in Console né in Simula utenti.

### 3.2 Privilegi reception (`accCan`)

CSV su utente: `meetings`, `badges`, `company`, `gates`, `media`, `emergency`.

| Privilegio | Sblocca |
|------------|---------|
| `meetings` | Nav **Sale**, **Eventi**, config **Sale riunioni**, prenotazioni |
| `badges` | Linguetta **Badge** dentro **Sedi** |
| `gates` | Linguetta **Ingressi** dentro **Sedi** |
| `media` | **Schermo welcome** |
| `company` | **Identità aziendale** (logo/colori) |
| `emergency` | Nav **Emergenza** (+ destinatari mail emergenza) |

**Non** sbloccati da `meetings`: Autenticazione aziendale, Sedi (anagrafica, Zone, Antenne Edge), Anagrafiche, Console, Preventivi.  
L’admin ha tutto. Brand (Pantone/hex) è **per tenant** in Identità aziendale; non “inquina” Platform/partner.

---

## 4. Autenticazione aziendale (posta + WhatsApp)

Solo **amministratore azienda** (o supporto Core-One / partner in ambiente cliente).  
Una reception con solo «Prenotazione sale» **non** vede questa voce.

### 4.1 Posta

Scegli **un solo** provider posta attivo:

| Provider | Tipico uso |
|----------|------------|
| Microsoft 365 | Inviti, calendario sala, link Teams |
| Google Workspace | Gmail + calendario sala + Meet |
| SMTP | Server mail generico |

Serve per inviti riunione e **email responsabili emergenza**.  
Stato «Attivo» + eventuale test (`MAIL_TEST_MODE` solo in lab).

### 4.2 WhatsApp (allerta presenti + avviso referente)

Tab **WhatsApp** in Autenticazione aziendale (Meta Cloud API):

Con WhatsApp attivo, oltre alle allerte emergenza, all’ingresso ospite HostIQ può avvisare il **referente** anche su WhatsApp (se ha cellulare in anagrafica), insieme alla mail `notify_host`. Utile anche in building Office Rent.

1. Phone Number ID + Access Token (system user) + nome template approvato Meta.  
2. Template consigliato: header **immagine** + body con `{{1}}` = messaggio pericolo, `{{2}}` = punto di raccolta.  
3. **Salva e verifica** / **Attiva**.

Senza template Meta approvato l’invio business-initiated non parte.

---

## 5. Kiosk e badge

- Il totem mostra nome azienda e sede del **varco** (token ingresso), anche se un admin è già loggato su un altro tenant.
- In basso a destra, sopra il pulsante emergenza, compare **Powered by Core-One Srl**.
- Sullo schermo idle ci sono le **bandiere** Italiano, English, Français, Deutsch, Español e 中文. Dopo il check-in il totem torna in italiano per il visitatore successivo.
- **Registrati** senza invito: il totem mostra nome e logo dell’azienda e chiede di compilare i campi. In **Chi lo riceve** digiti il referente: email e telefono compaiono **oscurati**. In **Dove si trova** vedi solo i luoghi configurati dell’azienda (zone e sale di **tutte** le sedi, anche se il varco è su un’altra sede). **Cantiere** compare solo se esiste almeno una zona cantiere.
- Dopo l’ingresso la conferma dice **«Attendi qui, il referente sta arrivando.»**
- Walk-in / invito QR: check-in ospite con **ack informativa privacy** obbligatorio.
- **Schermo welcome**: ogni azienda vede e modifica solo la propria playlist. Un video o una foto di un altro cliente non compare.  
- RFID **consulente/fornitore/cliente**: ingresso permanente (**referente interno obbligatorio**, scelto da menù dipendenti; email/telefono dal referente).  
- RFID **dipendente**: bloccato al totem ospiti (timbratura aziendale); selezioni il dipendente dall’anagrafica; **referente interno opzionale** (H&S / sicurezza).  
- RFID **ospite (pool)**: badge temporanei da lasciare in reception. In **Nuovo** scegli tipo Ospite, **numero**, **codice RFID** e gli ingressi di **una sola sede**. Al check-in walk-in/invito il visitatore si identifica e il totem dice **Prendi il badge n° X**. In visita entra ed esce solo dall’ingresso del check-in.  
- RFID **pool** già in uso: scansione = uscita visita; il badge torna libero.  
- Pulsante **Usa**: codice a mano anche senza fotocamera.  
- Sequenza: **sede → ingresso → badge**. Il badge è accettato solo sugli ingressi selezionati. Dipendenti, consulenti, fornitori e clienti possono avere varchi di **più sedi** della stessa azienda.

In **Sedi → Badge** vedi: **acquistati** (billing) · **registrati** · **liberi** (acquistati − registrati) · pool ospiti disponibili.  
Crea badge fisici fino agli slot liberi. **Ospite** = pool senza titolare; dipendenti / consulenti / fornitori / clienti si associano all’anagrafica (referente interno dove previsto).  
**Unicità in azienda:** numero badge, codice RFID e QR non si ripetono nello stesso tenant. Una persona = un solo badge RFID attivo. L’accesso al varco dipende dagli ingressi abilitati sul badge.

---

## 5a. Sale riunioni

Le prenotazioni si fanno **da HostIQ** (`Sale` → **Nuova riunione**), non da Outlook o Google Calendar: così agenda, inviti e QR restano allineati.

1. Scegli sala, titolo, data, ora di inizio e fine (slot da 30 minuti, con la durata come in Outlook).  
2. **Personale interno**: cerca e spunta i colleghi in Anagrafiche (serve l’email). Ricevono l’invito riunione, **senza** pass ospite.  
3. **Esterni**: email (una per riga). Con «Crea badge di invito» l’invito riunione include QR e codice per il totem.  
4. Con **Microsoft 365** attivo, in prenotazione compare **Aggiungi riunione Teams**: HostIQ crea il link e, se la sala ha la mailbox, scrive l’evento sul calendario della sala.  
5. Con **Google Workspace** attivo compare **Aggiungi Google Meet**: stesso flusso su Calendar/Meet. Autorizza anche lo scope Calendar sulla domain-wide delegation.  
6. Con **SMTP** non c’è tasto Teams/Meet: restano sala, inviti e QR.  
7. Se la posta aziendale non è collegata, gli inviti usano la **Posta Core-One** quando è attiva; se non è disponibile nessuna posta, la riunione si crea comunque e HostIQ mostra che gli inviti **non** sono partiti.

Una riunione creata solo in Outlook o Google **non** entra in HostIQ e **non** genera QR. In quel caso: crea (o ricrea) la prenotazione in HostIQ, oppure accogli l’ospite in walk-in.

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
| **Punti di raccolta** | Uno o più punti della sede. Uno è **predefinito** (chi non ha un ingresso, es. dipendente senza check-in). |
| **Messaggio di pericolo** | Testo WhatsApp ai presenti (`{{1}}`) |
| **Foto di tutti i punti** | Mappa/foto con tutti i punti, inviata come header template WhatsApp |
| **Allerta WhatsApp** | **Con tasto** (default, consigliato per i test) oppure **Automatico** all’avvio raccolta |

Ogni **ingresso** indica il punto di chi entra da lì. Ogni **antenna** sta su un punto e conferma l’arrivo lì. In allerta WhatsApp `{{2}}` è: prima il punto dell’ingresso usato, poi «Altri punti: …». La foto mostra tutti i punti.

I presenti ricevono solo i contenuti della **sede della raccolta**, così non si mescolano messaggi tra sedi diverse.

Assicurati che in **Anagrafiche** / check-in i cellulari siano valorizzati: senza telefono valido il destinatario viene saltato.

---

## 5d. Eventi (open day / convention)

Voce menu **Eventi** (`admin/events.php`) — admin o privilegio `meetings`.

1. **Crea evento** sulla sede (ingresso totem opzionale), date/ora, capienza opzionale, referente per le mail/WhatsApp di arrivo.  
2. Stato **Programmato** o **In corso**: nella finestra oraria il totem di quella sede/ingresso mostra **solo** «Ho un invito» (niente walk-in).  
3. **Invito singolo** o **Import CSV** (`nome,email,azienda,telefono`) → mail di **conferma registrazione** (evento, data, sede/indirizzo, ora, QR + codice); serve Autenticazione aziendale attiva.  
4. **Report** in dettaglio evento (attesi / in / out) + **Export CSV**. Capienza: avviso soft (non blocca il check-in).  
5. **Emergenza** = sempre quella della **sede** dell’evento (nessuna procedura separata).

Lo schermo welcome resta quello **di questa azienda** (Schermo welcome); in idle compare anche il **titolo evento** se live.

---

## 6. Emergenza

1. Configura WhatsApp (se usi l’allerta) e, per la sede, punti di raccolta, messaggio, foto di tutti i punti e modalità (§5c). Su ogni ingresso scegli il punto di chi entra da lì.  
2. Avvia raccolta sulla sede corretta.  
3. Segna presenti al sicuro / da recuperare.  
4. **Invia e-mail ai responsabili** → admin azienda + privilegio `emergency` + anagrafiche con ruolo H&S e email. Usa la **posta aziendale** se Attiva; altrimenti **Posta Core-One**. Ogni tentativo compare in Platform → **Log email** (contesto `emergency_managers`). Se la board mostra un errore, la mail **non** è partita.  
5. **Invia allerta WhatsApp ai presenti** (se modalità *Con tasto*) → cellulare dei presenti nello snapshot.  
   Se la sede è in modalità *Automatico*, il broadcast parte già all’avvio (soft-fail: la raccolta resta attiva anche se WhatsApp fallisce).

Se fallisce: controlla Autenticazione aziendale (posta e/o WhatsApp) e i numeri in anagrafica.

Export CSV: link in pagina emergenza (raccolta attiva) e presenti dalla home.

---

## 7. Preventivi add-on (utenti / antenne / badge / intervento)

**Preventivo add-on** (`admin/quotes.php`):

1. Indica incrementi **utenti fatturati** e/o antenne e/o badge e/o **intervento** di installazione/configurazione + nota per il fornitore.  
2. In pagina vedi due stime: **hardware one-shot** (incluso intervento, se richiesto) e **canone mensile in più** (utenti × €/utente; nessun one-shot sugli utenti). Se il listino intervento è ancora a zero, la stima dice che l’importo si definisce in offerta.  
3. Invia → *Richiesta cliente*. Flash e mail riportano anche il canone (es. `3,75 EUR / mese`), non solo HW a 0.  
4. **Vendita diretta:** Core-One emette l’offerta da Platform (**Invia offerta** → stato *quoted*).  
   **Canale partner:** l’offerta ufficiale la emette il **partner** da Offerte canale → **Invia offerta**.  
5. **Non esiste un pulsante «Accetta offerta» in HostIQ.** La conferma commerciale / fattura avviene fuori prodotto (email, contratto, ecc.).  
6. Opzioni HW in offerta: **acquisto one-shot** o **noleggio operativo** (12/24/36).  
7. Lo stock (utenti fatturati / antenne / badge) si aggiorna solo quando partner o Core-One fanno **Segna pagato**.

I prezzi mostrati al cliente sono **indicativi di listino**; con partner l’importo ufficiale include il markup del partner.

Quando l’offerta è emessa puoi scaricare il **PDF**. Sotto lo storico movimenti c’è lo **storico preventivi** (richiesta, offerta, PDF, pagato, annullato), anche se un movimento viene eliminato.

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

## 10. Badge e kiosk (stock vs disponibili)

- Lo **stock commerciale** (Preventivi / Segna pagato) alza `badges_qty` sull’azienda.  
- Al totem un badge è **disponibile** solo se esiste in magazzino RFID **e** non è già assegnato.  
- Se il cliente non ha pagato, o i badge non sono stati creati/assegnati, il kiosk può mostrare «nessun badge disponibile» anche con stock > 0 in preventivo.  
- Registra i badge da **Badge** dopo il pagamento: **Ospite** = pool (solo n° + RFID); permanenti = anagrafica.

## 11. Buone pratiche

- La pagina **Entra** (`/login.php`) è sempre brand **HostIQ** (non il nome/logo del tuo tenant).  
- Non condividere token kiosk in chiaro fuori dalla sede.  
- Reception con privilegi minimi: spunta solo i moduli necessari; verifica con Simula utenti.  
- Per dare un login: Anagrafiche → Permessi app ≠ «Nessun accesso» + email valida. Identità aziendale non crea l’utente reception.  
- Password: rispetta cambio obbligatorio al primo accesso.  
- Dopo variazioni posta o ingressi, fai una prova check-in.  
 
