<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Service;

/**
 * Immutable value object holding the outcome of an AI-metadata detection run.
 *
 * A null status means "no confident decision" — the caller must NOT change the
 * stored ai_status in that case (the file keeps its manual/default value).
 */
final class DetectionResult
{
    /**
     * @param int|null $status One of MetadataDetectionService::STATUS_*, or null if undecided
     * @param string $tool Detected AI tool name (empty if none)
     * @param int $confidence Detection confidence 0-100
     * @param bool $hasC2pa Whether a C2PA/Content Credentials manifest is present
     * @param string $source Origin of the decisive signal: manual|exif|iptc|xmp|c2pa|none
     * @param bool $verified Whether a C2PA manifest was cryptographically verified (Phase 4)
     */
    public function __construct(
        private readonly ?int $status,
        private readonly string $tool,
        private readonly int $confidence,
        private readonly bool $hasC2pa,
        private readonly string $source,
        private readonly bool $verified = false
    ) {
    }

    /**
     * Result without any finding.
     */
    public static function empty(): self
    {
        return new self(null, '', 0, false, 'none', false);
    }

    public function getStatus(): ?int
    {
        return $this->status;
    }

    public function getTool(): string
    {
        return $this->tool;
    }

    public function getConfidence(): int
    {
        return $this->confidence;
    }

    public function hasC2pa(): bool
    {
        return $this->hasC2pa;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function isVerified(): bool
    {
        return $this->verified;
    }
}
