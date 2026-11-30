[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMS35%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-ms-35-rgb-controller/36229)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMS35%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v80-v81-q3-2025/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/MS35/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/MS35/actions)
[![Run Tests](https://github.com/Nall-chan/MS35/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/MS35/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)

# MS35 RGB-Controller (MS35) <!-- omit in toc -->

Steuert einen Conrad MS-35 RGB-Controller über eine serielle Schnittstelle.

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in Symcon](#4-einrichten-der-instanzen-in-symcon)
  - [Hardware](#hardware)
  - [Instanz](#instanz)
- [5. Statusvariablen](#5-statusvariablen)
- [6. Visualisierung](#6-visualisierung)
  - [Kachel Visualisierung](#kachel-visualisierung)
  - [WebFront Visualisierung](#webfront-visualisierung)
- [7. PHP-Befehlsreferenz](#7-php-befehlsreferenz)
- [8. Aktionen](#8-aktionen)
- [9. Anhang](#9-anhang)
  - [1. Changelog](#1-changelog)
  - [2. Spenden](#2-spenden)
- [10. Lizenz](#10-lizenz)

## 1. Funktionsumfang

- Setzen einer Farbe.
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
- Ein- und Ausschalten (Aus = dunkel-gesteuert; Ein = zuletzt gesetzte Farbe).
- Programmieren der benutzerspezifischen Programme.

## 2. Voraussetzungen

- Symcon ab Version 8.1
- MS-35 RGB-Controller (EAN: 4016138567267, Bestellnr.: 181818)
- Serielle Schnittstelle mit TTL-Pegel (5V), z.B. das Programmierkabel des Controllers, ein USB-TTL-Adapter oder ein XBee mit TTL-Adapterplatine

## 3. Software-Installation

Dieses Modul ist Bestandteil der [MS35 RGB Library](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in Symcon

### Hardware

![Anschlussbelegung](imgs/pinout.png)  
Den Controller gemäß Handbuch beschalten.  

![Programmierkabel](imgs/cable.png)  
Die serielle Verbindung z.B. mit dem Programmierkabel (oder jeder anderen Art einer seriellen Anbindung) herstellen.  

### Instanz

Die Instanz ist im Dialog `Instanz hinzufügen` unter dem Hersteller `Conrad` als `MS35 RGB-Controller` zu finden.  

![Instanz hinzufügen](../imgs/create.png)  

Als übergeordnete Instanz wird ein Serial Port (oder eine andere serielle Anbindung) benötigt. Beim Serial Port ist nur der COM-Port einzustellen; Baudrate (38400), 8 Datenbits, 1 Stoppbit und keine Parität gibt die MS35-Instanz automatisch vor.  

Die Instanz hat keine eigenen Eigenschaften. Die Konfigurationsseite enthält das Testcenter, mit dem die Funktion sofort geprüft werden kann.  

![Konfigurationsseite](imgs/config.png)  

> [!NOTE]
> Beim Start von Symcon, beim Übernehmen der Konfiguration und sobald der Serial Port wieder aktiv wird, initialisiert die Instanz den Controller wie nach Spannungswiederkehr: Das Licht wird ausgeschaltet, Geschwindigkeit und Helligkeit stehen auf normal.

Die Instanz zeigt folgende Zustände:

| Status | Bedeutung                                                         |
| :----: | :---------------------------------------------------------------- |
|  102   | Aktiv, der Controller hat sich gemeldet                           |
|  104   | Inaktiv, der Serial Port ist nicht aktiv oder nicht verbunden     |
|  201   | Fehler, der Controller hat auf die Initialisierung nicht reagiert |

## 5. Statusvariablen

Die Statusvariablen werden automatisch angelegt. Sie werden für die Funktion des Moduls benötigt (z.B. für das Starten eines Programms mit der eingestellten Geschwindigkeit) und sollten nicht gelöscht werden. Umbenennen ist kein Problem.  

| Name            | Ident      |   Typ   | Beschreibung                                                                  |
| :-------------- | :--------- | :-----: | :---------------------------------------------------------------------------- |
| Status          | STATE      | boolean | True wenn das Licht an ist (Farbe ungleich schwarz oder ein Programm läuft)   |
| Farbe           | Color      | integer | Aktueller Farbwert, nur gültig wenn kein Programm läuft                       |
| Programm        | Program    | integer | Aktuell aktives Programm, 1-9                                                 |
| Play            | Play       | integer | Status der Programmausführung: 1 = Play; 2 = Pause; 3 = Stop                  |
| Geschwindigkeit | Speed      | integer | Geschwindigkeit der Programmausführung: 0 = normal; 1-7 = 1/2 bis 1/128       |
| Helligkeit      | Brightness | integer | Helligkeit der Programme: 1 = normal; 2 = mittel (1/2); 3 = dunkel (1/3)      |

## 6. Visualisierung

Alle Statusvariablen sind bedienbar und wirken direkt auf den Controller. Die Bedienung kann auf Wunsch unter dem Reiter `Statusvariablen` der Instanz deaktiviert werden.  

### Kachel Visualisierung

Maximierte Kachel mit allen Statusvariablen:  

![Kachel Liste](imgs/tile_list.png)  

Im Raster erscheint die Instanz als Licht-Kachel mit Farbrad und Schalter:  

![Kachel](imgs/tile_instance.png)  

### WebFront Visualisierung

![WebFront](imgs/webfront.png)  

## 7. PHP-Befehlsreferenz

Alle Funktionen liefern TRUE, wenn der Controller den Befehl bestätigt hat. Konnte ein Befehl nicht ausgeführt werden, liefern sie FALSE und eine Fehlermeldung an den Aufrufer (Skript, Ereignis bzw. Visualisierung).  
Zwischen Befehlen, die der Controller sonst nicht verarbeiten kann (z.B. direkt nach einem Programmstart oder beim Schreiben eines Programms), fügt das Modul automatisch kurze Pausen ein.  

```php
bool MS35_SetRGB(integer $InstanzID, integer $Red, integer $Green, integer $Blue);
```

Setzt die Farbwerte für Rot (`$Red`), Grün (`$Green`) und Blau (`$Blue`), jeweils 0 bis 255. Ein laufendes Programm wird dadurch beendet (Stop).  

```php
MS35_SetRGB(12345, 255, 128, 0);
```

```php
bool MS35_SendSwitch(integer $InstanzID, bool $State);
```

Schaltet den Controller aus (`false`) oder ein (`true`).  
Dabei wird das Gerät nicht komplett abgeschaltet, da es sonst nicht mehr erreichbar wäre.  
Aus ist hier das Setzen der Farbe auf 0 (alle Kanäle auf 0%). Helligkeit und Geschwindigkeit werden dabei auf die Werte wie nach Spannungswiederkehr gesetzt.  
Ein setzt wieder die zuletzt gesetzte Farbe (Weiß, wenn noch keine Farbe gesetzt wurde). Ist der Controller bereits eingeschaltet, wird nichts gesendet.  

```php
bool MS35_RunProgram(integer $InstanzID, integer $Program);
```

Startet das Programm `$Program` (1 bis 9, Übersicht im Kapitel [1. Funktionsumfang](#1-funktionsumfang)).  
Die eingestellte Geschwindigkeit und Helligkeit werden dabei übertragen.  

```php
bool MS35_Play(integer $InstanzID);
```

Setzt das pausierte Programm fort.  

```php
bool MS35_Pause(integer $InstanzID);
```

Hält das laufende Programm an.  

```php
bool MS35_Stop(integer $InstanzID);
```

Beendet das laufende Programm und setzt wieder die zuletzt eingestellte Farbe.  

```php
bool MS35_SetSpeed(integer $InstanzID, integer $Speed);
```

Legt die Geschwindigkeit für die Ausführung eines Programmes fest. Kann vor oder nach `MS35_RunProgram` aufgerufen werden.  
`$Speed` muss zwischen 0 und 7 liegen: 0 ist die normale Geschwindigkeit, jede Stufe von 1 bis 7 halbiert die Geschwindigkeit (1/2, 1/4, … 1/128).  
Die Programme 4 & 5 haben keine einstellbare Geschwindigkeit. Läuft eines davon, wird der Wert nur gespeichert und beim Start eines anderen Programmes übertragen. Beim Start der Programme 4 & 5 wird die Geschwindigkeit auf 0 gesetzt.  

```php
bool MS35_SetBrightness(integer $InstanzID, integer $Brightness);
```

Legt die Helligkeit für die Ausführung eines Programmes fest. Kann vor oder nach `MS35_RunProgram` aufgerufen werden.  
`$Brightness` muss zwischen 1 und 3 liegen: 1 = volle, 2 = mittlere, 3 = niedrige Helligkeit.  

```php
bool MS35_SetProgram(integer $InstanzID, integer $Program, string $Data);
```

Schreibt eines der benutzerspezifischen Programme in den Controller. `$Program` darf nur 8 oder 9 sein.  
`$Data` ist ein JSON-codiertes Array mit 1 bis 51 Schritten, jeder Schritt mit ganzzahligen Werten:  

- `R`, `G`, `B`: Farbwerte der Kanäle von 0 bis 255
- `H`: Haltezeit der Farbe von 0 bis 255 x 0,13 Sek. (Hold)
- `F`: Zeit für das Überblenden von 0 bis 255 x 0,13 Sek. (Fade)

Alle Schritte werden vor dem Senden geprüft; bei ungültigen Daten wird nichts übertragen. Die Übertragung dauert bei vielen Schritten mehrere Sekunden. Gestartet wird das Programm anschließend mit `MS35_RunProgram`.  

```php
$Data = [
    ['R' => 0x00, 'G' => 0xFF, 'B' => 0xFF, 'H' => 5, 'F' => 5],
    ['R' => 0xFF, 'G' => 0x00, 'B' => 0xFF, 'H' => 5, 'F' => 5]
];
MS35_SetProgram(12345, 8, json_encode($Data));
MS35_RunProgram(12345, 8);
```

## 8. Aktionen

**Grundsätzlich können alle bedienbaren Statusvariablen als Ziel einer [`Aktion`](https://www.symcon.de/service/dokumentation/konzepte/automationen/ablaufplaene/aktionen/) mit `Auf Wert schalten` angesteuert werden, so dass hier keine speziellen Aktionen benutzt werden müssen.**

## 9. Anhang

### 1. Changelog

[Changelog der Library](../README.md#2-changelog)

### 2. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)

[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)

## 10. Lizenz

[Custom NC-SA](../LICENSE)
