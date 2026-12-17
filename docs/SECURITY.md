# HostIQ — sicurezza produzione e piano di verifica

Documento **difensivo**: hardening, controlli, ambito di un penetration test esterno.  
**Non** contiene exploit, payload o procedure offensive.

---

## 1. Controlli già presenti (baseline)

| Area | Cosa c’è oggi |
|------|----------------|
| Sessioni | Cookie `HOSTIQSESSID`, path `/`, helper `prascoSecureSession` |
| Header | `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS se HTTPS |
| CSRF | Token su form POST (`accVerifyCsrf`) |
| Login | Rate limit tentativi (`login_attempts`, blocco temporaneo) |
| Password | Hash `password_hash`; policy cambio obbligatorio / reinvio (stile PrascoSD) |
| Ruoli | `platform` / `partner` / `company_admin` / `reception` + `accCan()` |
| Isolation | Partner vede solo `companies.partner_id`; platform entra in tenant con banner |
| Install | `prascoDenyRemoteInstall` su install remoto |
| Privacy | Ack kiosk, retention, anonymize, audit_log su azioni chiave |
| Kiosk | Token gate; API pubbliche limitate a path allowlist in `db_connect.php` |

---

## 2. Hardening produzione (checklist Core-One)

### Infrastruttura

- [ ] Solo HTTPS pubblico (NPM / TLS); redirect HTTP→HTTPS  
- [ ] DB **non** esposto su Internet (no bind `0.0.0.0:3310` in prod)  
- [ ] phpMyAdmin **spento** in prod (no profile `tools`)  
- [ ] `APP_BASE_URL` = URL canonico `https://…`  
- [ ] Secret DB / OAuth / SMTP solo in env o `config.local.php` **fuori git**  
- [ ] Backup DB + `uploads/` con retention e test restore  
- [ ] Aggiornamenti immagine/container e `git pull` controllati  

### Applicazione

- [ ] Nessun `MAIL_TEST_MODE` in prod  
- [ ] `install.php` non raggiungibile da remoto  
- [ ] Account platform con password forti; MFA a livello VPN/host se possibile  
- [ ] Review periodica utenti `platform` / `partner` inattivi  
- [ ] Verificare che export CSV e emergenza richiedano sessione autenticata  
- [ ] Log applicativi / audit_log consultabili in caso incidente  

### Canale partner

- [ ] Anagrafica partner completa prima del go-live clienti  
- [ ] Partner non può aprire tenant altrui (test regressione ownership)  
- [ ] DPA canale accettato/archiviato fuori prodotto se richiesto dal legale  

### On-prem cliente

- [ ] Seguire `docs/ONPREM.md` (compose sealed, no `prod.yml`)  
- [ ] TLS sul proxy del cliente  
- [ ] Stesse regole: no PMA, no DB pubblico  

---

## 3. Gap noti (prima di un pentest “serio”)

Da affrontare o accettare consapevolmente:

| Gap | Nota |
|-----|------|
| CSP / security headers avanzati | Baseline presente; Content-Security-Policy ancora da calibrare |
| MFA nativo in-app | Non c’è; mitigare con password policy + rete |
| Multi-tenant DB vero | Oggi più `companies` sullo stesso DB: isolamento logico, non fisico |
| WAF / rate limit API kiosk | Login sì; rate limit IP su `api/` / `kiosk/` / badge-pass-muster via `prascoPublicRateLimitOrExit` (WAF esterno ancora consigliato) |
| Secrets rotation | Procedura manuale da documentare |
| Bug bounty / monitoring | Non strutturato |
| Collaudo mail emergenza cloud | Ancora test manuale |
| Collaudo WhatsApp emergenza | Template Meta + numeri reali; foto via `muster.php` tokenizzato |
| Validazione legale bozze | Avvocato |

---

## 4. Penetration test — come organizzarlo

### Cosa commissionare (consigliato)

Engagement **web application** (OWASP ASVS / OWASP Top 10) su:

1. Ambiente **staging** (o prod con finestra concordata — meglio staging clone)  
2. Ruoli: anonimo, reception, company_admin, partner, platform  
3. Superfici: login, reset/credenziali, admin, partner console, kiosk token, API emergenza, export CSV, upload logo/media, OAuth/SMTP config  

### Obiettivi di verifica (senza istruzioni offensive)

Il tester deve cercare e **segnalare** (con PoC nel suo report, non da riprodurre qui):

- Autenticazione / session fixation / logout  
- Autorizzazione verticale (reception → admin) e orizzontale (tenant A → tenant B; partner A → clienti partner B)  
- CSRF su azioni sensibili  
- Injection (SQL/XSS/command) su form e parametri  
- IDOR su `company_id`, `visit_id`, export, `?company_id=` legale  
- Abuso token kiosk / gate  
- Upload file (logo, media welcome)  
- Information disclosure (errori, path, versioni)  
- Configurazione TLS e cookie flags in HTTPS  

### Fuori scope tipico (da dichiarare)

- DoS volumetrico sulla rete Hetzner senza accordo  
- Phishing verso dipendenti reali  
- Attacchi al tenant email Microsoft/Google del cliente  
- Social engineering su reception fisica  

### Deliverable attesi dal fornitore pentest

- Executive summary  
- Finding con severità (CVSS o scala interna)  
- Passi di riproduzione **nel report confidenziale**  
- Raccomandazioni di remediation  
- Retest dopo le fix  

### Cadenza suggerita

| Momento | Azione |
|---------|--------|
| Prima di onboarding clienti “grossi” / gare | Pentest iniziale web app |
| Dopo feature auth/partner/billing rilevanti | Retest mirato |
| Annuale | Assessment + review config NPM/DB |

---

## 5. Smoke test sicurezza “interni” (pre-pentest)

Eseguibili da Core-One **senza** tool offensivi:

1. Login fallito 5+ volte → blocco temporaneo  
2. Reception senza privilegio `badges` → 403 su `admin/rfid_badges.php`  
3. Reception con solo `meetings` → vede Sale, **non** Autenticazione aziendale né Sedi (solo `company_admin`)  
4. Partner A non apre `company_id` di Partner B (Apri ambiente / URL diretti)  
5. Brand Pantone del tenant non resta sulla console Platform/partner dopo Esci ambiente  
4. Senza login → redirect su pagine admin; kiosk solo con token valido  
5. Form POST senza CSRF → rifiutato  
6. `legal/?company_id=` di un altro tenant: platform ok; partner solo se ownership  
7. HTTPS: cookie Secure / HSTS presenti (DevTools)  
8. Export presenti/emergenza richiedono sessione  

Se uno di questi fallisce: **fixare prima** di chiamare un pentest esterno.

---

## 6. Contatti incidente

- Referente tecnico Core-One: (interno)  
- Privacy: email in `legal/_common.php` / partner `privacy_email`  
- Procedura breach: allineare a DPA (tempi notifica) quando il legale valida le bozze  

---

*Ultimo aggiornamento: 14/12/2026 — allineato a v0.6 Partner + filoni Evolutive.*
