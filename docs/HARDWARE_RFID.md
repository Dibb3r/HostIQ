# HostIQ — hardware RFID (acquisti e listino)

> **Aggiornato:** 16/12/2026  
> Riferimento commerciale: listino piani Start / Base / Plus / Scale (`includes/billing.php`).  
> Architettura collegamento: antenna → Edge → HTTPS cloud (no VPN default) — `docs/archify/antenna-ip-cloud.architecture.json`, agent `edge/`.

Prezzi indicativi **IVA esclusa** salvo diversa indicazione sul sito del fornitore. Verificare sempre disponibilità e scheda tecnica (banda **ETSI 865–868 MHz**, IP outdoor, Ethernet/PoE).

---

## 1. Listino HostIQ (vendita)

| Voce | Listino | Note |
|------|---------|------|
| Kit antenna outdoor (reader+staffa+PoE) | **€ 549** | Punto di raccolta / varco |
| Antenna outdoor premium (opz.) | **€ 799** | Solo se SKU documentato |
| Badge UHF programmato | **€ 1,20** | Encoding + kit |
| Badge / windshield stampato (opz.) | **€ 2,50** | Upsell |
| HostIQ Edge (box/agent) | **€ 149** | In offerta kit «Muster Ready» |
| Canone SaaS | piani catalogo | Display €/mese · fattura annuale |

Pack consigliato in offerta: **Muster Ready** ≈ kit antenna €549 + Edge €149 = **€ 698** HW + canone annuale.

---

## 2. Cosa comprare (requisiti tecnici)

- Reader **UHF + antenna integrata** (non antenna passiva sola)
- Protezione **IP65** (o superiore) per esterno / cantiere
- Banda **EU 865–868 MHz**, EPC Gen2 / ISO 18000-6C
- Comunicazione **IP/Ethernet**; preferire **PoE** (IEEE 802.3af/at)
- Integrazione HostIQ: eventi tag → agent Edge → `POST api/emergency.php` con `X-Edge-Token` (token **per sede**, non globale)

Il cliente fornisce: presa 230 V (locale tecnico), tratta Ethernet outdoor, Internet outbound HTTPS :443, installazione meccanica. **Niente VPN** nel modello standard.

---

## 3. Antenne / reader outdoor — link acquisto

### Priorità (allineati al kit ~€549 e al modello PoE/IP)

| Prodotto | Note | Link |
|----------|------|------|
| **RedWave ARU60 / ARU90** | IP65, reader+antenna; **ARU90 con PoE**; EU 865–868 | https://www.rfidglobal.it/redwave-rfid-uhf-reader-antenna/ |
| RedWave ARU — annuncio | Kit montaggio palo, overview | https://www.rfidglobal.it/nuovo-dispositivo-rfid-redwave-aru-integra-reader-e-antenna/ |
| **FEIG LRU500i** | IP67, variante **PoE+**, outdoor | https://www.rfidglobal.it/lru500i-uhf-compact-reader-antenna-integrata/ |
| **Secukey RSUHF-2** | Entry ~€331 + IVA, IP65, **12 V DC** (non PoE) | https://www.regola1.it/dettaglio-IT.asp?c=2&id=328&sc=46 |
| **UHF-READER-20M** | ~€330, IP65 controllo accessi | https://www.videosys.it/prodotto/uhf-reader-20m |
| **ioGate** (kit completo) | ~€2.074 IVA incl. (antenna+PoE+tag) — sopra listino kit | https://iogate.it/prodotto/iogate/ |

**Consiglio operativo:** richiedere preventivo a **RFID Global** sull’**ARU90 (PoE)** e confermare output **Ethernet/TCP o HTTP** (non solo Wiegand).

### Premium (confronto / fuori budget kit base)

| Prodotto | Indicativo | Link |
|----------|------------|------|
| Kathrein ARU 3500 IP67 PoE+ | ~€ 1.870 | https://www.rfidstore.it/it/lettori-rfid/344-kathrein-aru-3500-reader-etsi.html |
| CAEN Proton IP65 PoE | ~€ 1.100 | https://rfid.it/it/caen/68-r4320p-proton-lettore-rain-rfid-industriale-4-porte.html |

---

## 4. Badge UHF — link acquisto

Costo d’acquisto tipico **€ 0,20–0,40** (bianche) → listino vendita **€ 1,20**.

| Tipo | Indicativo | Link |
|------|------------|------|
| Bianche UHF Gen2 (idcolor) | da ~€ 0,20–0,24 (volume) | https://www.idcolor.it/tessere-card-bianche-rfid-compatibile-uhf-class1-gen2.html |
| Bianche UHF (Pluscard) | ~€ 0,40 | https://www.pluscard.it/prodotti/card-tecnologiche/card-rfid-uhf-bianche |
| Stampate personalizzate | da ~€ 0,40 | https://www.idcolor.it/tessere-card-personalizzate-rfid-compatibile-uhf-class1-gen2.html |
| Stampa urgente 48h | da ~€ 0,60 | https://www.idcolor.it/tessere-card-stampa-48h-rfid-uhf-868-mhz-class1-gen2.html |

---

## 5. Shop / fornitori IT di riferimento

| Fornitore | URL |
|-----------|-----|
| RFID Global | https://www.rfidglobal.it/ |
| RFID.it | https://rfid.it/ |
| RFID Store | https://www.rfidstore.it/ |
| idcolor (card) | https://www.idcolor.it/ |
| Pluscard | https://www.pluscard.it/ |

Accessori (iniettore PoE, Cat6 outdoor, staffa, scaricatori): spesso in bundle col reader oppure a cura dell’elettricista del cliente.

---

## 6. Testo offerta (copia-incolla)

### Incluso nella fornitura Core-One / partner

Reader RFID UHF outdoor IP65 con interfaccia IP (Ethernet/PoE); kit montaggio; iniettore PoE; HostIQ Edge preconfigurato per la sede e il punto di raccolta; attivazione su HostIQ cloud (token device per-sede); badge UHF nella quantità ordinata; canone SaaS secondo piano (fatturazione annuale; importo mostrato come equivalente mensile).

### A carico del Cliente

Predisposizione elettrica (presa 230 V nel locale tecnico); predisposizione dati (tratta Ethernet outdoor dal locale tecnico al punto di raccolta); connettività Internet con traffico HTTPS in uscita verso HostIQ; installazione meccanica e messa in opera; eventuali opere civili, canaline, pali, scaricatori. Non è richiesta VPN né apertura di porte in ingresso.

### Architettura

Il reader rileva i badge in prossimità del punto di raccolta e comunica via IP sulla LAN di sede. Un agente Edge invia gli eventi in modo sicuro a HostIQ cloud mediante HTTPS. VPN solo su richiesta se policy IT vieta IoT verso Internet (add-on, non listino base).

---

## 7. RFQ breve da inviare al fornitore

```
Oggetto: Preventivo reader UHF outdoor per HostIQ (punto raccolta)

Requisiti:
- Reader UHF + antenna integrata, IP65 o superiore
- Banda ETSI 865–868 MHz, EPC Gen2 / ISO 18000-6C
- Alimentazione PoE (802.3af o at) preferita; in alternativa 12–24 V DC
- Interfaccia Ethernet / TCP o HTTP (non solo Wiegand)
- Kit staffa muro/palo
- Quantità: N pezzi + eventuale iniettore PoE

Uso: lettura badge persone al punto di raccolta emergenza; integrazione software HostIQ via agent HTTPS outbound.
```

---

## 8. Riferimenti codice HostIQ

| Pezzo | Path |
|-------|------|
| Listino piani | `includes/billing.php` (`hqBillingCatalogPlans`) |
| Device / token per-sede | `includes/edge_devices.php`, `admin/edge_devices.php`, `platform/edge_devices.php` |
| API letture | `api/emergency.php` (`rfid_read`, header `X-Edge-Token`) |
| Agent Edge | `edge/agent.php`, `edge/README.md` |
