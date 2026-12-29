# Architektur

## Familientrennung

Die aktive Familie steht in jeder Adresse: `/familie/{ulid}/feed`. Es gibt keinen versteckten Sitzungszustand, deshalb können zwei Tabs gefahrlos verschiedene Familien zeigen, und Push-Links führen immer in die richtige.

Jede Anfrage durchläuft vier Ebenen:

1. **`EnsureFamilyMember`** prüft die Mitgliedschaft in der Datenbank. Fremde Familien antworten mit 404 wie nicht vorhandene, der Versuch wird protokolliert.
2. **Scoped Bindings** (`routes/web.php`): Weitere IDs in der Adresse werden nur innerhalb dieser Familie gesucht.
3. **Abfragen über `$family->…`**: Controller fragen Familiendaten nur über Relationen des Familienmodells ab.
4. **Policies** regeln, wer innerhalb der Familie etwas ändern darf.

`users.last_family_id` ist nur ein Merker für die Weiterleitung nach dem Login, keine Berechtigung.

`FamilyIsolationTest` ruft automatisch **jede** Route unter `/familie/{family}` als fremde Person auf. Neue Routen sind damit sofort mitgeprüft.

## Datenmodell

| Global | Je Familie |
|---|---|
| `users`, `profiles`, `personal_color_palettes` | `families`, `family_memberships`, `family_invitations` |
| `push_subscriptions`, `reports` (Wünsche und Fehler) | `feed_messages`, `feed_likes`, `system_notifications` |
| | `private_conversations`, `…_participants`, `private_messages`, `message_views` |
| | `calendar_events`, `gallery_albums`, `gallery_photos`, `wichtel_rounds`, `wichtel_participants`, `wichtel_exclusions` |

Abweichungen von der Liste im Auftrag:

- `feed_posts` und `feed_messages` sind eine Tabelle, weil Feed und Familienchat dasselbe sind.
- Geburtstage stehen im Profil.
- Eine allgemeine Tabelle `notifications` gibt es nicht. Ungelesenes ergibt sich aus Lesemarken je Mitgliedschaft und Chat, persönliche Hinweise liegen in `system_notifications`.

## Persönliche Hinweise

`system_notifications` ist bewusst von `feed_messages` getrennt. Der Feed mischt beide erst bei der Ausgabe und filtert Hinweise immer auf die eigene Person. Eine vergessene Bedingung in einer Feed-Abfrage kann so keinen fremden Hinweis zeigen. Meldungen an alle, etwa ein Beitritt, bekommen eine Zeile je Mitglied.

## Medien

Dateien liegen auf der privaten Disk `media` außerhalb von `public`. Ausgeliefert werden sie nur vom `MediaController`, der bei jedem Abruf Familie und, bei Privatchats, Teilnahme prüft. Fotos werden beim Hochladen neu kodiert (höchstens 2560 px), dabei verschwinden Aufnahmeort und andere Metadaten. GIFs bleiben unverändert, damit die Animation erhalten bleibt. Bei Videos überschreibt der `VideoSanitizer` Aufnahmeort und andere Metadaten, ohne neu zu kodieren.

„Einmal ansehen“ (`view_once`) sichert der Server ab: Die Adressen der Dateien gibt es erst beim Öffnen, das in `message_views` genau einmal je Person vermerkt wird. Ab dann liefert der `MediaController` sie dieser Person, bis sie schließt, höchstens 15 Minuten. `OneTimeMedia` löscht die Dateien, sobald alle geschaut haben. Was offen blieb oder nie geöffnet wurde, räumt `family:purge-viewed` alle fünf Minuten ab.

## Neue Nachrichten

Der offene Feed oder Chat fragt alle 4 Sekunden nach, und sofort, wenn eine Push-Nachricht eintrifft oder die App wieder sichtbar wird. Dabei meldet der Server auch die letzten 50 vorhandenen Nachrichten, so verschwinden gelöschte bei allen und geänderte bekommen ihren neuen Text. Das braucht keinen dauerhaft laufenden WebSocket-Dienst und funktioniert auf jedem Hosting. Soll später Laravel Reverb dazukommen, betrifft das nur `resources/js/lib/thread.ts` und ein Broadcast-Event.

## Offline

Der Service Worker speichert nur Programmdateien und eine neutrale Offline-Seite. Seiten, JSON und Fotos landen nie im Offline-Cache. Der Browserverlauf ist über HTTPS verschlüsselt und wird beim Abmelden ungültig.

## Weitere Sicherheit

- Strenge Content Security Policy, CSRF-Schutz, Ratenbegrenzung für Anmeldung, Nachrichten und Uploads.
- Einladungs-Token werden nur als Hash gespeichert und gelten einmal für 14 Tage, Gruppenlinks (`shared`) 24 Stunden für beliebig viele Personen.
- Push-Adressen werden nur für die Dienste von Google, Mozilla, Microsoft und Apple angenommen.
- Push zu Privatnachrichten nennt nur den Vornamen, nie den Inhalt.
- `storage/logs/security-*.log` enthält Anmeldungen, Mitgliedschaften und abgewiesene Zugriffe mit IDs und IP-Adresse, 90 Tage lang.
- DSGVO: Datenexport und Kontolöschung samt Dateien unter „Mein Konto“.

## Zusätzliche Pakete

| Paket | Zweck |
|---|---|
| `laravel-notification-channels/webpush` | Web Push mit VAPID |
| `@lucide/vue` | Symbole |
| `@fontsource-variable/figtree`, `…/bricolage-grotesque` | Schriften vom eigenen Server |
| `sharp` (nur Entwicklung) | Logo und App-Icons erzeugen (`npm run icons`, Zeichnung in `scripts/icons.mjs`) |
