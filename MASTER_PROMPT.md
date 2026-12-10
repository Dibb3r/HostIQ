# MASTER_PROMPT — HostIQ

> **Come usare:** all’inizio di ogni nuova chat su HostIQ scrivi *«leggi MASTER_PROMPT.md»*.  
> **Aggiornamento:** aggiornare **§5 Stato**, **§5b Roadmap** e **§12 Registro** a fine sessione significativa.  
> **Ultimo aggiornamento:** 10/12/2026 — v0.3 (multi-azienda: platform Core-One + responsabili; seed Demo)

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
**Office 365 / Sale:** modulo nativo (sedi, sale, prenotazioni, inviti). Auth azienda in `admin/o365.php` (client credentials). Mail via Graph — **non** Mailgun/PrascoSD.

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

### 4.3 Office 365 / Sale (nativo HostIQ)

| Pezzo | Path |
|-------|------|
| Entra azienda | `admin/o365.php` + `includes/o365.php` |
| Sedi | `admin/branches.php` → tabella `branches` |
| Sale | `admin/rooms.php` → `meeting_rooms` (+ email resource O365) |
| Agenda | `rooms/index.php`, `rooms/book.php`, `rooms/view.php` |
| Mail | Graph `Mail.Send` dalla casella `o365_mail_from` (priorità su Mailgun) |
| Ponte presenti | `hqSyncLocalBookings()` → `accSyncBooking` (badge QR) |

Privilegio `meetings`. Non dipende da PrascoSD.

### 4.4 Ruoli admin (due livelli — UI separata)

| Ruolo | Chi | Cosa vede |
|-------|-----|-----------|
| `platform` | Core-One (tu) | Solo `platform/*` (tenant, utenti, pagamenti). Per configurare un cliente: Tenant → **Apri ambiente cliente** (banner + «Torna alla Platform»). |
| `company_admin` | Admin del cliente | Solo ambiente azienda (console, Entra, sedi, sale, ingressi…). Mai i pagamenti SaaS. |
| `reception` | Desk | Operatività presenti / kiosk |

Seed demo: `tools/seed_demo_company.php` → **Demo SpA**.

### 4.5 On-prem

Documentare installazione compose sul server cliente; niente hardcode a hostiq.core-one.eu nel runtime (solo default env).

---

## 5. Stato attuale

### Fase

**v0.1 scaffold** — repo Docker operativo in locale; console privilegi; roadmap O365/on-prem.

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
| Mail | Graph O365 priorità; Mailgun solo se esplicito in HostIQ |
| Identità | Nome/logo/Pantone (da Accoglienza) |

### Lesson deploy

- Su rete NPM **non** usare `DB_HOST=db` (collisiona con Core-Ledger): usare **`hostiq_db`**.
- Proxy network: `core-ledger_core_ledger_net`.
- Aggiornare codice prod: `cd /app/HostIQ && GIT_SSH_COMMAND="ssh -i /root/.ssh/id_ed25519" git pull && docker restart hostiq_app`

### In corso / prossimo

- Eventi calendario su resource mailbox (Graph create event)  
- Hardening on-prem guide  
- Enforce privilegi sulle pagine admin  

### Bug / TODO

| ID | Nota |
|----|------|
| TODO-O365-CAL | Scrivere evento su calendario sala (`o365_email`) via Graph |
| TODO-ONPREM-DOC | Guida install cliente |
| TODO-PRIV-ENFORCE | Applicare `accCan()` su admin pages oltre la console |
| TODO-SYNC-ACCOGLIENZA | Valutare backport patch da Accoglienza |

---

## 5b. Roadmap

| Priorità | Voce |
|----------|------|
| **P2** | Sync evento Graph sul calendario sala |
| **P2** | Enforce privilegi su gates/badge/settings |
| **P3** | Pacchetto on-prem (compose + README cliente) |
| Opz. | Multi-tenant DB vero (oggi 1 cliente / install) |

**Prossima ripartenza:** collaudo locale sedi → sale → prenotazione; poi `git pull` su cloud.

---

## 6. File chiave

| Area | Path |
|------|------|
| Docker | `Dockerfile`, `docker-compose.yml`, `docker-compose.prod.yml`, `.env.example` |
| Bootstrap | `db_connect.php`, `includes/security/`, `includes/config_load.php` |
| Console | `admin/console.php` |
| Brand | `includes/brand.php`, `admin/settings.php` |
| Dominio | `includes/visits.php`, `kiosk/*`, `includes/emergency.php` |

---

## 7. Decisioni

1. HostIQ è il **prodotto**; Accoglienza resta installazione storica Prasco  
2. Patch Accoglienza ≠ merge automatico  
3. Cloud e on-prem condividono il codice; cambiano env/URL  
4. O365 solo su richiesta esplicita  
5. Commit/push automatici su questo repo  

---

## 8. Prompt rapido

```
Leggi C:\Docker\HostIQ\MASTER_PROMPT.md (§5 / §5b).
Continua HostIQ (Docker). Italiano. Non toccare Accoglienza salvo richiesta.
Commit+push su Dibb3r/HostIQ. Non avviare XAMPP.
```

## 9. Allineamento Obsidian

Nota: da creare `C:\Users\giuse\Obsidian\Personale\Progetti\HostIQ.md` quando richiesto «Allinea le attività».
