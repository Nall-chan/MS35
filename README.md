[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMS35%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-ms-35-rgb-controller/36229)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FMS35%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v80-v81-q3-2025/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#6-lizenz)
[![Check Style](https://github.com/Nall-chan/MS35/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/MS35/actions)
[![Run Tests](https://github.com/Nall-chan/MS35/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/MS35/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#3-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#3-spenden)

# MS35 RGB Library <!-- omit in toc -->

Symcon-Library für den Conrad MS-35 RGB-Controller.  

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [Vorbemerkungen](#vorbemerkungen)
  - [Zur Integration von Geräten](#zur-integration-von-geräten)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Enthaltene Module](#4-enthaltene-module)
  - [MS35 RGB-Controller](#ms35-rgb-controller)
- [5. Anhang](#5-anhang)
  - [1. GUID der Module](#1-guid-der-module)
  - [2. Changelog](#2-changelog)
  - [3. Spenden](#3-spenden)
- [6. Lizenz](#6-lizenz)

## 1. Funktionsumfang

Direkte native Unterstützung des Conrad MS-35 RGB-Controller (EAN: 4016138567267, Bestellnr.: 181818): Farbe setzen, interne Programme starten und steuern, eigene Programme in den Controller schreiben.  
Die Bedienung ist direkt über die Visualisierung möglich, ohne eigene Skripte.  

## Vorbemerkungen

### Zur Integration von Geräten

Der Controller wird über seine serielle Schnittstelle mit TTL-Pegel (5V) angebunden, z.B. mit dem Programmierkabel des Controllers oder einem USB-TTL-Adapter. Die Anschlussbelegung steht in der [Dokumentation des Moduls](MS35/README.md#hardware).  

## 2. Voraussetzungen

- Symcon ab Version 8.1
- MS-35 RGB-Controller
- Serielle Schnittstelle mit TTL-Pegel (5V)

## 3. Software-Installation

Über den Module Store in Symcon die Library `MS35 RGB Library` bzw. das Modul `MS35` hinzufügen.  

![Module Store](imgs/install.png)  

## 4. Enthaltene Module

### [MS35 RGB-Controller](MS35/README.md)

Steuert einen MS-35 RGB-Controller: Farbe, Programme 1-9, Geschwindigkeit, Helligkeit, Ein/Aus und das Schreiben der benutzerspezifischen Programme 8 und 9.  

## 5. Anhang

### 1. GUID der Module

| Modul               | Typ    | Prefix | GUID                                   |
| :------------------ | :----- | :----- | :------------------------------------- |
| MS35 RGB-Controller | Device | MS35   | {78EC291F-DD08-474C-950B-4EC547F31D26} |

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
- Benutzerprogramme (`MS35_SetProgram`) wurden ab dem zweiten bzw. dritten Schritt nicht zuverlässig übertragen.  

**Version 2.22:**  

- Version für Symcon 8.1.  

**Version 2.21:**  

- Schreibfehler korrigiert.  

**Version 2.10:**  

- Release für Symcon 5.1 und den Module-Store.  

**Version 2.04:**  

- Fix: Für Symcon 5.0  

**Version 2.03:**  

- Neu: Weitere Übersetzungen für Symcon 4.3.  

**Version 2.02:**  

- Fix: Kleine Bugfixes  

**Version 2.01:**  

- Modul für Symcon 4.1 angepasst. Keine Unterstützung für Symcon 4.0 !  

**Version 2.0:**  

- Erstes (noch nicht endgültig getestetes) öffentliches Release für Symcon 4.0  

### 3. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)

[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)

## 6. Lizenz

[Custom NC-SA](LICENSE)
