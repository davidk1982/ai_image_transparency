<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Service;

/**
 * Abstraction over the optional C2PA verifier, so {@see MetadataDetectionService}
 * can depend on it without a hard coupling to the (final) c2patool implementation
 * — and so it can be mocked in tests.
 */
interface C2paVerifierInterface
{
    /**
     * Whether verification can actually be performed (e.g. the binary exists).
     */
    public function isAvailable(): bool;

    /**
     * Verify a local file. Returns null when verification could not be performed.
     */
    public function verify(string $absolutePath): ?C2paVerificationResult;
}
