# Modernisierungsplan (Cache/Sync – dateibasiert)

Ziel: Bestehendes Verhalten erhalten (neue Fahrzeuge schnell sichtbar, entfernte Fahrzeuge verschwinden), aber Sync/Deletes robust gegen transiente API-Probleme machen. **Keine Architektur- oder Framework-Umstellung**.

## Status: umgesetzt in Phase 2.x

### 1) Locking + atomisches Schreiben (Integrität)
- `storage/cache.json` wird atomisch geschrieben (temp + rename) und über ein separates Lockfile serialisiert.
- Beim Lesen: JSON-Parsing mit Fallback auf `storage/cache.json.bak` (falls das Hauptfile korrupt/leer ist).
- Ergebnis: Keine „halb geschriebenen“ Cache-Files, weniger Race-Conditions.

### 2) Safe Deletes / Grace Period (Robustheit)
- Pro Fahrzeug wird ein dateibasierter Status geführt (`meta.state.vehicles[adId]`):
  - `status`: `active` / `inactive`
  - `missing_runs` (wie oft in Folge fehlend)
  - `last_seen_ts`, `first_seen_ts`, optional `inactive_since_ts`
- „Nicht mehr vorhanden“ führt **nicht** sofort zum Entfernen:
  - erst nach `INVENTORY_MISSING_RUNS` fehlenden Syncs **oder**
  - nach `INVENTORY_GRACE_SECONDS` seit `last_seen_ts`
- Schutz gegen „leere Antwort“ (z.B. transient): `0 Fahrzeuge` wird erst nach `INVENTORY_EMPTY_ACCEPT_RUNS` leeren Syncs akzeptiert.
- Ergebnis: Keine Massen-Entfernung durch kurzzeitige API-Probleme.

### 3) Observability (Logs + Admin Status)
- Pro Sync-Lauf werden Summary-Events in `storage/logs/backend_YYYY-MM.log` geschrieben:
  - `inventory_sync_success` / `inventory_sync_error` / `inventory_sync_skip`
  - mit `run_id`, Dauer, Counts (fetched/output/added/missing/marked_inactive/hard_deleted)
- Admin Dashboard zeigt Sync-Status aus `storage/cache.json` (`meta.sync`).

### 4) Admin „Sync jetzt“ Härtung
- Admin Actions sind bereits auth+CSRF-geschützt.
- Zusätzlich:
  - Rate-Limit/Cooldown pro Action (Session-basiert)
  - Lockfile gegen parallele Inventory-Refreshes

## Konfiguration (ENV/.env)

Neue optionale Variablen (Defaults in `htdocs/lib/config.php`):
- `INVENTORY_MISSING_RUNS` (default `2`)
- `INVENTORY_GRACE_SECONDS` (default `21600` = 6h)
- `INVENTORY_EMPTY_ACCEPT_RUNS` (default `2`)
- `INVENTORY_SYNC_RETRY_SECONDS` (default `120`)
- `INVENTORY_HARD_DELETE_SECONDS` (default `604800` = 7d)

Empfehlung Startwerte:
- `INVENTORY_MISSING_RUNS=2` (Entfernen i.d.R. nach 2 Refreshes)
- `INVENTORY_EMPTY_ACCEPT_RUNS=2` (verhindert „alles weg“ bei 1 leerem Lauf)

## Nächste sinnvolle Schritte (optional, ohne Architekturwechsel)

1. Public Refresh Endpoint härten (`/api/refresh.php`, `?force=`) → Auth/Token + Rate Limit (DoS-Schutz).
2. SSRF/Proxy-Härtung in `img.php` (Allowlist + Größenlimit + Content-Type Allowlist).
3. Admin „Sync Status“ optional erweitern: „letzter Erfolg vs letzter Lauf“, „Backoff aktiv bis …“.
4. (Optional) Inventar-Refresh per Cron statt Traffic-Trigger (nur ergänzend, Cache bleibt dateibasiert).

