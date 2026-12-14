# HostIQ — installazione on-premises

Pacchetto per installare HostIQ sul **server del cliente** con Docker Compose.  
Stesso codice del cloud Core-One: cambiano solo le variabili d’ambiente e l’URL pubblico.

> **Non usare** `docker-compose.prod.yml` sul server cliente.  
> Quel file è per la piattaforma SaaS Core-One (rete proxy NPM, `APP_DEPLOY_MODE=cloud`).

---

## Requisiti

| Voce | Note |
|------|------|
| OS | Linux server consigliato (Windows Server / Docker Desktop ok per lab) |
| Docker | Engine + Compose **v2+** |
| Porte | **8090** → app HTTP (mappata su container `:80`); **3310** → MariaDB (solo se esposta) |
| DNS / TLS | Dominio o hostname interno; TLS a carico del reverse proxy del cliente (opzionale ma consigliato) |
| Risorse | ≥ 1 vCPU, ≥ 2 GB RAM, disco per volume MariaDB + `uploads/` |

phpMyAdmin (`8091`) è opzionale e **non** va in produzione cliente (`--profile tools` solo in lab).

---

## File rilevanti

| File | Ruolo on-prem |
|------|----------------|
| `docker-compose.yml` | Stack cliente: `app` + `db` (+ phpMyAdmin opzionale) |
| `.env.example` | Template → copiare in `.env` |
| `config.example.php` | Fallback se manca `config.local.php`; in Docker prevalgono gli **env** |
| `docker-compose.prod.yml` | **Solo** produzione Core-One — non per il cliente |

---

## Variabili d’ambiente

Copia il template e personalizza:

```bash
cp .env.example .env
# Windows: copy .env.example .env
```

### Obbligatorie / consigliate on-prem

| Variabile | Valore on-prem | Note |
|-----------|----------------|------|
| `APP_DEPLOY_MODE` | `onprem` | Accettati anche `on-prem` / `on_premises` (normalizzati a `onprem`) |
| `APP_BASE_URL` | URL pubblico reale, es. `https://hostiq.cliente.local` | Usato per link kiosk, mail, redirect. **Nessun** hostname Core-One nel runtime. |
| `DB_PASSWORD` | Password forte | Utente applicativo MariaDB |
| `DB_ROOT_PASSWORD` | Password forte | Root MariaDB nel container |
| `DB_USER` | default `hostiq` | Allineato a `docker-compose.yml` / MariaDB |
| `DB_NAME` | default `hostiq` | |

In compose locale/on-prem:

- `DB_HOST` è fissato a `db` (alias del servizio MariaDB sulla rete `hostiq_net`).
- `APP_BASE_URL` e `APP_DEPLOY_MODE` arrivano da `.env` (default compose: `http://localhost:8090` e `cloud` — **sovrascrivi** per on-prem).

Esempio `.env` minimo on-prem:

```env
DB_PASSWORD=cambia_questa_password
DB_ROOT_PASSWORD=cambia_anche_root
DB_USER=hostiq
DB_NAME=hostiq

APP_BASE_URL=https://hostiq.cliente.example
APP_DEPLOY_MODE=onprem
```

Timezone container: `Europe/Rome` (fissata in compose). Per altro fuso: estendere `environment` / `APP_TIMEZONE` in config.

---

## Avvio stack

Dalla root del repository:

```bash
docker compose up -d --build
```

Verifica:

```bash
docker compose ps
docker compose logs -f app
```

- App: `http://HOST:8090/` (o l’URL in `APP_BASE_URL` se c’è già un proxy)
- DB: porta host `3310` → `3306` nel container (chiudi la porta verso Internet in produzione)

Aggiornamento successivo:

```bash
git pull   # o copia pacchetto rilasciato
docker compose up -d --build
```

Stop:

```bash
docker compose down
```

I dati MariaDB restano nel volume Docker `hostiq_db_data`.

---

## Prima installazione (schema + admin)

`install.php` è **bloccato da remoto** (solo CLI o loopback sul server). Sul server cliente usa la CLI nel container:

```bash
docker compose exec app php install.php --user=admin --password='ScegliPasswordLunga!' --name='Amministratore'
```

Se ometti `--password`, ne viene generata una e stampata a console.

Esito tipico:

- utente `platform` iniziale creato (bootstrap)
- eventuale gate kiosk con URL basato su `APP_BASE_URL`

Poi apri `APP_BASE_URL/login.php` e completa branding / sedi / sale dalla console admin.

Installazione browser solo da **localhost** sul host Docker (es. tunnel SSH + `http://127.0.0.1:8090/install.php`).

---

## Reverse proxy (consigliato)

1. Esporre HostIQ solo sulla LAN o su `127.0.0.1:8090`.
2. Terminare TLS sul proxy del cliente (NPM, Traefik, IIS, nginx, …).
3. Impostare `APP_BASE_URL=https://nome-pubblico` **prima** di generare link kiosk / mail.
4. Inoltrare header `X-Forwarded-Proto` / `X-Forwarded-For` se il proxy li supporta (session cookie `Secure` e HSTS dipendono da HTTPS rilevato).

Non collegare la rete `proxy_network` di `docker-compose.prod.yml` salvo istruzioni Core-One: quella rete è specifica del datacenter SaaS.

---

## Differenze cloud vs on-prem

| | Cloud Core-One | On-prem cliente |
|--|----------------|-----------------|
| Compose | `docker-compose.prod.yml` | `docker-compose.yml` |
| `APP_DEPLOY_MODE` | `cloud` | `onprem` |
| `APP_BASE_URL` | URL SaaS (env) | URL del cliente |
| `DB_HOST` | `hostiq_db` (evita collisioni NPM) | `db` |
| Rete proxy | esterna (`PROXY_NETWORK`) | rete interna `hostiq_net` |
| Billing / platform UI | gestita da Core-One | non applicabile a questo pacchetto |

Il runtime PHP legge `APP_BASE_URL` e `DB_*` da environment (override su `config.local.php` / `config.example.php`). Non ci sono hostname SaaS cablati nel codice applicativo.

---

## Go-live checklist

Usa questa lista prima di consegnare l’ambiente al cliente.

### Infrastruttura

- [ ] Docker Engine + Compose v2 installati e avviati al boot
- [ ] `.env` creato da `.env.example` (file **non** in git)
- [ ] `APP_DEPLOY_MODE=onprem`
- [ ] `APP_BASE_URL` = URL definitivo (https consigliato), senza trailing slash problematico
- [ ] `DB_PASSWORD` e `DB_ROOT_PASSWORD` forti e diverse dai default di sviluppo
- [ ] `docker compose up -d --build` senza errori; `docker compose ps` healthy
- [ ] Porta MariaDB `3310` non esposta su Internet (firewall / bind locale)
- [ ] phpMyAdmin **non** attivo in produzione (`tools` profile spento)
- [ ] Backup pianificato del volume `hostiq_db_data` e della cartella `uploads/`
- [ ] Reverse proxy + certificato TLS verificati (se in uso)
- [ ] Orario host / container coerente (`TZ=Europe/Rome` o fuso cliente)

### Applicazione

- [ ] `docker compose exec app php install.php ...` eseguito con successo
- [ ] Login admin ok su `APP_BASE_URL/login.php`
- [ ] Branding cliente (nome, logo, colori) impostato in console
- [ ] Almeno una sede e un ingresso (gate) configurati
- [ ] URL kiosk apre correttamente (token gate, stesso host di `APP_BASE_URL`)
- [ ] Check-in / check-out ospite di prova ok
- [ ] Posta aziendale configurata se servono notifiche (Admin → Autenticazione aziendale); test invio
- [ ] Utenti reception / company_admin creati con privilegi minimi necessari
- [ ] `install.php` non raggiungibile da Internet (403 da remoto)

### Sicurezza e consegna

- [ ] Password root DB e admin applicativo consegnate via canale sicuro
- [ ] Account di default di lab ruotati o disabilitati
- [ ] Documentato chi fa aggiornamenti (`git pull` / pacchetto + `compose up --build`)
- [ ] Contatto escalation Core-One concordato (supporto pacchetto, non billing SaaS)

---

## Troubleshooting rapido

| Sintomo | Cosa controllare |
|---------|------------------|
| App non raggiunge il DB | `DB_HOST=db`, servizio `db` healthy, password allineate a `.env` |
| Link kiosk / mail puntano a localhost | `APP_BASE_URL` errato → aggiorna `.env`, `docker compose up -d` |
| `install.php` → 403 | Normale da remoto; usa CLI nel container |
| Porta 8090 occupata | Cambia mapping in `docker-compose.yml` (`"8080:80"`) e aggiorna `APP_BASE_URL` |
| Upload media falliscono | Permessi volume / limiti PHP già impostati in Dockerfile (fino ~260 MB) |

---

## Supporto

Documentazione prodotto generale: `README.md` in root.  
Questo file (`docs/ONPREM.md`) è il riferimento per il filone **HQ-Onprem** / pacchetto cliente.
