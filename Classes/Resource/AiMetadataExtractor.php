<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Resource;

use DavidKohr\AiImageTransparency\Constants;
use DavidKohr\AiImageTransparency\Service\MetadataDetectionService;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileType;
use TYPO3\CMS\Core\Resource\Index\ExtractorInterface;

/**
 * FAL metadata extractor that runs during file indexing and writes the AI
 * transparency detection results into sys_file_metadata.
 *
 * Only image files on local drivers are processed.
 */
final class AiMetadataExtractor implements ExtractorInterface
{
    public function __construct(
        private readonly MetadataDetectionService $detectionService,
        private readonly ExtractedZeroValues $zeroValues
    ) {
    }

    /**
     * @return array<int, int>
     */
    public function getFileTypeRestrictions(): array
    {
        return [FileType::IMAGE->value];
    }

    /**
     * @return array<int, string>
     */
    public function getDriverRestrictions(): array
    {
        // EXIF/IPTC/XMP reading needs a local file path.
        return ['Local'];
    }

    public function getPriority(): int
    {
        return 10;
    }

    public function getExecutionPriority(): int
    {
        return 10;
    }

    public function canProcess(File $file): bool
    {
        return $file->getType() === FileType::IMAGE->value;
    }

    /**
     * @param array<int|string, mixed> $previousExtractedData Results of the extractors that ran before (core
     *                                                         indexing, a list) or the stored record (rescan)
     * @return array<string, mixed>
     */
    public function extractMetaData(File $file, array $previousExtractedData = []): array
    {
        $localPath = $file->getForLocalProcessing(false);
        $result = $this->detectionService->detect($localPath);
        if ($result->getStatus() === null) {
            return [];
        }

        $data = [
            'ai_status' => $result->getStatus(),
            'ai_confidence' => $result->getConfidence(),
            'ai_tool' => $result->getTool(),
            'ai_has_c2pa' => $result->hasC2pa() ? 1 : 0,
            'ai_c2pa_verified' => $result->isVerified() ? 1 : 0,
            'ai_detection_source' => $result->getSource(),
        ];

        $manifestTool = $result->getManifestTool();
        if ($manifestTool !== '') {
            $signer = $result->getManifestSigner();
            $manifestSource = ($signer === '' || mb_strtolower($signer) === mb_strtolower($manifestTool))
                ? $manifestTool
                : $manifestTool . ' (' . $signer . ')';
            foreach (['creator_tool' => $manifestTool, 'source' => $manifestSource] as $field => $value) {
                if ($this->isFillable($field, $file, $previousExtractedData)) {
                    $data[$field] = $value;
                }
            }
        }

        if (array_is_list($previousExtractedData)) {
            $this->zeroValues->remember((int)$file->getUid(), array_filter(
                array_intersect_key($data, array_flip(Constants::ZERO_VALUE_FIELDS)),
                static fn(int|string $value): bool => $value === 0 || $value === ''
            ));
        }

        return $data;
    }

    /**
     * @param array<int|string, mixed> $previousExtractedData
     */
    private function isFillable(string $field, File $file, array $previousExtractedData): bool
    {
        if (!isset($GLOBALS['TCA']['sys_file_metadata']['columns'][$field])) {
            return false;
        }

        return $this->knownValues($field, $file, $previousExtractedData) === [];
    }

    /**
     * @param array<int|string, mixed> $previousExtractedData
     * @return array<int, string>
     */
    private function knownValues(string $field, File $file, array $previousExtractedData): array
    {
        $sources = [$file->getMetaData()->get(), $previousExtractedData];
        foreach ($previousExtractedData as $entry) {
            if (is_array($entry)) {
                $sources[] = $entry;
            }
        }

        $values = [];
        foreach ($sources as $source) {
            $value = $source[$field] ?? null;
            if (is_scalar($value) && trim((string)$value) !== '') {
                $values[] = trim((string)$value);
            }
        }

        return $values;
    }
}
