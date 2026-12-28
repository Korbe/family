# Betrieb

## Voraussetzungen

- PHP ab 8.3 mit `bcmath`, `curl`, `exif`, `fileinfo`, `gd` (JPEG und WebP), `intl`, `mbstring`, `openssl`, `pdo_mysql`
- MySQL 8, Webserver mit Wurzelverzeichnis `public/`, gültiges HTTPS-Zertifikat
- PHP-Limits: `upload_max_filesize` mindestens 100M (für Videos, bei weniger sinkt die Grenze in der App mit), `post_max_size` mindestens 125M, bei nginx `client_max_body_size 125m`, `memory_limit` mindestens 256M (für Bildbearbeitung hebt die App es auf 768M an)
- Node nur zum Bauen

## Einmalig in der Produktions-`.env`

| Variable | Wert |
|---|---|
| `APP_ENV`, `APP_DEBUG` | `production`, `false` |
| `APP_KEY` | `php artisan key:generate`, danach nie ändern |
| `APP_URL` | `https://…` |
| `SESSION_SECURE_COOKIE` | `true` |
| `DB_*` | Eigener Datenbankbenutzer mit Passwort, nicht `root` |
| `MAIL_*` | SMTP-Zugang, sonst kommen Einladungen, Bestätigungs- und Passwort-Links nicht an |
| `VAPID_SUBJECT` und Schlüssel | Erst `php artisan config:clear`, dann einmal `php artisan webpush:vapid`, danach nie ändern, sonst verlieren alle Geräte ihr Push. Ohne `config:clear` können zwei Schlüssel aneinanderhängen |
| `LOG_STACK`, `LOG_LEVEL` | `daily`, `warning` |
| `TRUSTED_PROXIES` | Nur hinter einem Reverse Proxy: dessen Adresse |

## Schritte für dein Deployment-Skript

```bash
php artisan down --retry=30
composer install --no-dev --optimize-autoloader --no-interaction
npm ci && npm run build
php artisan migrate --force
php artisan db:seed --force   # legt den Super-Admin an, schadet bei Wiederholung nicht
php artisan optimize
php artisan queue:restart
php artisan up
```

`storage/` und `.env` müssen zwischen Versionen erhalten bleiben. `php artisan storage:link` ist nicht nötig, Medien sind absichtlich nicht öffentlich.

## Dauerhaft laufende Prozesse

Scheduler als Cronjob, täglich um 8 Uhr für Geburtstags-Hinweise und alle fünf Minuten zum Löschen angesehener Fotos und Videos:

```cron
* * * * * cd /pfad/zur/app && php artisan schedule:run >> /dev/null 2>&1
```

Queue-Worker für Push und E-Mail, überwacht durch Supervisor oder systemd:

```ini
[program:family-sync-queue]
command=php /pfad/zur/app/artisan queue:work --tries=3 --max-time=3600
autostart=true
autorestart=true
stopwaitsecs=60
user=www-data
```

Ohne Worker funktioniert die App, aber es kommen keine Push-Nachrichten und E-Mails.

## Backups

Täglich gemeinsam sichern, verschlüsselt und außerhalb des Servers: die Datenbank (`mysqldump --single-transaction`) und `storage/app/private/media`. Einmal die Wiederherstellung ausprobieren. Gelöschte Konten bleiben in Backups, bis diese ablaufen, ebenso Fotos und Videos zum einmal Ansehen, falls gerade dann gesichert wurde, deshalb eine Aufbewahrungsfrist festlegen (zum Beispiel 30 Tage).

## Überwachung

- `GET /up` antwortet mit 200, solange die App läuft.
- Fehler stehen in `storage/logs/laravel*.log`, Sicherheitsereignisse in `storage/logs/security-*.log`.
- `php artisan queue:failed` zeigt gescheiterte E-Mails und abgebrochene Aufträge.
- Lehnt ein Push-Dienst eine Nachricht ab, steht `push.rejected` im Protokoll.
- `php artisan family:push-test name@example.com` prüft Push für ein Konto und schickt eine Test-Nachricht an dessen Geräte.
- Ein externer Fehlerdienst ist nicht eingebaut, weil er Familiendaten an Dritte senden könnte.
