# Foto-Portal

Kundengalerien für clients.arne-mueseler.com. PHP 8 und SQLite, keine weiteren Abhängigkeiten.

## Aufbau

- `public/` ist der Web-Ordner. Die Domain zeigt idealerweise direkt darauf. Zeigt sie auf den Projektordner, leitet die `.htaccess` dorthin um.
- `src/` Programmlogik, `views/` Seitenvorlagen.
- `data/` entsteht auf dem Server: Datenbank, Originale, Vorschaubilder. Liegt nicht im Repo und wird beim Deploy nie angefasst.

## Einrichtung

1. Deploy laufen lassen (Secrets `SSH_HOST`, `SSH_USER`, `SSH_KEY`, `DEPLOY_PATH`).
2. `/admin` aufrufen und sofort das Passwort festlegen.

## Stand

Vorhanden: Kundenordner mit Personen, Favoriten und Sperren je Person, ZIP-Sammeldownload mit Auswahl, Galerien anlegen, Hochladen in Teilstücken mit Fortsetzen, Vorschau für JPG, PNG, CR2, CR3, DNG, Passwortschutz, Großansicht, Einzeldownload, Sichern am Handy.

Offen: Kommentare, Wasserzeichen, RAW und JPG gleichen Namens zusammenlegen, Sicherung und Überwachung.

## Lokal testen

    php -S 127.0.0.1:8765 -t public public/index.php
