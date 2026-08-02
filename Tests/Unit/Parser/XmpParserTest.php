<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Tests\Unit\Parser;

use DavidKohr\AiImageTransparency\Parser\XmpParser;
use PHPUnit\Framework\TestCase;

final class XmpParserTest extends TestCase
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
        $this->tmpFile = (string)tempnam(sys_get_temp_dir(), 'aixmp');
        file_put_contents($this->tmpFile, $contents);
        return $this->tmpFile;
    }

    private function xmp(string $body): string
    {
        return "\xFF\xD8binaryprefix"
            . '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            . '<rdf:Description xmlns:Iptc4xmpExt="http://iptc.org/std/Iptc4xmpExt/2008-02-29/" xmlns:xmp="http://ns.adobe.com/xap/1.0/">'
            . $body
            . '</rdf:Description></rdf:RDF></x:xmpmeta>trailingbinary';
    }

    public function testExtractsGeneratedDigitalSourceType(): void
    {
        $path = $this->fileWith($this->xmp(
            '<Iptc4xmpExt:DigitalSourceType>http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia</Iptc4xmpExt:DigitalSourceType>'
        ));

        $result = (new XmpParser())->parse($path);

        self::assertSame('trainedalgorithmicmedia', $result['digitalSourceType']);
    }

    public function testCompositeIsDetectedNotConfusedWithTrained(): void
    {
        $path = $this->fileWith($this->xmp(
            '<Iptc4xmpExt:DigitalSourceType>http://cv.iptc.org/newscodes/digitalsourcetype/compositeWithTrainedAlgorithmicMedia</Iptc4xmpExt:DigitalSourceType>'
        ));

        $result = (new XmpParser())->parse($path);

        self::assertSame('compositewithtrainedalgorithmicmedia', $result['digitalSourceType']);
    }

    public function testExtractsCreatorTool(): void
    {
        $path = $this->fileWith($this->xmp('<xmp:CreatorTool>Midjourney v6.1</xmp:CreatorTool>'));

        $result = (new XmpParser())->parse($path);

        self::assertSame('Midjourney v6.1', $result['creatorTool']);
    }

    public function testDetectsC2paNamespace(): void
    {
        $path = $this->fileWith($this->xmp('<c2pa:manifest>x</c2pa:manifest>'));

        $result = (new XmpParser())->parse($path);

        self::assertTrue($result['hasC2pa']);
    }

    public function testReturnsEmptyWhenNoXmpPacket(): void
    {
        $path = $this->fileWith('just some bytes without any xmp packet');

        $result = (new XmpParser())->parse($path);

        self::assertNull($result['digitalSourceType']);
        self::assertNull($result['creatorTool']);
        self::assertFalse($result['hasC2pa']);
    }
}
