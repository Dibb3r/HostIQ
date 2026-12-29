# Manuale Partner di canale (vendite indirette)

Guida per chi **rivende HostIQ** ai propri clienti.  
Core-One fornisce prodotto e infrastruttura; tu gestisci il rapporto commerciale con i clienti finali.

---

## 1. Modello in due righe

| Flusso | Chi |
|--------|-----|
| Contratto / fattura al cliente finale | **Tu (partner)** |
| Fattura canale: **HW 100% listino** + canone SaaS × margine | **Core-One → te** |
| Hosting, codice, aggiornamenti HostIQ | **Core-One** |
| Configurazione operativa del cliente (sedi, totem, badge…) | **Tu** (ambiente cliente) e/o il `company_admin` del cliente |

### Privacy (schema tipico)

1. **Cliente finale** = Titolare dei dati dei visitatori  
2. **Tu** = Responsabile / fornitore commerciale verso il cliente  
3. **Core-One** = Sub-responsabile infrastruttura (art. 28.4)

Nelle informative e bozze legali del tenant di canale compaiono **la tua ragione sociale** e, in nota, Core-One.  
Non far sparire Core-One: va citata come sub-responsabile.

---

## 2. Accesso

1. Core-One ti crea in **Platform → Vendite indirette** (anagrafica + login).  
2. Entri con username/password → **Console partner** (`partner/index.php`).  
3. Vedi solo i **tuoi** clienti. Non vedi altri partner né il billing globale SaaS.

---

## 3. Cosa fai dalla console partner

| Azione | Come |
|--------|------|
| **Dashboard canale** | Home partner: KPI clienti, preventivi in attesa, margini HW/canone, grafici billing/vendite/pipeline, clienti a rischio. Sul noleggio il margine HW è il markup (l’HW lo anticipi a Core-One); il margine canone è solo il SaaS, senza la rata. |
| Elenco clienti | Sezione «I miei clienti» sotto la dashboard |
| **Nuovo cliente** | Form «Nuovo» → apre onboarding |
| **Apri ambiente** | Entri nel tenant: **barra sticky cyan** in alto («Ambiente cliente (partner) · … · canale …») |
| **Offerte canale** | `partner/quotes.php` — preventivi ai tuoi prezzi (listino + markup) |
| Anteprima legale | Link Legale / `legal/?company_id=…` |
| Uscire dal tenant | Barra → **Esci → console partner** (o link in nav) |
| **Office Rent** (se `kind=office_rent`) | `partner/spaces.php` — crea/riassegna spazi, totem building, media welcome landlord |

### 3b. Office Rent (landlord)

Se Platform ti ha impostato come **Office Rent**:

1. Crea gli **affittuari** come clienti canale (tenant).  
2. In **Spazi e totem** crea uffici/sale e **assegniali** all’affittuario (HostIQ crea sede/sala nel tenant).  
3. Crea il **totem building**: in idle vedi brand/media tuoi; al QR invito compare il **logo del tenant**.  
4. All’ingresso ospite, mail (e WhatsApp se collegato) vanno al **referente dell’affittuario**, non a te.

L’affittuario invita ospiti dal proprio ambiente; non gestisce lo stock spazi del building.

**Barre di contesto (non confonderle):**

| Barra | Colore | Quando |
|-------|--------|--------|
| Simula utente | Arancio | Platform → Simula utenti su un login tenant |
| Simula partner | Indigo | Platform simula il tuo login partner |
| Apri ambiente (tu) | **Cyan** | Dalla console partner entri nel cliente |
| Apri ambiente (Core-One) | Teal | Platform apre lo stesso cliente |

La console partner / Platform usano il **tema HostIQ** (verde prodotto); i colori Pantone del cliente valgono solo **dentro** l’ambiente di quel tenant.

Dentro l’ambiente cliente usi le stesse schermate del responsabile azienda. Guida: `docs/MANUALE_COMPANY_ADMIN.md`.  
**Schermo welcome** mostra solo la playlist di quel cliente. Il login reception del cliente si crea da **Anagrafiche → Permessi app**. Sul totem il visitatore sceglie la lingua con le bandiere; in anagrafica la lingua predefinita vale per QR e badge.

Per clienti **cantiere / RSPP**: in Sedi imposta **Tipo = Cantiere** (stessi flussi RFID/notify/emergenza, testi e tema totem diversi). Dettaglio in `MANUALE_COMPANY_ADMIN.md` §5b.  
Allerte WhatsApp e **punti di raccolta sono per sede** (più punti, punto dell’ingresso, foto di tutti i punti, modalità Con tasto/Automatico): vedi §5c e §6 del manuale company admin.

---

## 4. Anagrafica che compare nelle informative

Dalla **Console partner** aggiorni tu (sezione *Anagrafica in informative*):

- Ragione sociale / brand in informative  
- P.IVA, sede, email privacy / fatturazione, PEC, IBAN  

**Compila bene privacy email e sede**: finiscono in ToS/DPA/kiosk.  
Codice partner, **margine % Core-One** e **tetto markup** restano gestiti da Platform; tu imposti il **markup %** (entro il tetto) in Anagrafica.

Documenti utili:

- `legal/termini.php` / `legal/dpa.php` (con `?company_id=` del cliente)  
- `legal/dpa-canale.php` — bozza Partner ↔ Core-One  

Tutti **bozze** fino a revisione avvocato.

---

## 5. Soldi (canale)

| Voce | Formula |
|------|---------|
| Listino Core-One | Prezzi piano (antenna outdoor kit, badge, tablet, accessori con nota, utente/mese; catalogo Start/Base/Plus/Scale) |
| Fattura **Core-One → te (HW)** | `100% listino` (recupero materiale RFID) |
| Fattura **Core-One → te (canone SaaS)** | `listino_canone × margine_Core-One%` (es. 50%) |
| Offerta **tu → cliente** | `listino × (1 + tuo_markup%)` (markup entro il tetto Platform) |
| **Noleggio operativo HW** | Cliente: rate 12/24/36 mesi sul HW (con markup). Tu paghi subito a Core-One il 100% listino HW. Il canone SaaS resta mensile. |

1. Il cliente richiede utenti / HW / intervento da **Preventivo add-on** (notifica a te e Core-One).  
   Gli **utenti** aumentano solo il **canone SaaS** (HW one-shot può restare 0,00).  
2. In **Offerte canale**, sulla riga *Richiesta cliente*:  
   - **Invia offerta** (un click) → stato *quoted*, mail al cliente; oppure  
   - **Modifica** → aggiusta qty / noleggio / nota → stato «Invia offerta (quoted)».  
3. Colonne **Cliente** / **Canale** mostrano one-shot **e** canone `/ mese` (non solo HW).  
4. Opzionale in modifica: **noleggio operativo** HW (12/24/36).  
5. **Conferma del cliente:** non c’è un «Accetta» in HostIQ — l’OK commerciale resta fuori prodotto (mail/contratto). In app l’offerta resta *Preventivo emesso* finché non registri il pagamento.  
6. **Segna pagato** (tu o Platform): aggiorna stock utenti/antenne/badge.  
7. Stock badge ≠ badge fisici disponibili al totem: dopo il pagamento vanno **registrati** in Badge. I badge visitatori sono tipo **Ospite** (solo numero + RFID, senza nome); finché non sono in pool liberi il kiosk può dire «nessun badge disponibile».  
8. Tu fatturi il cliente; Core-One fattura te sul canale (HW 100% + canone × margine).  
   Flash «Segnato pagato»: se le mail falliscono vedi solo un conteggio; il dettaglio è in Platform → Log email.

Su canale l’offerta ufficiale la emetti **tu**, non Core-One (Platform può comunque intervenire in supporto).  
L’intervento di installazione/configurazione parte dal listino e lo puoi correggere in offerta (one-shot, anche con noleggio HW). Tablet e accessori (costo + nota) partono dal piano e finiscono nel preventivo e nel PDF. Dopo **Invia offerta** il PDF è scaricabile dalla riga; lo storico resta in Offerte canale. Il PDF riporta i prezzi cliente (markup incluso) e, se indicata, la sede. Sul noleggio la rata è separata dal canone SaaS.

Core-One può **collegare/scollegare** clienti al tuo canale da Platform → Vendite indirette → Modifica partner (o da Aziende → Partner di canale).

---

## 6. Go-live cliente tipico

- [ ] Cliente creato e collegato al tuo partner_id  
- [ ] Onboarding: brand, sede, ingresso  
- [ ] `company_admin` del cliente (se non operi solo tu)  
- [ ] Posta aziendale attiva  
- [ ] Prova kiosk + informativa (verifica che compaia il tuo nome)  
- [ ] Anteprima `legal/?company_id=`  
- [ ] Accordo commerciale + DPA con il cliente (tuoi documenti)  
- [ ] Conferma con Core-One ordini HW / canone  

---

## 7. Limiti e supporto

- Non puoi vedere tenant di altri partner.  
- Non puoi modificare piani listino globali né il margine/tetto Core-One.  
- Anagrafica legale / IBAN / markup %: dalla console (Anagrafica); codice e margine/tetto solo Core-One.  
- Bug prodotto / down infrastruttura: ticket a Core-One.  
- Problemi «processo cliente» (formazione reception, layout sede): a tuo carico.

---

## 8. Sicurezza

- Non condividere la password partner; usa reinvio credenziali se previsto.  
- Esci sempre dall’ambiente cliente (barra cyan) finito il supporto.  
- Token kiosk e export CSV sono dati sensibili: trattali come il cliente titolare.  
- Login reception del cliente: crea da Anagrafiche → Permessi app; i soli ruoli H&S non bastano.  
 
