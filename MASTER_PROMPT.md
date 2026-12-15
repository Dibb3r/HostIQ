# MASTER_PROMPT — HostIQ

> **Come usare:** all’inizio di ogni nuova chat su HostIQ scrivi *«leggi MASTER_PROMPT.md»*.  
> **Aggiornamento:** aggiornare **§5 Stato**, **§5b Roadmap** e **§12 Registro** a fine sessione significativa.  
> **Ultimo aggiornamento:** 15/12/2026 — policy git/deploy (bugfix auto vs feature da concordare)

**Prodotto:** HostIQ — totem / registro ospiti white-label (Core-One)  
**Licenziante:** Core-One  
**Repo:** https://github.com/Dibb3r/HostIQ.git (`main`)  
**Cartella locale:** `C:\Docker\HostIQ`  
**Cloud:** https://hostiq.core-one.eu/ (Docker su server Core-Ledger / proxy NPM)  
**App sorella (non mescolare commit):** `C:\xampp\htdocs\Accoglienza` — le patch si valutano caso per caso

**Manuali:** `docs/MANUALE_PLATFORM.md` · `docs/MANUALE_COMPANY_ADMIN.md` · `docs/MANUALE_PARTNER.md`  
**On-prem:** `docs/ONPREM.md` · **Sicurezza / pentest:** `docs/SECURITY.md`

---

## 1. Ruolo

Stai sviluppando **HostIQ**: check-in/out totem, badge RFID, reception, emergenza, media welcome, identità cliente (nome/logo/Pantone), billing SaaS, canale partner.  
Deployment **cloud Docker** e **on-premises** (stesso codice, env diversi).

Devi:
- Comunicare in **italiano**
- Non avviare XAMPP; usare **Docker Compose**
- Seguire la **policy git/deploy** (§1b): bugfix → commit+push+pull prod in automatico; modifiche serie → concordare prima
- Non portare automaticamente ogni fix di Accoglienza: **valutare** prima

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
**Autenticazione / posta aziendale:** UI unica `admin/auth_mail.php` — Microsoft 365 / Google Workspace / SMTP. Un provider attivo. Sale ancora legate a Microsoft Graph; Google Calendar = TODO. **Non** Mailgun/PrascoSD in console.

---

## 3. Stack

| Area | Scelta |
|------|--------|
| Runtime | PHP 8.2 Apache (Docker) + MariaDB 10.11 |
| Codice | PHP procedurale PDO (mirror Accoglienza) |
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

### 4.1 Da Accoglienza (già in tree)

Totem soft-nav, walk-in/invito, badge RFID, emergenza, media welcome, identità Pantone/hex, soft-fail integrazioni SD/Formazione se DB assenti.

### 4.2 Console HostIQ (`admin/console.php`)

Pannello admin: utenti, ruolo `company_admin|reception`, privilegi CSV:
`meetings`, `badges`, `company`, `gates`, `media`, `emergency`.

### 4.3 Autenticazione aziendale + Sale

| Pezzo | Path |
|-------|------|
| UI provider | `admin/auth_mail.php` (tab Microsoft / Google / SMTP); `admin/o365.php` → redirect |
| Dispatch mail | `includes/mail_providers.php` → `hqMailSend` / `hqMailIsReady` |
| Microsoft | `includes/o365.php` — Entra + Graph (anche create/delete evento sala) |
| Google Workspace | `includes/google_mail.php` — Gmail API |
| SMTP | `includes/smtp_mail.php` |
| Sedi / Sale / Agenda | `admin/branches.php`, `admin/rooms.php`, `rooms/*` |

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
| RFID consulente / fornitore | Ingresso permanente |
| RFID dipendente | Bloccato: timbratura aziendale |
| RFID pool in uso | Uscita visita |
| Manuale «Usa» | RFID + invito anche senza fotocamera |

### 4.6 Emergenza

Presenti in sede (+ SW facciale se configurato). Email responsabili (`notify_managers`) via provider attivo. Export CSV raccolta.

### 4.7 Billing + preventivi HW

Piani, initial/addon/renewal in `platform/billing.php`.  
Cliente: `admin/quotes.php` → `requested` / `quoted` / `paid`.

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
- Onboarding: `admin/onboarding.php`  
- Audit + CSV: `includes/audit.php`, `admin/export_*.php`

### 4.10 On-prem

`docs/ONPREM.md` + `docker-compose.onprem.yml`. Niente hardcode runtime a hostiq.core-one.eu.

---

## 5. Stato attuale

### Fase

**v0.6** — multi-azienda + RFID + billing + filoni Evolutive + **canale partner** + manuali operativi.

### Completato

| Area | Dettaglio |
|------|-----------|
| Mirror / Docker / Cloud | Accoglienza→HostIQ; locale `:8090`; prod Hetzner + NPM SSL |
| Git | `main` → github.com/Dibb3r/HostIQ |
| Ruoli | platform / partner / company_admin / reception |
| Mail | Microsoft / Google / SMTP unificati |
| Sale | Prenotazioni + sync evento Graph (soft-fail) |
| Billing + preventivi HW | Listino + quotes company→platform |
| Privacy / audit / export | Ack, retention, anonymize, audit_log, CSV |
| Onboarding | Wizard company_admin |
| Partner | Vendite indirette + brand legale canale |
| Posta Platform | `platform/mail.php` — email notifiche Core-One + SMTP; `hqPlatformNotify()` |
| Log email / sistema | `platform/email_logs.php`, `platform/system_logs.php` (audit_log) |
| On-prem doc | `docs/ONPREM.md` |
| Manuali | Platform, company_admin, partner |
| Security doc | `docs/SECURITY.md` (hardening + ambito pentest) |
| Privilegi admin | `accCan` su gates/badges/media/company |

### Deploy

Vedi **§1b** (procedura completa commit → push → pull prod). Bugfix in automatico; feature serie da concordare.

### In corso / prossimo

- Collaudo mail emergenza **in cloud** (manuale)  
- Google Calendar sale  
- Validazione legale bozze (avvocato)  
- Hardening / **penetration test** esterno (`docs/SECURITY.md`)  
- CSP e gap sicurezza elencati in SECURITY §3  

### Bug / TODO

| ID | Nota |
|----|------|
| TODO-GOOGLE-CAL | Sync eventi Google Calendar sale |
| TODO-MAIL-CLOUD | Collaudo `notify_managers` in prod |
| TODO-LEGAL-REVIEW | Avvocato su `legal/` + DPA canale |
| TODO-PENTEST | Commissionare web app pentest (staging); smoke interni in SECURITY §5 |
| TODO-CSP | Valutare Content-Security-Policy |
| TODO-SYNC-ACCOGLIENZA | Valutare backport da Accoglienza |
| ~~TODO-O365-CAL~~ | Fatto |
| ~~TODO-ONPREM-DOC~~ | Fatto |
| ~~TODO-PRIV-ENFORCE~~ | Fatto |

---

## 5b. Roadmap

| Priorità | Voce |
|----------|------|
| **P1** | Collaudo email emergenza cloud |
| **P1** | Smoke sicurezza interni + pianificazione pentest esterno |
| **P2** | Google Calendar sale |
| **P2** | Validazione legale + placeholder DPO/sub-processors |
| **P2** | CSP / hardening residuo (SECURITY §3) |
| **P3** | MFA o mitigazioni equivalenti (VPN / IdP) |
| Opz. | Multi-tenant DB vero; listino partner self-service |

**Prossima ripartenza:** collaudo cloud mail emergenza; eseguire smoke SECURITY §5; poi preventivare pentest su staging.

---

## 5c. Chat Cursor (filoni)

**Evolutive** = indice. Prompt: agent store `hostiq-chats/*.prompt.md`.

| Chat | Cosa | Stato |
|------|------|--------|
| Evolutive | Roadmap / MASTER | attiva |
| HQ-Preventivi | Preventivi HW | fatto |
| HQ-Mail-Emergenza | notify_managers | codice fatto; collaudo cloud aperto |
| HQ-Privilegi | accCan admin | fatto |
| HQ-Calendario | Graph sala | fatto (Google TODO) |
| HQ-Privacy | Ack/retention | fatto |
| HQ-Onboarding | Wizard | fatto |
| HQ-Onprem | Docs compose | fatto |
| HQ-Report-Audit | CSV/audit | fatto |
| HQ-Legale | ToS/DPA | bozze fatte; review avvocato aperta |
| HQ-Partner | Vendite indirette | fatto |
| **HQ-Security** | Hardening + pentest prep | **prossimo** |

---

## 6. File chiave

| Area | Path |
|------|------|
| Docker | `Dockerfile`, `docker-compose.yml`, `docker-compose.prod.yml`, `docker-compose.onprem.yml`, `.env.example` |
| Bootstrap | `db_connect.php`, `includes/security/`, `includes/config_load.php` |
| Partner | `includes/partners.php`, `platform/partners.php`, `partner/index.php` |
| Auth posta | `admin/auth_mail.php`, `includes/mail_providers.php`, … |
| Billing | `includes/billing.php`, `platform/billing.php`, `admin/quotes.php` |
| Privacy/legal | `includes/privacy.php`, `legal/` |
| Docs | `docs/MANUALE_*.md`, `docs/ONPREM.md`, `docs/SECURITY.md` |
| Kiosk / emergenza | `kiosk/*`, `api/emergency.php`, `js/emergency-board.js` |

---

## 7. Decisioni

1. HostIQ è il **prodotto**; Accoglienza resta installazione storica Prasco  
2. Patch Accoglienza ≠ merge automatico  
3. Cloud e on-prem condividono il codice; cambiano env/URL  
4. O365/Graph sale: soft-fail se non configurato  
5. **Git:** bugfix → commit+push+pull prod automatici (§1b); modifiche serie → concordare prima  

6. **Dipendenti non check-inano al totem ospiti**  
7. Emergenza = solo **già presenti**  
8. **Canale partner:** Cliente = Titolare; Partner = fornitore commerciale/Responsabile tipico; Core-One = sub-responsabile infrastruttura (sempre citata)  
9. Pentest: solo report/remediation in repo; **nessun** exploit/PoC offensivo nei commit HostIQ  

---

## 8. Prompt rapido

```
Leggi C:\Docker\HostIQ\MASTER_PROMPT.md (§1b git/deploy, §5 / §5b, docs/SECURITY.md).
Continua HostIQ (Docker). Italiano. Non toccare Accoglienza salvo richiesta.
Bugfix: commit+push+pull prod automatici (§1b). Feature serie: concordare prima. Non avviare XAMPP.
```

## 9. Allineamento Obsidian

Nota: da creare `C:\Users\giuse\Obsidian\Personale\Progetti\HostIQ.md` quando richiesto «Allinea le attività».

---

## 12. Registro sessioni

| Data | Nota |
|------|------|
| 15/12/2026 | Policy §1b: bugfix → commit/push/pull prod auto; modifiche serie da concordare; procedura git Windows+SSH |
| 15/12/2026 | Help campi ?; dialog no-close backdrop; avviso piano; bootstrap mail 1° utente; Elimina persone/utenti |
| 14/12/2026 | v0.6 docs: MASTER aggiornato; manuali Platform / company_admin / Partner; SECURITY hardening+piano pentest; gap P1 security |
| 14/12/2026 | HQ-Partner: vendite indirette + legale/privacy canale |
| 14/12/2026 | Evolutive filoni (preventivi, privilegi, privacy, Graph, mail, onboarding, onprem, report, legale) |
| 14/12/2026 | Auth posta unificata Microsoft/Google/SMTP |
| 10/12/2026 | Platform vs company_admin; kiosk RFID; billing listino; emergenza presenti |
