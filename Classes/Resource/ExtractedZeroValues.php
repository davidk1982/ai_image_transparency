<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Resource;

/**
 * Holds the extractor values that are 0 or empty, per file, until the metadata record has been saved.
 */
final class ExtractedZeroValues
{
    /**
     * @var array<int, array<string, int|string>>
     */
    private array $values = [];

    /**
     * Stores the values for a file, replacing earlier ones.
     *
     * @param int $fileUid
     * @param array<string, int|string> $values
     */
    public function remember(int $fileUid, array $values): void
    {
        if ($values === []) {
            unset($this->values[$fileUid]);
            return;
        }
        $this->values[$fileUid] = $values;
    }

    /**
     * Returns the values of a file and forgets them.
     *
     * @param int $fileUid
     * @return array<string, int|string>
     */
    public function take(int $fileUid): array
    {
        $values = $this->values[$fileUid] ?? [];
        unset($this->values[$fileUid]);

        return $values;
    }
}
