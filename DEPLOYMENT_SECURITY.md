# Deployment Security Notes

## 1) Inventory Refresh absichern (`/api/refresh.php`)

- Setze in `.env` ein langes, zufälliges Token:
  - `INVENTORY_REFRESH_TOKEN=<sehr_langes_random_token>`
  - Beispiel erzeugen: `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`
- Refresh per HTTP (empfohlen mit Header, nicht per Query):
  - `curl -X POST -H "Authorization: Bearer $INVENTORY_REFRESH_TOKEN" https://example.tld/api/refresh.php`
  - Fallback wenn Header nicht möglich: `POST https://example.tld/api/refresh.php?token=...` (strenger rate-limited)

## 2) Cron/CLI Refresh aktivieren

- CLI Script: `htdocs/cron/refresh_inventory.php` (läuft **nur** via CLI; Web-Aufruf wird abgewiesen)
- Beispiel Cron (alle 30 Minuten):
  - `*/30 * * * * /usr/bin/php /var/www/website/htdocs/cron/refresh_inventory.php >> /var/www/website/storage/logs/cron_refresh.log 2>&1`

## 3) Webserver: `/cron/` blocken

Auch wenn die Scripts CLI-only sind, sollte der Ordner in der Web-Konfiguration gesperrt werden.

### Nginx

```nginx
location ^~ /cron/ {
  deny all;
  return 403;
}
```

### Apache

```apache
<Directory "/var/www/website/htdocs/cron">
  Require all denied
</Directory>
```

## 4) Image Proxy (`/img.php`) Allowlist / Limits

- Allowlist setzen (nur benötigte Hosts), z.B.:
  - `IMG_PROXY_ALLOW_HOSTS=img.classistatic.de`
- Limits:
  - `IMG_PROXY_TIMEOUT_MS=5000`
  - `IMG_PROXY_MAX_BYTES=3000000`
  - `IMG_PROXY_MAX_REDIRECTS=3`

