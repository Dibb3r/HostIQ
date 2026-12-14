# HostIQ

Totem / registro ospiti white-label di **Core-One**.  
Cloud: [https://hostiq.core-one.eu/](https://hostiq.core-one.eu/) · On-premises: stesso stack Docker sul server del cliente.

## Requisiti

- Docker Desktop / Engine + Compose v2+
- Porte libere locali: **8090** (app), **3310** (MariaDB), opz. **8091** (phpMyAdmin)

## Avvio locale

```bash
cd C:\Docker\HostIQ
copy .env.example .env   # se manca
docker compose up -d --build
```

Apri:

1. Installazione: http://localhost:8090/install.php  
2. App: http://localhost:8090/login.php  
3. Console admin: Impostazioni → Console HostIQ  

phpMyAdmin (opzionale):

```bash
docker compose --profile tools up -d
```

→ http://localhost:8091

## On-premises (cliente)

Compose **sealed**: `docker-compose.onprem.yml` (codice in image, no bind-mount).  
`APP_DEPLOY_MODE=onprem` + `APP_BASE_URL` del cliente. Guida: **[docs/ONPREM.md](docs/ONPREM.md)**.

```bash
sudo bash scripts/install-onprem.sh --url https://hostiq.cliente.example --company "Acme SpA" --yes
# oppure: docker compose -f docker-compose.onprem.yml up -d --build
```

Lab/dev locale: continua a usare `docker-compose.yml` (mount del source).

## Produzione (Core-One SaaS)

```bash
docker compose -f docker-compose.prod.yml up -d --build
```

Imposta `.env` con `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `APP_BASE_URL` SaaS, rete proxy esterna (`PROXY_NETWORK`).  
Non usare `docker-compose.prod.yml` sul server del cliente.

## Relazione con Accoglienza

Il codice nasce come mirror di `C:\xampp\htdocs\Accoglienza`.  
Le evolutive su Accoglienza si valutano caso per caso prima di portarle qui.

Vedi `MASTER_PROMPT.md` per roadmap e stato prodotto.

## Documentazione

| Doc | Destinatario |
|-----|----------------|
| [MASTER_PROMPT.md](MASTER_PROMPT.md) | Sviluppo / agenti Cursor |
| [docs/MANUALE_PLATFORM.md](docs/MANUALE_PLATFORM.md) | Admin Core-One (platform) |
| [docs/MANUALE_COMPANY_ADMIN.md](docs/MANUALE_COMPANY_ADMIN.md) | Responsabile azienda cliente |
| [docs/MANUALE_PARTNER.md](docs/MANUALE_PARTNER.md) | Partner vendite indirette |
| [docs/ONPREM.md](docs/ONPREM.md) | Installazione on-premises |
| [docs/SECURITY.md](docs/SECURITY.md) | Hardening produzione + piano pentest |
