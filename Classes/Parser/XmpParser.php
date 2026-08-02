<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Parser;

/**
 * Extracts and interprets the embedded XMP packet using only PHP string/regex
 * functions (no XML/DOM dependency, no third-party library).
 *
 * The authoritative AI signal is the IPTC "Digital Source Type" NewsCode
 * (Iptc4xmpExt:DigitalSourceType), e.g. ".../trainedAlgorithmicMedia".
 */
final class XmpParser
{
    /**
     * Only read this many bytes when the file is very large (XMP sits near the start).
     */
    private const LARGE_FILE_READ_BYTES = 4194304;

    private const MAX_FULL_READ_BYTES = 33554432;

    /**
     * Known Digital Source Type tokens, most specific first (order matters:
     * "compositeWithTrainedAlgorithmicMedia" contains "trainedAlgorithmicMedia").
     */
    private const DIGITAL_SOURCE_TYPES = [
        'compositeWithTrainedAlgorithmicMedia',
        'trainedAlgorithmicMedia',
        'compositeSynthetic',
        'algorithmicMedia',
        'digitalCapture',
        'digitalCreation',
    ];

    /**
     * @return array{digitalSourceType: string|null, creatorTool: string|null, softwareAgents: array<int, string>, hasC2pa: bool}
     */
    public function parse(string $absoluteFilePath): array
    {
        $empty = ['digitalSourceType' => null, 'creatorTool' => null, 'softwareAgents' => [], 'hasC2pa' => false];

        $xmp = $this->extractXmpPacket($absoluteFilePath);
        if ($xmp === null) {
            return $empty;
        }

        return [
            'digitalSourceType' => $this->findDigitalSourceType($xmp),
            'creatorTool' => $this->matchFirst('~<xmp:CreatorTool>(.*?)</xmp:CreatorTool>~is', $xmp)
                ?? $this->matchFirst('~xmp:CreatorTool="([^"]*)"~i', $xmp),
            'softwareAgents' => $this->findSoftwareAgents($xmp),
            'hasC2pa' => stripos($xmp, 'c2pa') !== false,
        ];
    }

    private function extractXmpPacket(string $absoluteFilePath): ?string
    {
        if (!is_readable($absoluteFilePath)) {
            return null;
        }

        $size = @filesize($absoluteFilePath);
        if ($size !== false && $size > self::MAX_FULL_READ_BYTES) {
            $content = (string)@file_get_contents($absoluteFilePath, false, null, 0, self::LARGE_FILE_READ_BYTES);
        } else {
            $content = (string)@file_get_contents($absoluteFilePath);
        }
        if ($content === '') {
            return null;
        }

        $start = stripos($content, '<x:xmpmeta');
        if ($start !== false) {
            $end = stripos($content, '</x:xmpmeta>', $start);
            if ($end !== false) {
                return substr($content, $start, $end - $start + strlen('</x:xmpmeta>'));
            }
        }

        // Fallback: raw xpacket wrapper without the x:xmpmeta element.
        $start = stripos($content, '<?xpacket begin');
        if ($start !== false) {
            $end = stripos($content, '<?xpacket end', $start);
            if ($end !== false) {
                return substr($content, $start, $end - $start);
            }
        }

        return null;
    }

    private function findDigitalSourceType(string $xmp): ?string
    {
        foreach (self::DIGITAL_SOURCE_TYPES as $token) {
            if (stripos($xmp, $token) !== false) {
                return strtolower($token);
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function findSoftwareAgents(string $xmp): array
    {
        $agents = [];
        if (preg_match_all('~<stEvt:softwareAgent>(.*?)</stEvt:softwareAgent>~is', $xmp, $m)) {
            $agents = array_merge($agents, $m[1]);
        }
        if (preg_match_all('~stEvt:softwareAgent="([^"]*)"~i', $xmp, $m)) {
            $agents = array_merge($agents, $m[1]);
        }

        $agents = array_values(array_unique(array_filter(array_map('trim', $agents), static function (string $a): bool {
            return $a !== '';
        })));

        return $agents;
    }

    private function matchFirst(string $pattern, string $subject): ?string
    {
        if (preg_match($pattern, $subject, $m) && trim($m[1]) !== '') {
            return trim($m[1]);
        }

        return null;
    }
}
