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
     * @var int|null One of MetadataDetectionService::STATUS_*, or null if undecided
     */
    private $status;

    /**
     * @var string Detected AI tool name (empty if none)
     */
    private $tool;

    /**
     * @var int Detection confidence 0-100
     */
    private $confidence;

    /**
     * @var bool Whether a C2PA/Content Credentials manifest is present
     */
    private $hasC2pa;

    /**
     * @var string Origin of the decisive signal: manual|exif|iptc|xmp|c2pa|none
     */
    private $source;

    /**
     * @var bool Whether a C2PA manifest was cryptographically verified (Phase 4)
     */
    private $verified;

    public function __construct(
        ?int $status,
        string $tool,
        int $confidence,
        bool $hasC2pa,
        string $source,
        bool $verified = false
    ) {
        $this->status = $status;
        $this->tool = $tool;
        $this->confidence = $confidence;
        $this->hasC2pa = $hasC2pa;
        $this->source = $source;
        $this->verified = $verified;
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
