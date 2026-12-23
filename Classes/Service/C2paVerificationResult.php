<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Service;

/**
 * Immutable value object holding the outcome of a C2PA verification run
 * (produced by {@see C2paVerificationService} from c2patool's JSON output).
 *
 * `signatureValid` means the claim signature validated and no failure code was
 * reported. `trustValidated` additionally means the signing certificate chained
 * to a configured trust anchor.
 */
final class C2paVerificationResult
{
    /**
     * @var bool Verification counts only when the signing certificate chained to a trust anchor
     */
    private bool $trustRequired = false;

    /**
     * @param bool $signatureValid Claim signature validated and no validation failure reported
     * @param bool $trustValidated Signing certificate chained to a configured trust anchor
     * @param string|null $issuer Certificate issuer / signer common name
     * @param int|null $signedAt Unix timestamp of the signature (null if unsigned/unknown)
     * @param string|null $claimGenerator Claim generator (the tool that produced the manifest)
     * @param array<int, string> $editActions c2pa action labels (e.g. c2pa.created, c2pa.color_adjustments)
     * @param array<int, string> $digitalSourceTypes IPTC Digital Source Type URIs found in the manifest
     * @param array<int, string> $validationCodes Raw c2patool validation_status codes
     * @param array<int, string> $softwareAgents Names of the software agents of the c2pa actions
     * @param bool $claimIntact Claim signature validated; failures concern only the image data, the certificate or the timestamp
     * @param bool $basedOnInputImage Made from an input image that is not itself purely AI-generated
     */
    public function __construct(
        private readonly bool $signatureValid,
        private readonly bool $trustValidated,
        private readonly ?string $issuer,
        private readonly ?int $signedAt,
        private readonly ?string $claimGenerator,
        private readonly array $editActions,
        private readonly array $digitalSourceTypes,
        private readonly array $validationCodes,
        private readonly array $softwareAgents = [],
        private readonly bool $claimIntact = false,
        private readonly bool $basedOnInputImage = false
    ) {
    }

    /**
     * A manifest that is present but could not be validated (e.g. malformed
     * claim, broken signature). Not verified.
     *
     * @param array<int, string> $validationCodes
     */
    public static function invalid(array $validationCodes = []): self
    {
        return new self(false, false, null, null, null, [], [], $validationCodes);
    }

    public function isSignatureValid(): bool
    {
        return $this->signatureValid;
    }

    /**
     * Whether the signed claim is intact although the image data changed after signing
     * (or the certificate or timestamp is not trusted). True whenever the signature is valid.
     */
    public function isClaimIntact(): bool
    {
        return $this->signatureValid || $this->claimIntact;
    }

    /**
     * Whether the asset was made from an input image (ingredient inputTo / parentOf) that is not
     * itself purely AI-generated.
     */
    public function isBasedOnInputImage(): bool
    {
        return $this->basedOnInputImage;
    }

    public function isTrustValidated(): bool
    {
        return $this->trustValidated;
    }

    /**
     * Copy of this result that counts as verified only when the signing
     * certificate chained to a configured trust anchor.
     */
    public function withTrustRequired(): self
    {
        $clone = clone $this;
        $clone->trustRequired = true;

        return $clone;
    }

    /**
     * Whether the manifest counts as verified: a valid signature, and with a
     * required trust check also a trusted signing certificate.
     */
    public function isVerified(): bool
    {
        if (!$this->signatureValid) {
            return false;
        }

        return !$this->trustRequired || $this->trustValidated;
    }

    public function getIssuer(): ?string
    {
        return $this->issuer;
    }

    public function getSignedAt(): ?int
    {
        return $this->signedAt;
    }

    public function getClaimGenerator(): ?string
    {
        return $this->claimGenerator;
    }

    /**
     * @return array<int, string>
     */
    public function getEditActions(): array
    {
        return $this->editActions;
    }

    /**
     * @return array<int, string>
     */
    public function getDigitalSourceTypes(): array
    {
        return $this->digitalSourceTypes;
    }

    /**
     * @return array<int, string>
     */
    public function getValidationCodes(): array
    {
        return $this->validationCodes;
    }

    /**
     * @return array<int, string>
     */
    public function getSoftwareAgents(): array
    {
        return $this->softwareAgents;
    }

    /**
     * Compact, storable representation for the ai_c2pa_manifest field.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'signatureValid' => $this->signatureValid,
            'trustValidated' => $this->trustValidated,
            'issuer' => $this->issuer,
            'signedAt' => $this->signedAt,
            'claimGenerator' => $this->claimGenerator,
            'editActions' => $this->editActions,
            'digitalSourceTypes' => $this->digitalSourceTypes,
            'validationCodes' => $this->validationCodes,
            'softwareAgents' => $this->softwareAgents,
            'claimIntact' => $this->isClaimIntact(),
            'basedOnInputImage' => $this->basedOnInputImage,
        ];
    }
}
