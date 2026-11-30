<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';

use MS35\Variables;
use PHPUnit\Framework\TestCase;

/**
 * Tests der MS35-Instanz mit den Symcon-Stubs (ohne Controller und ohne IO).
 */
class ModuleTest extends TestCase
{
    private const ModuleID = '{78EC291F-DD08-474C-950B-4EC547F31D26}';
    private const TypeBoolean = 0;
    private const TypeInteger = 1;
    private const TypeFloat = 2;
    private const TypeString = 3;

    private int $InstanceID;

    protected function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        parent::setUp();
        $this->InstanceID = IPS_CreateInstance(self::ModuleID);
        IPS_ApplyChanges($this->InstanceID);
    }

    public function testVariablesAreCreated(): void
    {
        $Expected = [
            Variables::State      => self::TypeBoolean,
            Variables::Color      => self::TypeInteger,
            Variables::Program    => self::TypeInteger,
            Variables::Play       => self::TypeInteger,
            Variables::Speed      => self::TypeInteger,
            Variables::Brightness => self::TypeInteger,
        ];
        foreach ($Expected as $Ident => $Type) {
            $VariableID = @IPS_GetObjectIDByIdent($Ident, $this->InstanceID);
            $this->assertNotFalse($VariableID, 'Variable ' . $Ident . ' fehlt');
            $this->assertSame($Type, IPS_GetVariable($VariableID)['VariableType'], $Ident);
            $this->assertGreaterThan(0, IPS_GetVariable($VariableID)['VariableAction'], $Ident . ' ohne Aktion');
        }
    }

    public function testPresentationParametersAreKnown(): void
    {
        $Presentations = json_decode(file_get_contents(__DIR__ . '/presentations.json'), true, 512, JSON_THROW_ON_ERROR);
        foreach ($this->Variables() as $Ident => $VariableID) {
            $Variable = IPS_GetVariable($VariableID);
            $Definition = $Variable['VariablePresentation'];
            $this->assertArrayHasKey('PRESENTATION', $Definition, $Ident);
            $Presentation = $Presentations[$Definition['PRESENTATION']] ?? null;
            $this->assertNotNull($Presentation, $Ident . ': unbekannte Darstellung ' . $Definition['PRESENTATION']);
            $this->assertContains($Variable['VariableType'], $Presentation['variableTypes'], $Ident . ': Variablentyp passt nicht zur Darstellung');
            unset($Definition['PRESENTATION']);
            foreach ($Definition as $Parameter => $Value) {
                $this->assertArrayHasKey($Parameter, $Presentation['parameters'], $Ident . ': Parameter ' . $Parameter . ' unbekannt');
                $this->assertParameterType($Presentation['parameters'][$Parameter], $Value, $Variable['VariableType'], $Ident . ':' . $Parameter);
            }
        }
    }

    public function testAllCaptionsAreTranslated(): void
    {
        $Locale = json_decode(file_get_contents(__DIR__ . '/../MS35/locale.json'), true, 512, JSON_THROW_ON_ERROR)['translations']['de'];
        $Texts = [];
        foreach ($this->Variables() as $VariableID) {
            $Texts[] = IPS_GetName($VariableID);
            $Options = IPS_GetVariable($VariableID)['VariablePresentation']['OPTIONS'] ?? null;
            if ($Options !== null) {
                foreach (json_decode($Options, true) as $Option) {
                    $Texts[] = $Option['Caption'];
                }
            }
        }
        foreach (array_unique($Texts) as $Text) {
            // Brüche wie 1/2 sind sprachunabhängig.
            if (preg_match('/^\d+\/\d+$/', $Text)) {
                continue;
            }
            $this->assertArrayHasKey($Text, $Locale, 'Nicht übersetzt: ' . $Text);
        }
    }

    public function testSpeedOptionsMatchLimits(): void
    {
        $Options = json_decode(IPS_GetVariable(IPS_GetObjectIDByIdent(Variables::Speed, $this->InstanceID))['VariablePresentation']['OPTIONS'], true);
        $this->assertSame(range(0, \MS35\Limits::MaxSpeed), array_column($Options, 'Value'));
    }

    public function testInvalidParametersAreRejectedBeforeSending(): void
    {
        $Intf = IPS\InstanceManager::getInstanceInterface($this->InstanceID);
        $Message = $Intf->Translate('Invalid parameter') . PHP_EOL;
        $Calls = [
            'SetSpeed(8)'          => fn () => $Intf->SetSpeed(8),
            'SetSpeed(-1)'         => fn () => $Intf->SetSpeed(-1),
            'SetBrightness(4)'     => fn () => $Intf->SetBrightness(4),
            'SetRGB(256,0,0)'      => fn () => $Intf->SetRGB(256, 0, 0),
            'RunProgram(10)'       => fn () => $Intf->RunProgram(10),
            'SetProgram(7)'        => fn () => $Intf->SetProgram(7, '[{"R":1,"G":2,"B":3,"H":4,"F":5}]'),
            'SetProgram(8,object)' => fn () => $Intf->SetProgram(8, '{"R":1,"G":2,"B":3,"H":4,"F":5}'),
        ];
        foreach ($Calls as $Name => $Call) {
            ob_start();
            $Result = $Call();
            $this->assertSame($Message, ob_get_clean(), $Name);
            $this->assertFalse($Result, $Name);
        }
    }

    public function testErrorWithoutParentIsReportedOnce(): void
    {
        $Intf = IPS\InstanceManager::getInstanceInterface($this->InstanceID);
        ob_start();
        $Result = $Intf->SetRGB(255, 0, 0);
        $this->assertSame($Intf->Translate('Instance has no active parent.') . PHP_EOL, ob_get_clean());
        $this->assertFalse($Result);
        $this->assertSame(IS_INACTIVE, IPS_GetInstance($this->InstanceID)['InstanceStatus']);
    }

    public function testInstanceFunctionsDoNotCollideWithPhpFunctions(): void
    {
        $Internal = get_defined_functions()['internal'];
        $Methods = (new ReflectionClass(IPS\InstanceManager::getInstanceInterface($this->InstanceID)))->getMethods(ReflectionMethod::IS_PUBLIC);
        $this->assertNotEmpty($Methods);
        foreach ($Methods as $Method) {
            $Function = strtolower('MS35_' . $Method->getName());
            $this->assertNotContains($Function, $Internal, $Function . ' kollidiert mit einer PHP-Funktion');
        }
    }

    /**
     * @return array<string,int> Ident => VariablenID
     */
    private function Variables(): array
    {
        $Result = [];
        foreach (IPS_GetChildrenIDs($this->InstanceID) as $ChildID) {
            $Object = IPS_GetObject($ChildID);
            if ($Object['ObjectType'] == OBJECTTYPE_VARIABLE) {
                $Result[$Object['ObjectIdent']] = $ChildID;
            }
        }
        $this->assertNotEmpty($Result);
        return $Result;
    }

    private function assertParameterType(array $Spec, mixed $Value, int $VariableType, string $Where): void
    {
        switch ($Spec['type']) {
            case 'bool':
                $this->assertIsBool($Value, $Where);
                break;
            case 'int':
                $this->assertIsInt($Value, $Where);
                break;
            case 'string':
                $this->assertIsString($Value, $Where);
                break;
            case 'json-list':
                $this->assertIsString($Value, $Where . ' (JSON-String erwartet)');
                $List = json_decode($Value, true, 512, JSON_THROW_ON_ERROR);
                $this->assertIsArray($List, $Where);
                $this->assertNotEmpty($List, $Where);
                $Values = [];
                foreach ($List as $Index => $Entry) {
                    foreach ($Entry as $Key => $EntryValue) {
                        $this->assertArrayHasKey($Key, $Spec['entry'], $Where . '[' . $Index . ']: ' . $Key . ' unbekannt');
                        $this->assertEntryType($Spec['entry'][$Key], $EntryValue, $VariableType, $Where . '[' . $Index . ']:' . $Key);
                    }
                    $Values[] = $Entry['Value'];
                }
                $this->assertSame(count($Values), count(array_unique($Values, SORT_REGULAR)), $Where . ': doppelte Werte');
                break;
            default:
                $this->fail('Unbekannter Typ ' . $Spec['type']);
        }
    }

    private function assertEntryType(array $Spec, mixed $Value, int $VariableType, string $Where): void
    {
        switch ($Spec['type']) {
            case 'bool':
                $this->assertIsBool($Value, $Where);
                break;
            case 'string':
                $this->assertIsString($Value, $Where);
                break;
            case 'int':
                $this->assertIsInt($Value, $Where);
                $this->assertGreaterThanOrEqual($Spec['min'], $Value, $Where);
                $this->assertLessThanOrEqual($Spec['max'], $Value, $Where);
                break;
            case 'variableType':
                match ($VariableType) {
                    self::TypeBoolean => $this->assertIsBool($Value, $Where),
                    self::TypeInteger => $this->assertIsInt($Value, $Where),
                    self::TypeFloat   => $this->assertIsFloat($Value, $Where),
                    self::TypeString  => $this->assertIsString($Value, $Where),
                };
                break;
            default:
                $this->fail('Unbekannter Typ ' . $Spec['type']);
        }
    }
}
