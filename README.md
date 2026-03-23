# Admin Panel - Autozentrum Kiener

Ein vollständiges Admin-Dashboard für die Verwaltung der Autozentrum Kiener Website.

## 🚀 Features

- **Dashboard**: Übersicht über alle wichtigen Kennzahlen
- **Terminverwaltung**: Buchungen einsehen, stornieren, Zeitslots sperren
- **Kontaktanfragen**: Alle Formular-Einsendungen mit Lese-Status
- **Newsletter**: Abmeldungen einsehen (DSGVO-konform)
- **Einstellungen**: Passwort ändern, Aktivitätsprotokoll

## 🔧 Installation
$ php -S localhost:8000 -t htdocs
$ php -S localhost:8000 -t htdocs

### 1. Dateien kopieren

```bash
# Admin-Verzeichnis in htdocs kopieren
cp -r htdocs/admin /var/www/html/admin
cp -r htdocs/lib /var/www/html/lib
cp -r config /var/www/config
mkdir -p /var/www/storage/{sessions,logs,cache,appointments,contact,newsletter,visitors}
chmod -R 755 /var/www/storage
```

### 2. Admin-Passwort setzen

```bash
# Passwort-Hash generieren
php generate_password.php "IhrSicheresPasswort123!"

# Den generierten Hash in config/admin.json eintragen
```

**Standard-Login:**
- Benutzername: `admin`
- Passwort: `admin123` (UNBEDINGT ÄNDERN!)

### 3. Berechtigungen

```bash
# Storage-Verzeichnis beschreibbar machen
chown -R www-data:www-data /var/www/storage
chmod -R 775 /var/www/storage

# Config nur lesbar
chmod 640 /var/www/config/admin.json
```

### 4. Webserver-Konfiguration

#### Apache (.htaccess liegt bereits bei)

Stellen Sie sicher, dass `mod_rewrite` und `mod_headers` aktiviert sind.

#### Nginx

```nginx
location /admin {
    try_files $uri $uri/ /admin/index.php?$query_string;
    
    # Security Headers
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "DENY" always;
    add_header X-XSS-Protection "1; mode=block" always;
    
    # Keine Directory-Listings
    autoindex off;
}

# Kein direkter Zugriff auf Config
location ~ ^/config/ {
    deny all;
}

location ~ ^/storage/ {
    deny all;
}
```

## 📁 Dateistruktur

```
/
├── config/
│   └── admin.json          # Admin-Konfiguration
├── htdocs/
│   ├── admin/
│   │   ├── index.php       # Dashboard
│   │   ├── login.php       # Login-Seite
│   │   ├── logout.php      # Logout
│   │   ├── appointments.php# Terminverwaltung
│   │   ├── contacts.php    # Kontaktanfragen
│   │   ├── newsletter.php  # Newsletter-Abmeldungen
│   │   ├── settings.php    # Einstellungen
│   │   ├── .htaccess       # Sicherheitsregeln
│   │   ├── api/
│   │   │   └── actions.php # AJAX-API
│   │   └── assets/
│   │       └── css/
│   │           └── admin.css
│   └── lib/
│       ├── admin_auth.php      # Authentifizierung
│       └── admin_dashboard.php # Dashboard-Funktionen
├── storage/
│   ├── sessions/           # PHP-Sessions
│   ├── logs/               # Admin-Aktivitätslog
│   ├── cache/              # Cache-Dateien
│   ├── appointments/       # Terminbuchungen
│   ├── contact/            # Kontaktanfragen
│   ├── newsletter/         # Newsletter-Daten
│   └── visitors/           # Besucherzähler
└── generate_password.php   # Passwort-Generator
```

## 🔒 Sicherheit

### Implementierte Maßnahmen

- ✅ Passwort-Hashing mit bcrypt (cost 12)
- ✅ Session-Sicherheit (HTTPOnly, Secure, SameSite)
- ✅ CSRF-Schutz für alle Formulare
- ✅ Brute-Force-Schutz (5 Versuche, 30 Min. Sperre)
- ✅ IP-Validierung in der Session
- ✅ Session-Regenerierung
- ✅ Aktivitätsprotokollierung
- ✅ Security Headers

### Empfohlene Maßnahmen

1. **HTTPS aktivieren** - SSL-Zertifikat installieren
2. **IP-Whitelist** - In `config/admin.json` unter `security.allowed_ips`
3. **Starkes Passwort** - Min. 12 Zeichen, Groß/Klein, Zahlen, Sonderzeichen
4. **Regelmäßige Updates** - PHP und Server aktuell halten
5. **Backup** - Regelmäßige Sicherung der Storage-Verzeichnisse

## 📊 API-Endpunkte

### POST /admin/api/actions.php

Alle Aktionen benötigen:
- Gültige Admin-Session
- CSRF-Token im Request-Body

**Verfügbare Aktionen:**

| Action | Beschreibung |
|--------|-------------|
| `clear_cache` | Cache leeren |
| `refresh_vehicles` | Fahrzeugdaten aktualisieren |
| `block_slot` | Zeitslot sperren |
| `unblock_slot` | Blockierung aufheben |
| `cancel_appointment` | Termin stornieren |
| `mark_contact_read` | Anfrage als gelesen markieren |
| `get_stats` | Statistiken abrufen |
| `get_activity_log` | Aktivitätsprotokoll abrufen |

**Beispiel:**

```javascript
fetch('/admin/api/actions.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
        action: 'block_slot',
        csrf_token: 'your-csrf-token',
        date: '2025-01-15',
        time: '10:00',
        duration: 60,
        reason: 'Betriebsausflug'
    })
});
```

## 🛠️ Wartung

### Cache leeren

Über Dashboard-Button oder:
```bash
rm -rf /var/www/storage/cache/*
```

### Logs einsehen

```bash
tail -f /var/www/storage/logs/admin_2025-01.log
```

### Passwort zurücksetzen

```bash
php generate_password.php "NeuesPasswort123!"
# Hash in config/admin.json aktualisieren
```

## 📝 Changelog

### v1.0.0 (Initial Release)
- Dashboard mit Statistiken
- Terminverwaltung mit Slot-Sperrung
- Kontaktanfragen-Verwaltung
- Newsletter-Abmeldungen
- Passwort-Änderung
- Aktivitätsprotokoll

---

© 2025 Autozentrum Kiener. Entwickelt für den internen Gebrauch.
