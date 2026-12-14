# MASTER_PROMPT — HostIQ

> **Come usare:** all’inizio di ogni nuova chat su HostIQ scrivi *«leggi MASTER_PROMPT.md»*.  
> **Aggiornamento:** aggiornare **§5 Stato**, **§5b Roadmap** e **§12 Registro** a fine sessione significativa.  
> **Ultimo aggiornamento:** 14/12/2026 — v0.5.1 + mappa chat Evolutive (filoni sviluppo)

**Prodotto:** HostIQ — totem / registro ospiti white-label (Core-One)  
**Licenziante:** Core-One  
**Repo:** https://github.com/Dibb3r/HostIQ.git (`main`)  
**Cartella locale:** `C:\Docker\HostIQ`  
**Cloud:** https://hostiq.core-one.eu/ (Docker su server Core-Ledger / proxy NPM)  
**App sorella (non mescolare commit):** `C:\xampp\htdocs\Accoglienza` — le patch si valutano caso per caso

---

## 1. Ruolo

Stai sviluppando **HostIQ**: check-in/out totem, badge RFID, reception, emergenza, media welcome, identità cliente (nome/logo/Pantone).  
Deployment **cloud Docker** e **on-premises** (stesso codice, env diversi).

Devi:
- Comunicare in **italiano**
- Non avviare XAMPP; usare **Docker Compose**
- Commit + push su `main` dopo modifiche (salvo indicazione contraria)
- Non portare automaticamente ogni fix di Accoglienza: **valutare** prima

---

## 2. Obiettivo

Un’unica web app vendibile a più aziende: totem immersivo, desk reception, badge, raccolta emergenza, brand cliente.  
**Autenticazione / posta aziendale:** UI unica `admin/auth_mail.php` — Microsoft 365 (Entra/Graph), Google Workspace (Gmail API + service account), SMTP generico. Un provider attivo. Sale/calendari resource ancora legati a Microsoft; Google Calendar sale = step successivo. **Non** Mailgun/PrascoSD in console.

---

## 3. Stack

| Area | Scelta |
|------|--------|
| Runtime | PHP 8.2 Apache (Docker) + MariaDB 10.11 |
| Codice | PHP procedurale PDO (mirror Accoglienza) |
| Frontend | `css/app.css` + JS vanilla kiosk |
| Brand prodotto | HostIQ — `img/hostiq-*`, favicon |
| Brand cliente | Admin → Identità + Console privilegi |
| Auth | Sessione `HOSTIQSESSID`, path `/` |
| Security | `includes/security/bootstrap.php` (vendored) |
| Config | `config.local.php` + **env Docker** (`DB_*`, `APP_BASE_URL`, `APP_DEPLOY_MODE`) |

**Locale:** `http://localhost:8090` · PMA profilo tools `:8091` · DB host `:3310`  
**Prod:** `https://hostiq.core-one.eu` · `docker compose -f docker-compose.prod.yml`

### Deploy mode

- `APP_DEPLOY_MODE=cloud` — Core-One SaaS  
- `APP_DEPLOY_MODE=onprem` — server del cliente (stesso compose, URL/base diversi)

---

## 4. Funzionale

### 4.1 Da Accoglienza (già in tree)

Totem soft-nav, walk-in/invito, badge RFID, emergenza, media welcome, identità Pantone/hex, soft-fail integrazioni SD/Formazione se DB assenti.

### 4.2 Console HostIQ (`admin/console.php`)

Pannello admin: utenti, ruolo `admin|reception`, privilegi CSV:
`meetings`, `badges`, `company`, `gates`, `media`, `emergency`.

### 4.3 Autenticazione aziendale + Sale

| Pezzo | Path |
|-------|------|
| UI provider | `admin/auth_mail.php` (tab Microsoft / Google / SMTP); `admin/o365.php` → redirect |
| Dispatch mail | `includes/mail_providers.php` → `hqMailSend` / `hqMailIsReady` |
| Microsoft | `includes/o365.php` — Entra client credentials + Graph |
| Google Workspace | `includes/google_mail.php` — service account + domain-wide delegation + Gmail API |
| SMTP | `includes/smtp_mail.php` — host/porta/TLS/AUTH LOGIN |
| Sedi | `admin/branches.php` → tabella `branches` |
| Sale | `admin/rooms.php` → `meeting_rooms` (+ email resource O365) |
| Agenda | `rooms/index.php`, `rooms/book.php`, `rooms/view.php` |
| Ponte presenti | `hqSyncLocalBookings()` → `accSyncBooking` (badge QR) |

Privilegio `meetings`. Non dipende da PrascoSD. Mailgun solo fallback env esplicito HostIQ.

### 4.4 Ruoli admin (due livelli — UI separata)

| Ruolo | Chi | Cosa vede |
|-------|-----|-----------|
| `platform` | Core-One (tu) | Solo `platform/*` (tenant, utenti, pagamenti). Per configurare un cliente: Tenant → **Apri ambiente cliente** (banner + «Torna alla Platform»). |
| `company_admin` | Admin del cliente | Solo ambiente azienda (console, Entra, sedi, sale, ingressi…). Mai i pagamenti SaaS. |
| `reception` | Desk | Operatività presenti / kiosk |

Seed demo: `tools/seed_demo_company.php` → **Demo SpA**.

### 4.5 Kiosk / badge RFID

| Caso | Comportamento |
|------|----------------|
| Codice invito / QR pass | Check-in ospite (`go.php` → invito/out) |
| RFID **consulente / fornitore** | Sync badge digitale → form ingresso permanente (`consulente.php`) |
| RFID **dipendente** | **Bloccato** al totem: messaggio *usa la timbratura aziendale* (SW presenze) |
| RFID **pool** in uso | Uscita visita collegata |
| Manuale «Usa» | Funziona anche senza fotocamera; accetta RFID + invito + link |

`visits.category` / `badges.category`: `visitor|consultant|employee|supplier|client`.

### 4.6 Emergenza (punto di raccolta)

- Elenco = check-in in sede + dipendenti SW facciale (se API configurata). Niente badge permanenti «a prescindere».
- Pulsante **Invia e-mail ai responsabili**: stato raccolta (punto raccolta, chi ha avviato, chi ha controllato/inviato, da recuperare / al sicuro) ai `company_admin` e utenti con privilegio `emergency`.
- API: `action=notify_managers` in `api/emergency.php`.

### 4.7 Billing platform (Core-One)

| Pezzo | Regola |
|-------|--------|
| Piani | `platform/plans.php` — più piani; default **Piano base** 100 utenti × **0,50 EUR**/utente/mese |
| Acquisto iniziale | Antenne RFID (punti di raccolta) + badge; minimo badge = dipendenti + 20 |
| Canone mensile | **Solo utenti** × prezzo piano |
| Add-on | Nuovi utenti (alzano il canone), nuove antenne, nuovi badge |
| Ordini | `company_orders` + `company_payments`; UI `platform/billing.php` |

Prezzi antenna/badge si impostano nel listino (non hardcoded).

### 4.8 On-prem

Documentare installazione compose sul server cliente; niente hardcode a hostiq.core-one.eu nel runtime (solo default env).

---

## 5. Stato attuale

### Fase

**v0.5** — multi-azienda + kiosk RFID + listino billing (iniziale / add-on / rinnovo).

### Completato

| Area | Dettaglio |
|------|-----------|
| Mirror | Copia da Accoglienza + brand HostIQ |
| Docker | Locale `:8090` + prod Hetzner `/app/HostIQ` |
| Cloud | https://hostiq.core-one.eu — NPM host #5, LE `npm-4`, SSL OK |
| Seed | Admin cloud: `admin` (password in chat deploy); locale separato |
| Git | `main` → https://github.com/Dibb3r/HostIQ.git · server remote `git@github.com-coreledger:Dibb3r/HostIQ.git` |
| Console | Utenti + privilegi + link O365/sedi/sale |
| Sale | Modulo nativo sedi/sale/prenotazioni + Entra |
| Tenant | `companies` + ruoli platform / company_admin; seed Demo SpA |
| Mail | Provider: Microsoft / Google / SMTP (UI auth_mail); Mailgun solo se esplicito in HostIQ |
| Identità | Nome/logo/Pantone (da Accoglienza) |
| Kiosk RFID | Manuale «Usa» + lookup `rfid_code`; blocco dipendenti; fornitori/consulenti OK |
| Emergenza | Allineata ai presenti; email responsabili con punto raccolta + elenchi |
| Billing | Piani multipli; iniziale antenne+badge; rinnovo solo utenti; add-on |
| Preventivi HW | `admin/quotes.php` (company) → `requested`/`quoted` → platform `billing.php` emette/paga |
| Report / audit | CSV presenti + raccolta emergenza; `audit_log` + hook login/settings/utenti/badge/anagrafiche |
| Privacy | Informativa kiosk + ack; retention CLI/admin; anonymize visita/persona (`includes/privacy.php`) |
| Legale (bozza) | `legal/` ToS + DPA art. 28 — non vincolante; placeholder in `_common.php` da avvocato |
| Onboarding | Wizard `admin/onboarding.php` (brand/sede/ingresso/mail); flag `onboarding_completed` |
| Partner / canale | `partners` + `companies.partner_id`; platform `partners.php`; console `partner/`; legale/privacy brand partner + Core-One sub-processor |

### Lesson deploy

- Su rete NPM **non** usare `DB_HOST=db` (collisiona con Core-Ledger): usare **`hostiq_db`**.
- Proxy network: `core-ledger_core_ledger_net`.
- Aggiornare codice prod: `cd /app/HostIQ && GIT_SSH_COMMAND="ssh -i /root/.ssh/id_ed25519" git pull && docker restart hostiq_app`

### In corso / prossimo

- Eventi calendario su resource mailbox (Graph create event)  
- Google Calendar sync sale (dopo Gmail)  
- Hardening on-prem guide  
- Collaudo mail provider in cloud per notifica emergenza

### Bug / TODO

| ID | Nota |
|----|------|
| ~~TODO-O365-CAL~~ | Fatto 14/12: create/delete evento Graph su `o365_email` (soft-fail) |
| ~~TODO-ONPREM-DOC~~ | Fatto 14/12: `docs/ONPREM.md` + `.env.example` / README |
| ~~TODO-PRIV-ENFORCE~~ | Fatto 14/12: gates/badges/media/company + nav `media`/`emergency` |
| TODO-SYNC-ACCOGLIENZA | Valutare backport patch da Accoglienza |
| ~~TODO-MAIL-EMERGENCY~~ | Codice indurito 14/12 (`hqMailSend` + errori chiari); collaudo cloud ancora da fare a mano |
| TODO-GOOGLE-CAL | Sync eventi Calendar sale (parallelo TODO-O365-CAL) |

---

## 5b. Roadmap

| Priorità | Voce |
|----------|------|
| **P1** | Collaudo email emergenza in cloud (codice ready; test manuale) |
| ~~P1~~ | Preventivi hardware company→platform (`admin/quotes.php`) — fatto 14/12 |
| ~~P2~~ | Sync evento Graph sul calendario sala — fatto 14/12 |
| **P2** | Google Calendar sale (dopo collaudo Gmail) |
| ~~P2~~ | Enforce privilegi su gates/badge/settings — fatto 14/12 |
| ~~P2~~ | Privacy kiosk (ack + retention + anonymize) — fatto 14/12 |
| ~~P2~~ | Wizard onboarding company_admin — fatto 14/12 |
| ~~P3~~ | Pacchetto on-prem (`docs/ONPREM.md`) — fatto 14/12 |
| ~~P3~~ | Export CSV + audit log — fatto 14/12 |
| ~~P3~~ | Bozze ToS/DPA in `legal/` — fatto 14/12 (validare avvocato) |
| Opz. | Multi-tenant DB vero (oggi 1 cliente / install) |

**Prossima ripartenza:** collaudo cloud email emergenza; Google Calendar sale; validazione legale avvocato; commit smoke-test filoni Evolutive.

---

## 5c. Chat Cursor (filoni)

Una chat = un filone. **Evolutive** = indice/priorità. Prompt pronti nell’agent store: `hostiq-chats/*.prompt.md`.

| Chat | Cosa | Priorità |
|------|------|----------|
| **Evolutive** | Roadmap, MASTER_PROMPT, orchestrazione | — |
| **HQ-Preventivi** | Richiesta antenne/badge (company) → preventivo/ordine (platform) | P1 |
| **HQ-Mail-Emergenza** | Collaudo `notify_managers` + provider | P1 |
| **HQ-Privilegi** | Enforce `accCan()` su admin | P2 |
| **HQ-Calendario** | Evento Graph su sala (`o365_email`) | P2 |
| **HQ-Privacy** | Informativa kiosk, retention, anonymize | P2 |
| **HQ-Onboarding** | Wizard primo accesso company_admin | P2 |
| **HQ-Onprem** | Compose + README cliente | P3 |
| **HQ-Report-Audit** | Export CSV, report emergenza, audit log | P3 |
| **HQ-Legale** | Bozze ToS/DPA (da validare avvocato) | P3 |
| **HQ-Partner** | Vendite indirette: partner, margine, brand legale canale | P1 |

**Come aprire:** nuova Agent chat su `C:\Docker\HostIQ` → rinomina → incolla il `.prompt.md` del filone. Non mescolare scope tra chat.

---

## 6. File chiave

| Area | Path |
|------|------|
| Docker | `Dockerfile`, `docker-compose.yml`, `docker-compose.prod.yml`, `.env.example` |
| Bootstrap | `db_connect.php`, `includes/security/`, `includes/config_load.php` |
| Console | `admin/console.php` |
| Auth posta | `admin/auth_mail.php`, `includes/mail_providers.php`, `google_mail.php`, `smtp_mail.php`, `o365.php` |
| Brand | `includes/brand.php`, `admin/settings.php` |
| Dominio | `includes/visits.php`, `kiosk/*`, `includes/emergency.php` |
| Kiosk scan | `js/scan.js`, `kiosk/go.php`, `kiosk/consulente.php` |
| Emergenza UI | `js/emergency-board.js`, `api/emergency.php` |

---

## 7. Decisioni

1. HostIQ è il **prodotto**; Accoglienza resta installazione storica Prasco  
2. Patch Accoglienza ≠ merge automatico  
3. Cloud e on-prem condividono il codice; cambiano env/URL  
4. O365 solo su richiesta esplicita  
5. Commit/push automatici su questo repo  
6. **Dipendenti non check-inano al totem ospiti** — solo timbratura aziendale (SW)  
7. Emergenza conta solo chi è **già presente** (visite + SW), non tutti i badge anagrafici  

---

## 8. Prompt rapido

```
Leggi C:\Docker\HostIQ\MASTER_PROMPT.md (§5 / §5b).
Continua HostIQ (Docker). Italiano. Non toccare Accoglienza salvo richiesta.
Commit+push su Dibb3r/HostIQ. Non avviare XAMPP.
```

## 9. Allineamento Obsidian

Nota: da creare `C:\Users\giuse\Obsidian\Personale\Progetti\HostIQ.md` quando richiesto «Allinea le attività».

---

## 12. Registro sessioni

| Data | Nota |
|------|------|
| 14/12/2026 | HQ-Partner: vendite indirette (partners, ruolo partner, console, tenant.partner_id, ToS/DPA/privacy canale + dpa-canale) |
| 14/12/2026 | Evolutive: chiusi filoni Preventivi, Privilegi, Privacy, Calendario Graph, Mail-Emergenza, Onboarding, Onprem, Report/Audit, Legale (bozze) |
| 14/12/2026 | HQ-Preventivi: richiesta antenne/badge da company (`admin/quotes.php`) → preventivo platform; stati requested/quoted; mappa chat §5c |
| 14/12/2026 | Mappa chat filoni (§5c Evolutive): Preventivi, Privacy, Privilegi, Calendario, Mail-Emergenza, Onboarding, Onprem, Report, Legale + prompt store `hostiq-chats/` |
| 14/12/2026 | Autenticazione aziendale unificata: Microsoft + Google Workspace (Gmail) + SMTP; UI `admin/auth_mail.php`; locale only |
| 10/12/2026 | Platform vs company_admin; seed Demo; emergenza = solo presenti |
| 10/12/2026 | Kiosk: RFID in «Usa»; blocco badge dipendente; ENUM category esteso; email responsabili emergenza (punto raccolta + chi controlla + elenchi) |
| 10/12/2026 | Billing platform: listino piani, quote iniziale (antenne/badge), rinnovo mensile utenti, add-on |
