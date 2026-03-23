# Security Audit (Phase 0 + Phase 1 Report)

Stand: 2025-12-12  
Scope: statische Code-/Konfig-Analyse im Repository (keine Laufzeit-Tests, keine Änderungen am Code).

## Annahmen

- Der Web-Document-Root sollte **`htdocs/`** sein. Alles außerhalb davon (z.B. `.env`, `config/`, `storage/`) darf nicht öffentlich erreichbar sein.
- Wenn statt Apache ein anderer Webserver (z.B. Nginx) genutzt wird, gelten **`.htaccess`-Regeln nicht** automatisch (separate Deny-Regeln nötig).

---

## Phase 0 – Inventur (read-only)

### Entry Points

**Public Seiten**
- `htdocs/index.html`
- `htdocs/fahrzeuge.html`
- `htdocs/fahrzeug.php`
- `htdocs/kontakt.php`
- `htdocs/termin.php`
- `htdocs/unsubscribe.php`
- `htdocs/img.php`
- `htdocs/sitemap.xml`
- `htdocs/sitemap-vehicles.php`
- `htdocs/anfahrt.php`

**Public API Endpoints (`htdocs/api/*`)**
- `htdocs/api/vehicles.php`
- `htdocs/api/refresh.php`
- `htdocs/api/track.php`
- `htdocs/api/vehicle_track.php`
- `htdocs/api/contact.php`
- `htdocs/api/health.php`
- `htdocs/api/ping.php`
- Termin-System: `htdocs/api/appointment_config.php`, `htdocs/api/appointment_slots.php`, `htdocs/api/appointment_book.php`
- Newsletter/Unsubscribe APIs: `htdocs/api/is_unsubscribed.php`, `htdocs/api/unsubscribed.php`
- Export: `htdocs/api/vehicle_stats_export.php` (auth-gebunden)
- Admin-like API (separat): `htdocs/api/admin/slots.php`

**Admin**
- Login: `htdocs/admin/login.php`
- Panel: `htdocs/admin/index.php`, `htdocs/admin/settings.php`, `htdocs/admin/appointments.php`, `htdocs/admin/contacts.php`, `htdocs/admin/newsletter.php`, `htdocs/admin/logs.php`, `htdocs/admin/vehicle_stats.php`
- Admin API: `htdocs/admin/api/actions.php`
- Logout: `htdocs/admin/logout.php`

**Cron (CLI-only Guards vorhanden)**
- `htdocs/cron/sync_mobile_de_stats.php` (CLI-only, Lockfile)
- `htdocs/cron/generate_ai_titles.php` (CLI-only, Lockfile)
- `htdocs/cron/generate_ai_summaries.php` (CLI-only)
- `htdocs/cron/refresh_ai_content.php` (CLI-only, Lockfile)
- Setup: `setup_cron.sh` (installiert `sync_mobile_de_stats.php`)

### Wo werden JSON-Dateien gelesen/geschrieben?

| JSON/Datei-Pfad | Zweck | Lesen/Schreiben | Schreiblogik/Concurrency | Code-Referenz |
|---|---|---|---|---|
| `storage/cache.json` | Fahrzeug-Inventar Cache | read/write | **nicht atomisch**, kein Lock | `htdocs/lib/utils.php:401`, `htdocs/lib/utils.php:412` |
| `storage/img/*.bin|*.type` | Image-Proxy Cache | read/write | keine Größenlimits, Content-Type ungeprüft | `htdocs/img.php:12`, `htdocs/img.php:43` |
| `storage/visits.json` | Besuchszähler | read/write | flock + temp+rename (ok) | `htdocs/api/track.php:31`, `htdocs/api/track.php:23` |
| `storage/vehicle_stats.json` | Fahrzeug-Events + mobile.de Stats | read/write | flock + truncate (ok), separate atomic-save vorhanden | `htdocs/lib/vehicle_stats.php:121`, `htdocs/lib/vehicle_stats.php:79` |
| `storage/appointments/bookings.json` | Terminbuchungen | read/write | temp+rename, **kein Lock** (Race möglich) | `htdocs/lib/appointment_utils.php:123`, `htdocs/api/appointment_book.php:136` |
| `storage/appointments/blocked_slots.json` | geblockte Slots | read/write | temp+rename, **kein Lock** | `htdocs/lib/appointment_utils.php:151` |
| `storage/appointments/rate_limits.json` | Rate-Limits Termin API | read/write | **kein Lock**, last-write-wins | `htdocs/lib/appointment_utils.php:176`, `htdocs/lib/appointment_utils.php:202` |
| `storage/ai_titles/*.json` | KI-Titel Cache | read/write | file_put_contents ohne Lock | `htdocs/lib/ai_helpers.php:35`, `htdocs/lib/ai_helpers.php:250` |
| `storage/ai_summaries/*.json` | KI-Summary Cache | read/write | file_put_contents ohne Lock | `htdocs/lib/ai_helpers.php:24`, `htdocs/lib/ai_helpers.php:148` |
| `storage/logs/admin_YYYY-MM.log` | Admin Activity Log | append | FILE_APPEND + LOCK_EX | `htdocs/lib/admin_auth.php:282`, `htdocs/lib/admin_auth.php:293` |
| `storage/logs/backend_YYYY-MM.log` | Backend HTTP Logging | append | FILE_APPEND + LOCK_EX | `htdocs/lib/utils.php:26`, `htdocs/lib/utils.php:32` |
| `storage/mail.log` | Mailer Log | append | error_log(file) | `htdocs/lib/mailer.php:85` |
| `storage/visitors/visitors_*.json` | Visitor Stats (Admin) | read | glob + json_decode | `htdocs/lib/admin_dashboard.php:46`, `htdocs/lib/admin_dashboard.php:50` |
| `storage/contact/*.json` | Kontakt-Submissions (Admin) | read/write | je nach helper (Admin) | `htdocs/admin/api/actions.php:152`, `htdocs/admin/api/actions.php:165` |
| `storage/newsletter/unsubscribes.json` | Newsletter Abmeldungen (Admin) | read | read-only im Admin | `htdocs/lib/admin_dashboard.php:445` |
| `htdocs/storage/unsubscribed.json` | Unsubscribe Liste (PII) | read/write | temp+rename, **liegt im Webroot** | `config/app_config.json:4`, `htdocs/lib/unsubscribe_utils.php:149` |

### Authentifizierung/Session-Handling (Admin)

- Session Cookie Flags: `HttpOnly` + `SameSite=Strict`, `Secure` nur wenn HTTPS erkannt wird (`htdocs/lib/admin_auth.php:18`).
- Session Regeneration: bei Login und alle 30 Minuten (`htdocs/lib/admin_auth.php:33`, `htdocs/lib/admin_auth.php:190`).
- Session Binding an IP + Timeout: `admin_ip`, `session_lifetime_hours` (`htdocs/lib/admin_auth.php:105`, `htdocs/lib/admin_auth.php:111`).
- CSRF: Token in Session, `hash_equals` Prüfung (`htdocs/lib/admin_auth.php:241`, `htdocs/lib/admin_auth.php:267`), enforced in Admin API (`htdocs/admin/api/actions.php:33`).
- Brute-force Schutz: Lockout wird **in der Session** gespeichert (`htdocs/lib/admin_auth.php:146`).

### mobile.de API Client (wo/wie/welche Auth)

- Search API Calls: `http_get_json()` via cURL (TLS Verify aktiv) (`htdocs/lib/utils.php:45`, `htdocs/lib/utils.php:52`).
- Auth: Basic Auth Header aus `.env` (`htdocs/lib/utils.php:97`, `.env:1`).
- Seller API: Stats Sync (`htdocs/lib/mobile_de_stats.php:216`, `htdocs/lib/mobile_de_stats.php:236`), daily Cron (`setup_cron.sh`).

### Uploads/Downloads/Exports

- **Download/Proxy**: `htdocs/img.php` lädt remote Inhalte und cached sie (bin/type) (`htdocs/img.php:24`, `htdocs/img.php:43`).
- **Export**: `htdocs/api/vehicle_stats_export.php` (CSV/JSON) (`htdocs/api/vehicle_stats_export.php:29`).

### Threat Map (Angriffsflächen)

- **Admin-Login & Admin-Panel**: Brute-force, Session Hijacking, CSRF, XSS in Admin-Views, Log-Exposure.
- **Public APIs**: DoS/Abuse (Refresh/Force, Contact Spam, Tracking Flood), Info-Leaks via Fehlermeldungen.
- **Image Proxy**: SSRF, Open Proxy, Stored Cache, Disk/Mem DoS, Same-Origin Content Injection.
- **JSON Storage**: Concurrency/Race (verlorene Writes), Rechte/Exposure (v.a. `htdocs/storage/*`).
- **Third-Party Calls**: mobile.de (Basic Auth), OpenAI (Bearer Key), SMTP (Credentials).
- **Cron Jobs**: Locking/Concurrency, Schlüsselverwaltung, Logs/Secrets.

---

## Phase 1 – Security Audit (Report, noch nichts ändern)

### Critical

#### C1 — `img.php` ist ein Open-Proxy (SSRF + Same-Origin Content Injection + DoS)
- Fundstellen: `htdocs/img.php:7`, `htdocs/img.php:24`, `htdocs/img.php:25`, `htdocs/img.php:43`
- Exploit-Szenario: Ein Angreifer kann `img.php?u=https://…` auf beliebige Ziele zeigen lassen (inkl. Redirects) und so interne Ressourcen anfragen (SSRF) oder sogar HTML/JS über eure Domain ausliefern (Same-Origin XSS/Content Injection). Zusätzlich sind Memory/Disk-DoS durch große Antworten möglich (Body wird komplett in RAM gehalten).
- Fix-Strategie (minimal):
  - `u` nur auf Allowlist (z.B. ausschließlich mobile.de Bild-Hosts) beschränken; private IPs/Localhost blocken; Redirects strikt validieren/disable.
  - Protokolle auf `http/https` begrenzen (inkl. Redirect-Protokolle), max Bytes erzwingen (streaming statt `CURLOPT_RETURNTRANSFER`).
  - Content-Type Allowlist (nur `image/*`) + `X-Content-Type-Options: nosniff`.

#### C2 — Unauthenticated “Force Refresh” triggert externe Calls + Background-Exec (DoS-Risiko)
- Fundstellen: `htdocs/api/vehicles.php:5`, `htdocs/api/vehicles.php:6`, `htdocs/api/refresh.php:4`, `htdocs/lib/utils.php:481`, `htdocs/lib/utils.php:469`
- Exploit-Szenario: Jeder kann per `GET /api/vehicles.php?force=1` oder `POST /api/refresh.php` die Cache-TTL umgehen, mobile.de-Requests forcieren und indirekt die Hintergrund-Generierung starten (CPU/Prozess-Flood, API Rate-Limits, Kosten/Verfügbarkeit).
- Fix-Strategie (minimal):
  - Force-Refresh nur für Admin: Secret Header/Token + Rate Limit + Entfernen des `force` Query-Flags in Public APIs.
  - Hintergrundjobs nicht per `exec()` aus Webrequests starten; stattdessen Cron/Queue. Lock vor Spawn atomisch setzen.

### High

#### H1 — Debug/Diagnostic Script im Webroot: SMTP Test kann missbraucht werden
- Fundstellen: `htdocs/lib/test_smtp.php:1`, `htdocs/lib/test_smtp.php:29`, `htdocs/lib/test_smtp.php:49`
- Exploit-Szenario: Ein Angreifer kann (falls erreichbar) den SMTP-Test wiederholt auslösen (Spam/Abuse) und Debug-Infos über SMTP/Server liefern.
- Fix-Strategie (minimal): Datei in Produktion entfernen oder `CLI only` + Admin-Auth/Allowlist/IP-Restriktion erzwingen; außerhalb Webroot ablegen.

#### H2 — Secrets in `.env` vorhanden (mobile.de / SMTP / OpenAI)
- Fundstellen: `.env:1`, `.env:11`, `.env:18`, `htdocs/lib/config.php:6`, `htdocs/lib/config.php:35`
- Exploit-Szenario: Bei falschem Document-Root, Backup/Leak oder Repository-Exposure sind API Keys/Passwörter sofort kompromittiert (Account Takeover, Spam, API-Kosten).
- Fix-Strategie (minimal): `.env` nie committen/ausliefern, Webserver: Dotfiles blocken, Secrets rotieren, Secret-Store nutzen.

#### H3 — Admin-like Endpoint mit Default-Key (`/api/admin/slots.php`)
- Fundstellen: `htdocs/api/admin/slots.php:20`, `htdocs/api/admin/slots.php:22`, `htdocs/api/admin/slots.php:31`
- Exploit-Szenario: Wenn `ADMIN_API_KEY` nicht gesetzt ist, ist der Default-Schlüssel trivial. Angreifer können Slots/Bookings auslesen und manipulieren (PII/Verfügbarkeit).
- Fix-Strategie (minimal): Endpoint entfernen oder ausschließlich über Admin-Session/CSRF absichern; Default-Key entfernen (Hard-Fail ohne Key), Rate-Limit und Audit-Logging.

#### H4 — Unsubscribe/PII im Webroot + Endpoint kann komplette E-Mail-Liste ausgeben
- Fundstellen: `config/app_config.json:3`, `config/app_config.json:4`, `htdocs/api/unsubscribed.php:48`, `htdocs/storage/.htaccess:3`
- Exploit-Szenario: Mit schwachem/Default-Secret oder Secret-Leak kann `/api/unsubscribed.php` die komplette Unsubscribe-Liste liefern (PII). Zusätzlich ist `htdocs/storage/unsubscribed.json` im Webroot und nur per `.htaccess` (Apache) geschützt.
- Fix-Strategie (minimal): `unsub_secret` zwingend random/long setzen; Unsubscribe-JSON außerhalb Webroot speichern; “List all” API entfernen oder Admin-only machen.

### Medium

#### M1 — Admin Brute-Force Schutz ist Session-basiert (leicht zu umgehen)
- Fundstellen: `htdocs/lib/admin_auth.php:146`, `htdocs/lib/admin_auth.php:173`
- Exploit-Szenario: Ein Angreifer kann neue Sessions nutzen und damit den Lockout umgehen, solange IP nicht serverseitig persistent getrackt wird.
- Fix-Strategie (minimal): Lockout/Ratelimit serverseitig persistent (Datei/Redis/APCu) pro IP + Username, ggf. exponential backoff.

#### M2 — Public Tracking nutzt PHP-Sessions (Session-File DoS + Cookie Flags abhängig von php.ini)
- Fundstellen: `htdocs/api/vehicle_track.php:37`, `htdocs/api/vehicle_track.php:38`, `htdocs/lib/vehicle_stats.php:107`
- Exploit-Szenario: Flood ohne Cookies erzeugt viele Session-Files und belastet I/O; Cookies auf der Public-Seite haben evtl. keine sicheren Flags.
- Fix-Strategie (minimal): Sessions aus Public-Tracking entfernen (stateless dedupe), IP-hash Rate-Limit, serverseitige Limits; falls Sessions nötig: sichere Cookie-Flags global setzen.

#### M3 — JSON Writes teils ohne Lock/Atomik (Race / Data Loss / Korruption)
- Fundstellen: `htdocs/lib/utils.php:412`, `htdocs/lib/appointment_utils.php:130`, `htdocs/lib/appointment_utils.php:202`
- Exploit-Szenario: Parallele Requests können Cache/Bookings/Rate-Limits überschreiben oder JSON beschädigen → DoS/Fehlfunktionen.
- Fix-Strategie (minimal): `flock` um read-modify-write, atomische temp+rename überall, ggf. Append-only Log + periodic compaction.

#### M4 — CSV Injection (Excel-Formeln) im Export
- Fundstellen: `htdocs/api/vehicle_stats_export.php:60`, `htdocs/api/vehicle_stats_export.php:62`
- Exploit-Szenario: Ein Titel, der mit `=`, `+`, `-`, `@` beginnt, kann beim Öffnen in Excel als Formel laufen (Client-Side Attack).
- Fix-Strategie (minimal): Felder im CSV entschärfen (Prefix `'` oder Whitelist), besonders `Titel`.

#### M5 — Fehlerdetails werden an Clients zurückgegeben (Info Leak)
- Fundstellen: `htdocs/api/vehicles.php:8`, `htdocs/api/refresh.php:12`, `htdocs/api/contact.php:127`
- Exploit-Szenario: Detaillierte Exception-/SMTP-Fehler erleichtern Recon (Endpunkte, Server/Provider, Accountzustand).
- Fix-Strategie (minimal): Client nur generische Fehler; Details ausschließlich serverseitig loggen (ohne Secrets).

### Low

#### L1 — Health Endpoint liefert interne Betriebsdaten
- Fundstellen: `htdocs/api/health.php:8`, `htdocs/api/health.php:12`
- Exploit-Szenario: Angreifer lernen TTL/Cache-Verhalten und können DoS-Taktik optimieren.
- Fix-Strategie (minimal): Entfernen oder auth-gaten (oder auf localhost beschränken).

---

## Checkliste (Audit)

### Auth
- [x] `password_verify` im Admin Login (`htdocs/lib/admin_auth.php:170`)
- [ ] Lockout/Ratelimit persistent (aktuell Session-basiert) (`htdocs/lib/admin_auth.php:146`)
- [ ] Public “force refresh” authentifizieren oder entfernen (`htdocs/api/vehicles.php:5`)

### Sessions
- [x] Admin Cookie Flags (HttpOnly/SameSite; Secure bei HTTPS) (`htdocs/lib/admin_auth.php:18`)
- [ ] Reverse-Proxy/HTTPS-Detection prüfen (Secure-Flag kann fehlen) (`htdocs/lib/admin_auth.php:16`)
- [x] Session Regeneration nach Login (`htdocs/lib/admin_auth.php:190`)
- [x] Session Timeout (`htdocs/lib/admin_auth.php:111`)

### CSRF
- [x] CSRF Token + Verify im Admin (`htdocs/lib/admin_auth.php:241`, `htdocs/admin/api/actions.php:33`)
- [ ] State-changing Public APIs prüfen (aktuell kein CSRF, dafür Rate-Limits/Honeypot vorhanden) (`htdocs/api/appointment_book.php:20`)

### XSS
- [x] HTML Escaping in vielen Views sichtbar (z.B. Admin Vehicle Stats) (`htdocs/admin/vehicle_stats.php:181`)
- [ ] JSON-LD hardening gegen `</script>`/Tag-Breakouts (empfohlen `JSON_HEX_TAG` etc.) (`htdocs/fahrzeug.php:102`)
- [ ] `img.php` verhindert aktuell Same-Origin JS/HTML nicht (`htdocs/img.php:46`)

### Input Validation
- [x] Kontakt-API: Validation + Header-Injection Schutz (`htdocs/api/contact.php:74`)
- [x] Termin-API: Validation + Rate-Limit (`htdocs/api/appointment_book.php:21`)
- [ ] `img.php` URL Validation erweitern (Host/IP/Redirect/Size) (`htdocs/img.php:8`)

### File-System / JSON-Storage
- [x] vehicle_stats: flock write (`htdocs/lib/vehicle_stats.php:125`)
- [ ] Cache/Bookings/Rate-Limits: Atomik/Lock nachziehen (`htdocs/lib/utils.php:412`, `htdocs/lib/appointment_utils.php:202`)
- [ ] Sensitive JSON nicht im Webroot speichern (`config/app_config.json:4`)

### Secrets
- [ ] `.env` außerhalb Deploy/Repo-Exposure sicherstellen + Rotation (`.env:18`)
- [ ] Default-Secrets entfernen (Hard-Fail) (`htdocs/api/admin/slots.php:20`, `config/app_config.json:3`)

### Error Handling
- [ ] Keine detaillierten Errors an Public Clients (`htdocs/api/vehicles.php:9`)
- [ ] Prod: `display_errors=Off`, Logging ohne Secrets (Server-Konfig)

### HTTP Security Headers
- [x] Admin Headers teilweise gesetzt (`htdocs/lib/admin_auth.php:309`)
- [x] Unsubscribe Endpoint hat strikte CSP (`htdocs/lib/unsubscribe_utils.php:93`)
- [ ] Public Seiten/JSON APIs: CSP/HSTS/XFO/Referrer-Policy zentral über Webserver ergänzen

### API Calls / SSRF
- [x] mobile.de Requests: TLS verify (`htdocs/lib/utils.php:52`)
- [ ] SSRF Schutz für frei parametrisierte URLs (`htdocs/img.php:7`)
- [x] OpenAI Calls: Timeout gesetzt (`htdocs/lib/ai_helpers.php:128`)

### Dependencies
- Keine `composer.json`/`package.json` gefunden (kein `composer audit`/`npm audit` möglich).
- PHPMailer ist vendored, Version: `6.9.1` (`htdocs/lib/phpmailer/src/PHPMailer.php:760`). Up-to-date halten.

