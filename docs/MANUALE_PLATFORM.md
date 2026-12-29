# Manuale Platform (Core-One)

Guida per l’amministratore **platform** HostIQ — tu, Core-One.  
Area: `platform/*` su cloud (`https://hostiq.core-one.eu`) o lab locale (`http://localhost:8090`).

---

## 1. Ruolo

| Cosa fai | Cosa non fai dalla Platform |
|----------|-----------------------------|
| Tenant, piani, billing, partner di canale | Configurare sedi/sale/Entra “a spanne” senza aprire l’ambiente cliente |
| Aprire l’ambiente di un cliente (**barra teal** sticky + Esci → Platform) | Usare l’account platform come reception quotidiana |
| **Simula utenti** (barra arancio) / simulazione partner (barra indigo) | Confondere «Apri ambiente» con «Simula utente» |
| Listino e preventivi HW | Esporre password in ticket senza canale sicuro |

---

## 2. Menu Platform

| Voce | Path | Uso |
|------|------|-----|
| Dashboard | `platform/index.php` | Hub KPI + grafici (MRR, past due, preventivi, incassi in euro, pipeline per stato) · problematiche · ultimi pagamenti |
| Tenant | `platform/tenants.php` | Crea/modifica aziende (filtri live), anagrafica fiscale, partner, Apri ambiente. In elenco il piano è quello di listino (Start/Base/Plus/Scale). Dopo il salvataggio di un **nuovo** tenant il form si chiude e l’avviso resta sulla lista aziende. |
| Vendite indirette | `platform/partners.php` | Partner/rivenditori **o Office Rent** (`kind`), margine, login console partner |
| Utenti | `platform/users.php` | Account platform / partner / tenant con **login**; filtri + raggruppo per azienda |
| Simula utenti | `platform/impersonate.php` | Simula un login **oppure** Apri ambiente su tenant anche senza utenti |
| Piani e listino | `platform/plans.php` | €/utente, antenna, badge, tablet, accessori (costo + nota), intervento, minimi |
| Pagamenti e rinnovi | `platform/billing.php` | Ordini initial/addon/renewal + richieste preventivo clienti. In elenco la colonna **Cliente** è il nome dell’azienda; il costo sta in **Totale cliente**. In Gestisci si vedono noleggio e durata; la stima include la rata. Il banner «offerta iniziale mancante» compare solo se il tenant non ha ancora materiale pagato. |
| Antenne Edge | `platform/edge_devices.php` | Token per-sede per reader outdoor → HTTPS cloud (no VPN) |
| Dashboard | `platform/index.php` | KPI / grafici hub (`includes/stats.php`) |
| **Posta Core-One** | `platform/mail.php` | **Tua** email notifiche (`support@…`) + SMTP invio (Aruba). Non è la posta del cliente. |
| Log email | `platform/email_logs.php` | Invii ok/errore |
| Log sistema | `platform/system_logs.php` | Audit azioni (login, utenti, settings, …) |
| Git pull | `admin/git_pull.php` | Solo Platform. Nel container servono `git` e, se origin è SSH, `openssh-client`. Dopo un cambio immagine: rebuild, non solo restart. `.git` deve essere scrivibile dal gruppo `www-data`. La chiave sta in `/var/www/git-ssh/github`, con l’alias SSH in `/var/www/git-ssh/config`, montati nel container. |

---

## 2b. Posta Core-One (parti da qui)

1. Apri **Posta Core-One** (`platform/mail.php`) — **senza** entrare in un tenant.  
2. Sezione **Dove ricevo le notifiche**: `support@core-one.eu` → Salva.  
3. Sezione **SMTP**: Aruba (`smtps.aruba.it` / 465 / ssl) con la stessa casella → Verifica → Attiva.  
4. **Salva e invia prova a me** → leggi la mail in Webmail Aruba.  
5. Controlla **Log email** (`platform/email_logs.php`) per stato/orario invio; **Log sistema** per audit login/azioni.

Da lì HostIQ ti avvisa su preventivi HW, alert piano, ecc.  
Le mail **emergenza** del tenant usano la posta aziendale se Attiva, altrimenti questa Posta Core-One; gli esiti sono in **Log email** (`emergency_managers`).  
La **ricezione** resta su Aruba/Outlook: HostIQ non ha inbox.

**Flash in Billing / Offerte:** se alcune mail non partono, in UI vedi solo un conteggio («N notifiche non consegnate») — il dettaglio SMTP è in **Log email**, non nel banner verde.

Le liste lunghe (utenti, tenant, partner, log) hanno **filtri live** in cima (come Repair Tracker): testo con debounce, select al change.

---

## 3. Ciclo di vita tenant (vendita diretta)

1. **Crea tenant** (nome, slug, piano). Se la modalità è **On-premises**, indica l’URL HTTPS del server cliente: le mail di accesso usano quel dominio. Guida: `platform/onprem.php`. **Utenti fatturati** e **Max utenti** partono dagli utenti del piano (es. Base → 50); alzali solo se ne comprano di più. Listino catalogo: Start / Base / Plus / Scale (antenna outdoor kit €549, badge €1,20; canone €/ut. mese con fattura annuale in offerta). Il vecchio «Piano base» di laboratorio viene allineato a Base.  
   Billing: `trialing` = prova, `ok` = in regola, `past_due` = ritardo pagamento, `canceled` = disdetto.  
2. **Subito dopo: Pagamenti e rinnovi** → registra l’**acquisto iniziale** (offerta che il cliente riceve via email e deve accettare). HostIQ ti porta lì automaticamente alla creazione.  
3. **Partner di canale** = «Vendita diretta Core-One» (vuoto) oppure collega un partner.  
4. Crea o assegna un `company_admin` (Platform → Utenti oppure dopo Aver aperto l’ambiente → Console).  
5. **Apri ambiente cliente** → barra **teal** in alto (cliente + eventuale canale partner) → onboarding (brand, sede Ufficio/Magazzino/Cantiere, ingresso; posta opzionale). Se sede+ingresso+identità ci sono già, la console del cliente si sblocca da sola. In **Schermo welcome** vedi solo la playlist di quel cliente.  
6. Collauda kiosk e, se serve, email emergenza + allerta WhatsApp (template Meta + foto/messaggio per sede).

### 3b. Contesto UI (barre sticky)

| Contesto | Barra | Note |
|----------|-------|------|
| Simula utente login | Arancio | «Simulazione utente … · Torna a platform» |
| Simula account partner | Indigo | «Simulazione partner …» |
| Apri ambiente (Platform) | **Teal** | Supporto Core-One nel tenant; tema brand = del cliente |
| Apri ambiente (partner) | Cyan | Vedi `MANUALE_PARTNER.md` |
| Console Platform / partner (home) | — | Tema prodotto HostIQ (verde); i Pantone del cliente non restano “appiccicati” |

**Simula utenti** elenca solo account con login. Un’anagrafica «Senza login» non compare: va creato l’accesso app da Anagrafiche (nell’ambiente cliente).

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
| `initial` | Prima fornitura antenne + badge + base utenti + intervento installazione (default listino). Un secondo acquisto iniziale è valido per una **nuova sede**: somma antenne e badge e **non** sostituisce il canone già attivo |
| `addon` | Incrementi utenti / antenne / badge / intervento |
| `renewal` | Canone mensile (solo utenti) |
| Richiesta cliente (diretta) | Preventivi → `requested` → **Invia offerta** (`quoted`) → (OK commerciale fuori app) → **Segna pagato** |
| Richiesta cliente (canale) | Notifica partner + Core-One; **il partner** emette con **Invia offerta** su `partner/quotes.php` (tu puoi intervenire da Billing). Nessun «Accetta» in-app dal cliente |
| Add-on solo utenti | HW one-shot = 0; in mail/UI compaiono **canone listino / cliente / canale** (`/ mese`) |
| Preventivo Platform | **Nuovo preventivo** / bozza → **Modifica** / **Invia offerta** / **Segna pagato** / **Elimina**. Il form chiede il **Cliente**. Se il cliente ha più sedi attive, l’**Acquisto iniziale** chiede anche la **Sede**. Al cambio piano si aggiornano utenti inclusi, badge minimi, intervento, tablet e accessori di listino |
| Totali canale | Listino HW, **customer_total** (one-shot; 0 se noleggio), **channel_total** (HW 100%), **\*_monthly_cents** (SaaS), **hw_lease_***; pagamenti Core-One = channel HW (+ rinnovi con commission) |

Ad ogni cambio stato (`requested` / `quoted` / `paid` / `canceled`) parte una mail:
- **cliente** → `billing_email` del tenant + utenti `company_admin` / `admin` (anche canone mensile se presente)
- **vendita diretta** → anche Posta Core-One
- **vendita indiretta** → Posta Core-One **e** email fatturazione/privacy del partner
- **Logo** = solo `companies.logo_file` di quel tenant (se assente → logo HostIQ)

In Billing le richieste aperte mostrano anche «via Partner» se il tenant è di canale.

**Intervento** (installazione / configurazione): default nel listino (`platform/plans.php`), modificabile in offerta. È one-shot anche se l’HW è a noleggio. Se il listino è 0, l’importo si definisce in offerta.

**PDF**: all’emissione l’offerta viene archiviata come documento commerciale (logo HostIQ, intestazione Core-One o partner, cliente, eventuale **sede**, tabella articoli con tablet e accessori se presenti, riga totali, IVA e riepilogo canone/noleggio) e si scarica da Billing / Preventivi / Offerte canale. Lo **storico preventivi** resta in app anche se il movimento viene eliminato. L’apertura di un PDF vecchio lo rigenera nel nuovo layout.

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
