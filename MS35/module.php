<?php

declare(strict_types=1);
/*
 * @addtogroup ms35
 * @{
 *
 * @package       MS35
 * @file          module.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       2.23
 */
require_once __DIR__ . '/../libs/MS35Protocol.php';
eval('declare(strict_types=1);namespace MS35 {?>' . file_get_contents(__DIR__ . '/../libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace MS35 {?>' . file_get_contents(__DIR__ . '/../libs/helper/ParentIOHelper.php') . '}');
eval('declare(strict_types=1);namespace MS35 {?>' . file_get_contents(__DIR__ . '/../libs/helper/SemaphoreHelper.php') . '}');
eval('declare(strict_types=1);namespace MS35 {?>' . file_get_contents(__DIR__ . '/../libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace MS35 {?>' . file_get_contents(__DIR__ . '/../libs/helper/VariableProfileHelper.php') . '}');

use MS35\Attribute;
use MS35\Command;
use MS35\Limits;
use MS35\PlayState;
use MS35\Program;
use MS35\Protocol;
use MS35\Variables;

/**
 * MS35 ist die Klasse für einen RGB-Controller MS35 von der Fa.Conrad
 * Erweitert IPSModuleStrict
 *
 * @property string $Buffer Receive Buffer
 * @property bool $InitRun Init läuft
 * @property bool $Connected Aktuell verbunden
 * @property bool $SetReplyEvent Daten empfangen
 * @property int $ParentID Aktueller IO-Parent
 * @property float $BusyUntil Zeitpunkt (microtime), bis zu dem der Controller nach einem Programmbefehl keine Befehle annimmt
 * @method void UnregisterProfile(string $Name)
 * @method bool lock(string $ident)
 * @method void unlock(string $ident)
 * @method bool IORequestAction(string $Ident, mixed $Value)
 * @method void IOMessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data)
 * @method int IORegisterParent()
 */
class MS35 extends IPSModuleStrict
{
    use \MS35\DebugHelper,
        \MS35\Semaphore,
        \MS35\VariableProfileHelper,
        \MS35\InstanceStatus,
        \MS35\BufferHelper {
            \MS35\InstanceStatus::MessageSink as IOMessageSink;
            \MS35\InstanceStatus::RegisterParent as IORegisterParent;
            \MS35\InstanceStatus::RequestAction as IORequestAction;
        }

    /**
     * Statuscode: Controller konnte nicht initialisiert werden.
     */
    private const StatusInitFailed = IS_EBASE + 1;

    /**
     * Anzahl der Sync-Bytes beim Verbindungsaufbau.
     * Ein Rahmen hat 9 Byte, die Antwort kommt teils erst nach dem 9. Byte (live beobachtet), daher mehr Versuche.
     */
    private const SyncRetries = 12;

    /**
     * Pause in Sekunden nach einem Programmbefehl (0x0A), bevor der nächste Befehl gesendet wird.
     * Ohne Pause verliert der Controller die Synchronisation (live beobachtet, Wert aus der ursprünglichen Protokollanalyse).
     */
    private const ProgramCommandDelay = 0.4;

    /**
     * ModuleID des Symcon SerialPort.
     */
    private const SerialPortModuleID = '{6DC3D946-0D31-450F-A8C6-C42DB8D7D4F1}';

    /**
     * DataID für den Datenaustausch mit dem IO (SerialPort, ClientSocket …).
     */
    private const IODataID = '{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}';

    /**
     * Name des Semaphore für das Senden.
     */
    private const LockSend = 'SendCommand';

    /**
     * Wartezeit auf die Bestätigung eines Befehls in ms.
     */
    private const ReplyTimeout = 1000;

    /**
     * Wartezeit auf die Bestätigung beim Schreiben eines Benutzerprogrammes in ms.
     */
    private const WriteProgramTimeout = 3000;

    /**
     * Pause in Sekunden nach jedem Rahmen beim Schreiben eines Benutzerprogrammes.
     */
    private const WriteProgramDelay = 0.2;

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterAttributeInteger(Attribute::LastColor, 0xFFFFFF);
        $this->Buffer = '';
        $this->InitRun = false;
        $this->Connected = false;
        $this->SetReplyEvent = false;
        $this->BusyUntil = 0.0;
        $this->ParentID = 0;
    }

    /**
     * ApplyChanges
     *
     * @return void
     */
    public function ApplyChanges(): void
    {
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        $this->RegisterMessage($this->InstanceID, FM_CONNECT);
        $this->RegisterMessage($this->InstanceID, FM_DISCONNECT);

        // ParentID wird nicht zurückgesetzt, RegisterParent braucht den alten Wert zum Abmelden der Nachrichten.
        $this->Buffer = '';
        $this->InitRun = false;
        $this->Connected = false;
        $this->SetReplyEvent = false;
        $this->BusyUntil = 0.0;

        parent::ApplyChanges();

        // Profile alter Versionen entfernen (der Helper kehrt sofort zurück, wenn es sie nicht mehr gibt).
        $this->UnregisterProfile('MS35.Program');
        $this->UnregisterProfile('MS35.PrgStatus');
        $this->UnregisterProfile('MS35.Speed');
        $this->UnregisterProfile('MS35.Brightness');

        $this->RegisterVariableBoolean(
            Variables::State,
            $this->Translate('State'),
            [
                'PRESENTATION' => VARIABLE_PRESENTATION_SWITCH
            ],
            1
        );
        $this->EnableAction(Variables::State);
        $this->RegisterVariableInteger(
            Variables::Color,
            $this->Translate('Color'),
            [
                'PRESENTATION' => VARIABLE_PRESENTATION_COLOR
            ],
            2
        );
        $this->EnableAction(Variables::Color);
        $this->RegisterVariableInteger(
            Variables::Program,
            $this->Translate('Program'),
            [
                'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
                'ICON'         => 'Gear',
                'LAYOUT'       => 0,
                'OPTIONS'      => $this->EnumerationOptions([
                    1 => 'Color change 1',
                    2 => 'Color change 2',
                    3 => 'Color change 3',
                    4 => 'Thunderstorm',
                    5 => 'Fire',
                    6 => 'Sunrise and sunset',
                    7 => 'Flashes of color',
                    8 => 'User 1',
                    9 => 'User 2'
                ])
            ],
            3
        );
        $this->EnableAction(Variables::Program);
        $this->RegisterVariableInteger(
            Variables::Play,
            $this->Translate('Play'),
            [
                'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
                'ICON'         => 'Bulb',
                'LAYOUT'       => 0,
                'OPTIONS'      => $this->EnumerationOptions([
                    PlayState::Play  => 'Play',
                    PlayState::Pause => 'Pause',
                    PlayState::Stop  => 'Stop'
                ])
            ],
            4
        );
        $this->EnableAction(Variables::Play);
        $this->RegisterVariableInteger(
            Variables::Speed,
            $this->Translate('Speed'),
            [
                'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
                'ICON'         => 'Intensity',
                'LAYOUT'       => 0,
                'OPTIONS'      => $this->EnumerationOptions([
                    0 => 'normal',
                    1 => '1/2',
                    2 => '1/4',
                    3 => '1/8',
                    4 => '1/16',
                    5 => '1/32',
                    6 => '1/64',
                    7 => '1/128'
                ])
            ],
            5
        );
        $this->EnableAction(Variables::Speed);
        $this->RegisterVariableInteger(
            Variables::Brightness,
            $this->Translate('Brightness'),
            [
                'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
                'ICON'         => 'Sun',
                'LAYOUT'       => 0,
                'OPTIONS'      => $this->EnumerationOptions([
                    1 => 'normal',
                    2 => '1/2',
                    3 => '1/3'
                ])
            ],
            6
        );
        $this->EnableAction(Variables::Brightness);

        // Wenn Kernel nicht bereit, dann warten... KR_READY kommt ja gleich
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        $this->RegisterParent();

        // Wenn Parent aktiv, dann Anmeldung an der Hardware bzw. Datenabgleich starten
        $this->IOChangeState($this->HasActiveParent() ? IS_ACTIVE : IS_INACTIVE);
    }

    /**
     * Nachrichten aus der Nachrichtenschlange verarbeiten.
     *
     * @param int       $TimeStamp
     * @param int       $SenderID
     * @param int       $Message
     * @param array|int $Data
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        $this->IOMessageSink($TimeStamp, $SenderID, $Message, $Data);
        switch ($Message) {
            case IPS_KERNELSTARTED:
                $this->KernelReady();
                break;
        }
    }

    /**
     * GetConfigurationForParent
     *
     * Liefert die Einstellungen für einen SerialPort (38400 Baud, 8N1).
     * Andere IOs werden nicht verändert.
     *
     * @return string
     */
    public function GetConfigurationForParent(): string
    {
        $ParentID = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        if (($ParentID > 0) && (IPS_GetInstance($ParentID)['ModuleInfo']['ModuleID'] == self::SerialPortModuleID)) {
            return json_encode([
                'StopBits' => '1',
                'BaudRate' => '38400',
                'Parity'   => 'None',
                'DataBits' => '8'
            ]);
        }
        return '{}';
    }

    //################# PUBLIC

    /**
     * IPS-Instanz Funktion MS35_SendSwitch.
     * Schaltet den Controller ein oder aus.
     * Aus: Setzt die Farbe auf 0, Geschwindigkeit und Helligkeit auf normal. Die zuletzt gesetzte Farbe bleibt gespeichert.
     * Ein: Setzt die zuletzt gesetzte Farbe (weiß, wenn noch keine bekannt ist). Ist der Controller bereits eingeschaltet, wird nichts gesendet.
     *
     * @param bool $State true für ein, false für aus.
     *
     * @return bool True wenn Befehl erfolgreich ausgeführt wurde, sonst false.
     */
    public function SendSwitch(bool $State): bool
    {
        try {
            if ($State) {
                if ($this->Connected && $this->GetValue(Variables::State)) {
                    return true;
                }
                if (!$this->Connected) {
                    $this->DoInit();
                }
                $this->SendColor($this->ReadAttributeInteger(Attribute::LastColor));
                return true;
            }
            $this->SendCommand(Protocol::ColorFrame(0));
            $this->SetValue(Variables::State, false);
            $this->SetValue(Variables::Color, 0);
            $this->SetValue(Variables::Play, PlayState::Stop);
            $this->SendCommand(Protocol::SpeedFrame(0));
            $this->SetValue(Variables::Speed, 0);
            $this->SendCommand(Protocol::BrightnessFrame(Limits::MinBrightness));
            $this->SetValue(Variables::Brightness, Limits::MinBrightness);
            // Farbe erneut aus, wie in der ursprünglichen Protokollanalyse (Wirkung ohne Sichtprüfung nicht belegt, daher beibehalten).
            $this->SendCommand(Protocol::ColorFrame(0));
            return true;
        } catch (Exception $exc) {
            return $this->ReportError($exc);
        }
    }

    /**
     * IPS-Instanz Funktion MS35_SetRGB.
     * Setzt eine Farbe.
     *
     * @param int $Red   Anteil Rot von 0 bis 255.
     * @param int $Green Anteil Grün von 0 bis 255.
     * @param int $Blue  Anteil Blau von 0 bis 255.
     *
     * @return bool True wenn Befehl erfolgreich ausgeführt wurde, sonst false.
     */
    public function SetRGB(int $Red, int $Green, int $Blue): bool
    {
        if (($Red < 0) || ($Red > 255) || ($Green < 0) || ($Green > 255) || ($Blue < 0) || ($Blue > 255)) {
            echo $this->Translate('Invalid parameter') . PHP_EOL;
            return false;
        }
        try {
            $this->SendColor(($Red << 16) + ($Green << 8) + $Blue);
            return true;
        } catch (Exception $exc) {
            return $this->ReportError($exc);
        }
    }

    /**
     * IPS-Instanz Funktion MS35_Play.
     * Startet die Wiedergabe des aktiven Programms bzw. setzt ein pausiertes fort.
     *
     * @return bool True wenn Befehl erfolgreich ausgeführt wurde, sonst false.
     */
    public function Play(): bool
    {
        try {
            $this->SendCommand(Protocol::ProgramControlFrame(Command::ProgramPlay));
            $this->SetValue(Variables::State, true);
            $this->SetValue(Variables::Play, PlayState::Play);
            return true;
        } catch (Exception $exc) {
            return $this->ReportError($exc);
        }
    }

    /**
     * IPS-Instanz Funktion MS35_Pause.
     * Pausiert die aktuelle Wiedergabe des aktiven Programmes.
     *
     * @return bool True wenn Befehl erfolgreich ausgeführt wurde, sonst false.
     */
    public function Pause(): bool
    {
        try {
            $this->SendCommand(Protocol::ProgramControlFrame(Command::ProgramPause));
            $this->SetValue(Variables::State, true);
            $this->SetValue(Variables::Play, PlayState::Pause);
            return true;
        } catch (Exception $exc) {
            return $this->ReportError($exc);
        }
    }

    /**
     * IPS-Instanz Funktion MS35_Stop.
     * Stoppt die Wiedergabe des aktiven Programmes und setzt wieder die zuletzt eingestellte Farbe.
     *
     * @return bool True wenn Befehl erfolgreich ausgeführt wurde, sonst false.
     */
    public function Stop(): bool
    {
        try {
            $this->SendColor($this->GetValue(Variables::Color));
            return true;
        } catch (Exception $exc) {
            return $this->ReportError($exc);
        }
    }

    /**
     * IPS-Instanz Funktion MS35_RunProgram.
     * Startet die Wiedergabe eines Programmes.
     *
     * @param int $Programm Die Nummer des zu startenden Programmes (1-9).
     *
     * @return bool True wenn Befehl erfolgreich ausgeführt wurde, sonst false.
     */
    public function RunProgram(int $Programm): bool
    {
        if (($Programm < Program::First) || ($Programm > Program::Last)) {
            echo $this->Translate('Invalid parameter') . PHP_EOL;
            return false;
        }
        try {
            $this->SendCommand(Protocol::ProgramControlFrame(Command::ProgramStart, $Programm));
            $this->SetValue(Variables::State, true);
            $this->SetValue(Variables::Program, $Programm);
            $this->SetValue(Variables::Play, PlayState::Play);
            if (in_array($Programm, Program::WithoutSpeed)) {
                $this->SetValue(Variables::Speed, 0);
            } else {
                $Speed = $this->GetValue(Variables::Speed);
                if (($Speed < 0) || ($Speed > Limits::MaxSpeed)) {
                    $this->SetValue(Variables::Speed, 0);
                } elseif ($Speed != 0) {
                    $this->SendCommand(Protocol::SpeedFrame($Speed));
                }
            }
            $Brightness = $this->GetValue(Variables::Brightness);
            if (($Brightness < Limits::MinBrightness) || ($Brightness > Limits::MaxBrightness)) {
                $this->SetValue(Variables::Brightness, Limits::MinBrightness);
            } elseif ($Brightness != Limits::MinBrightness) {
                $this->SendCommand(Protocol::BrightnessFrame($Brightness));
            }
            return true;
        } catch (Exception $exc) {
            return $this->ReportError($exc);
        }
    }

    /**
     * IPS-Instanz Funktion MS35_SetSpeed.
     * Setzt die Geschwindigkeit der Wiedergabe von Programmen.
     * Bei den Programmen Gewitter (4) und Kaminfeuer (5) wird die Geschwindigkeit nur gespeichert und beim Start eines anderen Programmes übertragen.
     *
     * @param int $Speed Die Geschwindigkeit von 0-7, entspricht einer Verlangsamung mit den Faktoren 1,2,4,8,16,32,64,128.
     *
     * @return bool True wenn Befehl erfolgreich ausgeführt wurde, sonst false.
     */
    public function SetSpeed(int $Speed): bool
    {
        if (($Speed < 0) || ($Speed > Limits::MaxSpeed)) {
            echo $this->Translate('Invalid parameter') . PHP_EOL;
            return false;
        }
        if (in_array($this->GetValue(Variables::Program), Program::WithoutSpeed)) {
            $this->SetValue(Variables::Speed, $Speed);
            return true;
        }
        try {
            $this->SendCommand(Protocol::SpeedFrame($Speed));
            $this->SetValue(Variables::Speed, $Speed);
            return true;
        } catch (Exception $exc) {
            return $this->ReportError($exc);
        }
    }

    /**
     * IPS-Instanz Funktion MS35_SetBrightness.
     * Setzt die Helligkeit.
     *
     * @param int $Level Helligkeit  1=normal, 2 = mittel, 3 = dunkel.
     *
     * @return bool True wenn Befehl erfolgreich ausgeführt wurde, sonst false.
     */
    public function SetBrightness(int $Level): bool
    {
        if (($Level < Limits::MinBrightness) || ($Level > Limits::MaxBrightness)) {
            echo $this->Translate('Invalid parameter') . PHP_EOL;
            return false;
        }
        try {
            $this->SendCommand(Protocol::BrightnessFrame($Level));
            $this->SetValue(Variables::Brightness, $Level);
            return true;
        } catch (Exception $exc) {
            return $this->ReportError($exc);
        }
    }

    /**
     * IPS-Instanz Funktion MS35_SetProgram.
     * Speichert ein Programm im Controller.
     *
     * @param int    $Programm Zu beschreibendes Programm (8 oder 9).
     * @param string $Data     JSON-String mit dem Programm.
     *
     * @return bool True wenn Befehl erfolgreich ausgeführt wurde, sonst false.
     */
    public function SetProgram(int $Programm, string $Data): bool
    {
        if (($Programm != Program::User1) && ($Programm != Program::User2)) {
            echo $this->Translate('Invalid parameter') . PHP_EOL;
            return false;
        }
        // Alle Schritte vor dem Senden prüfen, damit kein halb geschriebenes Programm im Controller bleibt.
        $Slots = Protocol::ParseProgramData($Data);
        if ($Slots === false) {
            echo $this->Translate('Invalid parameter') . PHP_EOL;
            return false;
        }
        try {
            // Der Controller braucht nach jedem Schritt Zeit zum Speichern, sonst geht der nächste Rahmen verloren (live beobachtet).
            foreach (Protocol::UserProgramFrames($Programm, $Slots) as $Frame) {
                $this->SendCommand($Frame, self::WriteProgramTimeout);
                $this->BusyUntil = microtime(true) + self::WriteProgramDelay;
            }
            return true;
        } catch (Exception $exc) {
            return $this->ReportError($exc);
        }
    }

    //################# ActionHandler

    /**
     * RequestAction
     *
     * @param  string $Ident
     * @param  mixed $Value
     * @return void
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($this->IORequestAction($Ident, $Value)) {
            return;
        }
        switch ($Ident) {
            case Variables::State:
                $this->SendSwitch((bool) $Value);
                break;
            case Variables::Color:
                [$Red, $Green, $Blue] = Protocol::ColorToRGB((int) $Value);
                $this->SetRGB($Red, $Green, $Blue);
                break;
            case Variables::Program:
                $this->RunProgram((int) $Value);
                break;
            case Variables::Play:
                switch ((int) $Value) {
                    case PlayState::Play:
                        $this->Play();
                        break;
                    case PlayState::Pause:
                        $this->Pause();
                        break;
                    case PlayState::Stop:
                        $this->Stop();
                        break;
                    default:
                        echo $this->Translate('Invalid value') . PHP_EOL;
                        break;
                }
                break;
            case Variables::Speed:
                $this->SetSpeed((int) $Value);
                break;
            case Variables::Brightness:
                $this->SetBrightness((int) $Value);
                break;
            default:
                echo $this->Translate('Invalid ident') . PHP_EOL;
                break;
        }
    }

    //################# DATAPOINTS

    /**
     * ReceiveData
     *
     * @param  string $JSONString
     * @return string
     */
    public function ReceiveData(string $JSONString): string
    {
        $Data = hex2bin(json_decode($JSONString)->Buffer);
        $this->SendDebug('Receive', $Data, 1);
        // Stream zusammenfügen
        $this->Buffer .= $Data;
        // Empfangs Event setzen
        $this->SetReplyEvent = true;
        return '';
    }

    /**
     * KernelReady
     *
     * Wird ausgeführt wenn der Kernel hochgefahren wurde.
     *
     * @return void
     */
    protected function KernelReady(): void
    {
        $this->RegisterParent();
        $this->IOChangeState($this->HasActiveParent() ? IS_ACTIVE : IS_INACTIVE);
    }

    /**
     * RegisterParent
     *
     * Ermittelt den Parent und zeigt dessen Schnittstelle in der Zusammenfassung an.
     *
     * @return void
     */
    protected function RegisterParent(): void
    {
        $IOId = $this->IORegisterParent();
        if ($IOId == 0) {
            $this->SetSummary($this->Translate('(none)'));
            return;
        }
        if (IPS_GetInstance($IOId)['ModuleInfo']['ModuleID'] == self::SerialPortModuleID) {
            $this->SetSummary((string) IPS_GetProperty($IOId, 'Port'));
            return;
        }
        $Config = json_decode(IPS_GetConfiguration($IOId), true);
        foreach (['Port', 'Host', 'Address', 'Name'] as $Key) {
            if (array_key_exists($Key, $Config)) {
                $this->SetSummary((string) $Config[$Key]);
                return;
            }
        }
        $this->SetSummary(sprintf($this->Translate('see #%d'), $IOId));
    }

    /**
     * IOChangeState
     *
     * Wird ausgeführt wenn sich der Status vom Parent ändert.
     *
     * @param  int $State
     * @return void
     */
    protected function IOChangeState(int $State): void
    {
        $this->Buffer = '';
        $this->InitRun = false;
        $this->Connected = false;
        $this->SetReplyEvent = false;
        // Schnittstelle des Parent kann sich geändert haben (z.B. anderer COM-Port), Zusammenfassung erneuern.
        $this->RegisterParent();
        if ($State != IS_ACTIVE) {
            $this->SetStatus(IS_INACTIVE);
            return;
        }
        try {
            $this->DoInit();
        } catch (Exception $exc) {
            echo $exc->getMessage() . PHP_EOL;
        }
    }

    /**
     * SendDataToParent
     *
     * @param  string $Data
     *
     * @throws Exception Wenn kein aktiver Parent verbunden ist.
     *
     * @return string
     */
    protected function SendDataToParent(string $Data): string
    {
        if (!$this->HasActiveParent()) {
            throw new Exception($this->Translate('Instance has no active parent.'));
        }
        return parent::SendDataToParent(json_encode(['DataID' => self::IODataID, 'Buffer' => bin2hex($Data)]));
    }

    //################# PRIVATE

    /**
     * EnumerationOptions
     *
     * Baut die OPTIONS einer Aufzählung ohne Symbole und Farben.
     *
     * @param array $Captions Wert => Beschriftung (wird übersetzt).
     *
     * @return string JSON-Liste für den Parameter OPTIONS.
     */
    private function EnumerationOptions(array $Captions): string
    {
        $Options = [];
        foreach ($Captions as $Value => $Caption) {
            $Options[] = [
                'Value'      => $Value,
                'Caption'    => $this->Translate($Caption),
                'IconActive' => false,
                'IconValue'  => '',
                'Color'      => -1,
            ];
        }
        return json_encode($Options);
    }

    /**
     * ReportError
     *
     * Meldet einen Fehler an den Aufrufer.
     *
     * @param Exception $exc Fehler mit bereits übersetzter Meldung.
     *
     * @return bool Immer false.
     */
    private function ReportError(Exception $exc): bool
    {
        echo $exc->getMessage() . PHP_EOL;
        return false;
    }

    /**
     * SendColor
     *
     * Setzt eine Farbe und stoppt damit ein laufendes Programm.
     *
     * @param int $Color Farbe als 0xRRGGBB.
     *
     * @throws Exception Bei Kommunikationsfehlern.
     *
     * @return void
     */
    private function SendColor(int $Color): void
    {
        $this->SendCommand(Protocol::ColorFrame($Color));
        $this->SetValue(Variables::Color, $Color);
        $this->SetValue(Variables::State, $Color != 0);
        $this->SetValue(Variables::Play, PlayState::Stop);
        if ($Color != 0) {
            $this->WriteAttributeInteger(Attribute::LastColor, $Color);
        }
    }

    /**
     * SendCommand
     *
     * Sendet ein Command an den Controller und wartet auf die Bestätigung.
     *
     * @param string $Data    Rahmen mit 7 Byte, ohne CRC (siehe Protocol).
     * @param int    $Timeout Wartezeit auf die Bestätigung in ms.
     *
     * @throws Exception Wenn der Befehl nicht gesendet oder nicht bestätigt wurde.
     *
     * @return void
     */
    private function SendCommand(string $Data, int $Timeout = self::ReplyTimeout): void
    {
        if ($this->InitRun) {
            throw new Exception($this->Translate('Send is blocked.'));
        }
        if (!$this->Connected) {
            $this->SendInit();
        }
        if (!$this->lock(self::LockSend)) {
            throw new Exception($this->Translate('Send is blocked.'));
        }
        try {
            // Alte Daten verwerfen, damit nur die Antwort auf diesen Befehl ausgewertet wird.
            $this->Buffer = '';
            $this->SetReplyEvent = false;
            // Nach einem Programmbefehl die Pause einhalten, auch wenn der nächste Befehl aus einem anderen Aufruf kommt.
            $Wait = $this->BusyUntil - microtime(true);
            if ($Wait > 0) {
                usleep((int) ($Wait * 1000000));
            }
            $this->SendDebug('Send', $Data, 1);
            $this->SendDataToParent(Protocol::AddCRC16($Data));
            if (!$this->WaitForResponse($Timeout)) {
                $this->SendDebug('Timeout', '', 0);
                $this->Connected = false;
                throw new Exception($this->Translate('Controller does not respond.'));
            }
            $Buffer = $this->Buffer;
            $this->Buffer = '';
            if ($Buffer != Command::ReplyAck) {
                $this->SendDebug('NACK', $Buffer, 1);
                $this->Connected = false;
                throw new Exception($this->Translate('Controller did not acknowledge the command.'));
            }
            $this->SendDebug('ACK', '', 0);
            if (ord($Data[0]) == Command::ProgramControl) {
                $this->BusyUntil = microtime(true) + self::ProgramCommandDelay;
            }
        } finally {
            $this->unlock(self::LockSend);
        }
    }

    /**
     * DoInit
     *
     * Initialisiert den Controller wie nach Spannungswiederkehr (Licht aus, Geschwindigkeit und Helligkeit normal)
     * und setzt die Statusvariablen auf diese Werte.
     *
     * @throws Exception Bei Kommunikationsfehlern.
     *
     * @return void
     */
    private function DoInit(): void
    {
        $this->SendDebug('Start Init', 'Instance', 0);
        $this->SendInit();
        $this->SendCommand(Protocol::SpeedFrame(0));
        $this->SetValue(Variables::Speed, 0);
        $this->SendCommand(Protocol::BrightnessFrame(Limits::MinBrightness));
        $this->SetValue(Variables::Brightness, Limits::MinBrightness);
        $this->SendCommand(Protocol::ColorFrame(0));
        $this->SetValue(Variables::Color, 0);
        $this->SetValue(Variables::State, false);
        $this->SetValue(Variables::Play, PlayState::Stop);
        $this->SetValue(Variables::Program, Program::First);
        $this->SendDebug('End Init', 'Instance', 0);
    }

    /**
     * SendInit
     *
     * Synchronisiert die Schnittstelle zum Controller und prüft dessen Kennung.
     * Setzt den Instanzstatus auf aktiv bzw. auf Fehler.
     *
     * @throws Exception Wenn kein aktiver Parent verbunden ist oder der Controller nicht antwortet.
     *
     * @return void
     */
    private function SendInit(): void
    {
        if ($this->InitRun) {
            throw new Exception($this->Translate('Send is blocked.'));
        }
        $this->SendDebug('Start Init', 'Controller', 0);
        $this->InitRun = true;
        $this->Buffer = '';
        $this->SetReplyEvent = false;
        try {
            // Einzelne Sync-Bytes senden, bis der Controller mit 'e' antwortet.
            $InitState = false;
            for ($i = 0; $i < self::SyncRetries; $i++) {
                $this->SendDebug('Send', chr(Command::Sync), 1);
                $this->SendDataToParent(chr(Command::Sync));
                if ($this->WaitForResponse(250)) {
                    $Buffer = $this->Buffer;
                    $this->Buffer = '';
                    if (str_contains($Buffer, Command::ReplySync)) {
                        $this->SendDebug('Receive Sync', '', 0);
                        $InitState = true;
                        break;
                    }
                }
            }
            if ($InitState) {
                // Kennung abfragen, Antwort z.B. 'a_C_RGB_1' (kommt in mehreren Teilen).
                $InitState = false;
                $Data = Protocol::IdentRequest();
                $this->SendDebug('Send', $Data, 1);
                $this->SendDataToParent($Data);
                for ($i = 0; $i < 8; $i++) {
                    if ($this->WaitForResponse(250)) {
                        $Buffer = $this->Buffer;
                        if (str_contains($Buffer, Command::ReplyIdent)) {
                            $this->Buffer = '';
                            $this->SendDebug('Controller ident', $Buffer, 0);
                            $InitState = true;
                            break;
                        }
                    }
                }
            }
        } catch (Exception $exc) {
            $this->InitRun = false;
            $this->Connected = false;
            throw $exc;
        }
        $this->InitRun = false;
        $this->Connected = $InitState;
        if ($InitState) {
            $this->SendDebug('End Init', 'Controller', 0);
            $this->SetStatus(IS_ACTIVE);
            return;
        }
        $this->SendDebug('Error Init', 'Controller', 0);
        $this->SetStatus(self::StatusInitFailed);
        throw new Exception($this->Translate('Could not initialize controller.'));
    }

    /**
     * WaitForResponse
     *
     * Warte auf das SetReply Event.
     *
     * @param int $Timeout Max. Zeit in ms in der dass Event eintreffen muss.
     *
     * @return bool True wenn das Event eintrifft, false wenn Timeout erreicht wurde.
     */
    private function WaitForResponse(int $Timeout): bool
    {
        // Nach Zeit statt nach Durchläufen, usleep schläft unter Windows deutlich länger als angegeben.
        $Deadline = hrtime(true) + $Timeout * 1000000;
        do {
            if ($this->SetReplyEvent) {
                $this->SetReplyEvent = false;
                return true;
            }
            usleep(5000);
        } while (hrtime(true) < $Deadline);
        return false;
    }
}

/* @} */
