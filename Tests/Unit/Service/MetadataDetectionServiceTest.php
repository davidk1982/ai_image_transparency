<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Tests\Unit\Service;

use DavidKohr\AiImageTransparency\Parser\C2paPresenceParser;
use DavidKohr\AiImageTransparency\Parser\ExifParser;
use DavidKohr\AiImageTransparency\Parser\IptcParser;
use DavidKohr\AiImageTransparency\Parser\XmpParser;
use DavidKohr\AiImageTransparency\Service\C2paVerificationResult;
use DavidKohr\AiImageTransparency\Service\C2paVerifierInterface;
use DavidKohr\AiImageTransparency\Service\MetadataDetectionService;
use PHPUnit\Framework\TestCase;

final class MetadataDetectionServiceTest extends TestCase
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

    private function service(?C2paVerifierInterface $verifier = null): MetadataDetectionService
    {
        return new MetadataDetectionService(
            new ExifParser(),
            new IptcParser(),
            new XmpParser(),
            new C2paPresenceParser(),
            $verifier
        );
    }

    /**
     * A stub verifier that reports the given signature-valid state.
     */
    private function verifier(bool $signatureValid, bool $trustRequired = false): C2paVerifierInterface
    {
        return new class ($signatureValid, $trustRequired) implements C2paVerifierInterface {
            /** @var bool */
            private $signatureValid;

            /** @var bool */
            private $trustRequired;

            public function __construct(bool $signatureValid, bool $trustRequired)
            {
                $this->signatureValid = $signatureValid;
                $this->trustRequired = $trustRequired;
            }

            public function isAvailable(): bool
            {
                return true;
            }

            public function verify(string $absolutePath): ?C2paVerificationResult
            {
                $result = new C2paVerificationResult($this->signatureValid, false, null, null, null, [], [], []);

                return $this->trustRequired ? $result->withTrustRequired() : $result;
            }
        };
    }

    private function fileWith(string $contents): string
    {
        $this->tmpFile = (string)tempnam(sys_get_temp_dir(), 'aidet');
        file_put_contents($this->tmpFile, $contents);
        return $this->tmpFile;
    }

    private function xmp(string $body): string
    {
        return '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            . '<rdf:Description xmlns:Iptc4xmpExt="http://iptc.org/std/Iptc4xmpExt/2008-02-29/" xmlns:xmp="http://ns.adobe.com/xap/1.0/">'
            . $body
            . '</rdf:Description></rdf:RDF></x:xmpmeta>';
    }

    private function digitalSourceType(string $code): string
    {
        return '<Iptc4xmpExt:DigitalSourceType>http://cv.iptc.org/newscodes/digitalsourcetype/' . $code
            . '</Iptc4xmpExt:DigitalSourceType>';
    }

    public function testTrainedAlgorithmicMediaIsFullyGenerated(): void
    {
        $result = $this->service()->detect($this->fileWith($this->xmp($this->digitalSourceType('trainedAlgorithmicMedia'))));

        self::assertSame(MetadataDetectionService::STATUS_GENERATED, $result->getStatus());
        self::assertSame(90, $result->getConfidence());
        self::assertSame('xmp', $result->getSource());
    }

    public function testCompositeIsPartiallyModified(): void
    {
        $result = $this->service()->detect($this->fileWith($this->xmp($this->digitalSourceType('compositeWithTrainedAlgorithmicMedia'))));

        self::assertSame(MetadataDetectionService::STATUS_MODIFIED, $result->getStatus());
    }

    public function testDigitalCaptureIsOriginal(): void
    {
        $result = $this->service()->detect($this->fileWith($this->xmp($this->digitalSourceType('digitalCapture'))));

        self::assertSame(MetadataDetectionService::STATUS_ORIGINAL, $result->getStatus());
        self::assertSame(70, $result->getConfidence());
    }

    public function testKnownToolAloneDoesNotDecideStatusButIsRecorded(): void
    {
        $result = $this->service()->detect($this->fileWith($this->xmp('<xmp:CreatorTool>Midjourney v6</xmp:CreatorTool>')));

        self::assertNull($result->getStatus());
        self::assertSame('Midjourney', $result->getTool());
    }

    public function testAppleCleanUpIsRecordedAsTool(): void
    {
        $result = $this->service()->detect($this->fileWith($this->xmp(
            $this->digitalSourceType('compositeWithTrainedAlgorithmicMedia')
            . '<xmp:CreatorTool>26.0.1</xmp:CreatorTool>'
            . '<xmpMM:History><rdf:Seq><rdf:li stEvt:softwareAgent="Apple Photos Clean Up"/></rdf:Seq></xmpMM:History>'
        )));

        self::assertSame(MetadataDetectionService::STATUS_MODIFIED, $result->getStatus());
        self::assertSame('Apple Photos Clean Up', $result->getTool());
    }

    public function testVersionNumberAloneIsNotRecordedAsTool(): void
    {
        $result = $this->service()->detect($this->fileWith($this->xmp('<xmp:CreatorTool>26.0.1</xmp:CreatorTool>')));

        self::assertSame('', $result->getTool());
    }

    public function testFirstNamedToolIsRecordedWhenNoKnownAiToolMatches(): void
    {
        $result = $this->service()->detect($this->fileWith($this->xmp(
            '<xmp:CreatorTool>26.0.1</xmp:CreatorTool>'
            . '<xmpMM:History><rdf:Seq><rdf:li stEvt:softwareAgent="Some Editor 3.1"/></rdf:Seq></xmpMM:History>'
        )));

        self::assertSame('Some Editor 3.1', $result->getTool());
    }

    public function testC2paPresenceIsReportedWithoutDecidingStatus(): void
    {
        $result = $this->service()->detect($this->fileWith("\x00jumb\x00 c2pa store " . $this->xmp('')));

        self::assertTrue($result->hasC2pa());
        self::assertNull($result->getStatus());
        self::assertSame('c2pa', $result->getSource());
    }

    public function testC2paCorroborationRaisesConfidence(): void
    {
        $contents = "\x00jumb\x00 c2pa store "
            . $this->xmp($this->digitalSourceType('trainedAlgorithmicMedia'));
        $result = $this->service()->detect($this->fileWith($contents));

        self::assertSame(MetadataDetectionService::STATUS_GENERATED, $result->getStatus());
        self::assertTrue($result->hasC2pa());
        // 90 (self-declared) + 5 (C2PA corroboration), capped at 95.
        self::assertSame(95, $result->getConfidence());
        self::assertSame('xmp', $result->getSource());
    }

    public function testPlainFileYieldsNoFinding(): void
    {
        $result = $this->service()->detect($this->fileWith('nothing to see here'));

        self::assertNull($result->getStatus());
        self::assertFalse($result->hasC2pa());
        self::assertSame('none', $result->getSource());
        self::assertSame('', $result->getTool());
    }

    public function testVerifiedC2paRaisesConfidenceTo100(): void
    {
        $contents = "\x00jumb\x00 c2pa store "
            . $this->xmp($this->digitalSourceType('trainedAlgorithmicMedia'));
        $result = $this->service($this->verifier(true))->detect($this->fileWith($contents));

        self::assertSame(MetadataDetectionService::STATUS_GENERATED, $result->getStatus());
        self::assertTrue($result->isVerified());
        self::assertSame(100, $result->getConfidence());
        self::assertSame('c2pa', $result->getSource());
    }

    public function testUnverifiedC2paKeepsCorroboratedConfidence(): void
    {
        $contents = "\x00jumb\x00 c2pa store "
            . $this->xmp($this->digitalSourceType('trainedAlgorithmicMedia'));
        $result = $this->service($this->verifier(false))->detect($this->fileWith($contents));

        self::assertFalse($result->isVerified());
        self::assertSame(95, $result->getConfidence());
    }

    public function testUntrustedSignatureIsNotVerifiedWhenTrustIsRequired(): void
    {
        $contents = "\x00jumb\x00 c2pa store "
            . $this->xmp($this->digitalSourceType('trainedAlgorithmicMedia'));
        $result = $this->service($this->verifier(true, true))->detect($this->fileWith($contents));

        self::assertFalse($result->isVerified());
        self::assertSame(95, $result->getConfidence());
    }
}
