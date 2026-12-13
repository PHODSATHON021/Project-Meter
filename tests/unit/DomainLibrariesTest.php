<?php

declare(strict_types=1);

use App\Libraries\Ulid;
use App\Libraries\Utc;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class DomainLibrariesTest extends CIUnitTestCase
{
    public function testUlidGenerationAndValidation(): void
    {
        $id1 = Ulid::generate();
        $id2 = Ulid::generate();

        $this->assertSame(26, strlen($id1));
        $this->assertTrue(Ulid::isValid($id1));
        $this->assertTrue(Ulid::isValid($id2));
        $this->assertNotSame($id1, $id2);
        $this->assertFalse(Ulid::isValid('invalid-ulid-string'));
    }

    public function testUtcParseAndIsoRoundTrip(): void
    {
        $dbUtc = Utc::parse('2026-12-06T19:00:00+07:00');
        $this->assertSame('2026-12-06 12:00:00.000', $dbUtc);
        $this->assertSame('2026-12-06T12:00:00.000Z', Utc::iso($dbUtc));
        $this->assertNull(Utc::parse('2026-12-06 12:00:00')); // ไม่มี timezone ต้องปฏิเสธ
    }

    public function testNodeRedFlowJsonStructure(): void
    {
        $path = ROOTPATH . 'gateway/nodered/flows_lovetreecamp.json';
        $this->assertFileExists($path);

        $nodes = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($nodes);

        $jsonText = (string) file_get_contents($path);
        $this->assertStringContainsString('/sync-state', $jsonText);
        $this->assertStringContainsString('/commands', $jsonText);
        $this->assertStringContainsString('/batch', $jsonText);
        $this->assertStringContainsString('switch/', $jsonText);
        $this->assertStringContainsString('toWh', $jsonText);
    }
}
