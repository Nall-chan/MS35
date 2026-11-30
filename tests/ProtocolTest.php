<?php

declare(strict_types=1);

use MS35\Command;
use MS35\Limits;
use MS35\Program;
use MS35\Protocol;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../libs/MS35Protocol.php';

/**
 * Prüft den Aufbau der Rahmen gegen echte Mitschnitte eines MS35 (Debug des SerialPort, 2026-11-30).
 */
class ProtocolTest extends TestCase
{
    /**
     * Gesendete Rahmen inkl. CRC, wie sie der Controller bestätigt hat.
     */
    public static function capturedFrames(): array
    {
        return [
            'Speed normal'      => [Protocol::SpeedFrame(0), '0b01000000000011bb'],
            'Speed 1/4'         => [Protocol::SpeedFrame(2), '0b04000000000044bb'],
            'Speed 1/8'         => [Protocol::SpeedFrame(3), '0b08000000000088bb'],
            'Brightness normal' => [Protocol::BrightnessFrame(1), '0c010000000000d1cd'],
            'Color off'         => [Protocol::ColorFrame(0), '01000000000000c010'],
            'Start program 2'   => [Protocol::ProgramControlFrame(Command::ProgramStart, 2), '0a01020000000011d2'],
        ];
    }

    #[DataProvider('capturedFrames')]
    public function testFrameMatchesCapture(string $Frame, string $Expected): void
    {
        $this->assertSame(Protocol::FrameLength, strlen($Frame));
        $this->assertSame($Expected, bin2hex(Protocol::AddCRC16($Frame)));
    }

    public function testIdentRequestMatchesCapture(): void
    {
        $this->assertSame('fd000000000000cf2c', bin2hex(Protocol::IdentRequest()));
    }

    public function testColorFrameLayout(): void
    {
        $this->assertSame('0100ff8001' . '0000', bin2hex(Protocol::ColorFrame(0xFF8001)));
        $this->assertSame([0xFF, 0x80, 0x01], Protocol::ColorToRGB(0xFF8001));
    }

    public function testSpeedFrameForAllLevels(): void
    {
        for ($Speed = 0; $Speed <= Limits::MaxSpeed; $Speed++) {
            $this->assertSame(2 ** $Speed, ord(Protocol::SpeedFrame($Speed)[1]));
        }
    }

    public function testBuildFrameRejectsOutOfRange(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Protocol::BuildFrame(Command::Speed, 256);
    }

    public function testBuildFrameRejectsTooManyParameters(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Protocol::BuildFrame(Command::Color, 1, 2, 3, 4, 5, 6, 7);
    }

    public function testUserProgramFrames(): void
    {
        $Slots = Protocol::ParseProgramData('[{"R":255,"G":0,"B":0,"H":3,"F":4},{"R":0,"G":0,"B":255,"H":5,"F":6}]');
        $this->assertIsArray($Slots);
        $this->assertSame(
            ['04020000000000', '0501ff00000403', '05020000ff0605'],
            array_map('bin2hex', Protocol::UserProgramFrames(Program::User2, $Slots))
        );
        $this->assertSame('02', bin2hex(Protocol::UserProgramFrames(Program::User1, $Slots)[0][0]));
        $this->assertSame('03', bin2hex(Protocol::UserProgramFrames(Program::User1, $Slots)[1][0]));
    }

    public static function invalidProgramData(): array
    {
        $Slot = '{"R":1,"G":2,"B":3,"H":4,"F":5}';
        return [
            'no json'        => ['abc'],
            'object'         => [$Slot],
            'empty list'     => ['[]'],
            'too many'       => ['[' . implode(',', array_fill(0, Limits::MaxProgramSlots + 1, $Slot)) . ']'],
            'missing key'    => ['[{"R":1,"G":2,"B":3,"H":4}]'],
            'out of range'   => ['[{"R":256,"G":2,"B":3,"H":4,"F":5}]'],
            'negative'       => ['[{"R":-1,"G":2,"B":3,"H":4,"F":5}]'],
            'float'          => ['[{"R":1.5,"G":2,"B":3,"H":4,"F":5}]'],
            'string value'   => ['[{"R":"1","G":2,"B":3,"H":4,"F":5}]'],
            'slot no object' => ['[1]'],
            'second invalid' => ['[' . $Slot . ',{"R":300,"G":2,"B":3,"H":4,"F":5}]'],
        ];
    }

    #[DataProvider('invalidProgramData')]
    public function testParseProgramDataRejects(string $Data): void
    {
        $this->assertFalse(Protocol::ParseProgramData($Data));
    }

    public function testParseProgramDataAcceptsMaximum(): void
    {
        $Data = json_encode(array_fill(0, Limits::MaxProgramSlots, ['R' => 255, 'G' => 0, 'B' => 0, 'H' => 255, 'F' => 0]));
        $Slots = Protocol::ParseProgramData($Data);
        $this->assertIsArray($Slots);
        $this->assertCount(Limits::MaxProgramSlots, $Slots);
        $this->assertSame(['R' => 255, 'G' => 0, 'B' => 0, 'F' => 0, 'H' => 255], $Slots[0]);
    }
}
