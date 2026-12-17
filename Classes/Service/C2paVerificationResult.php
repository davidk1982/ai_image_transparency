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
     * @var bool Claim signature validated and no validation failure reported
     */
    private $signatureValid;

    /**
     * @var bool Signing certificate chained to a configured trust anchor
     */
    private $trustValidated;

    /**
     * @var string|null Certificate issuer / signer common name
     */
    private $issuer;

    /**
     * @var int|null Unix timestamp of the signature (null if unsigned/unknown)
     */
    private $signedAt;

    /**
     * @var string|null Claim generator (the tool that produced the manifest)
     */
    private $claimGenerator;

    /**
     * @var array<int, string> c2pa action labels (e.g. c2pa.created, c2pa.color_adjustments)
     */
    private $editActions;

    /**
     * @var array<int, string> IPTC Digital Source Type URIs found in the manifest
     */
    private $digitalSourceTypes;

    /**
     * @var array<int, string> Raw c2patool validation_status codes
     */
    private $validationCodes;

    /**
     * @var bool Verification counts only when the signing certificate chained to a trust anchor
     */
    private $trustRequired = false;

    /**
     * @param array<int, string> $editActions
     * @param array<int, string> $digitalSourceTypes
     * @param array<int, string> $validationCodes
     */
    public function __construct(
        bool $signatureValid,
        bool $trustValidated,
        ?string $issuer,
        ?int $signedAt,
        ?string $claimGenerator,
        array $editActions,
        array $digitalSourceTypes,
        array $validationCodes
    ) {
        $this->signatureValid = $signatureValid;
        $this->trustValidated = $trustValidated;
        $this->issuer = $issuer;
        $this->signedAt = $signedAt;
        $this->claimGenerator = $claimGenerator;
        $this->editActions = $editActions;
        $this->digitalSourceTypes = $digitalSourceTypes;
        $this->validationCodes = $validationCodes;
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
        ];
    }
}
