# Cache & Sync Architektur (Ist-Zustand)

Stand: 2025-12-12  
Scope: Dokumentation des bestehenden dateibasierten Caches + Sync-Trigger (read-only Bestandsaufnahme).

## 1) Wo liegt der Cache? (Dateien/Ordner/JSON)

**Primärer Fahrzeug-Cache (Inventar-Liste)**
- Datei: `storage/cache.json`
- Wird verwendet von:
  - Public API: `htdocs/api/vehicles.php`
  - Sitemap: `htdocs/sitemap-vehicles.php`
  - Detail-Fallback: `htdocs/lib/vehicle_detail.php` (über `read_cache()`)

**Image-Proxy Cache**
- Ordner: `storage/img/`
- Dateien:
  - `<sha1(url)>.bin` (Body)
  - `<sha1(url)>.type` (Content-Type)
- Endpoint: `htdocs/img.php`

## 2) Cache-Format / Schema

**`storage/cache.json` (aktuell)**

Top-Level:
- `ts` (Unix Timestamp, int)
- `data` (Array von Fahrzeug-Objekten)

Beispiel-Felder pro Fahrzeug (aus existierender Datei):
- `adId` (mobile.de Listing ID / Schlüssel)
- `url`
- `title`, `make`, `model`, `variant`
- `price`, `priceLabel`
- `specs`, `fuel`, `km`, `year`
- `img` (direkt oder via `img.php?u=...`)
- optional: `aiTitle`

Quelle: `htdocs/lib/utils.php` (`read_cache()`, `write_cache()`, `fetch_inventory()`).

## 3) Wie wird der Sync getriggert?

### a) Automatisch über Public Traffic (TTL-basiert)
1. Website lädt JS (u.a. `htdocs/assets/js/main.js`) und ruft:
   - `GET htdocs/api/vehicles.php`
2. Backend:
   - `get_inventory_cached($force=false)` prüft Cache-Alter gegen TTL
   - ist der Cache „alt“, wird neu von mobile.de geladen und überschreibt `storage/cache.json`

### b) HTTP Endpoint (manuell/external)
- `POST htdocs/api/refresh.php`
  - ruft `get_inventory_cached(true)` und erzwingt Refresh
  - (dies kann extern per Cron/Uptime-Check aufgerufen werden)

### c) Admin Button „Fahrzeuge aktualisieren“
- Admin UI ruft `POST htdocs/admin/api/actions.php` mit `action=refresh_vehicles` (CSRF + Admin Session)
- Backend: `admin_refresh_vehicles()` → `get_inventory_cached(true)`

### d) Cron Jobs
Im Repo vorhanden, aber **für Fahrzeug-Inventar NICHT** zuständig:
- `htdocs/cron/sync_mobile_de_stats.php` synchronisiert **Stats** (Seller API) in `storage/vehicle_stats.json`
- AI Cron Jobs betreffen AI-Titel/Summaries Caches (`storage/ai_titles/`, `storage/ai_summaries/`)

## 4) Wie erkennst du “Neu” vs “Weg”?

**Schlüssel/Stable ID**
- Der Sync nutzt `adId` (mobile.de Listing ID) als eindeutigen Identifier.
- Ermittlung/Normalisierung erfolgt in `htdocs/lib/utils.php` beim Parsen des Search-API Payloads.

**Ist-Zustand**
- Es gibt aktuell keine explizite Diff-Logik (`added/missing`) im Cache-Layer.
- Stattdessen: „Neu vs Weg“ entsteht implizit dadurch, dass `storage/cache.json` komplett überschrieben wird.

## 5) Wie werden Deletes umgesetzt?

**Ist-Zustand = „hart“**
- Fahrzeuge, die im neuen API-Payload nicht mehr enthalten sind, sind im neuen `cache.json` nicht mehr enthalten.
- Konsequenz: Website/Sitemap zeigt sie nicht mehr, Detail-Fallback findet sie nicht mehr (sofern API-Detail auch fehlt).

## 6) Locking/Concurrency Schutz bei Schreibzugriffen?

**Ist-Zustand**
- `storage/cache.json` wird per `file_put_contents()` geschrieben (nicht atomisch, ohne `LOCK_EX`).
- Kein dedizierter Lock (z.B. `flock`) für parallele Refreshes.

**Folgen/Risiken**
- Parallel-Requests können Writes überschreiben („last writer wins“).
- Bei unvollständigem Write/korruptem JSON kann `read_cache()` auf Default/Empty fallen.
- Wenn die API temporär „leer/kaputt“ antwortet, kann der Cache fälschlich auf `[]` überschrieben werden → „alles weg“.

## 7) Ablaufdiagramm (Text)

```
Browser (index/fahrzeuge) 
  -> GET /api/vehicles.php
     -> get_inventory_cached()
        -> read_cache()
        -> if cache fresh: return cache.data
        -> else:
             fetch_inventory() -> mobile.de Search API (JSON)
             normalize + enrich_images (+ aiTitle)
             write_cache(items) -> storage/cache.json (overwrite)
     <- JSON array vehicles
```

## 8) Beobachtbarkeit (Ist-Zustand)

- `htdocs/lib/utils.php` schreibt Backend JSON-Lines Logs (`storage/logs/backend_YYYY-MM.log`) pro HTTP success/error.
- Es gibt aktuell keinen „pro Inventory Sync Run“ Summary-Log (Counts/Dauer/Deleted).
- Admin bietet Buttons „Fahrzeuge aktualisieren“ und „Cache leeren“, aber ohne explizite Sync-Statusanzeige.

---

## 9) Nach Modernisierung (Phase 2.x – umgesetzt)

Hinweis: Die folgenden Punkte beschreiben die implementierten Härtungen, **ohne** den dateibasierten Cache zu ersetzen.

### 9.1 Cache-Integrität
- `storage/cache.json` wird atomisch geschrieben (temp + rename) und über `storage/cache.json.lock` serialisiert.
- Backup-Fallback: `storage/cache.json.bak` (wird vor Updates geschrieben).

### 9.2 Safe Deletes (Soft-Delete / Grace)
- Der Cache enthält zusätzlich `meta`:
  - `meta.sync`: letzter Lauf/Erfolg/Fehler + Counts
  - `meta.state.vehicles[adId]`: `status`, `missing_runs`, `last_seen_ts`, `inactive_since_ts` etc.
- „Weg“ wird nicht sofort entfernt:
  - erst nach `INVENTORY_MISSING_RUNS` fehlenden Syncs in Folge **oder**
  - nach `INVENTORY_GRACE_SECONDS` seit `last_seen_ts`
- Schutz gegen „0 Fahrzeuge“ als transienter Fehler:
  - `0 Fahrzeuge` wird erst nach `INVENTORY_EMPTY_ACCEPT_RUNS` leeren Syncs akzeptiert.

### 9.3 Observability
- Pro Sync-Lauf werden Summary-Events geloggt:
  - `inventory_sync_success`, `inventory_sync_error`, `inventory_sync_skip`
- Admin Dashboard liest Sync-Status aus `storage/cache.json` und zeigt ihn im „System“-Kasten an.

### 9.4 Ablaufdiagramm (Text, nach Phase 2.x)

```
Browser/Admin
  -> GET /api/vehicles.php   (Traffic-Refresh, TTL)
  -> POST /admin/api/actions.php action=refresh_vehicles (manuell)
     -> get_inventory_cached(force?)
        -> read_cache() + optional retry/backoff
        -> wenn Refresh nötig:
             fetch_inventory() -> mobile.de Search API
             validate items (adId)
             update meta.state (missing_runs/grace)
             build output list (active + grace-window)
             atomic write cache.json (+ .bak)
             log inventory_sync_* summary
     <- JSON array vehicles (nur aktiv)
```
