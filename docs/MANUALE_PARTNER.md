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
| Elenco clienti | Home partner |
| **Nuovo cliente** | Form «Nuovo cliente» → apre onboarding |
| **Apri ambiente** | Entri come supporto nel tenant (banner «partner · cliente») |
| **Offerte canale** | `partner/quotes.php` — emetti tu il preventivo ai tuoi prezzi (listino + markup) |
| Anteprima legale | Link Legale / `legal/?company_id=…` |
| Uscire dal tenant | «Torna alla console partner» |

Dentro l’ambiente cliente usi le stesse schermate del responsabile azienda (console, sedi, ingressi, badge, posta/WhatsApp, preventivi HW, emergenza). Guida operativa: `docs/MANUALE_COMPANY_ADMIN.md`.

Per clienti **cantiere / RSPP**: in Sedi imposta **Tipo = Cantiere** (stessi flussi RFID/notify/emergenza, testi e tema totem diversi). Dettaglio in `MANUALE_COMPANY_ADMIN.md` §5b.  
Allerte WhatsApp e **punto di raccolta sono per sede** (messaggio + foto + modalità Con tasto/Automatico): vedi §5c e §6 del manuale company admin.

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
| Listino Core-One | Prezzi piano (antenne, badge, utente/mese) |
| Fattura **Core-One → te (HW)** | `100% listino` (recupero materiale RFID) |
| Fattura **Core-One → te (canone SaaS)** | `listino_canone × margine_Core-One%` (es. 50%) |
| Offerta **tu → cliente** | `listino × (1 + tuo_markup%)` (markup entro il tetto Platform) |
| **Noleggio operativo HW** | Cliente: rate 12/24/36 mesi sul HW (con markup). Tu paghi subito a Core-One il 100% listino HW. Il canone SaaS resta mensile. |

1. Il cliente richiede HW/utenti da Preventivi (notifica a te e Core-One).  
2. Tu emetti l’offerta da **Offerte canale** (bozza o «Invia offerta»): scegli **acquisto one-shot** o **noleggio operativo**.  
3. Core-One vede totali cliente / canale; i pagamenti verso Core-One usano l’importo **canale** (HW pieno + eventuale rinnovo con margine).  
4. Segna pagato (tu o Platform): si aggiorna lo stock del tenant.  
5. Tu fatturi il cliente (one-shot o rate noleggio + canone); Core-One fattura te sul canale.

L’offerta PDF da far firmare arriverà in un passo successivo.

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
- Esci sempre dall’ambiente cliente finito il supporto.  
- Token kiosk e export CSV sono dati sensibili: trattali come il cliente titolare.  
