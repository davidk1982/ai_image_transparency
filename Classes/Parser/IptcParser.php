<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Parser;

/**
 * Reads legacy IPTC-IIM data via getimagesize()/iptcparse().
 *
 * Legacy IPTC has no standard AI field (the "Digital Source Type" lives in XMP,
 * see XmpParser). This parser only surfaces credit/source strings that may hint
 * at an AI origin; it never decides the status on its own.
 */
final class IptcParser
{
    /**
     * @return array{credit: string|null, source: string|null}
     */
    public function parse(string $absoluteFilePath): array
    {
        $empty = ['credit' => null, 'source' => null];

        if (!is_readable($absoluteFilePath) || !function_exists('iptcparse')) {
            return $empty;
        }

        $info = [];
        // getimagesize populates $info['APP13'] with the IPTC block when present.
        if (@getimagesize($absoluteFilePath, $info) === false || empty($info['APP13'])) {
            return $empty;
        }

        $iptc = @iptcparse($info['APP13']);
        if (!is_array($iptc)) {
            return $empty;
        }

        // 2:110 = Credit, 2:115 = Source
        $credit = isset($iptc['2#110'][0]) ? trim((string)$iptc['2#110'][0]) : null;
        $source = isset($iptc['2#115'][0]) ? trim((string)$iptc['2#115'][0]) : null;

        return [
            'credit' => ($credit !== '' ? $credit : null),
            'source' => ($source !== '' ? $source : null),
        ];
    }
}
