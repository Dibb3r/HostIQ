# MASTER_PROMPT — HostIQ

> **Come usare:** all’inizio di ogni nuova chat su HostIQ scrivi *«leggi MASTER_PROMPT.md»*.  
> **Aggiornamento:** aggiornare **§5 Stato**, **§5b Roadmap** e **§12 Registro** a fine sessione significativa.  
> **Ultimo aggiornamento:** 02/01/2027 — Totem: Powered by Core-One Srl in basso a destra

**Prodotto:** HostIQ — totem / registro ospiti white-label (Core-One); **ufficio, magazzino, cantiere**; **eventi** + **office rent**  
**Licenziante:** Core-One  
**Repo:** https://github.com/Dibb3r/HostIQ.git (`main`)  
**Cartella locale:** `C:\Docker\HostIQ`  
**Cloud:** https://hostiq.core-one.eu/ (Docker su server Core-Ledger / proxy NPM)

**Manuali:** `docs/MANUALE_PLATFORM.md` · `docs/MANUALE_COMPANY_ADMIN.md` · `docs/MANUALE_PARTNER.md`  
**HW RFID / acquisti:** `docs/HARDWARE_RFID.md`  
**On-prem:** `docs/ONPREM.md` · **Sicurezza / pentest:** `docs/SECURITY.md`

---

## 1. Ruolo

Stai sviluppando **HostIQ**: check-in/out totem, badge RFID, reception, emergenza, media welcome, identità aziendale (nome/logo/Pantone), billing SaaS, canale partner, **sedi Ufficio/Cantiere**.  
Deployment **cloud Docker** e **on-premises** (stesso codice, env diversi).

Devi:
- Comunicare in **italiano**
- Non avviare XAMPP; usare **Docker Compose**
- Seguire la **policy git/deploy** (§1b): bugfix → commit+push+pull prod in automatico; modifiche serie → concordare prima
- Lavorare solo su questo repo HostIQ

---

## 1b. Git, commit e produzione (obbligatorio)

### Cosa fare in automatico vs cosa concordare

| Tipo di lavoro | Azione |
|----------------|--------|
| **Bugfix / correzione piccola** (UI rotta, mail, Tab, delete mancante, regressione, typo funzionale) | **Senza chiedere:** `commit` → `push` `origin/main` → **pull + restart in produzione** |
| **Modifica seria** (feature nuova, schema DB, billing/listino, sicurezza ampia, redesign UX, onboarding, partner, legale) | **Concordare** con Giuseppe prima di commit/push/prod. Implementare in locale; deploy solo dopo OK esplicito |
| **Dubbio** se è “bug” o “serio” | Chiedere in una riga, poi procedere |

Non includere in commit: `graphify-out/`, `.env`, segreti, `config.local.php` con credenziali.

### Procedura git (Windows / agente HostIQ)

```powershell
# 1) Controlla
git status -sb
git diff --stat
git log -3 --oneline

# 2) Stage solo i file della correzione (mai graphify-out)
git add path\to\file1 path\to\file2

# 3) Commit (PowerShell here-string; non usare bash HEREDOC)
git commit -m @'
Messaggio breve: perché / effetto utente.
'@

# 4) Push
git push origin main

# 5) Produzione (solo dopo push ok) — hostiq.core-one.eu
ssh -i C:\Users\giuse\.ssh\id_ed25519 -o BatchMode=yes -o StrictHostKeyChecking=accept-new root@138.199.192.226 "cd /app/HostIQ && GIT_SSH_COMMAND='ssh -i /root/.ssh/id_ed25519 -o StrictHostKeyChecking=accept-new' git pull --ff-only origin main && docker restart hostiq_app && git -C /app/HostIQ log -1 --oneline"
```

Rispondi in chat con: hash commit, conferma push, hash in produzione.

### Lesson rete Docker prod

- Su rete NPM: **`DB_HOST=hostiq_db`** (non `db`).
- Proxy: `core-ledger_core_ledger_net`.
- Comando equivalente on-server: `cd /app/HostIQ && GIT_SSH_COMMAND="ssh -i /root/.ssh/id_ed25519" git pull --ff-only origin main && docker restart hostiq_app`

---

## 2. Obiettivo

Un’unica web app vendibile a più aziende: totem immersivo, desk reception, badge, raccolta emergenza, brand cliente.  
Canale **diretto** (Core-One) e **indiretto** (partner rivende; Core-One fattura il partner).  
**Autenticazione aziendale:** UI `admin/auth_mail.php` — posta (Microsoft / Google / SMTP, un provider attivo) + **WhatsApp Business** (Meta Cloud API) per allerte emergenza. Sale: calendario + Teams se Microsoft, Calendar + Meet se Google. **Non** Mailgun in console.

---

## 3. Stack

| Area | Scelta |
|------|--------|
| Runtime | PHP 8.2 Apache (Docker) + MariaDB 10.11 |
| Codice | PHP procedurale PDO |
| Frontend | `css/app.css` + JS vanilla kiosk |
| Brand prodotto | HostIQ — `img/hostiq-*`, favicon |
| Brand cliente | Admin → Identità (+ logo tenant in UI/mail) |
| Auth | Sessione `HOSTIQSESSID`, path `/` |
| Security | `includes/security/bootstrap.php` (vendored) + `docs/SECURITY.md` |
| Config | `config.local.php` + **env Docker** (`DB_*`, `APP_BASE_URL`, `APP_DEPLOY_MODE`) |

**Locale:** `http://localhost:8090` · PMA profilo tools `:8091` · DB host `:3310`  
**Prod:** `https://hostiq.core-one.eu` · `docker compose -f docker-compose.prod.yml`

### Deploy mode

- `APP_DEPLOY_MODE=cloud` — Core-One SaaS  
- `APP_DEPLOY_MODE=onprem` — server del cliente (`docker-compose.onprem.yml` + `docs/ONPREM.md`)

---

## 4. Funzionale

### 4.1 Funzioni base (già in tree)

Totem soft-nav, walk-in/invito, badge RFID, emergenza, media welcome **per tenant** (`kiosk_media.company_id`), identità Pantone/hex. Ponti opzionali verso DB sale/formazione esterni: soft-fail se assenti (`SD_DB`, `FORMAZIONE_DB`).

### 4.2 Console HostIQ (`admin/console.php`)

Pannello admin: utenti, ruolo `company_admin|reception`, privilegi CSV:
`meetings`, `badges`, `company`, `gates`, `media`, `emergency`.
Il login si crea da **Anagrafiche → Permessi app**. Identità aziendale non ha più il form «Utente reception». Per un dipendente, Azienda/ente = nome azienda.

### 4.3 Autenticazione aziendale + Sale

| Pezzo | Path |
|-------|------|
| UI provider | `admin/auth_mail.php` (tab Microsoft / Google / SMTP / WhatsApp); `admin/o365.php` → redirect |
| Dispatch mail | `includes/mail_providers.php` → `hqMailSend` / `hqMailIsReady` |
| Microsoft | `includes/o365.php` — Entra + Graph (evento sala + Teams join) |
| Google Workspace | `includes/google_mail.php` — Gmail API; `includes/google_calendar.php` — Calendar + Meet |
| SMTP | `includes/smtp_mail.php` |
| WhatsApp | `includes/whatsapp.php` — Meta Cloud API, template emergenza |
| Sedi / Sale / Agenda | `admin/branches.php`, `admin/rooms.php`, `rooms/*` — prenota da HostIQ; picker interni + email esterne; QR solo esterni; tasto Teams (Microsoft) o Meet (Google) |
| Allerta per sede | `branches.assembly_point`, `alert_message`, foto (`muster.php`), `alert_mode` button\|auto |
| Tipo sede | `branches.site_kind` = `office` \| `warehouse` \| `cantiere` — lessico + tema kiosk; stessi flussi RFID/notify/emergenza |

### 4.4 Ruoli (UI separate)

| Ruolo | Chi | Cosa vede |
|-------|-----|-----------|
| `platform` | Core-One | `platform/*` (tenant, partner, piani, billing, utenti). Apri ambiente cliente → banner. |
| `partner` | Rivenditore | `partner/*` + ambienti dei soli suoi `companies.partner_id`. |
| `company_admin` | Admin cliente | Solo ambiente azienda. Mai billing SaaS globale. |
| `reception` | Desk | Operatività + privilegi CSV. |

Seed demo: `tools/seed_demo_company.php` → **Demo SpA**.

### 4.5 Kiosk / badge RFID

| Caso | Comportamento |
|------|----------------|
| Invito / QR | Check-in ospite (+ ack privacy) |
| Registrati senza invito | Nome/logo azienda; referente con email/telefono oscurati; «Dove si trova» solo luoghi configurati di tutta l’azienda; Cantiere solo se ci sono zone |
| Conferma ingresso | «Attendi qui, il referente sta arrivando.» |
| Lingua totem | Bandiere IT/EN/FR/DE/ES/ZH; dopo il check-in torna italiano. QR/badge usano `people.locale` |
| RFID consulente / fornitore / cliente | Ingresso permanente (referente interno obbligatorio) |
| RFID dipendente | Bloccato: timbratura aziendale; referente H&S opzionale |
| RFID ospite (pool) | Temporaneo riutilizzabile: n° + RFID + ingressi di **una** sede; titolare/referente al check-in visita |
| RFID pool in uso | Uscita visita solo sull’ingresso del check-in |
| Manuale «Usa» | RFID + invito anche senza fotocamera |

**Stock:** `companies.badges_qty` (acquistati) − badge registrati = **liberi**. Form Nuovo: ospite/pool · dipendente/consulente/fornitore/cliente (picker anagrafica) · referente da menù dipendenti dove previsto · **ingressi accettati**.  
**Unicità per azienda:** `badge_number` / `rfid_code` unici su `(company_id, …)`; QR token univoco; una persona → un RFID attivo.  
**Accesso varco:** tabella `rfid_badge_gates`. Sequenza sede → ingresso → badge. Consulente/fornitore/cliente/dipendente possono avere ingressi di più sedi; ospite no. Menu **Sedi** con linguette Sedi / Ingressi / Zone / Badge / Antenne Edge. Ogni linguetta compare solo a chi ha il permesso. Schermo welcome resta voce a parte.

### 4.6 Emergenza

Presenti nella sede/cantiere del gate (+ SW facciale se configurato). Se la raccolta resta attiva, i check-in successivi entrano in elenco.
- Email responsabili (`notify_managers`) via provider posta attivo.  
- **WhatsApp** ai presenti (`notify_onsite_whatsapp`): messaggio + foto punto raccolta **della sede**; modalità `button` (default, tasto board) o `auto` all’avvio.  
- Snapshot `emergency_people.phone`; foto pubblica `muster.php?b=&k=`. Export CSV. Lessico da `hqSiteLexicon*`.

### 4.7 Billing + preventivi HW

Piani, initial/addon/renewal in `platform/billing.php`.  
Lista ordini: colonna **Cliente** = nome azienda; costo in **Totale cliente**.  
Nuovo preventivo: chiede il **Cliente**; se il cliente ha più sedi attive, l’acquisto iniziale chiede la **Sede** (`company_orders.branch_id`). Un secondo iniziale per una nuova sede somma antenne e badge e non sostituisce il canone.  
Cliente: `admin/quotes.php` → `requested` / `quoted` / `paid`.  
Intervento installazione/configurazione: default `billing_plans.install_cents`, modificabile in offerta; one-shot anche con noleggio HW. Tablet e accessori (costo + nota) dal listino.  
PDF offerta commerciale (logo, intestazione, cliente, sede se presente, tabella, totali e IVA) archiviato in `uploads/quotes/` e servito da `quote_pdf.php`. Storico `company_order_events`.  
Creazione tenant: **utenti fatturati / max utenti** da `included_users` del piano (non default legacy 100/10). Dopo il salvataggio di un nuovo tenant il form si chiude e l’avviso resta sulla lista.

### 4.8 Partner / vendite indirette

| Pezzo | Path |
|-------|------|
| CRUD partner | `platform/partners.php` |
| Schema | `includes/partners.php` — tabella `partners`, `companies.partner_id`, `users.partner_id` |
| Console | `partner/index.php` |
| Legale canale | Partner = fornitore commerciale; Core-One = sub-responsabile (`legal/`, privacy kiosk, `legal/dpa-canale.php`) |

### 4.9 Privacy / legale / onboarding / report

- Privacy: ack kiosk, retention, anonymize — `includes/privacy.php`  
- Legale bozza: `legal/`  
- Onboarding: `admin/onboarding.php` (tipo sede Ufficio/Cantiere)  
- Audit + CSV: `includes/audit.php`, `admin/export_*.php`

### 4.10 On-prem

`docs/ONPREM.md` + `docker-compose.onprem.yml`. Niente hardcode runtime a hostiq.core-one.eu.

### 4.11 Modalità cantiere (RSPP)

| Pezzo | Dettaglio |
|-------|-----------|
| Modello | **Per sede:** `branches.site_kind` = `office` \| `warehouse` \| `cantiere` (HQ + magazzini + N cantieri ok) |
| Helper | `hqSiteLexicon*` in `includes/rooms.php` |
| UI | `admin/branches.php`, onboarding step sede |
| Runtime | Mail host «Ospite in cantiere»; kiosk `body.is-site-cantiere`; presenti lessico |
| Media | `kiosk_media` filtrato per `company_id` del tenant; hint in `admin/welcome.php`. Il media building Office Rent resta su `partner_id` |
| Fuori scope ora | DPI, playlist welcome per-sede, SMS (dopo WhatsApp) |

RFID / riunioni-fornitori / `accNotifyHost` / emergenza **già coprono** il caso RSPP.

### 4.12 Platform ops (posta, log, filtri)

| Pezzo | Path |
|-------|------|
| Posta Core-One | `platform/mail.php` + `includes/platform_mail.php` |
| Log email | `includes/mail_log.php` → `email_logs`; UI `platform/email_logs.php` |
| Log sistema | `platform/system_logs.php` su `audit_log` |
| Filtri liste | `includes/list_filters.php` — utenti (per azienda), tenant, partner, log |

### 4.13 Eventi (v1 in prodotto — tenant diretto/indiretto)

**Caso:** l’**azienda tenant** organizza open day / convention / riunione ampia sulla propria sede. Inviti singoli o CSV → QR/codice; sul totem, mentre l’evento è attivo, **solo** check-in invito; media welcome aziendali invariati + titolo evento; report; **stessa** emergenza della sede.

**Fuori v1:** fiera multi-azienda; badge giornata dedicato; blocco duro capienza; portale self-service iscritto.

| Pezzo | Dove |
|-------|------|
| Tabella `events` + `visits.event_id` | `includes/events.php` (ensure da `db_connect`) |
| Console tenant | `admin/events.php` (CRUD, invito, CSV, report/export) — nav admin/`meetings` |
| Totem invite-only + titolo | `kiosk/index.php`, `kiosk/menu.php`, `kiosk/walkin.php` |
| Check-in / notify | `accCheckInInvite` + `accNotifyHost` (host = referente evento); soft warn capienza |
| Lessico | `hqEventLexicon` se `event_id` o evento live sul gate (`hqSiteLexiconFor*`) |

### 4.14 Office Rent (v1 in prodotto — estensione canale partner)

**Caso:** operatore che **affitta uffici/sale** mette HostIQ a disposizione degli affittuari. L’Office Rent è un **partner** (`partners.kind=office_rent`); sotto di lui i **tenant** (`companies.partner_id`) sono le aziende affittuarie.

```text
Core-One
  └─ Partner «Office Rent SpA» (landlord)  ← crea building/sale/uffici; fattura listino canale
       ├─ Tenant Alpha  ← affitto assegnato; invita ospiti; riceve mail/WA «vienilo a prendere»
       └─ Tenant Beta
```

**Decisioni UX (17/12 — Giuseppe) — implementate v1:**

1. **Totem building** — idle: media/brand **Office Rent** (`kiosk_media.partner_id` + brand_label). Al QR invito: **logo tenant** affittuario. Avviso → referente affittuario (**email** `accNotifyHost` + **WhatsApp** se Meta collegato e `host_phone`).
2. **Spazi** — solo landlord: `or_spaces` + assign → sede/sala nel tenant (`partner/spaces.php`). Affittuario usa lo stock assegnato.

| Pezzo | Dove |
|-------|------|
| `partners.kind` | Platform → Vendite indirette |
| `or_spaces` + assign | `includes/office_rent.php`, `partner/spaces.php` |
| Gate building `gates.partner_id` | Totem da console OR |
| Idle brand OR / post-QR logo tenant | `kiosk/index.php`, `invito.php`, `taken.php` |
| Notify email + WA | `accNotifyHost` + `hqWhatsAppSendHostAlert` |

**Residuo:** storico rinnovi contratti; blocco UI sedi lato affittuario; DPA titolare=affittuario.

---

## 5. Stato attuale

### Fase

**v0.6** — multi-azienda + RFID + billing + filoni Evolutive + **canale partner** + manuali.  
**v0.6.1** — **cantiere** + posta/log platform + filtri liste + UX tenant (slug live, default piano).  
**v0.6.2** — WhatsApp allerta emergenza **per sede** (template Meta + foto muster + auto/button).  
**v0.6.3** — Anagrafiche (ruoli H&S + accesso app), Zone unificate (+ cantiere), billing UI/mail cliente.  
**v0.6.4** — Badge RFID (stock `badges_qty`, form Nuovo, unicità per azienda, QR HTML+TCPDF); Identità **aziendale**; Zone/cantiere; manuali.  
**v0.6.5** — Canale partner collaudato: prezzi HW 100% + canone×commission, noleggio, add-on utenti (canone in flash/mail), Invia offerta partner; brand per tenant; ACL reception (auth/sedi solo admin); barre sticky Apri ambiente (teal/cyan) vs Simula (arancio/indigo); docs allineati.  
**v0.6.6** — Login sempre HostIQ; onboarding auto-sblocco se sede+ingresso+identità ok; flash billing senza SMTP grezzo; payments ENUM `canceled`; manuali (no Accetta in-app; badge stock vs assegnati); tool E2E locale.  
**v0.6.7** — Dashboard hub Platform + Partner (KPI, andamenti Chart.js, problematiche, margini, preventivi aperti); `includes/stats.php`.  
**v0.6.8** — Listino ufficiale: Start/Base/Plus/Scale; antenna outdoor IP65 kit €549; badge €1,20; €/ut. aggressivo; architettura antenna→HTTPS cloud (no VPN default).  
**v0.6.9** — Antenne Edge: token per-device/sede (`edge_devices`, `api/emergency.php`); agent `edge/`; stats hub Platform/Partner in prod.  
**v0.6.10** — Compliance IT/UE: informativa privacy, accettazione ToS/DPA tenant, rate limit pubblici, IDOR emergency branch, password temp casuali, font OFL self-host, DSAR export admin, IVA esclusa in UI.  
**v0.6.11** — Multilingua: app IT/EN/FR/DE/ES; kiosk anche 中文; bandiere sul totem; lingua predefinita in anagrafica applicata al QR/badge.  
**v0.6.12** — Totem: registrazione chiara, luoghi di tutta l’azienda, conferma «attendi il referente». Welcome isolato per tenant. Billing: cliente e sede sull’acquisto iniziale. Login reception solo da Anagrafiche.

### Completato

| Area | Dettaglio |
|------|-----------|
| Dashboard Platform/Partner | Hub stile RepairTracker: KPI cliccabili, grafici billing/incassi/pipeline, code preventivi; Chart.js 4.4 |
| Docker / Cloud | HostIQ; locale `:8090`; prod Hetzner + NPM SSL |
| Git | `main` → github.com/Dibb3r/HostIQ · policy §1b |
| Ruoli | platform / partner / company_admin / reception |
| Mail tenant | Microsoft / Google / SMTP (`admin/auth_mail.php`) |
| WhatsApp emergenza | Meta Cloud API; messaggio/foto/mode per sede; board + auto |
| Sale | Prenotazioni + Graph/Teams e Google Calendar/Meet soft-fail |
| Billing + preventivi HW | Listino + quotes; tablet e accessori; intervento; PDF offerta (logo, anagrafiche, tabella, totali, IVA) + storico; mail cliente+Core-One(+partner); UI billing tab |
| Anagrafiche | Accesso app + privilegi + ruoli H&S (RLS/RSPP/…); dipendente → ente = nome azienda |
| Zone | Voce unica Ufficio / Magazzino / Cantiere; area visita `cantiere` |
| Badge RFID | Stock acquistati; form ospite/anagrafica/referente; unicità `(company_id, numero/RFID)`; 1 persona→1 badge; QR `badge.php` + TCPDF vendored |
| Identità aziendale | Nome/logo/Pantone (ex «Identità cliente»); Schermo welcome = playlist del solo tenant |
| Privacy / audit / export | Ack, retention, anonymize, audit_log, CSV |
| Onboarding | Wizard + auto-complete se prerequisiti ok; posta opzionale |
| Partner | Canale indiretto + offerte + Apri ambiente + markup/noleggio (collaudo OK) |
| Posta Platform | `platform/mail.php` + `hqPlatformNotify()` |
| Log email / sistema | `email_logs` + UI; `system_logs` |
| Filtri platform | Widget live utenti/tenant/partner/log |
| Cantiere | `site_kind`, lessico, tema kiosk, docs RSPP |
| On-prem / Manuali / Security | ONPREM + tre manuali + SECURITY.md |
| Privilegi | `accCan`: meetings≠auth/sedi; emergency→nav Emergenza; anagrafica≠login |
| UI contesto | Barre sticky Simula / Apri ambiente; tema HostIQ su Platform/partner home |
| Stats hub | `includes/stats.php` + `js/hq-charts.js`; home Platform/Partner arricchite |
| Office Rent v1 | Partner `kind=office_rent`, `or_spaces`, totem building, notify email/WA |
| Eventi v1 | `events` + inviti CSV/QR, totem invite-only, report, soft capienza, lexicon evento |
| Multilingua | `includes/i18n.php` + `lang/*`; selettore lingua app; bandiere kiosk; `people.locale` / `users.locale`; cinese solo totem |

### Deploy

Vedi **§1b**. Bugfix automatici; feature serie da concordare.

### In corso / prossimo

- Collaudo Edge su reader reale (PoE + badge al punto raccolta)  
- Collaudo dashboard Platform/Partner (KPI + Chart.js) in cloud  
- Collaudo sale / calendario / QR (già baseline)  
- Collaudo mail emergenza **in cloud**  
- Collaudo WhatsApp allerta (template Meta + numeri reali)  
- Collaudo cloud Sedi/Ingressi/Badge (ACL per varco)  
- Collaudo cloud preventivi: intervento, PDF, storico  
- Listino intervento: impostare l’importo in Platform → Piani (default 0)  

- Validazione legale (avvocato)  
- Hardening / **pentest** esterno  
- CSP (SECURITY §3)  
- (Opz.) Cantiere v2: DPI / media-muster per sede  
- Completare traduzione corpi ancora in italiano: eventi, sedi/ingressi/zone, schermo welcome, autenticazione posta, preventivi HW, sale admin, badge RFID, onboarding, Platform/partner, mail operative  

### Bug / TODO

| ID | Nota |
|----|------|
| TODO-MAIL-CLOUD | Collaudo `notify_managers` in prod |
| TODO-LEGAL-REVIEW | Avvocato su `legal/` + DPA canale |
| TODO-PENTEST | Pentest staging; smoke SECURITY §5 |
| TODO-CSP | Content-Security-Policy |
| TODO-CANTIERE-V2 | DPI / media welcome per-sede |
| TODO-WA-TEMPLATE | Collaudo template Meta + numeri reali (locale/cloud) |
| TODO-PARTNER-REVIEW | Revisione canale partner (console, tenant, billing indiretto, MANUALE_PARTNER) — **16/12** |
| ~~TODO-EVENTS-V1~~ | Fatto (events + CSV + totem invite-only + report + soft capienza) |
| ~~TODO-OFFICE-RENT-V1~~ | Fatto (kind + or_spaces + totem building + notify email/WA) |
| TODO-OFFICE-RENT-V2 | Storico rinnovi; lock sedi lato affittuario; DPA landlord |
| TODO-SMS | Canale SMS opzionale dopo WhatsApp |
| TODO-I18N-ADMIN | Tradurre corpi admin/platform/partner ancora in italiano (nav già multilingua) |
| ~~TODO-STATS-HUB~~ | Fatto (Platform + Partner) |
| ~~TODO-O365-CAL~~ | Fatto |
| ~~TODO-GOOGLE-CAL~~ | Fatto (outbound Calendar + Meet; inbound non in scope) |
| ~~TODO-ONPREM-DOC~~ | Fatto |
| ~~TODO-PRIV-ENFORCE~~ | Fatto |
| ~~TODO-CANTIERE-V1~~ | Fatto |
| ~~TODO-PLATFORM-MAIL-LOG~~ | Fatto |

---

## 5b. Roadmap

| Priorità | Voce |
|----------|------|
| **P1** | **Canale partner** — revisione console partner, tenant legati, listino/fatturazione indiretta, docs |
| **P1** | Collaudo email emergenza cloud |
| **P1** | Collaudo WhatsApp allerta (template Meta + foto sede) |
| **P1** | Smoke sicurezza + pianificazione pentest |
| **P2** | Validazione legale + DPO/sub-processors |
| **P2** | CSP / hardening residuo |
| **P2** | **Eventi v2** — multi-tenant / fiera cross-azienda se richiesto (§4.13) |
| **P2** | **Office Rent v2** — rinnovi / lock sedi affittuario / DPA (§4.14) |
| **P3** | MFA o equivalenti |
| **P3** | Cantiere v2 se richiesto RSPP |
| Opz. | Multi-tenant DB; listino partner self-service |
| P2 | Completare i18n pagine admin/platform/partner ancora in italiano |

**Vision 17/12:** Eventi **v1 shippato** (§4.13). Office Rent **v1** (§4.14).

---

## 5c. Chat Cursor (filoni)

**Evolutive** = indice.

| Chat | Cosa | Stato |
|------|------|--------|
| **Evolutive** | Roadmap / MASTER / badge / zone / partner next | **attiva** (v0.6.8 listino) |
| **Piani tariffari** | Listino HW outdoor + SaaS + antenna IP→cloud | **fatto** (deploy 16/12) |
| **Antenne Edge** | Token per-sede + agent HTTPS | **fatto** (deploy 16/12) |
| **Dashboard statistiche** | Hub Platform + Partner KPI/Chart.js | **fatto** (prod) |
| HQ-Preventivi | Preventivi HW | fatto |
| HQ-Mail-Emergenza | notify_managers | codice ok; collaudo cloud aperto |
| HQ-Privilegi | accCan admin | fatto |
| HQ-Calendario | Graph sala + Teams; Google Calendar + Meet | fatto |
| HQ-Privacy | Ack/retention | fatto |
| HQ-Onboarding | Wizard | fatto |
| HQ-Onprem | Docs compose | fatto |
| HQ-Report-Audit | CSV/audit | fatto |
| **Termini legali App** | Privacy art.13, ToS/DPA accept, footer, DSAR admin, a11y/font | **in corso** (bozze; review avvocato aperta) |
| HQ-Legale | ToS/DPA | assorbito in Termini legali App |
| HQ-Partner | Vendite indirette (base) | **revisione 16/12** |
| **HQ-Security** | Hardening + pentest | **prossimo** |

---

## 6. File chiave

| Area | Path |
|------|------|
| Docker | `Dockerfile`, `docker-compose*.yml`, `.env.example` |
| Bootstrap | `db_connect.php`, `includes/security/`, `includes/config_load.php` |
| Partner | `includes/partners.php`, `platform/partners.php`, `partner/index.php`, `docs/MANUALE_PARTNER.md` |
| Stats hub | `includes/stats.php`, `js/hq-charts.js`, `platform/index.php`, `partner/index.php` |
| Antenne Edge | `includes/edge_devices.php`, `admin/edge_devices.php`, `platform/edge_devices.php`, `edge/agent.php`, `api/emergency.php` |
| Badge RFID | `admin/rfid_badges.php`, `includes/rfid_badges.php`, `api/people_search.php`, `badge.php`, `includes/lib/tcpdf/` |
| Auth posta / WA | `admin/auth_mail.php`, `mail_providers.php`, `google_calendar.php`, `whatsapp.php`, `muster.php` |
| Posta / log platform | `platform/mail.php`, `includes/platform_mail.php`, `includes/mail_log.php`, `platform/email_logs.php`, `platform/system_logs.php` |
| Filtri | `includes/list_filters.php` |
| Sedi / cantiere | `includes/rooms.php`, `includes/rooms_schema.php`, `admin/branches.php` |
| Eventi | `includes/events.php`, `admin/events.php`, kiosk invite-only |
| Office Rent | `includes/office_rent.php`, `partner/spaces.php` |
| Billing | `includes/billing.php`, `platform/billing.php`, `admin/quotes.php` |
| Privacy/legal | `includes/privacy.php`, `legal/` |
| Docs | `docs/MANUALE_*.md`, `docs/HARDWARE_RFID.md`, `docs/ONPREM.md`, `docs/SECURITY.md` |
| Kiosk | `kiosk/*`, `api/emergency.php`, `css/app.css` (`.is-site-cantiere`) |
| i18n | `includes/i18n.php`, `lang/{it,en,fr,de,es,zh}.php` |

---

## 7. Decisioni

1. HostIQ è il **prodotto** Core-One  
2. Questo repo contiene solo HostIQ  
3. Cloud e on-prem: stesso codice, env diversi  
4. Calendario sale (Microsoft Graph/Teams o Google Calendar/Meet): soft-fail se non configurato  
5. **Git:** bugfix → commit+push+pull prod (§1b); feature serie → concordare  
6. **Dipendenti non check-inano al totem ospiti**  
7. Emergenza = solo **già presenti**  
8. **Canale partner:** Cliente = Titolare; Partner = fornitore commerciale; Core-One = sub-responsabile  
9. Pentest: solo report/remediation; **nessun** exploit/PoC in repo  
10. **Cantiere:** tipo a livello **sede**; v1 = lessico + tema; DPI solo su richiesta  
11. **Eventi / Office Rent:** verticali su inviti+QR+emergenza e su **canale partner** (non nuovi ruoli globali)  
12. **Office Rent UX:** totem idle = brand landlord; post QR = logo affittuario; mail avviso → affittuario; **spazi creati/riassegnati solo dal landlord**  
13. Feature serie: **concordare** prima di commit/prod (§1b) — Eventi v1 e Office Rent v1 già in prodotto 17/12  
14. **Sale:** prenotazione e inviti da HostIQ (picker interni + esterni). Sync ingresso da Outlook/Google Calendar non in questa fase. Tasto Teams o Meet in base al provider posta.  
15. **Lingue:** app = IT/EN/FR/DE/ES; kiosk = le stesse + 中文. Welcome totem torna in italiano per il visitatore successivo. QR/badge applicano `people.locale`.
16. **Welcome:** un cliente vede solo i propri media. **Acquisto iniziale:** ripetibile per una nuova sede; con più sedi la Platform chiede quale. **Login reception:** da Anagrafiche, non da Identità aziendale.

---

## 8. Prompt rapido

```
Leggi C:\Docker\HostIQ\MASTER_PROMPT.md (§1b git/deploy, §5 / §5b, docs/SECURITY.md).
Continua HostIQ (Docker). Italiano. Lavora solo su questo repo.
Bugfix: commit+push+pull prod automatici (§1b). Feature serie: concordare prima. Non avviare XAMPP.
Cantiere = branches.site_kind. Eventi v1 = §4.13. Office Rent v1 = §4.14.
```

## 9. Allineamento Obsidian

Nota: da creare `C:\Users\giuse\Obsidian\Personale\Progetti\HostIQ.md` quando richiesto «Allinea le attività».

---

## 12. Registro sessioni

| Data | Nota |
|------|------|
| 02/01/2027 | Totem: in basso a destra compare Powered by Core-One Srl, sopra il pulsante emergenza |
| 29/12/2026 | Manuali e MASTER allineati: kiosk 23/12, multilingua, welcome per tenant, billing cliente/sede, login da Anagrafiche, ente dipendente |
| 29/12/2026 | Anagrafiche: se Dipendente, Azienda/ente si compila col nome dell’azienda |
| 29/12/2026 | Identità aziendale: tolto il form Utente reception; il login si crea da Anagrafiche |
| 29/12/2026 | Schermo welcome: playlist isolata per tenant; un cliente non vede i media degli altri |
| 29/12/2026 | Preventivo Platform: chiede il cliente e, con più sedi, la sede dell’acquisto iniziale; un secondo iniziale somma HW senza sostituire il canone |
| 29/12/2026 | Billing: colonna Cliente = nome azienda; il costo è in Totale cliente |
| 29/12/2026 | Nuovo tenant: dopo il salvataggio il form si chiude e l’avviso resta sulla lista |
| 29/12/2026 | Totem: bandiere più larghe e CTA fuori dal tocco lingua sul tablet |
| 29/12/2026 | Listino: costo tablet e costo accessori con nota; il preventivo e il PDF li riprendono dal piano |
| 29/12/2026 | Git pull web: `.git` scrivibile da www-data, chiave in `/var/www/git-ssh`, alias GitHub nel container, placeholder uploads ripristinati |
| 29/12/2026 | Git pull: git nel container e codice di uscita PHP corretto, così il branch si legge |
| 29/12/2026 | Multilingua locale: kiosk bandiere IT/EN/FR/DE/ES/ZH, lingua predefinita anagrafica + auto QR, app senza cinese. Feature seria: niente commit/prod senza OK |
| 23/12/2026 | Totem conferma ingresso: «Attendi qui, il referente sta arrivando.» |
| 23/12/2026 | Totem: «Dove si trova» elenca zone e sale di tutta l’azienda, anche se il varco è su un’altra sede |
| 23/12/2026 | Totem Registrati: nome/logo azienda, referente con contatti oscurati, solo luoghi configurati |
| 22/12/2026 | PDF preventivo: offerta commerciale con logo HostIQ, intestazione, cliente, tabella articoli, totali e IVA |
| 22/12/2026 | Billing: «Nuovo preventivo»; al cambio piano si compilano utenti, badge minimi e intervento di listino |
| 22/12/2026 | Catalogo: Piano base legacy → Base; elenco tenant mostra il piano di listino; banner offerta iniziale solo senza materiale pagato |
| 22/12/2026 | Fix E2E: grafici dashboard in euro; margine noleggio (markup HW, canone solo SaaS); PDF prezzi cliente; Platform stima/noleggio; kiosk dal varco |
| 21/12/2026 | Antenne Edge: sezione Collocazione con azienda, sede, indirizzo e posizione di montaggio |
| 21/12/2026 | Git pull solo Platform Core-One; tolto dal menu amministratore azienda |
| 21/12/2026 | Sedi: linguette Zone e Antenne Edge; Schermo welcome resta fuori; ogni linguetta solo col permesso |
| 21/12/2026 | Stampa QR: badge personali senza etichetta Visitatore e senza «da non riconsegnare»; l’ospite resta con riconsegna |
| 21/12/2026 | Form badge: Ingressi accettati affiancati se c’è spazio; se vanno a capo lo spazio tra le voci resta stretto |
| 21/12/2026 | Deploy prod `a8be8ee`: sedi ACL + preventivi intervento/PDF/storico; cartella PDF chiusa sul volume uploads |
| 21/12/2026 | Preventivi: intervento listino modificabile in offerta, PDF archiviato, storico in app |
| 21/12/2026 | Sedi: linguette Sedi/Ingressi/Badge; badge accettato solo sugli ingressi scelti; ospite sulla visita |
| 21/12/2026 | Kiosk: scan QR non avviava la camera dopo soft-nav (scan.js prima di html5-qrcode); script in ordine + attesa libreria |
| 21/12/2026 | Kiosk: pulsante «Attiva fotocamera» (gesto utente) così Chrome chiede il permesso; il QR non usa il microfono |
| 21/12/2026 | Kiosk: scanner QR come Accoglienza Prasco — Html5Qrcode parte da solo; niente getUserMedia di prova che fermava la camera |
| 21/12/2026 | Kiosk: Html5Qrcode rifiutava facingMode+width+height (serve 1 solo vincolo); camera non partiva anche col permesso già dato |
| 21/12/2026 | Emergenza: raccolta Roma rimasta attiva dal 18/12 con elenco vuoto; i presenti dopo l’avvio ora entrano in raccolta |
| 19/12/2026 | Sale: l’invito ospite include QR e codice; il QR è inline nel messaggio |
| 19/12/2026 | Sale: inviti riunione usano Posta Core-One se il tenant non ha posta; flash se l’invio non parte |
| 19/12/2026 | Sale: orari data/inizio/fine stile Outlook; viste prenotazione/agenda/dettaglio più compatte |
| 19/12/2026 | Sale: Teams (Microsoft) e Google Calendar/Meet; tasto in base al provider posta |
| 19/12/2026 | Sale: picker personale interno + esterni; QR solo esterni; prenotazione da HostIQ (niente inbound Outlook/Calendar) |
| 19/12/2026 | De-branding: riferimenti a sviluppi precedenti rimossi da codice, commenti, asset e docs |
| 17/12/2026 | **Eventi v1:** `events` + inviti CSV/QR + totem invite-only + report + soft capienza (§4.13) |
| 17/12/2026 | **Office Rent v1:** kind + `or_spaces` + totem building + notify email/WA affittuario (§4.14) |
| 17/12/2026 | Office Rent UX fissata poi OK «Puoi partire»; Eventi v1 implementato stesso giorno |
| 17/12/2026 | Compliance Fase 2: privacy@, privacy.php, accept ToS/DPA, rate limit api/kiosk, emergency branch bind, password random, Source Sans 3, DSAR JSON admin, YouTube own-content check, IVA esclusa |
| 16/12/2026 | Docs HARDWARE_RFID.md (link acquisto antenne/badge + testo offerta) |
| 16/12/2026 | v0.6.9 Edge token per-sede + agent; stats hub Platform/Partner in prod |
| 16/12/2026 | Listino v0.6.8: Start/Base/Plus/Scale (ant. €549, badge €1,20, SaaS 0,29–0,49); upsert catalogo; deploy prod |
| 16/12/2026 | Dashboard statistiche Platform + Partner (hub KPI/Chart.js, stats.php); locale — deploy da OK |
| 16/12/2026 | E2E locale + fix login/onboarding/flash mail/cancel pay; manuali; deploy prod |
| 16/12/2026 | Partner: Elimina/Anonimizza; chiarito Collega (diretto→canale) |
| 16/12/2026 | Partner: anagrafica self-service, collega/scollega clienti, vista canoni/ordini; UX Nuovo/Preventivi |
| 16/12/2026 | Sessione partner (console UX); a fine sessione → privilegi utenti |
| 15/12/2026 | **Chiusura sera:** MASTER → v0.6.4; stop; **domani = partner** |
| 15/12/2026 | Identità cliente → Identità aziendale (menu/settings/onboarding/manuali) |
| 15/12/2026 | Badge: unicità per azienda (numero/RFID/QR/persona); QR pagina HTML + TCPDF vendored |
| 15/12/2026 | Badge: stock da badges_qty; form Nuovo ospite/anagrafica/referente; people_search API |
| 15/12/2026 | Anagrafiche permessi+H&S; Zone unificate+cantiere; mail preventivo al cliente; billing UI |
| 15/12/2026 | WhatsApp allerta emergenza per sede + manuali aggiornati; deploy cloud |
| 15/12/2026 | WhatsApp allerta emergenza per sede (auth_mail tab, branches muster, board notify) |
| 15/12/2026 | MASTER allineato v0.6.1: §4.11 cantiere, §4.12 platform ops, filtri, TODO/roadmap |
| 15/12/2026 | Modalità cantiere codice + docs RSPP |
| 14/12/2026 | Posta Core-One + email/system logs; filtri liste; UX tenant (piano→utenti, slug) |
| 15/12/2026 | Policy §1b git/deploy Windows+SSH |
| 15/12/2026 | Help campi ?; dialog; avviso piano; bootstrap mail 1° utente; Elimina persone/utenti |
| 14/12/2026 | v0.6 docs + SECURITY + partner + filoni Evolutive |
| 14/12/2026 | Auth posta unificata Microsoft/Google/SMTP |
| 10/12/2026 | Platform vs company_admin; kiosk RFID; billing; emergenza |
