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

    private function currentFormatJson(string $state): string
    {
        return (string)json_encode([
            'active_manifest' => 'm1',
            'manifests' => ['m1' => ['signature' => ['issuer' => 'X']]],
            'validation_state' => $state,
        ]);
    }
}
