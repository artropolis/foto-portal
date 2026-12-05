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

Vorhanden: Videos abspielen, Passwort zurücksetzen und Benachrichtigungen per E-Mail, Zähler bei vielen Abstimmenden, Kommentare je Bild, Wasserzeichen auf der Großansicht, RAW und JPG gleichen Namens als ein Bild, Kundenordner mit Personen, Favoriten und Sperren je Person, ZIP-Sammeldownload mit Auswahl, Galerien anlegen, Hochladen in Teilstücken mit Fortsetzen, Vorschau für JPG, PNG, CR2, CR3, DNG, Passwortschutz, Großansicht, Einzeldownload, Sichern am Handy.

Offen: RAW-Entwicklung für Drohnen-DNG.

## Sicherung und Überwachung

- `Sicherung` (täglich): erzeugt auf dem Server eine in sich stimmige Kopie der Datenbank, holt sie ab, prüft sie und legt sie 90 Tage als Artefakt des Laufs ab. Auf dem Server bleiben die letzten 14 Kopien in `data/backups/`.
- `Überwachung` (alle drei Stunden): ruft `/health` auf. Ein roter Lauf heißt: Portal nicht erreichbar, Datenbank beschädigt oder Speicher nicht beschreibbar.
- Nicht gesichert werden die Originaldateien und Vorschaubilder.

Wiederherstellen: Artefakt des gewünschten Tages unter Actions → Sicherung herunterladen, entpacken und als `data/portal.sqlite` auf den Server legen. Vorher die Dateien `portal.sqlite-wal` und `portal.sqlite-shm` dort löschen.

## Gestaltung

Schwarzer Rahmen (Kopf, Seitenmenü) um einen hellen bzw. im Dunkelmodus dunklen Leuchttisch. Schrift Archivo, selbst gehostet (OFL, Lizenz liegt bei). Keine Schatten, keine abgerundeten Karten, keine farbigen Randstreifen an Kästen. Magenta nur für die wichtigste Aktion der Seite.

## Lokal testen

    php -S 127.0.0.1:8765 -t public public/index.php
