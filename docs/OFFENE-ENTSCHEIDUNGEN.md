# Offene fachliche Entscheidungen

Wo der Auftrag nichts festlegt, gilt vorerst die vorsichtigste einfache Lösung.

| Thema | Aktuell | Zu klären |
|---|---|---|
| Einladen | Nur Verwaltung, Link für eine Person, 14 Tage | Dürfen alle einladen? |
| Rollen | Verwaltung und Mitglied | Reicht das, etwa für Kinder? |
| Termine | Alle erstellen, ändern dürfen Ersteller und Verwaltung | Passt das? |
| Private Chats | Nur zu zweit | Gruppenchats? |
| Private Nachrichten löschen | Nicht möglich | Auch in privaten Chats? |
| Nachrichten bearbeiten | Nicht möglich | Gewünscht? |
| GIFs | Als Datei, aus der Zwischenablage oder der Handytastatur | Suche über einen Anbieter? Braucht einen Schlüssel und sendet Suchbegriffe an Dritte |
| Alter Verlauf | Neue Mitglieder sehen den ganzen Feed | Erst ab Beitritt? |
| Austritt | Beiträge bleiben, beim Löschen des Kontos verschwinden sie | Passt das? |
| Geburtstage | Kalender zeigt sie allen Mitgliedern, der Hinweis im Feed ist persönlich | Passt das? |
| E-Mail-Adresse | Wird nicht bestätigt | Bestätigungslink verlangen? |
| Datenschutz | Export und Löschung vorhanden | Datenschutzerklärung und Impressum müssen von dir kommen |

## Entschieden

- **Konten:** nur mit Einladung (`FAMILY_OPEN_REGISTRATION=false`). Familien gründet nur der Super-Admin (`users.is_super_admin`, gesetzt vom `SuperAdminSeeder`). In Familien, in denen er kein Mitglied ist, hat er keinen Einblick.
- **Profil vervollständigen:** Fünf gleich gewichtete Schritte: Geburtstag, Farbe, Telefon, Adresse, Profilbild. Wer beim Einrichten alles ausfüllt, steht bei 80 %, dann fehlt nur das Bild. Den Stand sieht nur die Person selbst.
- **Adresse:** Ein Klick im Mitgliederprofil öffnet Google Maps. Erst dabei geht die Adresse an Google.
- **Wichteln:** Die Verwaltung startet eine Runde je Familie. Start und Auslosung stehen im Feed und kommen als Push. Beim Start und bis zur Auslosung kann sie Mitglieder herausnehmen, etwa kleine Kinder. Diese bekommen keine Hinweise und können keinen Wunsch eintragen. Haben alle übrigen einen Wunsch eingetragen, erfährt es die Verwaltung genauso. Wer einen Wunsch einträgt, macht mit. Ausgelost wird ab zwei Personen, danach ist nichts mehr änderbar. Jede Person sieht nur ihr eigenes Los und den Wunsch dazu, auch die Verwaltung. Beim Beenden werden Wünsche und Lose gelöscht. Verbotene Paarungen, Budget und Zahlungsdaten gibt es nicht.
- **Galerie:** Ein Foto liegt in der Galerie oder in genau einem Album. Alle Mitglieder legen Alben an, verschieben und sortieren. Umbenennen und löschen darf ein Album, wer es erstellt hat, und die Verwaltung. Beim Löschen bleiben die Fotos erhalten. Einzelne Fotos darf jedes Mitglied löschen, auch fremde. Darauf weist ein Dialog vor jedem Hochladen hin. Ein Album lässt sich als Ganzes herunterladen, als einzelne Fotos ohne ZIP: am iPhone über das Teilen-Menü in Paketen zu 30, sonst direkt in die Downloads.
- **Feed:** Eigene Nachrichten kann man für alle löschen, samt Fotos und Likes. Fremde löscht niemand, auch die Verwaltung nicht.
- **Beitritt:** Der System-Bot meldet ihn allen Mitgliedern im Feed, ohne Push. Wird das Konto gelöscht, verschwindet auch die Meldung.
- **Wünsche & Fehler:** Alle können melden, den Eingang sieht nur der Super-Admin. Bei Fehlern gehen Seite und Gerät mit, aber ohne Familie. Wer meldet, sieht den Status der eigenen Meldungen. Geantwortet wird im privaten Chat einer gemeinsamen Familie, nur ohne eine solche per E-Mail.

Festgelegte Details: Geburtstage am 29. Februar gelten in anderen Jahren am 28. Februar. Fällt der tägliche Lauf aus, wird der Hinweis mit der richtigen Restzeit nachgeholt. Wer in mehreren Familien ist, sieht den Hinweis in jeder, bekommt aber nur eine Push-Nachricht.
