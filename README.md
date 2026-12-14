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

Stesso `docker-compose.yml`, con `APP_DEPLOY_MODE=onprem` e `APP_BASE_URL` del cliente.  
Guida completa + checklist go-live: **[docs/ONPREM.md](docs/ONPREM.md)**.

## Produzione (Core-One SaaS)

```bash
docker compose -f docker-compose.prod.yml up -d --build
```

Imposta `.env` con `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `APP_BASE_URL` SaaS, rete proxy esterna (`PROXY_NETWORK`).  
Non usare `docker-compose.prod.yml` sul server del cliente.

## Relazione con Accoglienza

Il codice nasce come mirror di `C:\xampp\htdocs\Accoglienza`.  
Le evolutive su Accoglienza si valutano caso per caso prima di portarle qui.

Vedi `MASTER_PROMPT.md` per roadmap (Office 365, on-prem, privilegi).
