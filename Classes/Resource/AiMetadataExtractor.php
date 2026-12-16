<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Resource;

use DavidKohr\AiImageTransparency\Service\MetadataDetectionService;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Index\ExtractorInterface;

/**
 * FAL metadata extractor that runs during file indexing and writes the AI
 * transparency detection results into sys_file_metadata.
 *
 * Only image files on local drivers are processed. A manual classification
 * (ai_detection_source = "manual") is never overwritten.
 */
final class AiMetadataExtractor implements ExtractorInterface
{
    /**
     * @var MetadataDetectionService
     */
    private $detectionService;

    public function __construct(MetadataDetectionService $detectionService)
    {
        $this->detectionService = $detectionService;
    }

    /**
     * @return array<int, int>
     */
    public function getFileTypeRestrictions(): array
    {
        return [File::FILETYPE_IMAGE];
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
        return $file->getType() === File::FILETYPE_IMAGE;
    }

    /**
     * @param array<string, mixed> $previousExtractedData
     * @return array<string, mixed>
     */
    public function extractMetaData(File $file, array $previousExtractedData = []): array
    {
        $localPath = $file->getForLocalProcessing(false);
        $result = $this->detectionService->detect($localPath);

        // Facts that are always safe to record.
        $data = [
            'ai_has_c2pa' => $result->hasC2pa() ? 1 : 0,
            'ai_c2pa_verified' => $result->isVerified() ? 1 : 0,
            'ai_detection_source' => $result->getSource(),
        ];

        // Respect an existing manual classification: do not override it.
        $isManual = (($previousExtractedData['ai_detection_source'] ?? '') === 'manual');
        if ($isManual) {
            return [
                'ai_has_c2pa' => $data['ai_has_c2pa'],
                'ai_c2pa_verified' => $data['ai_c2pa_verified'],
            ];
        }

        $previousTool = (string)($previousExtractedData['ai_tool'] ?? '');
        if ($result->getTool() !== '') {
            $data['ai_tool'] = $result->getTool();
        } elseif ($previousTool !== '' && preg_match('/\\p{L}/u', $previousTool) !== 1) {
            $data['ai_tool'] = '';
        }

        // Only set the status when detection produced a confident decision.
        if ($result->getStatus() !== null) {
            $data['ai_status'] = $result->getStatus();
            $data['ai_confidence'] = $result->getConfidence();
        }

        return $data;
    }
}
