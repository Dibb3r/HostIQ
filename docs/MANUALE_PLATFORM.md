# Manuale Platform (Core-One)

Guida per l’amministratore **platform** HostIQ — tu, Core-One.  
Area: `platform/*` su cloud (`https://hostiq.core-one.eu`) o lab locale (`http://localhost:8090`).

---

## 1. Ruolo

| Cosa fai | Cosa non fai dalla Platform |
|----------|-----------------------------|
| Tenant, piani, billing, partner di canale | Configurare sedi/sale/Entra “a spanne” senza aprire l’ambiente cliente |
| Aprire l’ambiente di un cliente (banner + Torna alla Platform) | Usare l’account platform come reception quotidiana |
| Listino e preventivi HW | Esporre password in ticket senza canale sicuro |

---

## 2. Menu Platform

| Voce | Path | Uso |
|------|------|-----|
| Dashboard | `platform/index.php` | KPI tenant / ultimi pagamenti |
| Tenant | `platform/tenants.php` | Crea/modifica aziende (filtri live), anagrafica fiscale, partner, Apri ambiente |
| Vendite indirette | `platform/partners.php` | Partner/rivenditori (filtri), margine, login console partner |
| Utenti | `platform/users.php` | Account platform e responsabili; **filtri** (azienda/ruolo/stato) + elenco **raggruppato per azienda** |
| Piani e listino | `platform/plans.php` | €/utente, antenna, badge, minimi |
| Pagamenti e rinnovi | `platform/billing.php` | Ordini initial/addon/renewal + richieste preventivo clienti |
| **Posta Core-One** | `platform/mail.php` | **Tua** email notifiche (`support@…`) + SMTP invio (Aruba). Non è la posta del cliente. |
| Log email | `platform/email_logs.php` | Invii ok/errore (stile PrascoSD) |
| Log sistema | `platform/system_logs.php` | Audit azioni (login, utenti, settings, …) |

---

## 2b. Posta Core-One (parti da qui)

1. Apri **Posta Core-One** (`platform/mail.php`) — **senza** entrare in un tenant.  
2. Sezione **Dove ricevo le notifiche**: `support@core-one.eu` → Salva.  
3. Sezione **SMTP**: Aruba (`smtps.aruba.it` / 465 / ssl) con la stessa casella → Verifica → Attiva.  
4. **Salva e invia prova a me** → leggi la mail in Webmail Aruba.  
5. Controlla **Log email** (`platform/email_logs.php`) per stato/orario invio; **Log sistema** per audit login/azioni.

Da lì HostIQ ti avvisa su preventivi HW, alert piano, ecc.  
La **ricezione** resta su Aruba/Outlook: HostIQ non ha inbox.

Le liste lunghe (utenti, tenant, partner, log) hanno **filtri live** in cima (come Repair Tracker): testo con debounce, select al change.

---

## 3. Ciclo di vita tenant (vendita diretta)

1. **Crea tenant** (nome, slug, piano). **Utenti fatturati** e **Max utenti** partono dagli utenti del piano (es. Piano base → 20); alzali solo se ne comprano di più.  
   Billing: `trialing` = prova, `ok` = in regola, `past_due` = ritardo pagamento, `canceled` = disdetto.  
2. **Subito dopo: Pagamenti e rinnovi** → registra l’**acquisto iniziale** (offerta che il cliente riceve via email e deve accettare). HostIQ ti porta lì automaticamente alla creazione.  
3. **Partner di canale** = «Vendita diretta Core-One» (vuoto) oppure collega un partner.  
4. Crea o assegna un `company_admin` (Platform → Utenti oppure dopo Aver aperto l’ambiente → Console).  
5. **Apri ambiente cliente** → completa onboarding (brand, sede Ufficio/Magazzino/Cantiere, ingresso, posta).  
6. Collauda kiosk e, se serve, email emergenza + allerta WhatsApp (template Meta + foto/messaggio per sede).

---

## 4. Vendite indirette (partner)

1. **Vendite indirette** → crea partner (RS, P.IVA, IBAN, email fattura/privacy, **margine Core-One %**, **tetto markup partner %**, brand informative).  
2. Crea **login partner** (username + password ≥ 8; cambio obbligatorio se policy attiva).  
3. **Collega al partner:** dalla scheda partner (o campo Partner in Aziende) scegli un tenant in **vendita diretta** (senza partner). Sì: un cliente Core-One diretto può essere passato al canale. Dopo, sparisce dalla diretta e compare in console partner. Per spostarlo da un altro partner: scollega prima (torna diretto) poi collega.  
4. Il partner aggiorna anagrafica e **markup %** (entro il tetto) dalla console; codice, margine Core-One e tetto restano Platform.  
5. **Prezzi canale:** HW → partner = **100% listino** (recupero materiale); canone SaaS → partner = `listino × margine_Core-One%`; offerta partner→cliente = `listino × (1 + markup%)`. Opzionale **noleggio operativo** HW (12/24/36 mesi): il cliente paga rate, tu rientri subito del 100% HW sul canale.  
6. Il partner emette le offerte da `partner/quotes.php` (anche noleggio); tu confermi/segni pagato anche da Platform se serve.  
7. **Anonimizza** / **Elimina** partner come prima.  
8. Anteprima legale: `legal/?company_id=<id>` — fornitore commerciale = partner, Core-One = sub-responsabile.

Dettaglio operativo: `docs/MANUALE_PARTNER.md`.

---

## 5. Billing e preventivi hardware

| Tipo | Significato |
|------|-------------|
| `initial` | Prima fornitura antenne + badge + base utenti |
| `addon` | Incrementi utenti / antenne / badge |
| `renewal` | Canone mensile (solo utenti) |
| Richiesta cliente (diretta) | Preventivi → `requested` → tu **Conferma preventivo** → **Segna pagato** |
| Richiesta cliente (canale) | Preventivi → notifica partner + Core-One; **il partner** emette l’offerta (`partner/quotes.php`) ai suoi prezzi |
| Movimento Platform | **Nuovo movimento** / bozza → **Modifica** / **Invia offerta** / **Segna pagato** / **Elimina** (iniziale pagato azzera stock se unico) |
| Totali canale | Listino HW, **customer_total** (one-shot cliente; 0 se noleggio), **channel_total** (HW 100% a partner), **hw_lease_*** (rate); canone con commission solo su SaaS; pagamenti Core-One = channel |

Ad ogni cambio stato (`requested` / `quoted` / `paid` / `canceled`) parte una mail:
- **cliente** → `billing_email` del tenant + utenti `company_admin` / `admin`
- **vendita diretta** → anche Posta Core-One
- **vendita indiretta** → Posta Core-One **e** email fatturazione/privacy del partner
- **Logo** = solo `companies.logo_file` di quel tenant (se assente → logo HostIQ, mai quello di un altro cliente)

In Billing le richieste aperte mostrano anche «via Partner» se il tenant è di canale.
(PDF offerta da firmare: previsto in un secondo step, non ancora in prodotto.)

---

## 6. Documenti legali (bozza)

- Indice: `legal/`  
- DPA Cliente↔Fornitore, Termini, **DPA canale** Partner↔Core-One  
- Sempre marcati **bozza non vincolante** fino a validazione avvocato  
- Compila placeholder DPO / elenco sub-responsabili quando pronti (`legal/_common.php` + anagrafica partner)

---

## 7. Deploy produzione (promemoria)

```text
cd /app/HostIQ
GIT_SSH_COMMAND="ssh -i /root/.ssh/id_ed25519" git pull
docker restart hostiq_app
```

- DB sulla rete NPM: host **`hostiq_db`** (non `db`).  
- Proxy: `core-ledger_core_ledger_net`.  
- Sicurezza: `docs/SECURITY.md`.

---

## 8. Checklist go-live nuovo cliente

- [ ] Tenant attivo, piano e utenti fatturati  
- [ ] Admin cliente creato / credenziali inviate  
- [ ] Onboarding: brand ≠ «Azienda», ≥1 sede (Ufficio o **Cantiere**), ≥1 ingresso  
- [ ] Se cantiere: tipo sede + foto welcome contestuali + prova mail «Ospite in cantiere»  
- [ ] Provider posta Attivo (Microsoft / Google / SMTP)  
- [ ] Se allerte WA: WhatsApp Attivo + template Meta; per ogni sede messaggio, foto punto raccolta, modalità Con tasto/Automatico  
- [ ] Ordine iniziale HW se previsto  
- [ ] Prova check-in kiosk + informativa privacy  
- [ ] Prova emergenza (email responsabili + eventuale WhatsApp ai presenti)  
- [ ] Se canale: partner collegato e anteprima legale ok  
