# HostIQ — installazione on-premises

Pacchetto per installare HostIQ sul **server del cliente** con Docker Compose.  
Stesso codice del cloud Core-One: cambiano solo le variabili d’ambiente e l’URL pubblico.

> **Non usare** `docker-compose.prod.yml` sul server cliente.  
> Quel file è per la piattaforma SaaS Core-One (rete proxy NPM, `APP_DEPLOY_MODE=cloud`).  
> **Non usare** `docker-compose.yml` (lab) in consegna: monta il source. Usa **`docker-compose.onprem.yml`**.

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
| `docker-compose.onprem.yml` | **Stack cliente sealed**: codice in image, volume solo `uploads` + DB |
| `docker-compose.yml` | Solo lab/dev (bind-mount source) — non in consegna |
| `Dockerfile` | `COPY` del codice in image + entrypoint uploads |
| `.env.example` | Template → copiare in `.env` |
| `config.example.php` | Fallback se manca `config.local.php`; in Docker prevalgono gli **env** |
| `scripts/install-onprem.sh` | Installer Ubuntu (usa il compose sealed) |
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

## Installer automatico (Ubuntu)

Su un server Ubuntu nuovo (o con Docker già presente), dalla root del pacchetto/repo:

```bash
sudo bash scripts/install-onprem.sh \
  --url https://hostiq.cliente.example \
  --company "Acme SpA" \
  --yes
```

Lo script:

1. Installa Docker Engine + Compose (se mancano)
2. Scrive `.env` con `APP_DEPLOY_MODE=onprem`, password forti, DB solo su `127.0.0.1`
3. Build + avvio con **`docker-compose.onprem.yml`** (codice in image, no bind-mount)
4. Esegue `install.php` (utente platform)
5. Crea il tenant locale (`deployment_mode=onprem`), company_admin, sede e gate
6. Salva le credenziali in `hostiq-onprem-credentials.txt` (chmod 600)

Opzioni utili: `--dir /opt/hostiq`, `--repo <git-url>`, `--http-port 8090`, `--skip-docker`, `--force-env`, `--no-tenant`, `--admin-password`, `--ca-password`.  
Bootstrap tenant solo:

```bash
docker compose -f docker-compose.onprem.yml exec -T app php tools/bootstrap_onprem_tenant.php --name='…'
```

Sul SaaS Core-One, nel tenant, modalità **On-premises** + lo stesso URL HTTPS. Gli utenti del cliente si creano **sul server on-prem** (Platform → guida `platform/onprem.php`): le mail di accesso usano quel dominio, non `hostiq.core-one.eu`.

Poi restano manuali: TLS/proxy, logo, posta, test check-in.

### Immagine sealed

In on-prem il PHP **non** è montato dalla cartella host: è copiato nell’image al build (`Dockerfile` → `COPY`).  
Persistono solo i volumi `hostiq_db_data` e `hostiq_uploads`.  
Chi ha root sulla macchina può comunque ispezionare l’image: è un deterrente operativo, non una protezione crittografica. Il tree sul disco serve al `docker build`; dopo un aggiornamento riuscito puoi limitarne l’accesso (permessi root) — non cancellarlo se ti serve per i rebuild.

---

## Avvio stack (manuale)

Dalla root del repository:

```bash
docker compose -f docker-compose.onprem.yml up -d --build
```

Verifica:

```bash
docker compose -f docker-compose.onprem.yml ps
docker compose -f docker-compose.onprem.yml logs -f app
```

- App: `http://HOST:8090/` (o l’URL in `APP_BASE_URL` se c’è già un proxy)
- DB: default `127.0.0.1:3310` → `3306` nel container

Aggiornamento successivo:

```bash
git pull   # o copia pacchetto rilasciato
docker compose -f docker-compose.onprem.yml up -d --build
```

Stop:

```bash
docker compose -f docker-compose.onprem.yml down
```

I dati restano nei volumi `hostiq_db_data` e `hostiq_uploads`.

---

## Prima installazione (schema + admin)

`install.php` è **bloccato da remoto** (solo CLI o loopback sul server). Sul server cliente usa la CLI nel container:

```bash
docker compose -f docker-compose.onprem.yml exec app php install.php \
  --user=admin --password='ScegliPasswordLunga!' --name='Amministratore'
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
| Compose | `docker-compose.prod.yml` | `docker-compose.onprem.yml` |
| Codice runtime | bind-mount (deploy Core-One) | **sealed** in image |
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

- [ ] (Consigliato) `sudo bash scripts/install-onprem.sh --url … --company … --yes` eseguito, oppure passi manuali sotto
- [ ] Docker Engine + Compose v2 installati e avviati al boot
- [ ] Stack avviato con **`docker-compose.onprem.yml`** (non il compose lab)
- [ ] Nessun bind-mount `.:/var/www/html` sul container `hostiq_app`
- [ ] `.env` creato da `.env.example` / installer (file **non** in git)
- [ ] `APP_DEPLOY_MODE=onprem`
- [ ] `APP_BASE_URL` = URL definitivo (https consigliato), senza trailing slash problematico
- [ ] `DB_PASSWORD` e `DB_ROOT_PASSWORD` forti e diverse dai default di sviluppo
- [ ] `docker compose -f docker-compose.onprem.yml up -d --build` ok; `ps` healthy
- [ ] Porta MariaDB non esposta su Internet (default compose: `127.0.0.1:3310`)
- [ ] phpMyAdmin **non** attivo in produzione (`tools` profile spento)
- [ ] Backup pianificato dei volumi `hostiq_db_data` e `hostiq_uploads`
- [ ] Reverse proxy + certificato TLS verificati (se in uso)
- [ ] Orario host / container coerente (`TZ=Europe/Rome` o fuso cliente)

### Applicazione

- [ ] `docker compose -f docker-compose.onprem.yml exec app php install.php ...` ok
- [ ] Login admin ok su `APP_BASE_URL/login.php`
- [ ] Branding cliente (nome, logo, colori) impostato in console
- [ ] Almeno una sede e un ingresso (gate) configurati
- [ ] URL kiosk apre correttamente (token gate, stesso host di `APP_BASE_URL`)
- [ ] Check-in / check-out ospite di prova ok
- [ ] Posta aziendale configurata se servono notifiche (Admin → Autenticazione aziendale); test invio
- [ ] Se allerte emergenza WhatsApp: tab WhatsApp attivo + template Meta; messaggio/foto/mode per ogni sede; `APP_BASE_URL` pubblico così Meta può scaricare la foto (`muster.php`)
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
| Link kiosk / mail puntano a localhost | `APP_BASE_URL` errato → aggiorna `.env`, `compose … up -d` |
| `install.php` → 403 | Normale da remoto; usa CLI nel container |
| Porta 8090 occupata | Cambia mapping in `docker-compose.yml` (`"8080:80"`) e aggiorna `APP_BASE_URL` |
| Upload media falliscono | Permessi volume / limiti PHP già impostati in Dockerfile (fino ~260 MB) |

---

## Supporto

Documentazione prodotto generale: `README.md` in root.  
Questo file (`docs/ONPREM.md`) è il riferimento per il filone **HQ-Onprem** / pacchetto cliente.
