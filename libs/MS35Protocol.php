<?php

declare(strict_types=1);

/**
 * @addtogroup ms35
 * @{
 *
 * @package       MS35
 * @file          MS35Protocol.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       2.23
 */

namespace MS35;

/**
 * Idents der Statusvariablen.
 */
class Variables
{
    public const State = 'STATE';
    public const Color = 'Color';
    public const Program = 'Program';
    public const Play = 'Play';
    public const Speed = 'Speed';
    public const Brightness = 'Brightness';
}

/**
 * Namen der Attribute.
 */
class Attribute
{
    /** Zuletzt gesetzte Farbe (ungleich 0), wird beim Einschalten wieder gesetzt. */
    public const LastColor = 'LastColor';
}

/**
 * Werte der Statusvariable Play.
 */
class PlayState
{
    public const Play = 1;
    public const Pause = 2;
    public const Stop = 3;
}

/**
 * Programme des Controllers (Wert der Statusvariable Program).
 */
class Program
{
    public const First = 1;
    public const Thunderstorm = 4;
    public const Fire = 5;
    public const User1 = 8;
    public const User2 = 9;
    public const Last = 9;

    /** Programme ohne einstellbare Geschwindigkeit. */
    public const WithoutSpeed = [self::Thunderstorm, self::Fire];
}

/**
 * Wertebereiche, die der Controller annimmt (eigene Protokollanalyse).
 */
class Limits
{
    /** Höchste Geschwindigkeitsstufe 7 = Verlangsamung 1/128 (Byte 2^Stufe). */
    public const MaxSpeed = 7;
    public const MinBrightness = 1;
    public const MaxBrightness = 3;
    /** Maximale Anzahl Schritte eines benutzerspezifischen Programmes. */
    public const MaxProgramSlots = 51;
}

/**
 * Befehlsbytes (erstes Byte eines Rahmens) und Antworten des Controllers.
 */
class Command
{
    /** Farbe setzen: 01 00 RR GG BB 00 00 */
    public const Color = 0x01;
    /** Programmsteuerung: 0A <Unterbefehl> <Parameter> */
    public const ProgramControl = 0x0A;
    /** Unterbefehl Programm starten, Parameter = Programm 1-9 */
    public const ProgramStart = 0x01;
    public const ProgramPause = 0x06;
    public const ProgramPlay = 0x07;
    /** Geschwindigkeit: 0B <2^Stufe> */
    public const Speed = 0x0B;
    /** Helligkeit: 0C <1-3> */
    public const Brightness = 0x0C;
    /** Sync-Byte beim Verbindungsaufbau */
    public const Sync = 0xFD;

    /** Antwort auf ein Sync-Byte */
    public const ReplySync = 'e';
    /** Bestätigung eines Befehls */
    public const ReplyAck = 'a';
    /** Teil der Kennung, z.B. 'a_C_RGB_1' */
    public const ReplyIdent = 'C_RGB';
}

/**
 * Aufbau und Prüfung der Rahmen für den MS35 RGB-Controller.
 * Ein Rahmen besteht aus 7 Datenbytes und einer CRC16 (2 Byte, High-Byte zuerst).
 */
class Protocol
{
    /** Anzahl der Datenbytes eines Rahmens (ohne CRC). */
    public const FrameLength = 7;

    /**
     * Baut einen Rahmen aus Befehl und Parametern, fehlende Bytes werden mit 0 aufgefüllt.
     *
     * @param int $Command   Befehlsbyte.
     * @param int ...$Params Bis zu 6 Parameterbytes (0-255).
     *
     * @throws \InvalidArgumentException Bei zu vielen Parametern oder Werten außerhalb 0-255.
     *
     * @return string Rahmen mit 7 Byte, ohne CRC.
     */
    public static function BuildFrame(int $Command, int ...$Params): string
    {
        $Bytes = array_merge([$Command], $Params);
        if (count($Bytes) > self::FrameLength) {
            throw new \InvalidArgumentException('Too many parameters.');
        }
        $Frame = '';
        foreach ($Bytes as $Byte) {
            if (($Byte < 0) || ($Byte > 255)) {
                throw new \InvalidArgumentException('Byte out of range.');
            }
            $Frame .= chr($Byte);
        }
        return str_pad($Frame, self::FrameLength, chr(0));
    }

    /**
     * Rahmen zum Setzen einer Farbe.
     *
     * @param int $Color Farbe als 0xRRGGBB.
     *
     * @return string
     */
    public static function ColorFrame(int $Color): string
    {
        [$Red, $Green, $Blue] = self::ColorToRGB($Color);
        return self::BuildFrame(Command::Color, 0x00, $Red, $Green, $Blue);
    }

    /**
     * Rahmen zum Setzen der Geschwindigkeit.
     *
     * @param int $Speed Stufe 0-7, übertragen wird 2^Stufe.
     *
     * @return string
     */
    public static function SpeedFrame(int $Speed): string
    {
        return self::BuildFrame(Command::Speed, 2 ** $Speed);
    }

    /**
     * Rahmen zum Setzen der Helligkeit.
     *
     * @param int $Level 1 = normal, 2 = mittel, 3 = dunkel.
     *
     * @return string
     */
    public static function BrightnessFrame(int $Level): string
    {
        return self::BuildFrame(Command::Brightness, $Level);
    }

    /**
     * Rahmen der Programmsteuerung.
     *
     * @param int $SubCommand Unterbefehl (Command::ProgramStart, ProgramPause, ProgramPlay).
     * @param int $Parameter  Parameter, bei ProgramStart das Programm 1-9.
     *
     * @return string
     */
    public static function ProgramControlFrame(int $SubCommand, int $Parameter = 0): string
    {
        return self::BuildFrame(Command::ProgramControl, $SubCommand, $Parameter);
    }

    /**
     * Rahmen zum Schreiben eines benutzerspezifischen Programmes.
     * Programm 8 wird über die Adressen 2/3, Programm 9 über 4/5 geschrieben (Länge / Schritte).
     *
     * @param int   $Programm Programm 8 oder 9.
     * @param array $Slots    Geprüfte Schritte aus ParseProgramData.
     *
     * @return string[] Rahmen ohne CRC, zuerst die Länge, dann je Schritt ein Rahmen.
     */
    public static function UserProgramFrames(int $Programm, array $Slots): array
    {
        $Address = ($Programm == Program::User1) ? 0x02 : 0x04;
        $Frames = [self::BuildFrame($Address, count($Slots))];
        foreach ($Slots as $Index => $Slot) {
            $Frames[] = self::BuildFrame($Address + 1, $Index + 1, $Slot['R'], $Slot['G'], $Slot['B'], $Slot['F'], $Slot['H']);
        }
        return $Frames;
    }

    /**
     * Rahmen zum Abfragen der Kennung nach dem Sync (inkl. CRC).
     *
     * @return string
     */
    public static function IdentRequest(): string
    {
        return self::AddCRC16(self::BuildFrame(Command::Sync));
    }

    /**
     * Fügt dem übergebenen String eine CRC16 (Polynom 0xA001, Startwert 0) hinzu, High-Byte zuerst.
     *
     * @param string $Data String aus welchem die CRC gebildet wird.
     *
     * @return string Der übergebene String mit angehängter CRC16 Checksumme.
     */
    public static function AddCRC16(string $Data): string
    {
        $Crc = 0;
        for ($x = 0; $x < strlen($Data); $x++) {
            $Crc ^= ord($Data[$x]);
            for ($y = 0; $y < 8; $y++) {
                if (($Crc & 0x0001) == 0x0001) {
                    $Crc = ($Crc >> 1) ^ 0xA001;
                } else {
                    $Crc >>= 1;
                }
            }
        }
        return $Data . chr(($Crc >> 8) & 0xFF) . chr($Crc & 0xFF);
    }

    /**
     * Zerlegt eine Farbe in ihre Anteile.
     *
     * @param int $Color Farbe als 0xRRGGBB.
     *
     * @return int[] [Rot, Grün, Blau]
     */
    public static function ColorToRGB(int $Color): array
    {
        return [($Color >> 16) & 0xFF, ($Color >> 8) & 0xFF, $Color & 0xFF];
    }

    /**
     * Prüft den JSON-String eines benutzerspezifischen Programmes vollständig.
     *
     * @param string $Data JSON-Array mit 1 bis 51 Objekten {"R","G","B","F","H"}, jeweils Integer von 0 bis 255.
     *
     * @return array|false Liste der Schritte (Schlüssel R, G, B, F, H) oder false bei ungültigen Daten.
     */
    public static function ParseProgramData(string $Data): array|false
    {
        $PrgData = json_decode($Data, true);
        if (!is_array($PrgData) || !array_is_list($PrgData)) {
            return false;
        }
        $Count = count($PrgData);
        if (($Count < 1) || ($Count > Limits::MaxProgramSlots)) {
            return false;
        }
        $Slots = [];
        foreach ($PrgData as $Slot) {
            if (!is_array($Slot)) {
                return false;
            }
            $Values = [];
            foreach (['R', 'G', 'B', 'F', 'H'] as $Key) {
                if (!array_key_exists($Key, $Slot) || !is_int($Slot[$Key]) || ($Slot[$Key] < 0) || ($Slot[$Key] > 255)) {
                    return false;
                }
                $Values[$Key] = $Slot[$Key];
            }
            $Slots[] = $Values;
        }
        return $Slots;
    }
}

/* @} */
