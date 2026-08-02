<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Tests\Unit\Parser;

use DavidKohr\AiImageTransparency\Parser\C2paPresenceParser;
use PHPUnit\Framework\TestCase;

final class C2paPresenceParserTest extends TestCase
{
    /**
     * @var string
     */
    private $tmpFile = '';

    protected function tearDown(): void
    {
        if ($this->tmpFile !== '' && is_file($this->tmpFile)) {
            unlink($this->tmpFile);
        }
        parent::tearDown();
    }

    private function fileWith(string $contents): string
    {
        $this->tmpFile = (string)tempnam(sys_get_temp_dir(), 'aic2pa');
        file_put_contents($this->tmpFile, $contents);
        return $this->tmpFile;
    }

    public function testDetectsC2paWhenJumbfAndC2paMarkersPresent(): void
    {
        $path = $this->fileWith("\x00\x00\x00\x1Cjumb\x00\x00c2pa manifest store data");

        self::assertTrue((new C2paPresenceParser())->parse($path)['present']);
    }

    public function testNotPresentWhenOnlyC2paStringWithoutJumbf(): void
    {
        $path = $this->fileWith('the text mentions c2pa but has no box marker');

        self::assertFalse((new C2paPresenceParser())->parse($path)['present']);
    }

    public function testNotPresentForPlainFile(): void
    {
        $path = $this->fileWith('an ordinary file with no provenance data');

        self::assertFalse((new C2paPresenceParser())->parse($path)['present']);
    }
}
