# Family Sync

Private Plattform für Familien: Feed als Startseite und Familienchat, private Chats, Kalender, Galerie, Mitgliederprofile und persönliche Farben. Ein Konto kann zu mehreren Familien gehören.

Laravel 13, Vue 3 mit TypeScript, Inertia 3, Tailwind 4, MySQL, Fortify, Spatie Media Library, installierbar als PWA mit Web Push.

## Lokal starten (Laragon)

1. `composer install` und `npm install`
2. `.env.example` nach `.env` kopieren, `php artisan key:generate`
3. `php artisan webpush:vapid` (Windows: vorher `OPENSSL_CONF` setzen, siehe unten)
4. `php artisan migrate`
5. `npm run build`, beim Entwickeln `npm run dev`
6. `php artisan db:seed` legt den Super-Admin an (Passwort `password`, nach der ersten Anmeldung unter „Mein Konto“ sofort ändern). Danach Familie gründen und die anderen einladen

Installation, Service Worker und Push funktionieren nur über **https**. Dem Laragon-Zertifikat muss der Browser vertrauen.

Beispieldaten sind freiwillig und laufen nur lokal: `php artisan db:seed --class=DemoSeeder` (Konten `anna@example.test`, `ben@example.test` und weitere, Passwort `test-passwort`).

Push und E-Mails laufen über die Queue, Geburtstags-Hinweise über den Scheduler:

```powershell
$env:OPENSSL_CONF = "C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64\extras\ssl\openssl.cnf"; php artisan queue:work
```

```powershell
php artisan schedule:work
```

`OPENSSL_CONF` braucht nur Windows. PHP kann dort sonst keine Schlüssel für Web Push erzeugen.

## Prüfen

| Befehl | Zweck |
|---|---|
| `php artisan test` | Alle Tests (SQLite im Arbeitsspeicher) |
| `npm run typecheck` | TypeScript und Vue-Vorlagen |
| `vendor/bin/pint` | PHP-Formatierung |

Gegen MySQL testen: `DB_CONNECTION=mysql` und `DB_DATABASE=<eigene Testdatenbank>` als Umgebungsvariablen setzen. Die Tests leeren diese Datenbank, also nie `family-sync-db` verwenden.

## Weiterlesen

- [Architektur](docs/ARCHITEKTUR.md)
- [Betrieb und was das Deployment-Skript braucht](docs/BETRIEB.md)
- [Offene fachliche Entscheidungen](docs/OFFENE-ENTSCHEIDUNGEN.md)
