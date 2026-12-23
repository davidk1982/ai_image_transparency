<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Tests\Unit\Service;

use DavidKohr\AiImageTransparency\Service\C2paVerificationService;
use PHPUnit\Framework\TestCase;

/**
 * Tests the pure JSON parsing of c2patool's `--detailed` output. The fixture was
 * captured from real c2patool 0.9.12 output on a signed public test image.
 */
final class C2paVerificationServiceTest extends TestCase
{
    private function service(): C2paVerificationService
    {
        // Explicit args bypass ExtensionConfiguration (no TYPO3 runtime needed).
        return new C2paVerificationService('c2patool', '');
    }

    public function testParsesValidDetailedManifest(): void
    {
        $json = (string)file_get_contents(__DIR__ . '/../../Fixtures/c2patool-valid-detailed.json');
        $result = $this->service()->parseManifestJson($json);

        self::assertTrue($result->isSignatureValid());
        self::assertFalse($result->isTrustValidated());
        self::assertSame('C2PA Test Signing Cert', $result->getIssuer());
        self::assertSame(strtotime('2023-01-24T14:48:56+00:00'), $result->getSignedAt());
        self::assertSame(['c2pa.opened', 'c2pa.color_adjustments'], $result->getEditActions());
        self::assertSame([], $result->getDigitalSourceTypes());
    }

    public function testParsesCurrentFormatManifest(): void
    {
        // c2patool >= 0.2x: validation_state instead of validation_status.
        $json = (string)file_get_contents(__DIR__ . '/../../Fixtures/c2patool-0.27-valid-detailed.json');
        $result = $this->service()->parseManifestJson($json);

        self::assertTrue($result->isSignatureValid());
        self::assertFalse($result->isTrustValidated());
        self::assertSame('C2PA Test Signing Cert', $result->getIssuer());
        self::assertSame(['c2pa.opened', 'c2pa.color_adjustments'], $result->getEditActions());
    }

    public function testCurrentFormatTrustedStateIsTrusted(): void
    {
        $json = (string)json_encode([
            'active_manifest' => 'm1',
            'manifests' => ['m1' => ['signature' => ['issuer' => 'X']]],
            'validation_state' => 'Trusted',
        ]);
        $result = $this->service()->parseManifestJson($json);

        self::assertTrue($result->isSignatureValid());
        self::assertTrue($result->isTrustValidated());
    }

    public function testCurrentFormatInvalidStateIsNotSignatureValid(): void
    {
        $json = (string)json_encode([
            'active_manifest' => 'm1',
            'manifests' => ['m1' => ['signature' => ['issuer' => 'X']]],
            'validation_state' => 'Invalid',
        ]);
        $result = $this->service()->parseManifestJson($json);

        self::assertFalse($result->isSignatureValid());
    }

    /**
     * @param array<int, string> $success
     * @param array<int, string> $failure
     */
    private function currentFormat(array $success, array $failure): string
    {
        $entries = static fn(array $codes): array => array_map(static fn(string $code): array => ['code' => $code], $codes);

        return (string)json_encode([
            'active_manifest' => 'm1',
            'manifests' => ['m1' => ['signature' => ['issuer' => 'Google LLC']]],
            'validation_state' => 'Invalid',
            'validation_results' => ['activeManifest' => ['success' => $entries($success), 'failure' => $entries($failure)]],
        ]);
    }

    public function testClaimIsIntactWhenOnlyTheImageDataChanged(): void
    {
        $result = $this->service()->parseManifestJson($this->currentFormat(
            ['claimSignature.validated', 'assertion.hashedURI.match'],
            ['signingCredential.untrusted', 'assertion.dataHash.mismatch']
        ));

        self::assertFalse($result->isSignatureValid());
        self::assertTrue($result->isClaimIntact());
        self::assertFalse($result->isVerified());
    }

    public function testClaimIsNotIntactWhenAnAssertionWasChanged(): void
    {
        $result = $this->service()->parseManifestJson($this->currentFormat(
            ['claimSignature.validated'],
            ['assertion.dataHash.mismatch', 'assertion.hashedURI.mismatch']
        ));

        self::assertFalse($result->isClaimIntact());
    }

    public function testClaimIsNotIntactWithoutAValidClaimSignature(): void
    {
        $result = $this->service()->parseManifestJson($this->currentFormat(
            [],
            ['claimSignature.mismatch']
        ));

        self::assertFalse($result->isClaimIntact());
    }

    public function testLegacyFormatClaimIsIntactWhenOnlyTheImageDataChanged(): void
    {
        $json = (string)json_encode([
            'active_manifest' => 'm1',
            'manifests' => ['m1' => ['signature' => ['issuer' => 'X']]],
            'validation_status' => [
                ['code' => 'claimSignature.validated'],
                ['code' => 'assertion.dataHash.mismatch'],
            ],
        ]);
        $result = $this->service()->parseManifestJson($json);

        self::assertFalse($result->isSignatureValid());
        self::assertTrue($result->isClaimIntact());
    }

    public function testValidSignatureMeansAnIntactClaim(): void
    {
        $json = (string)file_get_contents(__DIR__ . '/../../Fixtures/c2patool-0.27-openai-detailed.json');

        self::assertTrue($this->service()->parseManifestJson($json)->isClaimIntact());
    }

    /**
     * @param array<int, array<string, mixed>> $ingredients
     * @return array<string, mixed>
     */
    private function manifestWith(string $digitalSourceType, array $ingredients): array
    {
        $store = ['c2pa.actions.v2' => ['actions' => [[
            'action' => 'c2pa.created',
            'digitalSourceType' => 'http://cv.iptc.org/newscodes/digitalsourcetype/' . $digitalSourceType,
        ]]]];
        foreach ($ingredients as $index => $ingredient) {
            $store['c2pa.ingredient.v3' . ($index > 0 ? '__' . $index : '')] = $ingredient;
        }

        return ['assertion_store' => $store, 'signature' => ['issuer' => 'X']];
    }

    /**
     * @param array<string, array<string, mixed>> $manifests
     */
    private function basedOnInputImage(array $manifests): bool
    {
        $json = (string)json_encode([
            'active_manifest' => 'urn:c2pa:active',
            'manifests' => $manifests,
            'validation_state' => 'Valid',
        ]);

        return $this->service()->parseManifestJson($json)->isBasedOnInputImage();
    }

    public function testAiImageFromAnInputPhotoChainIsBasedOnAnInputImage(): void
    {
        self::assertTrue($this->basedOnInputImage([
            'urn:c2pa:active' => $this->manifestWith('trainedAlgorithmicMedia', [
                ['relationship' => 'inputTo', 'activeManifest' => ['url' => 'self#jumbf=/c2pa/urn:c2pa:earlier']],
            ]),
            'urn:c2pa:earlier' => $this->manifestWith('trainedAlgorithmicMedia', [
                ['relationship' => 'inputTo'],
            ]),
        ]));
    }

    public function testAiImageFromAPureAiImageIsNotBasedOnAnInputImage(): void
    {
        self::assertFalse($this->basedOnInputImage([
            'urn:c2pa:active' => $this->manifestWith('trainedAlgorithmicMedia', [
                ['relationship' => 'parentOf', 'activeManifest' => ['url' => 'self#jumbf=/c2pa/urn:c2pa:earlier']],
            ]),
            'urn:c2pa:earlier' => $this->manifestWith('trainedAlgorithmicMedia', []),
        ]));
    }

    public function testAiImageFromACameraPhotoIsBasedOnAnInputImage(): void
    {
        self::assertTrue($this->basedOnInputImage([
            'urn:c2pa:active' => $this->manifestWith('trainedAlgorithmicMedia', [
                ['relationship' => 'parentOf', 'activeManifest' => ['url' => 'self#jumbf=/c2pa/urn:c2pa:camera']],
            ]),
            'urn:c2pa:camera' => $this->manifestWith('digitalCapture', []),
        ]));
    }

    public function testAiImageWithoutIngredientsIsNotBasedOnAnInputImage(): void
    {
        self::assertFalse($this->basedOnInputImage([
            'urn:c2pa:active' => $this->manifestWith('trainedAlgorithmicMedia', []),
        ]));
    }

    public function testComponentIngredientIsNotAnInputImage(): void
    {
        self::assertFalse($this->basedOnInputImage([
            'urn:c2pa:active' => $this->manifestWith('trainedAlgorithmicMedia', [
                ['relationship' => 'componentOf'],
            ]),
        ]));
    }

    public function testDefaultFormatIngredientsAreRead(): void
    {
        $manifest = $this->manifestWith('trainedAlgorithmicMedia', []);
        $manifest['ingredients'] = [['relationship' => 'parentOf', 'active_manifest' => 'urn:c2pa:camera']];

        self::assertTrue($this->basedOnInputImage([
            'urn:c2pa:active' => $manifest,
            'urn:c2pa:camera' => $this->manifestWith('digitalCapture', []),
        ]));
    }

    public function testOpenAiManifestIsNotBasedOnAnInputImage(): void
    {
        $json = (string)file_get_contents(__DIR__ . '/../../Fixtures/c2patool-0.27-openai-detailed.json');

        self::assertFalse($this->service()->parseManifestJson($json)->isBasedOnInputImage());
    }

    public function testEmptyOutputIsInvalid(): void
    {
        $result = $this->service()->parseManifestJson('');

        self::assertFalse($result->isSignatureValid());
        self::assertFalse($result->isTrustValidated());
    }

    public function testNonJsonErrorIsInvalid(): void
    {
        $result = $this->service()->parseManifestJson('Error: claim could not be converted from CBOR');

        self::assertFalse($result->isSignatureValid());
    }

    public function testFailureCodeIsNotSignatureValid(): void
    {
        $json = json_encode([
            'active_manifest' => 'm1',
            'manifests' => ['m1' => ['signature' => ['issuer' => 'X']]],
            'validation_status' => [
                ['code' => 'claimSignature.validated'],
                ['code' => 'signingCredential.untrusted'],
            ],
        ]);
        $result = $this->service()->parseManifestJson((string)$json);

        // A failure code present -> overall not signature-valid.
        self::assertFalse($result->isSignatureValid());
    }

    public function testValidUntrustedSignatureIsVerifiedWithoutTrustCheck(): void
    {
        $result = $this->service()->parseManifestJson($this->currentFormatJson('Valid'));

        self::assertTrue($result->isVerified());
    }

    public function testValidUntrustedSignatureIsNotVerifiedWhenTrustIsRequired(): void
    {
        $result = $this->service()->parseManifestJson($this->currentFormatJson('Valid'))->withTrustRequired();

        self::assertTrue($result->isSignatureValid());
        self::assertFalse($result->isVerified());
    }

    public function testTrustedSignatureIsVerifiedWhenTrustIsRequired(): void
    {
        $result = $this->service()->parseManifestJson($this->currentFormatJson('Trusted'))->withTrustRequired();

        self::assertTrue($result->isVerified());
    }

    public function testInvalidSignatureIsNeverVerified(): void
    {
        $result = $this->service()->parseManifestJson($this->currentFormatJson('Invalid'));

        self::assertFalse($result->isVerified());
    }

    public function testVerifyPassesTrustAnchorsToTheTrustSubcommand(): void
    {
        $dir = sys_get_temp_dir() . '/ait-c2pa-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $binary = $dir . '/c2patool';
        $anchors = $dir . '/anchors.pem';
        $image = $dir . '/image.jpg';
        file_put_contents($anchors, 'pem');
        file_put_contents($image, 'jpg');
        file_put_contents(
            $binary,
            "#!/bin/sh\n"
            . "if [ \"\$1\" = \"--version\" ]; then echo 'c2patool 0.27.4'; exit 0; fi\n"
            . "if [ \"\$2\" = \"--detailed\" ] && [ \"\$3\" = \"trust\" ] && [ \"\$4\" = \"--trust_anchors\" ] && [ \"\$5\" = \"" . $anchors . "\" ]; then state=Trusted; else state=Valid; fi\n"
            . "echo '{\"active_manifest\":\"m1\",\"manifests\":{\"m1\":{}},\"validation_state\":\"'\$state'\"}'\n"
        );
        chmod($binary, 0755);

        try {
            $withTrust = (new C2paVerificationService($binary, $anchors))->verify($image);
            $withoutTrust = (new C2paVerificationService($binary, ''))->verify($image);
        } finally {
            array_map('unlink', [$binary, $anchors, $image]);
            rmdir($dir);
        }

        self::assertNotNull($withTrust);
        self::assertTrue($withTrust->isTrustValidated());
        self::assertTrue($withTrust->isVerified());
        self::assertNotNull($withoutTrust);
        self::assertFalse($withoutTrust->isTrustValidated());
        self::assertTrue($withoutTrust->isVerified());
    }

    public function testParsesActionsV2OfAnOpenAiManifest(): void
    {
        $json = (string)file_get_contents(__DIR__ . '/../../Fixtures/c2patool-0.27-openai-detailed.json');
        $result = $this->service()->parseManifestJson($json);

        self::assertTrue($result->isSignatureValid());
        self::assertFalse($result->isTrustValidated());
        self::assertSame('OpenAI Media Service API', $result->getClaimGenerator());
        self::assertSame(['c2pa.created', 'c2pa.converted', 'c2pa.watermarked.unbound'], $result->getEditActions());
        self::assertSame(
            ['http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia'],
            $result->getDigitalSourceTypes()
        );
        self::assertSame(['ChatGPT'], $result->getSoftwareAgents());
    }

    public function testParsesActionsV2InTheDefaultAssertionList(): void
    {
        $json = (string)json_encode([
            'active_manifest' => 'urn:test',
            'manifests' => [
                'urn:test' => [
                    'claim_generator_info' => [['name' => 'Some Generator']],
                    'assertions' => [
                        [
                            'label' => 'c2pa.actions.v2__1',
                            'data' => ['actions' => [[
                                'action' => 'c2pa.edited',
                                'softwareAgent' => 'Some Editor',
                                'digitalSourceType' => 'http://cv.iptc.org/newscodes/digitalsourcetype/compositeWithTrainedAlgorithmicMedia',
                            ]]],
                        ],
                    ],
                ],
            ],
            'validation_state' => 'Valid',
        ]);
        $result = $this->service()->parseManifestJson($json);

        self::assertSame('Some Generator', $result->getClaimGenerator());
        self::assertSame(['c2pa.edited'], $result->getEditActions());
        self::assertSame(
            ['http://cv.iptc.org/newscodes/digitalsourcetype/compositeWithTrainedAlgorithmicMedia'],
            $result->getDigitalSourceTypes()
        );
        self::assertSame(['Some Editor'], $result->getSoftwareAgents());
    }

    private function currentFormatJson(string $state): string
    {
        return (string)json_encode([
            'active_manifest' => 'm1',
            'manifests' => ['m1' => ['signature' => ['issuer' => 'X']]],
            'validation_state' => $state,
        ]);
    }
}
