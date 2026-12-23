<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Tests\Unit\Resource;

use DavidKohr\AiImageTransparency\Parser\C2paPresenceParser;
use DavidKohr\AiImageTransparency\Parser\ExifParser;
use DavidKohr\AiImageTransparency\Parser\IptcParser;
use DavidKohr\AiImageTransparency\Parser\XmpParser;
use DavidKohr\AiImageTransparency\Resource\AiMetadataExtractor;
use DavidKohr\AiImageTransparency\Resource\ExtractedZeroValues;
use DavidKohr\AiImageTransparency\Service\C2paVerificationResult;
use DavidKohr\AiImageTransparency\Service\C2paVerifierInterface;
use DavidKohr\AiImageTransparency\Service\MetadataDetectionService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\MetaDataAspect;

final class AiMetadataExtractorTest extends TestCase
{
    private const C2PA_CONTENTS = "\x00jumb\x00 c2pa store";

    private string $tmpFile = '';

    private ExtractedZeroValues $zeroValues;

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TCA']['sys_file_metadata']['columns'] = ['creator_tool' => [], 'source' => []];
        $this->zeroValues = new ExtractedZeroValues();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TCA']);
        if ($this->tmpFile !== '' && is_file($this->tmpFile)) {
            unlink($this->tmpFile);
        }
        parent::tearDown();
    }

    #[Test]
    public function toolFromAnEarlierScanIsClearedWhenNoneIsDetected(): void
    {
        $data = $this->extract('', ['ai_tool' => 'Adobe Photoshop CC (Windows)']);

        self::assertSame('', $data['ai_tool']);
    }

    #[Test]
    public function detectedToolIsWritten(): void
    {
        $data = $this->extract('<xmp:CreatorTool>Midjourney v6</xmp:CreatorTool>', ['ai_tool' => '26.0.1']);

        self::assertSame('Midjourney', $data['ai_tool']);
    }

    #[Test]
    public function scannedImageWithoutAiGetsStatusNoAi(): void
    {
        $data = $this->extract('', []);

        self::assertSame(MetadataDetectionService::STATUS_ORIGINAL, $data['ai_status']);
        self::assertSame(0, $data['ai_confidence']);
        self::assertSame('none', $data['ai_detection_source']);
    }

    #[Test]
    public function unreadableFileReturnsNothing(): void
    {
        $file = $this->createMock(File::class);
        $file->method('getForLocalProcessing')->willReturn('/does/not/exist.jpg');
        $subject = new AiMetadataExtractor(new MetadataDetectionService(
            new ExifParser(),
            new IptcParser(),
            new XmpParser(),
            new C2paPresenceParser(),
            null
        ), $this->zeroValues);

        self::assertSame([], $subject->extractMetaData($file, []));
    }

    #[Test]
    public function zeroValuesAreRememberedForTheCoreIndexer(): void
    {
        $this->extract('', [['width' => 10]]);

        self::assertSame(
            ['ai_status' => 0, 'ai_confidence' => 0, 'ai_tool' => '', 'ai_has_c2pa' => 0, 'ai_c2pa_verified' => 0],
            $this->zeroValues->take(42)
        );
    }

    #[Test]
    public function zeroValuesAreNotRememberedForARescan(): void
    {
        $this->extract('', ['ai_status' => 2]);

        self::assertSame([], $this->zeroValues->take(42));
    }

    #[Test]
    public function nonZeroValuesAreNotRemembered(): void
    {
        $this->extractC2pa('OpenAI OpCo, LLC', [[]]);

        self::assertSame([], $this->zeroValues->take(42));
    }

    #[Test]
    public function extractorRunsAndMergesAfterCausalExtractor(): void
    {
        $subject = new AiMetadataExtractor(new MetadataDetectionService(
            new ExifParser(),
            new IptcParser(),
            new XmpParser(),
            new C2paPresenceParser(),
            null
        ), new ExtractedZeroValues());

        self::assertLessThan(50, $subject->getExecutionPriority());
        self::assertLessThan(50, $subject->getPriority());
    }

    #[Test]
    public function creatorToolAndSourceAreFilledFromTheManifest(): void
    {
        $data = $this->extractC2pa('OpenAI OpCo, LLC');

        self::assertSame('ChatGPT', $data['creator_tool']);
        self::assertSame('ChatGPT (OpenAI)', $data['source']);
    }

    #[Test]
    public function unknownSignerIsUsedAsIs(): void
    {
        self::assertSame('ChatGPT (Example Corp)', $this->extractC2pa('Example Corp')['source']);
    }

    #[Test]
    public function signerNamingTheToolIsNotRepeated(): void
    {
        self::assertSame('ChatGPT', $this->extractC2pa('chatgpt')['source']);
    }

    #[Test]
    public function sourceIsTheToolWithoutSigner(): void
    {
        self::assertSame('ChatGPT', $this->extractC2pa(null)['source']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: array<int|string, mixed>}>
     */
    public static function filledFieldProvider(): array
    {
        return [
            'stored record' => [['creator_tool' => 'Photoshop', 'source' => 'Agency'], []],
            'earlier extractor result' => [[], [['width' => 10], ['creator_tool' => 'Photoshop', 'source' => 'Agency']]],
            'flat record of a rescan' => [[], ['creator_tool' => 'Photoshop', 'source' => 'Agency']],
        ];
    }

    /**
     * @param array<string, mixed> $stored
     * @param array<int|string, mixed> $previous
     */
    #[Test]
    #[DataProvider('filledFieldProvider')]
    public function filledFieldsAreNotOverwritten(array $stored, array $previous): void
    {
        $data = $this->extractC2pa('OpenAI OpCo, LLC', $previous, $stored);

        self::assertArrayNotHasKey('creator_tool', $data);
        self::assertArrayNotHasKey('source', $data);
    }

    #[Test]
    public function fieldsWithoutTcaColumnAreNotReturned(): void
    {
        $GLOBALS['TCA']['sys_file_metadata']['columns'] = [];

        $data = $this->extractC2pa('OpenAI OpCo, LLC');

        self::assertArrayNotHasKey('creator_tool', $data);
        self::assertArrayNotHasKey('source', $data);
    }

    #[Test]
    public function nothingIsFilledWithoutAValidManifest(): void
    {
        $data = $this->extractC2pa('OpenAI OpCo, LLC', [], [], false);

        self::assertArrayNotHasKey('creator_tool', $data);
        self::assertArrayNotHasKey('source', $data);
    }

    #[Test]
    public function nothingIsFilledWithoutAManifest(): void
    {
        $data = $this->extract('<xmp:CreatorTool>Midjourney v6</xmp:CreatorTool>', []);

        self::assertArrayNotHasKey('creator_tool', $data);
        self::assertArrayNotHasKey('source', $data);
    }

    /**
     * @param array<int|string, mixed> $previous
     * @param array<string, mixed> $stored
     * @return array<string, mixed>
     */
    private function extractC2pa(?string $issuer, array $previous = [], array $stored = [], bool $signatureValid = true): array
    {
        $verifier = new class ($issuer, $signatureValid) implements C2paVerifierInterface {
            public function __construct(private readonly ?string $issuer, private readonly bool $signatureValid)
            {
            }

            public function isAvailable(): bool
            {
                return true;
            }

            public function verify(string $absolutePath): ?C2paVerificationResult
            {
                return new C2paVerificationResult(
                    $this->signatureValid,
                    false,
                    $this->issuer,
                    null,
                    'OpenAI Media Service API',
                    [],
                    ['http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia'],
                    [],
                    ['ChatGPT']
                );
            }
        };

        return $this->extractFrom(self::C2PA_CONTENTS, $previous, $stored, $verifier);
    }

    /**
     * @param array<int|string, mixed> $previous
     * @return array<string, mixed>
     */
    private function extract(string $xmpBody, array $previous): array
    {
        return $this->extractFrom(
            '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            . '<rdf:Description xmlns:xmp="http://ns.adobe.com/xap/1.0/">' . $xmpBody
            . '</rdf:Description></rdf:RDF></x:xmpmeta>',
            $previous,
            [],
            null
        );
    }

    /**
     * @param array<int|string, mixed> $previous
     * @param array<string, mixed> $stored
     * @return array<string, mixed>
     */
    private function extractFrom(string $contents, array $previous, array $stored, ?C2paVerifierInterface $verifier): array
    {
        $this->tmpFile = (string)tempnam(sys_get_temp_dir(), 'aiext');
        file_put_contents($this->tmpFile, $contents);
        $metaData = $this->createMock(MetaDataAspect::class);
        $metaData->method('get')->willReturn($stored);
        $file = $this->createMock(File::class);
        $file->method('getForLocalProcessing')->willReturn($this->tmpFile);
        $file->method('getMetaData')->willReturn($metaData);
        $file->method('getUid')->willReturn(42);

        $subject = new AiMetadataExtractor(new MetadataDetectionService(
            new ExifParser(),
            new IptcParser(),
            new XmpParser(),
            new C2paPresenceParser(),
            $verifier
        ), $this->zeroValues);

        return $subject->extractMetaData($file, $previous);
    }
}
