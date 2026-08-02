<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Parser;

/**
 * Detects the *presence* of a C2PA / Content Credentials manifest by scanning
 * for its JUMBF box and "c2pa" markers.
 *
 * This is a presence heuristic only — it does NOT verify or read the manifest
 * (cryptographic verification and provenance parsing are Phase 4).
 */
final class C2paPresenceParser
{
    private const MAX_READ_BYTES = 4194304;

    /**
     * @return array{present: bool}
     */
    public function parse(string $absoluteFilePath): array
    {
        if (!is_readable($absoluteFilePath)) {
            return ['present' => false];
        }

        // C2PA data sits in the file header area (JPEG APP11, PNG/BMFF boxes),
        // so scanning the first few MB is sufficient and cheap.
        $head = (string)@file_get_contents($absoluteFilePath, false, null, 0, self::MAX_READ_BYTES);
        if ($head === '') {
            return ['present' => false];
        }

        // A C2PA store is a JUMBF ("jumb"/"jumd" boxes) carrying "c2pa" labels.
        // Requiring both markers avoids false positives from an incidental "c2pa".
        $hasJumbf = strpos($head, 'jumb') !== false || strpos($head, 'jumd') !== false;
        $hasC2pa = stripos($head, 'c2pa') !== false;

        return ['present' => ($hasJumbf && $hasC2pa)];
    }
}
