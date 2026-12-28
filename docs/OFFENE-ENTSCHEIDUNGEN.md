# Offene fachliche Entscheidungen

Wo der Auftrag nichts festlegt, gilt vorerst die vorsichtigste einfache Lösung.

| Thema | Aktuell | Zu klären |
|---|---|---|
| Private Chats | Nur zu zweit | Gruppenchats? |
| Datenschutz | Export und Löschung vorhanden | Datenschutzerklärung und Impressum müssen von dir kommen |

## Entschieden

- **Konten:** nur mit Einladung (`FAMILY_OPEN_REGISTRATION=false`). Familien gründet und einladen darf nur der Super-Admin (`users.is_super_admin`, gesetzt vom `SuperAdminSeeder`). In Familien, in denen er kein Mitglied ist, hat er keinen Einblick.
- **Einladungen:** Ein Link gilt für eine Person und 14 Tage. Der Super-Admin lädt nur in Familien ein, in denen er selbst Mitglied ist.
- **E-Mail-Adresse:** Nach der Registrierung und nach jeder Änderung kommt ein Bestätigungslink, 7 Tage gültig. Ohne Bestätigung bleibt die App benutzbar, ein Hinweis im Feed und unter „Mein Konto“ erinnert daran. So sperrt eine verspätete Mail niemanden aus.
- **Rollen:** Verwaltung und Mitglied, keine eigene Rolle für Kinder.
- **Termine:** Alle erstellen, ändern dürfen Ersteller und Verwaltung.
- **Geburtstage:** Im Kalender für alle sichtbar, der Hinweis im Feed ist persönlich.
- **Austritt:** Beiträge bleiben, erst beim Löschen des Kontos verschwinden sie.
- **Profil vervollständigen:** Fünf gleich gewichtete Schritte: Geburtstag, Farbe, Telefon, Adresse, Profilbild. Wer beim Einrichten alles ausfüllt, steht bei 80 %, dann fehlt nur das Bild. Den Stand sieht nur die Person selbst.
- **Adresse:** Ein Klick im Mitgliederprofil öffnet Google Maps. Erst dabei geht die Adresse an Google.
- **Wichteln:** Die Verwaltung startet eine Runde je Familie. Start und Auslosung stehen im Feed und kommen als Push. Beim Start und bis zur Auslosung kann sie Mitglieder herausnehmen, etwa kleine Kinder. Diese bekommen keine Hinweise und können keinen Wunsch eintragen. Haben alle übrigen einen Wunsch eingetragen, erfährt es die Verwaltung genauso. Wer einen Wunsch einträgt, macht mit. Ausgelost wird ab zwei Personen, danach ist nichts mehr änderbar. Jede Person sieht nur ihr eigenes Los und den Wunsch dazu, auch die Verwaltung. Beim Beenden werden Wünsche und Lose gelöscht. Verbotene Paarungen, Budget und Zahlungsdaten gibt es nicht.
- **Galerie:** Ein Foto liegt in der Galerie oder in genau einem Album. Alle Mitglieder legen Alben an, verschieben und sortieren. Umbenennen und löschen darf ein Album, wer es erstellt hat, und die Verwaltung. Beim Löschen bleiben die Fotos erhalten. Einzelne Fotos darf jedes Mitglied löschen, auch fremde. Darauf weist ein Dialog vor jedem Hochladen hin. Ein Album lässt sich als Ganzes herunterladen, als einzelne Fotos ohne ZIP: am iPhone über das Teilen-Menü in Paketen zu 30, sonst direkt in die Downloads.
- **Nachrichten:** Im Feed und in privaten Chats kann man eigene Nachrichten für alle löschen, samt Fotos und Likes, und ihren Text ändern. Geänderte tragen den Vermerk „bearbeitet“, eine neue Push-Nachricht gibt es nicht. Fremde ändert und löscht niemand, auch die Verwaltung nicht. Hat die andere Person die Familie verlassen, kann man im privaten Chat nur noch löschen.
- **Videos:** In Feed und privaten Chats, MP4 oder MOV, eines je Nachricht, höchstens 100 MB. Sie werden nicht umgewandelt: Manche iPhone-Videos (HEVC) laufen auf älteren Android-Geräten und PCs nicht. In der Galerie gibt es keine Videos.
- **Einmal ansehen:** Lässt sich für Fotos und Videos vor dem Senden einschalten und gilt für die ganze Nachricht. Jede Person kann einmal öffnen, wer es geschickt hat gar nicht. Haben alle geschaut, löscht der Server die Dateien, ungeöffnete nach 14 Tagen. Ein Begleittext und die Nachricht selbst bleiben. Nur wer es geschickt hat, sieht, wie viele geschaut haben. Bildschirmfotos lassen sich nicht verhindern.
- **Alter Verlauf:** Neue Mitglieder sehen den ganzen Feed.
- **GIFs:** Keine eigene Suche und kein weiterer Ausbau.
- **Beitritt:** Der System-Bot meldet ihn allen Mitgliedern im Feed, ohne Push. Wird das Konto gelöscht, verschwindet auch die Meldung.
- **Wünsche & Fehler:** Alle können melden, den Eingang sieht nur der Super-Admin. Bei Fehlern gehen Seite und Gerät mit, aber ohne Familie. Wer meldet, sieht den Status der eigenen Meldungen. Geantwortet wird im privaten Chat einer gemeinsamen Familie, nur ohne eine solche per E-Mail.

Festgelegte Details: Geburtstage am 29. Februar gelten in anderen Jahren am 28. Februar. Fällt der tägliche Lauf aus, wird der Hinweis mit der richtigen Restzeit nachgeholt. Wer in mehreren Familien ist, sieht den Hinweis in jeder, bekommt aber nur eine Push-Nachricht.
