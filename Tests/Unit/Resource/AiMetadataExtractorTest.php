<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Tests\Unit\Resource;

use DavidKohr\AiImageTransparency\Parser\C2paPresenceParser;
use DavidKohr\AiImageTransparency\Parser\ExifParser;
use DavidKohr\AiImageTransparency\Parser\IptcParser;
use DavidKohr\AiImageTransparency\Parser\XmpParser;
use DavidKohr\AiImageTransparency\Resource\AiMetadataExtractor;
use DavidKohr\AiImageTransparency\Service\MetadataDetectionService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Resource\File;

final class AiMetadataExtractorTest extends TestCase
{
    private string $tmpFile = '';

    protected function tearDown(): void
    {
        if ($this->tmpFile !== '' && is_file($this->tmpFile)) {
            unlink($this->tmpFile);
        }
        parent::tearDown();
    }

    #[Test]
    public function versionOnlyToolFromAnEarlierScanIsCleared(): void
    {
        $data = $this->extract('', ['ai_tool' => '26.0.1']);

        self::assertSame('', $data['ai_tool']);
    }

    #[Test]
    public function namedToolFromAnEarlierScanIsKept(): void
    {
        $data = $this->extract('', ['ai_tool' => 'Adobe Photoshop CC (Windows)']);

        self::assertArrayNotHasKey('ai_tool', $data);
    }

    #[Test]
    public function detectedToolIsWritten(): void
    {
        $data = $this->extract('<xmp:CreatorTool>Midjourney v6</xmp:CreatorTool>', ['ai_tool' => '26.0.1']);

        self::assertSame('Midjourney', $data['ai_tool']);
    }

    /**
     * @param array<string, mixed> $previous
     * @return array<string, mixed>
     */
    private function extract(string $xmpBody, array $previous): array
    {
        $this->tmpFile = (string)tempnam(sys_get_temp_dir(), 'aiext');
        file_put_contents(
            $this->tmpFile,
            '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            . '<rdf:Description xmlns:xmp="http://ns.adobe.com/xap/1.0/">' . $xmpBody
            . '</rdf:Description></rdf:RDF></x:xmpmeta>'
        );
        $file = $this->createMock(File::class);
        $file->method('getForLocalProcessing')->willReturn($this->tmpFile);

        $subject = new AiMetadataExtractor(new MetadataDetectionService(
            new ExifParser(),
            new IptcParser(),
            new XmpParser(),
            new C2paPresenceParser(),
            null
        ));

        return $subject->extractMetaData($file, $previous);
    }
}
