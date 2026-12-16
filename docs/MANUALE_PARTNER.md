# Manuale Partner di canale (vendite indirette)

Guida per chi **rivende HostIQ** ai propri clienti.  
Core-One fornisce prodotto e infrastruttura; tu gestisci il rapporto commerciale con i clienti finali.

---

## 1. Modello in due righe

| Flusso | Chi |
|--------|-----|
| Contratto / fattura al cliente finale | **Tu (partner)** |
| Fattura listino canale (SaaS + HW) | **Core-One → te** |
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
| **Preventivi HW** | Dalla lista clienti apre l’ambiente e va ai preventivi hardware |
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
Codice partner e **margine % Core-One** restano gestiti da Platform.

Documenti utili:

- `legal/termini.php` / `legal/dpa.php` (con `?company_id=` del cliente)  
- `legal/dpa-canale.php` — bozza Partner ↔ Core-One  

Tutti **bozze** fino a revisione avvocato.

---

## 5. Soldi (semplice)

1. Core-One ti fattura canone utenti + hardware a listino/canale.  
2. Tu definisci il prezzo verso il cliente (fuori HostIQ o con tuoi documenti).  
3. I **preventivi hardware** dal tenant notificano **Core-One e te** (email fatturazione/privacy partner) a ogni cambio stato: richiesta → preventivo emesso → pagato / annullato. Lo stock del cliente si aggiorna al pagamento.  
4. In console partner vedi il **riepilogo pagamenti e ordini** dei tuoi clienti (informativo).

Non esiste (ancora) un listino partner separato self-service: i prezzi li governa Core-One in Platform.
L’offerta PDF da far firmare al cliente arriverà in un passo successivo.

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
- Non puoi modificare piani listino globali.  
- Per cambiare i tuoi dati legali / IBAN: chiedi a Core-One (Platform → Vendite indirette).  
- Bug prodotto / down infrastruttura: ticket a Core-One.  
- Problemi «processo cliente» (formazione reception, layout sede): a tuo carico.

---

## 8. Sicurezza

- Non condividere la password partner; usa reinvio credenziali se previsto.  
- Esci sempre dall’ambiente cliente finito il supporto.  
- Token kiosk e export CSV sono dati sensibili: trattali come il cliente titolare.  
