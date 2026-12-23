<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Service;

use DavidKohr\AiImageTransparency\Parser\C2paPresenceParser;
use DavidKohr\AiImageTransparency\Parser\ExifParser;
use DavidKohr\AiImageTransparency\Parser\IptcParser;
use DavidKohr\AiImageTransparency\Parser\XmpParser;

/**
 * Combines the native metadata parsers into a single AI-transparency decision.
 *
 * The status is only decided by *authoritative* signals (the IPTC "Digital
 * Source Type"). A known AI tool name alone is recorded in ai_tool but never
 * sets the status, to avoid false positives. A readable file without such a
 * signal gets STATUS_ORIGINAL; STATUS_UNKNOWN means "not scanned yet".
 */
final class MetadataDetectionService
{
    public const STATUS_UNKNOWN = -1;
    public const STATUS_ORIGINAL = 0;
    public const STATUS_MODIFIED = 1;
    public const STATUS_GENERATED = 2;

    /**
     * Confidence bonus when a C2PA manifest is present alongside the authoritative
     * XMP signal (two embedded sources agree).
     */
    private const CONFIDENCE_C2PA_BONUS = 5;

    /**
     * Ceiling for self-declared/present-but-unverified signals. 96–100 is reserved
     * for cryptographically *verified* C2PA provenance (Phase 4).
     */
    private const CONFIDENCE_CORROBORATED_MAX = 95;

    /**
     * Confidence for a C2PA manifest with an intact signed claim whose image data changed after signing.
     */
    private const CONFIDENCE_ALTERED_MAX = 80;

    /**
     * Confidence for a cryptographically verified C2PA manifest (Phase 4).
     */
    private const CONFIDENCE_VERIFIED = 100;

    /**
     * Lower-cased needles mapped to a canonical display name for known AI tools.
     *
     * @var array<string, string>
     */
    private const KNOWN_AI_TOOLS = [
        'midjourney' => 'Midjourney',
        'dall-e' => 'DALL·E',
        'dall·e' => 'DALL·E',
        'dalle' => 'DALL·E',
        'stable diffusion' => 'Stable Diffusion',
        'stablediffusion' => 'Stable Diffusion',
        'firefly' => 'Adobe Firefly',
        'chatgpt' => 'ChatGPT',
        'openai' => 'OpenAI',
        'imagen' => 'Google Imagen',
        'gemini' => 'Google Gemini',
        'leonardo' => 'Leonardo.Ai',
        'ideogram' => 'Ideogram',
        'flux' => 'FLUX',
        'runway' => 'Runway',
        'synthid' => 'Google SynthID',
        'bing image creator' => 'Bing Image Creator',
        'generative fill' => 'Adobe Generative Fill',
        'apple photos clean up' => 'Apple Photos Clean Up',
    ];

    /**
     * @param C2paVerifierInterface|null $c2paVerifier Optional cryptographic C2PA verifier (Phase 4)
     */
    public function __construct(
        private readonly ExifParser $exifParser,
        private readonly IptcParser $iptcParser,
        private readonly XmpParser $xmpParser,
        private readonly C2paPresenceParser $c2paParser,
        private readonly ?C2paVerifierInterface $c2paVerifier = null
    ) {
    }

    /**
     * Run all parsers against a local image file and return the combined result.
     */
    public function detect(string $absoluteFilePath): DetectionResult
    {
        if ($absoluteFilePath === '' || !is_readable($absoluteFilePath)) {
            return DetectionResult::empty();
        }

        $exif = $this->exifParser->parse($absoluteFilePath);
        $iptc = $this->iptcParser->parse($absoluteFilePath);
        $xmp = $this->xmpParser->parse($absoluteFilePath);
        $c2paPresent = $this->c2paParser->parse($absoluteFilePath)['present'] || $xmp['hasC2pa'];

        $status = null;
        $confidence = 0;
        $source = 'none';

        // Authoritative: IPTC Digital Source Type (from XMP).
        if ($xmp['digitalSourceType'] !== null) {
            $mapped = $this->mapDigitalSourceType($xmp['digitalSourceType']);
            if ($mapped['status'] !== null) {
                $status = $mapped['status'];
                $confidence = $mapped['confidence'];
                $source = 'xmp';

                // Corroboration: a present C2PA manifest backs the self-declared
                // XMP signal, so raise confidence a notch. The value stays capped
                // (96-100 is reserved for cryptographically verified C2PA, Phase 4).
                if ($c2paPresent) {
                    $confidence = min(
                        self::CONFIDENCE_CORROBORATED_MAX,
                        $confidence + self::CONFIDENCE_C2PA_BONUS
                    );
                }
            }
        }

        // Phase 4: cryptographic C2PA verification (optional, gated on presence).
        // A verified manifest lets us fully trust the marking -> confidence 100.
        $verified = false;
        $manifestSoftwareAgents = [];
        $manifestTool = '';
        $manifestSigner = '';
        if ($c2paPresent && $this->c2paVerifier !== null && $this->c2paVerifier->isAvailable()) {
            $verification = $this->c2paVerifier->verify($absoluteFilePath);
            if ($verification !== null && $verification->isClaimIntact()) {
                $verified = $verification->isVerified();
                $manifestSoftwareAgents = $verification->getSoftwareAgents();
                if ($verification->getClaimGenerator() !== null) {
                    $manifestSoftwareAgents[] = $verification->getClaimGenerator();
                }
                $manifestTool = $this->firstName($manifestSoftwareAgents);
                $manifestSigner = $this->normaliseSigner((string)$verification->getIssuer());
                if ($status === null) {
                    $mapped = $this->mapDigitalSourceTypes($verification->getDigitalSourceTypes());
                    if ($mapped['status'] === self::STATUS_GENERATED && $verification->isBasedOnInputImage()) {
                        $mapped['status'] = self::STATUS_MODIFIED;
                    }
                    if ($mapped['status'] !== null) {
                        $status = $mapped['status'];
                        $confidence = min(
                            $verification->isSignatureValid() ? self::CONFIDENCE_CORROBORATED_MAX : self::CONFIDENCE_ALTERED_MAX,
                            $mapped['confidence']
                        );
                        $source = 'c2pa';
                    }
                }
                if ($verified && $status !== null) {
                    $confidence = self::CONFIDENCE_VERIFIED;
                    $source = 'c2pa';
                }
            }
        }

        // Tool name: recorded for information, never decides the status.
        $tool = $this->detectTool([
            $xmp['creatorTool'],
            $exif['software'],
            $iptc['credit'],
            $iptc['source'],
        ], array_merge($xmp['softwareAgents'], $manifestSoftwareAgents));

        if ($status === null) {
            $status = self::STATUS_ORIGINAL;
            $confidence = 0;
        }

        // Report the most relevant origin when the status was not decided.
        if ($source === 'none') {
            if ($c2paPresent) {
                $source = 'c2pa';
            } elseif ($tool !== '') {
                $source = $xmp['creatorTool'] !== null ? 'xmp' : 'exif';
            }
        }

        return new DetectionResult(
            $status,
            $tool,
            $confidence,
            $c2paPresent,
            $source,
            $verified,
            $manifestTool,
            $manifestSigner
        );
    }

    /**
     * @param array<int, string> $names
     */
    private function firstName(array $names): string
    {
        foreach ($names as $name) {
            $name = trim($name);
            if (preg_match('/\\p{L}/u', $name) === 1) {
                return $name;
            }
        }

        return '';
    }

    private function normaliseSigner(string $issuer): string
    {
        $issuer = trim($issuer);
        $lower = strtolower($issuer);
        foreach (self::KNOWN_AI_TOOLS as $needle => $displayName) {
            if ($lower !== '' && strpos($lower, $needle) !== false) {
                return $displayName;
            }
        }

        return $issuer;
    }

    /**
     * Maps the Digital Source Types of the C2PA actions to one status. An AI
     * generation outranks an AI modification, which outranks a capture.
     *
     * @param array<int, string> $digitalSourceTypes
     * @return array{status: int|null, confidence: int}
     */
    private function mapDigitalSourceTypes(array $digitalSourceTypes): array
    {
        $best = ['status' => null, 'confidence' => 0];
        $rank = [self::STATUS_ORIGINAL => 1, self::STATUS_MODIFIED => 2, self::STATUS_GENERATED => 3];
        foreach ($digitalSourceTypes as $digitalSourceType) {
            $mapped = $this->mapDigitalSourceType($digitalSourceType);
            if ($mapped['status'] !== null
                && ($best['status'] === null || $rank[$mapped['status']] > $rank[$best['status']])
            ) {
                $best = $mapped;
            }
        }

        return $best;
    }

    /**
     * @return array{status: int|null, confidence: int}
     */
    private function mapDigitalSourceType(string $digitalSourceType): array
    {
        $dst = strtolower($digitalSourceType);

        if (strpos($dst, 'compositewithtrainedalgorithmicmedia') !== false
            || strpos($dst, 'compositesynthetic') !== false
        ) {
            return ['status' => self::STATUS_MODIFIED, 'confidence' => 90];
        }
        if (strpos($dst, 'trainedalgorithmicmedia') !== false) {
            return ['status' => self::STATUS_GENERATED, 'confidence' => 90];
        }
        if (strpos($dst, 'digitalcapture') !== false) {
            return ['status' => self::STATUS_ORIGINAL, 'confidence' => 70];
        }

        // "algorithmicMedia" / "digitalCreation" are not necessarily AI -> undecided.
        return ['status' => null, 'confidence' => 0];
    }

    /**
     * @param array<int, string|null> $candidates
     * @param array<int, string> $softwareAgents
     */
    private function detectTool(array $candidates, array $softwareAgents): string
    {
        $haystacks = array_values(array_filter(array_merge($candidates, $softwareAgents), static function ($v): bool {
            return is_string($v) && preg_match('/\\p{L}/u', $v) === 1;
        }));

        foreach ($haystacks as $value) {
            $lower = strtolower($value);
            foreach (self::KNOWN_AI_TOOLS as $needle => $displayName) {
                if (strpos($lower, $needle) !== false) {
                    return $displayName;
                }
            }
        }

        // No known AI tool matched: still record the first raw creator tool, if any.
        return $haystacks[0] ?? '';
    }
}
