[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMS35%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-ms-35-rgb-controller/36229)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMS35%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v80-v81-q3-2025/)  
[![License](https://img.shields.io/badge/License-CC%20BY--NC--SA%204.0-green.svg)](https://creativecommons.org/licenses/by-nc-sa/4.0/)
[![Check Style](https://github.com/Nall-chan/MS35/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/MS35/actions) [![Run Tests](https://github.com/Nall-chan/MS35/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/MS35/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#3-spenden)[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#3-spenden)  

# MS35 <!-- omit in toc -->

IPS-Modul für den Conrad MS35 RGB-Controller.  

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Hardware-Installation \& Einrichtung](#4-hardware-installation--einrichtung)
- [5. Einrichten der Instanzen in IPS](#5-einrichten-der-instanzen-in-ips)
- [6. Statusvariablen und Profile](#6-statusvariablen-und-profile)
- [7. Visualisierung](#7-visualisierung)
- [8. PHP-Befehlsreferenz](#8-php-befehlsreferenz)
- [9. Parameter / Modul-Infos](#9-parameter--modul-infos)
- [10. Tips \& Tricks](#10-tips--tricks)
- [11. Anhang](#11-anhang)
  - [1. GUID der Module](#1-guid-der-module)
  - [2. Changelog](#2-changelog)
  - [3. Spenden](#3-spenden)
- [12. Lizenz](#12-lizenz)

## 1. Funktionsumfang

Direkte native Unterstützung des Conrad MS-35 RGB-Controller (EAN: 4016138567267 Bestellnr.: 181818 ).

   Setzen einer Farbe.  

- Starten eines der neun internen Programme:
  - 3x verschiedene Farbwechsel (Programm 1-3)
  - Gewitter (Programm 4)
  - Kaminfeuer (Programm 5)
  - Sonnenauf- & untergang (Programm 6)
  - Farbblitze (Programm 7)
  - 2x Benutzerspezifisch (Programm 8 & 9)
- Setzen der Helligkeit (gilt nur für Programme).
- Setzen der Ablauf-Geschwindigkeit (gilt nur für Programme; nicht möglich bei Gewitter und Kaminfeuer).
- Pause & Fortsetzen des aktiven Programms.
- Ein- und Ausschalten (Aus = dunkel-gesteuert; Ein = zuletzt gesetzte Farbe.)
- Programmieren der benutzerspezifischen Programme.

## 2. Voraussetzungen

- IP-Symcon ab Version 8.1
- MS-35 RGB-Controller  
- RS232-Schnittstelle auf TTL-Basis (oder jede andere Form der seriellen Datenanbindung mit 5V; z.B. XBee mit TTL-Adapterplatine)  

## 3. Software-Installation

Über den 'Module-Store' in IPS das Modul 'MS35' hinzufügen.  
**Bei kommerzieller Nutzung (z.B. als Errichter oder Integrator) wenden Sie sich bitte an den Autor.**  
![Module-Store](imgs/store.png)

## 4. Hardware-Installation & Einrichtung

![pinout](imgs/pinout.png)  
Den Controller gemäß Handbuch beschalten.  
![cable](imgs/cable.png)  
Die serielle Verbindung z.B. mit dem Programmierkabel (oder andere jede Art einer seriellen Anbindung) herstellen.  

## 5. Einrichten der Instanzen in IPS

Unter Instanz hinzufügen ist der `MS35 RGB-Controller` unter dem Hersteller `Conrad` aufgeführt.  
Die Einstellungen des SerialPort (38400 Baud, 8 Datenbits, 1 Stopbit, keine Parität) werden von der Instanz automatisch vorgegeben.  
Die Instanz der MS35 benötigt keine eigene Konfiguration.  
Dafür wurde das Testcenter umgesetzt, mit dem die Funktion sofort überprüft werden kann.  
![conf](imgs/conf.png)  

## 6. Statusvariablen und Profile

![Logischer Baum](imgs/logBaum.png)  
![Statusvariablen](imgs/variablen.png)  

Die Statusvariablen werden für jeden Controller automatisch angelegt. Löschen kann zu Fehlfunktionen führen; da Sie z.B. für das ausführen eines Farb-Programms benötigt werden. Umbenennen ist natürlich kein Problem.  

**Statusvariablen**:

| Name       |   Typ   | Ident      | Beschreibung                                                                            |
| :--------- | :-----: | :--------- | :-------------------------------------------------------------------------------------- |
| STATE      | boolean | STATE      | True wenn das Licht an ist (Farbe ungleich schwarz oder ein Programm läuft)             |
| Color      | integer | Color      | Aktueller Farbwert, nur gültig wenn kein Programm läuft                                 |
| Program    | integer | Program    | Aktuell aktives Programm. Wertebereich: 1-9                                             |
| Play       | integer | Play       | Status der Programmausführung 1 = Play; 2 = Pause; 3 = Stop                             |
| Brightness | integer | Brightness | Helligkeit  1 = normal; 2 = mittel; 3 = dunkel                                          |
| Speed      | integer | Speed      | Geschwindigkeit der Programmausführung 0 = normal; 1-7 = 1/2 bis 1/128                  |

## 7. Visualisierung

Der Controller kann direkt über das WebFront bedient werden, ohne das weitere erstellen von Scripten.  
Es ist für alle Statusvariablen eine Standardaktion hinterlegt, welche sich direkt auf den Controller auswirkt. Dies kann auf Wunsch auch unter dem Reiter 'Statusvariablen' der MS35-Instanz, deaktiviert werden.  
![WebFront](imgs/wf.png)  

## 8. PHP-Befehlsreferenz

Konnte ein Befehl nicht ausgeführt werden, liefert er FALSE und eine Fehlermeldung an den Aufrufer (Skript, Ereignis bzw. Visualisierung).  

```php
bool MS35_SetRGB(integer $InstanzeID, integer $Red, integer $Green, integer $Blue);
```

Setzt die Farbwerte für Rot (Red), Grün (Green) und Blau (Blue). Ein laufendes Programm wird dadurch unterbrochen (Stop).  
Erlaubte Werte für die Farben sind 0 bis 255.  
Konnte der Befehl erfolgreich ausgeführt werden, liefert er als Ergebnis TRUE, andernfalls FALSE.  

```php
bool MS35_SendSwitch(integer $InstanzeID, bool $State);
```

Schaltet den Controller aus oder ein.  
Dabei wird das Gerät nicht komplett abgeschaltet, da es sonst nicht mehr erreichbar wäre.  
Aus ist hier das Setzen der Farbe auf 0 (alle Kanäle auf 0%). Brightness und Speed werden dabei auf die Werte wie nach Spannungswiederkehr gesetzt.  
Ein setzt wieder die zuletzt gesetzte Farbe (Weiß, wenn noch keine Farbe gesetzt wurde). Ist der Controller bereits eingeschaltet, wird nichts gesendet.  
Konnte der Befehl erfolgreich ausgeführt werden, liefert er als Ergebnis TRUE, andernfalls FALSE.  

```php
bool MS35_Play(integer $InstanzeID);
```

Das aktuell ausgewählte Programm wird fortgesetzt.  
Konnte der Befehl erfolgreich ausgeführt werden, liefert er als Ergebnis TRUE, andernfalls FALSE.  

```php
bool MS35_Pause(integer $InstanzeID);
```

Das aktuell wiedergegebene Programm wird angehalten.  
Konnte der Befehl erfolgreich ausgeführt werden, liefert er als Ergebnis TRUE, andernfalls FALSE.  

```php
bool MS35_Stop(integer $InstanzeID);
```

Das aktuell wiedergegebene Programm wird beendet und die zuletzt eingestellte Farbe wieder gesetzt.  
Konnte der Befehl erfolgreich ausgeführt werden, liefert er als Ergebnis TRUE, andernfalls FALSE.  

```php
bool MS35_RunProgram(integer $InstanzeID, integer $Program);
```

Das Programm mit dem Index `$Program` wird wiedergegeben.  
`$Program` muss zwischen 1 bis 9 liegen.  
Eine Übersicht ist im ersten Kapitel.  
Konnte der Befehl erfolgreich ausgeführt werden, liefert er als Ergebnis TRUE, andernfalls FALSE.  

```php
bool MS35_SetSpeed(integer $InstanzeID, integer $Speed);
```

Legt die Geschwindigkeit für die Ausführung eines Programmes fest.  
Kann vor oder nach RunProgram aufgerufen werden.  
Die Programme 4 & 5 haben keine einstellbare Geschwindigkeit. Läuft eines davon, wird der Wert nur gespeichert und beim Start eines anderen Programmes übertragen. Beim Start der Programme 4 & 5 wird die Geschwindigkeit auf 0 gesetzt.  
`$Speed` muss dabei zwischen 0 und 7 liegen.  
Wobei 0 normale Geschwindigkeit ist, und jede Stufe von 1-7 eine Halbierung der Geschwindigkeit ist (1/2, 1/4, 1/8, … 1/128)  
   Konnte der Befehl erfolgreich ausgeführt werden, liefert er als Ergebnis TRUE, andernfalls FALSE.  

```php
bool MS35_SetBrightness(integer $InstanzeID, integer $Brightness);
```

Legt die Helligkeit für die Ausführung eines Programmes fest.  
Kann vor oder nach RunProgram aufgerufen werden.  
`$Brightness` muss dabei zwischen 1 und 3 liegen.  
Wobei 1 der vollen, 2 der mittlere und 3 der niedrige Helligkeit entspricht.  
Konnte der Befehl erfolgreich ausgeführt werden, liefert er als Ergebnis TRUE, andernfalls FALSE.  

```php
bool MS35_SetProgram(integer $InstanzeID, integer $Program, string $Data);
```

Schreibt eines der benutzerspezifischen Programme 8 oder 9 in den Controller.  
`$Programm` darf nur 8 oder 9 enthalten.  
`$Data` ist ein JSON-Codierter String welcher das Programm nach folgendem Schema enthalten muss:  
(Beispiele im Kapitel 10)  
`[{"R":255,"G":255,"B":255,"H":5,"F":5},{"R":0,"G":0,"B":255,"H":5,"F":5}]`  

- R,G,B sind die Farbwerte der Kanäle von 0-255.  
- H  ist die Haltezeit der Farbe von 0-255 x 0,13 Sek (Hold)  
- F  ist die Zeit für das Überblenden von 0-255 x 0,13 Sek (Fade)  

Es dürfen maximal 51 dieser Sequenzen übergeben werden.  
Konnte der Befehl erfolgreich ausgeführt werden, liefert er als Ergebnis TRUE, andernfalls FALSE.  

## 9. Parameter / Modul-Infos

Eigenschaften für Get/SetProperty-Befehle:  
– keine –

## 10. Tips & Tricks

- Sollte das Gerät mal nicht korrekt antworten, so wird bei der nächsten Ausführung eines Befehls versucht der Controller neu zu initialisieren. Welches einen Verlust der schon eingestellten Helligkeit und Geschwindigkeit bedeutet.  
- Das Modul fügt automatisch Zwangspausen in ms Bereich ein, wenn zu viele Befehle auf einmal übertragen werden müssen (z.B. SetProgram). Würde dies nicht passieren, kommt der Controller häufig aus dem Sync zur Schnittstelle und muss neu initialisiert werden. Bevor er auf Befehle wieder reagiert.  
- SetProgram kann maximal 51 Sequenzen aufnehmen und im Controller abspeichern. Diese Übertragung dauert Zeit. Im Zweifelsfall ist die maximal Ausführungszeit des Scripts anzupassen.  

Folgender PHP-Code liefert **ein** Beispiel wie man den JSON-String mit dem korrekten Aufbau, erzeugen kann:  

```php
   $Sequenz['R'] = 0x00;  
   $Sequenz['G'] = 0xFF;  
   $Sequenz['B'] = 0xFF;  
   $Sequenz['H'] = 0x05;  
   $Sequenz['F'] = 0x05;  
   $Data[] = $Sequenz;  
   $Sequenz['R'] = 0xFF;  
   $Sequenz['G'] = 0x00;  
   $Sequenz['B'] = 0xFF;  
   $Sequenz['H'] = 0x05;  
   $Sequenz['F'] = 0x05;  
   $Data[] = $Sequenz;  
   MS35_SetProgram(12345 , 8, json_encode($Data));  
```

## 11. Anhang

### 1. GUID der Module

| Modul | Typ    | Prefix | GUID                                   |
| :---- | :----- | :----- | :------------------------------------- |
| MS35  | Device | MS35   | {78EC291F-DD08-474C-950B-4EC547F31D26} |

### 2. Changelog

**Version 2.23:**  

> [!IMPORTANT]
> - `MS35_SetSpeed` akzeptiert nur noch Werte von 0 bis 7. Der Wert 8 wurde bisher falsch an den Controller übertragen.
> - Einschalten (`MS35_SendSwitch` bzw. Statusvariable `STATE`) setzt jetzt die zuletzt gesetzte Farbe, statt den Controller dunkel zu initialisieren.
> - Fehler werden als Fehlermeldung an den Aufrufer gemeldet statt als Notice mit Dateiname und Zeile.

**Geändertes Verhalten**  

- Die Instanz wird nach erfolgreicher Initialisierung des Controllers aktiv und zeigt einen Fehlerstatus, wenn der Controller nicht initialisiert werden kann.  
- Nach dem Start von Symcon bzw. der Initialisierung steht `STATE` auf Aus, da das Licht dann dunkel ist.  
- `MS35_Stop` setzt wieder die zuletzt eingestellte Farbe.  
- `MS35_SetSpeed` speichert die Geschwindigkeit bei den Programmen Gewitter und Kaminfeuer, statt FALSE zu liefern.  
- `MS35_SetProgram` prüft alle Schritte vor dem Senden. Bei ungültigen Daten wird nichts an den Controller übertragen.  
- Mehrere Befehle in einem Aufruf brechen beim ersten Fehler ab und melden ihn nur einmal.  

**Fehlerbehebungen**  

- Die Instanz blieb nach einem inaktiven Parent dauerhaft inaktiv.  
- Die Zusammenfassung zeigte bei Schnittstellen, die kein SerialPort sind, nicht den Port bzw. Host an und wurde nach einem Wechsel des Ports nicht aktualisiert.  
- Befehle direkt nach einem Programmstart, Pause oder Play führten zu einer Zeitüberschreitung und neuer Initialisierung des Controllers.  
- Die Verbindung zum Controller kam teilweise erst beim zweiten Versuch zustande.  
- Die Auswahl für Programm 8 und 9 war nicht übersetzt.  

**Version 2.22:**  

- Version für IP-Symcon 8.1.  

**Version 2.21:**  

- Schreibfehler korrigiert.  

**Version 2.10:**  

- Release für IPS 5.1 und den Module-Store.  

**Version 2.04:**  

- Fix: Für IPS 5.0  

**Version 2.03:**  

- Neu: Weitere Übersetzungen für IPS 4.3.  

**Version 2.02:**  

- Fix: Kleine Bugfixes  

**Version 2.01:**  

- Modul für IPS 4.1 angepasst. Keine Unterstützung für IPS 4.0 !  

**Version 2.0:**  

- Erstes (noch nicht endgültig getestetes) öffentliches Release für IPS 4.0  

### 3. Spenden  
  
Die Library ist für die nicht kommerzielle Nutzung kostenlos, Schenkungen als Unterstützung für den Autor werden hier akzeptiert:  

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)  

[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)

## 12. Lizenz

[CC BY-NC-SA 4.0](https://creativecommons.org/licenses/by-nc-sa/4.0/)  
