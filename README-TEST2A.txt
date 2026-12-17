SteamNova 2.0 – Testversion 2A / Sicherheitsgrundlage
17.12.2026

Voraussetzung: getestete Testversion 1, DB-Version 12, lokale Docker-Datenbank
steamnova_test1. Nicht für den Live-Server. Vorher Git-Stand kontrollieren.

Enthalten:
 game/includes/classes/Database.class.php (bestehende Klasse + transaction())
 game/includes/classes/security/PasswordService.class.php (neu)
 game/includes/classes/security/TokenService.class.php (neu)
 tests/test2a.php (CLI-Test, außerhalb des Webverzeichnisses)
 README-TEST2A.txt

Installation im Projektordner:
 cd ~/SteamNova-2.0-PHP85
 git status --short
 unzip -o ~/Downloads/SteamNova-2.0-Test2A.zip -d .
 chmod 644 game/includes/classes/Database.class.php game/includes/classes/security/*.class.php tests/test2a.php
 git diff -- game/includes/classes/Database.class.php

Bei Database.class.php soll nur die neue transaction()-Methode ergänzt sein.
Falls weitere eigene Änderungen vorhanden waren: nicht blind überschreiben,
sondern aus Git wiederherstellen und die neue Methode gezielt übernehmen.

Docker-Test (kein Neustart):
 sudo docker exec -i -w /var/www/html -e STEAMNOVA_TEST_DB=1 steamnova-web php < tests/test2a.php

Erwartetes Ende: TEST 2A PASSED
Der Datenbanktest bricht ab, falls nicht steamnova_test1 ausgewählt ist. Er
prüft beide Passwortspalten und benutzt ausschließlich eine temporäre
InnoDB-Tabelle, die nach dem Test entfernt wird. Keine Spielerdaten werden
verändert. Für temporäre Tabellen muss der DB-Nutzer die Berechtigung haben.

PasswortService: 15–128 Unicode-Codepunkte, maximal 1024 Bytes, gültiges UTF-8,
kein NUL, kein Trimmen, kein HTML-Escaping. Argon2id 19456 KiB, t=2, p=1
(OWASP-Mindestprofil, später auf Zielserver messen). Bcrypt-Verifikation
vorhanden für bereits passend aufbereitete Eingaben; kein automatischer
Rehash und keine Legacy-Normalisierung in der neuen Klasse.
TokenService: 32 zufällige Bytes, 64 Hexzeichen; SHA-256-Digest und Vergleich
mit hash_equals(). Speicherung, Zweckbindung, Ablauf, Einmalnutzung und
Widerruf sind noch nicht implementiert.
Database::transaction(): Callback erhält dieselbe Database-Instanz; false
oder Throwable führt zum Rollback. Keine verschachtelten Transaktionen,
keine DDL, keine manuellen Commits und keine externen Seiteneffekte im Callback.
Alle beteiligten Tabellen müssen transaktionsfähig sein; keine automatische
Wiederholung. Bei ungewissem Commitstatus nicht blind erneut ausführen.

Wichtig: Neue Sicherheitsklassen werden noch nicht von der Anmeldung benutzt.
Die bisherigen Passwörter werden von HTTP::_GP() verändert. Erst nach Anpassung
aller Aufrufstellen dürfen neue Rohpasswörter gespeichert werden; bestehende
Hashes dürfen nicht unbesehen mit einer anderen Eingabekonvention umgestellt
werden. Login, Admin-Login, Registrierung, Remember Me und Reset sind in
2A noch unverändert. Kein SQL-Schemawechsel, DB-Version bleibt 12. Die
bereits erweiterten Passwortspalten werden beim Test geprüft; Installer-
und Migrationsänderungen folgen gemeinsam mit neuen Schemaänderungen.

Prüfstatus: PHP 8.4 CLI Syntax und 22 lokale Einzelprüfungen erfolgreich
(inkl. PDO-Testdouble, kein echter DB-Treiber vorhanden). Echte MariaDB-
Transaktion und PHP 8.5 müssen im Docker-System getestet werden.

Nach erfolgreichem Test Git-Commit der oben genannten Dateien; vorher
nochmal git diff --check und git status --short. Keine Konfiguration,
Backups oder Logs ins Repository aufnehmen.
