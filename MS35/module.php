<?php

declare(strict_types=1);
/*
 * @addtogroup ms35
 * @{
 *
 * @package       MS35
 * @file          module.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2025 Michael Tröger
 * @license       https://creativecommons.org/licenses/by-nc-sa/4.0/ CC BY-NC-SA 4.0
 * @version       2.22
 */
eval('declare(strict_types=1);namespace MS35 {?>' . file_get_contents(__DIR__ . '/../libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace MS35 {?>' . file_get_contents(__DIR__ . '/../libs/helper/ParentIOHelper.php') . '}');
eval('declare(strict_types=1);namespace MS35 {?>' . file_get_contents(__DIR__ . '/../libs/helper/SemaphoreHelper.php') . '}');
eval('declare(strict_types=1);namespace MS35 {?>' . file_get_contents(__DIR__ . '/../libs/helper/DebugHelper.php') . '}');
eval('declare(strict_types=1);namespace MS35 {?>' . file_get_contents(__DIR__ . '/../libs/helper/VariableProfileHelper.php') . '}');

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
    private const PRESENTATION = 'PRESENTATION';

    /**
     * Statuscode: Controller konnte nicht initialisiert werden.
     */
    private const StatusInitFailed = IS_EBASE + 1;

    /**
     * Höchste Geschwindigkeitsstufe (Verlangsamung 1/128).
     */
    private const MaxSpeed = 7;

    /**
     * Programme ohne einstellbare Geschwindigkeit (Gewitter, Kaminfeuer).
     */
    private const ProgramsWithoutSpeed = [4, 5];

    /**
     * Anzahl der Sync-Bytes beim Verbindungsaufbau.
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
     * Attribut: Zuletzt gesetzte Farbe (ungleich 0), wird beim Einschalten wieder gesetzt.
     */
    private const AttributeLastColor = 'LastColor';

    /**
     * Create
     *
     * @return void
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterAttributeInteger(self::AttributeLastColor, 0xFFFFFF);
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

        $this->UnregisterProfile('MS35.Program');
        $this->UnregisterProfile('MS35.PrgStatus');
        $this->UnregisterProfile('MS35.Speed');
        $this->UnregisterProfile('MS35.Brightness');

        $this->RegisterVariableBoolean(
            'STATE',
            $this->Translate('State'),
            [
                self::PRESENTATION => VARIABLE_PRESENTATION_SWITCH
            ],
            1
        );
        $this->EnableAction('STATE');
        $this->RegisterVariableInteger(
            'Color',
            $this->Translate('Color'),
            [
                self::PRESENTATION      => VARIABLE_PRESENTATION_COLOR
            ],
            2
        );
        $this->EnableAction('Color');
        $this->RegisterVariableInteger(
            'Program',
            $this->Translate('Program'),
            [
                self::PRESENTATION => VARIABLE_PRESENTATION_ENUMERATION,
                'ICON'             => 'Gear',
                'LAYOUT'           => 0,
                'OPTIONS'          => json_encode(
                    [
                        [
                            'Value'      => 1,
                            'Caption'    => $this->Translate('Color change 1'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 2,
                            'Caption'    => $this->Translate('Color change 2'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 3,
                            'Caption'    => $this->Translate('Color change 3'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 4,
                            'Caption'    => $this->Translate('Thunderstorm'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 5,
                            'Caption'    => $this->Translate('Fire'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 6,
                            'Caption'    => $this->Translate('Sunrise and sunset'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 7,
                            'Caption'    => $this->Translate('Flashes of color'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 8,
                            'Caption'    => $this->Translate('User 1'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 9,
                            'Caption'    => $this->Translate('User 2'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ]
                    ]
                )
            ],
            3
        );
        $this->EnableAction('Program');
        $this->RegisterVariableInteger(
            'Play',
            $this->Translate('Play'),
            [
                self::PRESENTATION => VARIABLE_PRESENTATION_ENUMERATION,
                'ICON'             => 'Bulb',
                'LAYOUT'           => 0,
                'OPTIONS'          => json_encode(
                    [
                        [
                            'Value'      => 1,
                            'Caption'    => $this->Translate('Play'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 2,
                            'Caption'    => $this->Translate('Pause'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 3,
                            'Caption'    => $this->Translate('Stop'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ]
                    ]
                )
            ],
            4
        );
        $this->EnableAction('Play');
        $this->RegisterVariableInteger(
            'Speed',
            $this->Translate('Speed'),
            [
                self::PRESENTATION => VARIABLE_PRESENTATION_ENUMERATION,
                'ICON'             => 'Intensity',
                'LAYOUT'           => 0,
                'OPTIONS'          => json_encode(
                    [
                        [
                            'Value'      => 0,
                            'Caption'    => $this->Translate('normal'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 1,
                            'Caption'    => $this->Translate('1/2'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 2,
                            'Caption'    => $this->Translate('1/4'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 3,
                            'Caption'    => $this->Translate('1/8'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 4,
                            'Caption'    => $this->Translate('1/16'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 5,
                            'Caption'    => $this->Translate('1/32'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 6,
                            'Caption'    => $this->Translate('1/64'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 7,
                            'Caption'    => $this->Translate('1/128'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ]
                    ]
                )
            ],
            5
        );
        $this->EnableAction('Speed');
        $this->RegisterVariableInteger(
            'Brightness',
            $this->Translate('Brightness'),
            [
                self::PRESENTATION => VARIABLE_PRESENTATION_ENUMERATION,
                'ICON'             => 'Sun',
                'LAYOUT'           => 0,
                'OPTIONS'          => json_encode(
                    [
                        [
                            'Value'      => 1,
                            'Caption'    => $this->Translate('normal'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 2,
                            'Caption'    => $this->Translate('1/2'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ],
                        [
                            'Value'      => 3,
                            'Caption'    => $this->Translate('1/3'),
                            'IconActive' => false,
                            'IconValue'  => '',
                            'Color'      => -1,
                        ]
                    ]
                )
            ],
            6
        );
        $this->EnableAction('Brightness');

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
                if ($this->Connected && $this->GetValue('STATE')) {
                    return true;
                }
                if (!$this->Connected) {
                    $this->DoInit();
                }
                $this->SendColor($this->ReadAttributeInteger(self::AttributeLastColor));
                return true;
            }
            $this->SendCommand(chr(0x01) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00)); // Farbe aus
            $this->SetValue('STATE', false);
            $this->SetValue('Color', 0);
            $this->SetValue('Play', 3);
            $this->SendCommand(chr(0x0B) . chr(0x01) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00)); // Geschwindigkeit normal
            $this->SetValue('Speed', 0);
            $this->SendCommand(chr(0x0C) . chr(0x01) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00)); // Helligkeit normal
            $this->SetValue('Brightness', 1);
            // Farbe erneut aus, wie in der ursprünglichen Protokollanalyse (Wirkung ohne Sichtprüfung nicht belegt, daher beibehalten).
            $this->SendCommand(chr(0x01) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00));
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
            $this->SendCommand(chr(0x0A) . chr(0x07) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00)); //'Play'
            $this->SetValue('STATE', true);
            $this->SetValue('Play', 1);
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
            $this->SendCommand(chr(0x0A) . chr(0x06) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00)); //'Pause'
            $this->SetValue('STATE', true);
            $this->SetValue('Play', 2);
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
            $this->SendColor($this->GetValue('Color'));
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
        if (($Programm < 1) || ($Programm > 9)) {
            echo $this->Translate('Invalid parameter') . PHP_EOL;
            return false;
        }
        try {
            // Programm 1-9 entspricht dem Parameter 0x01-0x09
            $this->SendCommand(chr(0x0A) . chr(0x01) . chr($Programm) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00));
            $this->SetValue('STATE', true);
            $this->SetValue('Program', $Programm);
            $this->SetValue('Play', 1);
            if (in_array($Programm, self::ProgramsWithoutSpeed)) {
                $this->SetValue('Speed', 0);
            } else {
                $Speed = $this->GetValue('Speed');
                if (($Speed < 0) || ($Speed > self::MaxSpeed)) {
                    $this->SetValue('Speed', 0);
                } elseif ($Speed != 0) {
                    $this->SendCommand(chr(0x0B) . chr(2 ** $Speed) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00));
                }
            }
            $Brightness = $this->GetValue('Brightness');
            if (($Brightness < 1) || ($Brightness > 3)) {
                $this->SetValue('Brightness', 1);
            } elseif ($Brightness != 1) {
                $this->SendCommand(chr(0x0C) . chr($Brightness) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00));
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
        if (($Speed < 0) || ($Speed > self::MaxSpeed)) {
            echo $this->Translate('Invalid parameter') . PHP_EOL;
            return false;
        }
        if (in_array($this->GetValue('Program'), self::ProgramsWithoutSpeed)) {
            $this->SetValue('Speed', $Speed);
            return true;
        }
        try {
            $this->SendCommand(chr(0x0B) . chr(2 ** $Speed) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00));
            $this->SetValue('Speed', $Speed);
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
        if (($Level < 1) || ($Level > 3)) {
            echo $this->Translate('Invalid parameter') . PHP_EOL;
            return false;
        }
        try {
            $this->SendCommand(chr(0x0C) . chr($Level) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00));
            $this->SetValue('Brightness', $Level);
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
        if (($Programm < 8) || ($Programm > 9)) {
            echo $this->Translate('Invalid parameter') . PHP_EOL;
            return false;
        }
        // Alle Schritte vor dem Senden prüfen, damit kein halb geschriebenes Programm im Controller bleibt.
        $Slots = $this->ParseProgramData($Data);
        if ($Slots === false) {
            echo $this->Translate('Invalid parameter') . PHP_EOL;
            return false;
        }
        // Programm 8 wird über Adresse 2/3, Programm 9 über Adresse 4/5 geschrieben (Länge / Schritte).
        $Address = ($Programm == 8) ? 2 : 4;
        try {
            $this->SendCommand(chr($Address) . chr(count($Slots)) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00));
            $Address++;
            foreach ($Slots as $Index => $Slot) {
                $this->SendCommand(chr($Address) . chr($Index + 1) . chr($Slot['R']) . chr($Slot['G']) . chr($Slot['B']) . chr($Slot['F']) . chr($Slot['H']));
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
            case 'STATE':
                $this->SendSwitch((bool) $Value);
                break;
            case 'Color':
                $Value = (int) $Value;
                $this->SetRGB(($Value & 0x00ff0000) >> 16, ($Value & 0x0000ff00) >> 8, $Value & 0x000000ff);
                break;
            case 'Program':
                $this->RunProgram((int) $Value);
                break;
            case 'Play':
                switch ((int) $Value) {
                    case 1:
                        $this->Play();
                        break;
                    case 2:
                        $this->Pause();
                        break;
                    case 3:
                        $this->Stop();
                        break;
                    default:
                        echo $this->Translate('Invalid value') . PHP_EOL;
                        break;
                }
                break;
            case 'Speed':
                $this->SetSpeed((int) $Value);
                break;
            case 'Brightness':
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
        $data = json_decode($JSONString);
        $Data = hex2bin($data->Buffer);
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
        $config = json_decode(IPS_GetConfiguration($IOId), true);
        foreach (['Port', 'Host', 'Address', 'Name'] as $Key) {
            if (array_key_exists($Key, $config)) {
                $this->SetSummary((string) $config[$Key]);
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
        return parent::SendDataToParent(json_encode(['DataID' => '{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}', 'Buffer' => bin2hex($Data)]));
    }

    //################# PRIVATE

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
        $Red = ($Color & 0x00ff0000) >> 16;
        $Green = ($Color & 0x0000ff00) >> 8;
        $Blue = $Color & 0x000000ff;
        $this->SendCommand(chr(0x01) . chr(0x00) . chr($Red) . chr($Green) . chr($Blue) . chr(0x00) . chr(0x00));
        $this->SetValue('Color', $Color);
        $this->SetValue('STATE', $Color != 0);
        $this->SetValue('Play', 3);
        if ($Color != 0) {
            $this->WriteAttributeInteger(self::AttributeLastColor, $Color);
        }
    }

    /**
     * SendCommand
     *
     * Sendet ein Command an den Controller und wartet auf die Bestätigung.
     *
     * @param string $Data Der Binäre Command-String (7 Byte, ohne CRC).
     *
     * @throws Exception Wenn der Befehl nicht gesendet oder nicht bestätigt wurde.
     *
     * @return void
     */
    private function SendCommand(string $Data): void
    {
        if ($this->InitRun) {
            throw new Exception($this->Translate('Send is blocked.'));
        }
        if (!$this->Connected) {
            $this->SendInit();
        }
        if (!$this->lock('SendCommand')) {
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
            $this->SendDataToParent($this->AddCRC16($Data));
            if (!$this->WaitForResponse(1000)) {
                $this->SendDebug('Timeout', '', 0);
                $this->Connected = false;
                throw new Exception($this->Translate('Controller does not respond.'));
            }
            $Buffer = $this->Buffer;
            $this->Buffer = '';
            if ($Buffer != 'a') {
                $this->SendDebug('NACK', $Buffer, 1);
                $this->Connected = false;
                throw new Exception($this->Translate('Controller did not acknowledge the command.'));
            }
            $this->SendDebug('ACK', '', 0);
            if (ord($Data[0]) == 0x0A) {
                $this->BusyUntil = microtime(true) + self::ProgramCommandDelay;
            }
        } finally {
            $this->unlock('SendCommand');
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
        $this->SendCommand(chr(0x0B) . chr(0x01) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00));
        $this->SetValue('Speed', 0);
        $this->SendCommand(chr(0x0C) . chr(0x01) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00));
        $this->SetValue('Brightness', 1);
        $this->SendCommand(chr(0x01) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00));
        $this->SetValue('Color', 0);
        $this->SetValue('STATE', false);
        $this->SetValue('Play', 3);
        $this->SetValue('Program', 1);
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
            // Ein Rahmen hat 9 Byte, die Antwort kommt teils erst nach dem 9. Byte (live beobachtet), daher mehr Versuche.
            $InitState = false;
            for ($i = 0; $i < self::SyncRetries; $i++) {
                $this->SendDebug('Send', chr(0xFD), 1);
                $this->SendDataToParent(chr(0xFD));
                if ($this->WaitForResponse(250)) {
                    $Buffer = $this->Buffer;
                    $this->Buffer = '';
                    if (str_contains($Buffer, 'e')) {
                        $this->SendDebug('Receive Sync', '', 0);
                        $InitState = true;
                        break;
                    }
                }
            }
            if ($InitState) {
                // Kennung abfragen, Antwort z.B. 'a_C_RGB_1' (kommt in mehreren Teilen).
                $InitState = false;
                $Data = chr(0xFD) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0x00) . chr(0xCF) . chr(0x2C);
                $this->SendDebug('Send', $Data, 1);
                $this->SendDataToParent($Data);
                for ($i = 0; $i < 8; $i++) {
                    if ($this->WaitForResponse(250)) {
                        $Buffer = $this->Buffer;
                        if (str_contains($Buffer, 'C_RGB')) {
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
     * ParseProgramData
     *
     * Prüft den JSON-String eines benutzerspezifischen Programmes vollständig.
     *
     * @param string $Data JSON-Array mit 1 bis 51 Objekten {"R","G","B","F","H"}, jeweils Integer von 0 bis 255.
     *
     * @return array|false Liste der Schritte (Schlüssel R, G, B, F, H) oder false bei ungültigen Daten.
     */
    private function ParseProgramData(string $Data): array|false
    {
        $PrgData = json_decode($Data, true);
        if (!is_array($PrgData) || !array_is_list($PrgData)) {
            return false;
        }
        $Count = count($PrgData);
        if (($Count < 1) || ($Count > 51)) {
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

    /**
     * AddCRC16
     *
     * Fügt dem übergebenden String eine CRC16 hinzu.
     *
     * @param string $string String aus welchem die CRC gebildet wird.
     *
     * @return string Der übergebene String mit angehängter CRC16 Checksumme.
     */
    private function AddCRC16(string $string): string
    {
        $crc = 0;
        for ($x = 0; $x < strlen($string); $x++) {
            $crc = $crc ^ ord($string[$x]);
            for ($y = 0; $y < 8; $y++) {
                if (($crc & 0x0001) == 0x0001) {
                    $crc = (($crc >> 1) ^ 0xA001);
                } else {
                    $crc = $crc >> 1;
                }
            }
        }
        $high_byte = ($crc & 0xff00) >> 8;
        $low_byte = $crc & 0x00ff;

        return $string . chr($high_byte) . chr($low_byte);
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
