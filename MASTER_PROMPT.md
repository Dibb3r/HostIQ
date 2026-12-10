# MASTER_PROMPT — HostIQ

> **Come usare:** all’inizio di ogni nuova chat su HostIQ scrivi *«leggi MASTER_PROMPT.md»*.  
> **Aggiornamento:** aggiornare **§5 Stato**, **§5b Roadmap** e **§12 Registro** a fine sessione significativa.  
> **Ultimo aggiornamento:** 10/12/2026 — v0.1 (scaffold Docker da Accoglienza; console admin privilegi; cloud + on-prem)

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
Futuro: **Office 365** (sale, calendari, inviti QR/codice) configurabile dalla console.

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

### 4.3 Office 365 / Sale (futuro — non implementare finché non richiesto)

Pannello config Entra (tenant/client/secret), sync sale/calendari, inviti con QR/codice. Privilegio `meetings`.

### 4.4 On-prem

Documentare installazione compose sul server cliente; niente hardcode a hostiq.core-one.eu nel runtime (solo default env).

---

## 5. Stato attuale

### Fase

**v0.1 scaffold** — repo Docker operativo in locale; console privilegi; roadmap O365/on-prem.

### Completato

| Area | Dettaglio |
|------|-----------|
| Mirror | Copia da Accoglienza + brand HostIQ |
| Docker | Dockerfile, compose locale/prod, env — `hostiq_app`/`hostiq_db` up |
| Seed | Admin CLI: `install.php --user=admin` (HTTP install bloccato fuori loopback) |
| Git | Push `main` → https://github.com/Dibb3r/HostIQ.git |
| Console | Utenti + privilegi + card O365 placeholder |
| Identità | Nome/logo/Pantone (da Accoglienza) |

### In corso / prossimo

- Proxy prod hostiq.core-one.eu (NPM / Core-Ledger)  
- O365 sale/inviti  
- Hardening on-prem guide  
- Enforce privilegi sulle pagine admin  

### Bug / TODO

| ID | Nota |
|----|------|
| TODO-O365 | Config + Graph API sale/calendari/inviti |
| TODO-ONPREM-DOC | Guida install cliente |
| TODO-PRIV-ENFORCE | Applicare `accCan()` su admin pages oltre la console |
| TODO-SYNC-ACCOGLIENZA | Valutare backport patch da Accoglienza |
| TODO-DEPLOY-CLOUD | Collegare compose prod dietro proxy a hostiq.core-one.eu |

---

## 5b. Roadmap

| Priorità | Voce |
|----------|------|
| **P1** | Deploy cloud hostiq.core-one.eu |
| **P2** | Enforce privilegi su gates/badge/settings |
| **P2** | Office 365 panel + inviti |
| **P3** | Pacchetto on-prem (compose + README cliente) |
| Opz. | Multi-tenant DB vero (oggi 1 cliente / install) |

**Prossima ripartenza:** deploy cloud su Core-Ledger + smoke su https://hostiq.core-one.eu/ ; in locale già OK su :8090.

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
