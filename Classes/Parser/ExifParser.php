<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Parser;

/**
 * Reads EXIF data via the native PHP exif extension.
 *
 * EXIF has no standard "AI" flag; the useful signal here is the Software /
 * ProcessingSoftware tag, which some AI tools write. No third-party library.
 */
final class ExifParser
{
    /**
     * @return array{software: string|null} Extracted signals (software may be null)
     */
    public function parse(string $absoluteFilePath): array
    {
        $empty = ['software' => null];

        if (!is_readable($absoluteFilePath) || !function_exists('exif_read_data')) {
            return $empty;
        }

        // exif_read_data emits warnings for unsupported formats; suppress and guard.
        $data = @exif_read_data($absoluteFilePath, 'IFD0', false);
        if (!is_array($data)) {
            return $empty;
        }

        $software = $data['Software'] ?? ($data['ProcessingSoftware'] ?? null);
        if (is_string($software)) {
            $software = trim($software);
        }

        return ['software' => ($software !== '' ? $software : null)];
    }
}
