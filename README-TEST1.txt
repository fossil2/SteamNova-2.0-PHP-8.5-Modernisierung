STEAMNOVA 2.0 – TESTVERSION 1 / Datenbank und Installer
Stand: 17.12.2026

Nur für die lokale Docker-Testumgebung, nicht für den Live-Server.
Das ZIP ist ein Änderungspaket (8 Dateien), keine vollständige Spielinstallation.
Es setzt den gelieferten aktuellen SteamNova-Quellcode mit den vorhandenen
Bildern, vendor/ (Smarty), CSS, JS, und den bisherigen Migrationen voraus.
Keine Zugangsdaten, Spielerdaten, Logs oder SQL-Dumps im Paket.

Ziel: Neuinstallation mit Datenbankversion 12, 58 InnoDB-Tabellen,
utf8mb4_general_ci, 11 Alien-Tabellen, Alien-Mond-Spalten, Passwortspalten 255.
Die bestehende Kollation general_ci bleibt in ihrer utf8mb4-Variante erhalten,
um Vergleichsregeln möglichst wenig zu verändern. Spätere Kollationsänderungen
sind separat zu testen. Das alte Login bleibt für diesen isolierten Basistest
noch erhalten; insbesondere Passwortwiederherstellung nicht verwenden.
Argon2id und die neuen Sicherheitsdienste sind NICHT enthalten.

1. Bestehende Änderungen zuerst in Git sichern (keine config.php, Logs, Dumps).
   Im Projekt-Hauptverzeichnis git status --short und git diff --check prüfen.
   Für den bereits besprochenen CLEAN 006A / FIX 015:
   git add -u game
   git add game/install/migrations/migration_11.sql
   git diff --cached --stat
   Nur wenn die angezeigten Dateien erwartungsgemäß sind:
   git commit -m "CLEAN 006A and FIX 015: remove external auth and repair registration"
   Der separate FIX 016 ist bereits cbae9a4.

2. ZIP im Projekt-Hauptverzeichnis entpacken (nicht innerhalb von game/):
   cd ~/SteamNova-2.0-PHP85
   unzip -o ~/Downloads/SteamNova-2.0-Test1.zip -d .
   Falls dein Browser woanders speichert, Pfad anpassen.
   git status --short
   git diff --check
   sudo docker exec steamnova-web php -l /var/www/html/install/index.php
   sudo docker exec steamnova-web php -l /var/www/html/includes/dbtables.php
   Vor der Installation nicht committen: erst testen.

3. In phpMyAdmin eine NEUE, leere Datenbank steamnova_test1 erstellen.
   Kollation: utf8mb4_general_ci. Der lokale DB-Benutzer braucht Rechte darauf.
   Die alte Datenbank steamnova weder löschen noch verändern.
   Keine öffentlichen Zugriffe, eventuell konfigurierte externe Cron-Aufrufe
   während der Installation anhalten. Nicht den Upgrade-Modus verwenden.

4. Erst wenn die neue Datenbank existiert: alte lokale Konfiguration außerhalb
   des Webroots sichern und für den Installer leeren. Im Projekt-Hauptordner:
   mkdir -p backups
   backupdir=$(mktemp -d "$PWD/backups/test1-config.XXXXXX")
   sudo cp -a game/includes/config.php "$backupdir/config.php"
   echo "$backupdir"
   sudo truncate -s 0 game/includes/config.php
   touch game/includes/ENABLE_INSTALL_TOOL
   Der ausgegebene Backup-Pfad wird für einen Rückwechsel benötigt.

5. Browser: http://172.18.0.2/install/index.php?mode=install
   DB-Host, DB-Benutzer und DB-Passwort wie bei der bisherigen lokalen Installation.
   Datenbank: steamnova_test1
   Präfix: uni1_ (für diese Testversion bewusst festgelegt, da die alten
   Alien- und BattleV3-Aufrufstellen teilweise feste Tabellenpräfixe verwenden).
   Port: 3306, sofern unverändert. Neues lokales Admin-Konto erstellen.
   Passwort nicht im Chat veröffentlichen. Das Installationswerkzeug nach
   erfolgreicher Installation schließen, ENABLE_INSTALL_TOOL darf nicht bleiben.
   Falls ein Schritt fehlschlägt, nicht erneut auf eine teilbefüllte DB installieren.
   Fehlerausgabe und relevanten Logauszug ohne Geheimnisse schicken.

6. In phpMyAdmin prüfen:
   SELECT dbVersion FROM steamnova_test1.uni1_system;
   SELECT ENGINE, TABLE_COLLATION, COUNT(*) AS Anzahl
   FROM information_schema.TABLES
   WHERE TABLE_SCHEMA = 'steamnova_test1' AND TABLE_TYPE = 'BASE TABLE'
   GROUP BY ENGINE, TABLE_COLLATION;
   Erwartung: Version 12, 58 InnoDB / utf8mb4_general_ci Tabellen.
   SELECT COUNT(*) AS Spieler FROM steamnova_test1.uni1_users;
   SELECT COUNT(*) AS Planeten FROM steamnova_test1.uni1_planets;
   Nach der Admin-Erstellung mindestens ein Admin und ein Heimatplanet.
   SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA='steamnova_test1' AND TABLE_NAME IN
   ('uni1_users','uni1_users_valid') AND COLUMN_NAME='password';
   Erwartung: beide varchar(255).

7. Tests nacheinander: Spieler- und Admin-Anmeldung, Registrierung ohne E-Mail,
   Logout, Übersicht, Gebäude/Forschung, Flotten, Spionage und Kampf,
   KI-Bots, Alien-NPC erstellen, Alien-Planeten, Alien-Mond, Quests, Cronjobs.
   Alien-Gegenangriffs-Cronjob ist im frischen SQL absichtlich inaktiv.
   Passwort-Reset und alte Remember-Me-Funktion nicht für Sicherheitsfreigabe
   verwenden. PHP E_ALL unverändert. Bei einem Fehler zunächst anhalten.

Dateien im Paket:
  game/install/install.sql                  58 Tabellen plus ursprüngliche Startdaten
  game/install/index.php                    PHP-8.5-Prüfung, sichere Konfigurationsliterale,
                                            leerer DB-Check, SQL-Batch und Versionsprüfung
  game/install/VERSION                      2.0.0-test1
  game/install/migrations/migration_11.sql   unverändert aus Quellcode
  game/install/migrations/migration_12.sql   ergänzte Module, Engine, Zeichensatz,
                                            Passwortspalten und Planeten-Unique-Key
  game/includes/dbtables.php                DB_VERSION_REQUIRED 12
  game/styles/templates/install/ins_form.tpl Datenbankformular, leeres Passwortfeld
  game/styles/templates/install/ins_acc.tpl  Adminformular, leeres Passwortfeld

Upgradepfad 8 -> 12 ist vorbereitet, aber NICHT auf dem tatsächlichen MariaDB-
Server getestet. Er lässt die alte vars_rapidfire-Tabelle vorsorglich bestehen;
auf Neuinstallation fehlt sie bereits. Deshalb können Upgrades derzeit eine
Tabelle mehr enthalten. Bei ALTER ... CONVERT kann MariaDB Textspaltentypen
anpassen; auch deshalb folgt der Upgrade-/Strukturvergleich separat.
Keine Garantie für fehlerfreie Installation: Syntaxprüfung mit PHP 8.4 CLI
bestanden, statische SQL-Prüfung bestanden, keine MariaDB-Instanz in der
Erstellungsumgebung. Die PHP-8.5-/MariaDB-10.11-Laufzeitprüfung erfolgt bei dir.
