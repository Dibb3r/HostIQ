# HostIQ Edge — antenna muster → cloud

Collega il reader RFID outdoor (IP/PoE) a HostIQ **senza VPN**: solo HTTPS uscente.

## Flusso

1. In HostIQ crea un device: **Impostazioni → Antenne Edge** (o Platform → Antenne Edge).
2. Copia il **token** (mostrato una volta) in `edge/config.local.php`.
3. Il reader consegna i codici badge allo script (stdin / comando / integrazione vendor).
4. `agent.php` fa `POST` a `api/emergency.php` con header `X-Edge-Token`.
5. HostIQ marca la persona **solo sulla sede** del device (punto di raccolta incluso).

## Setup

```bash
cp config.example.php config.local.php
# modifica api_url + device_token

php agent.php --code=PROVA123
php agent.php --stdin          # una riga = un badge
php agent.php --flush-queue    # ripeti se offline
```

## Cosa fornisce Core-One vs cliente

| Incluso | A carico cliente |
|---------|------------------|
| Token device + mapping sede | PoE / Ethernet outdoor |
| Agent + API cloud | Internet outbound :443 |
| Kit antenna (listino) | Installazione meccanica |

Vedi anche `docs/archify/antenna-ip-cloud.architecture.json`.
