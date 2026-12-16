<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Controller\Backend;

use DavidKohr\AiImageTransparency\Resource\AiMetadataExtractor;
use DavidKohr\AiImageTransparency\Service\MetaDataPageCacheFlusher;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Index\MetaDataRepository;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Backend route target for the per-file "read AI metadata now" button.
 *
 * Runs the existing FAL extractor for a single file (reusing all detection +
 * "never overwrite a manual classification" logic), stores the result and
 * redirects back to the edit form. GDPR: the file must live in a storage the
 * backend user may access.
 */
final class RescanController
{
    private const LL = 'LLL:EXT:ai_image_transparency/Resources/Private/Language/locallang_db.xlf:';

    /**
     * @var AiMetadataExtractor
     */
    private $extractor;

    /**
     * @var MetaDataPageCacheFlusher
     */
    private $pageCacheFlusher;

    public function __construct(AiMetadataExtractor $extractor, MetaDataPageCacheFlusher $pageCacheFlusher)
    {
        $this->extractor = $extractor;
        $this->pageCacheFlusher = $pageCacheFlusher;
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $params = $request->getQueryParams();
        $fileUid = (int)($params['fileUid'] ?? 0);
        $returnUrl = GeneralUtility::sanitizeLocalUrl((string)($params['returnUrl'] ?? '')) ?: $this->fallbackUrl();

        if ($fileUid <= 0) {
            $this->flash('sys_file_metadata.ai_rescan.error', ContextualFeedbackSeverity::ERROR);

            return new RedirectResponse($returnUrl);
        }

        try {
            $file = GeneralUtility::makeInstance(ResourceFactory::class)->getFileObject($fileUid);
        } catch (\Throwable $e) {
            $this->flash('sys_file_metadata.ai_rescan.error', ContextualFeedbackSeverity::ERROR);

            return new RedirectResponse($returnUrl);
        }

        if (!$this->userMayAccess($file) || $file->getType() !== File::FILETYPE_IMAGE) {
            $this->flash('sys_file_metadata.ai_rescan.denied', ContextualFeedbackSeverity::ERROR);

            return new RedirectResponse($returnUrl);
        }

        if ($file->getStorage()->getDriverType() !== 'Local' || !$file->exists()) {
            $this->flash('sys_file_metadata.ai_rescan.error', ContextualFeedbackSeverity::ERROR);

            return new RedirectResponse($returnUrl);
        }

        $metaDataRepository = GeneralUtility::makeInstance(MetaDataRepository::class);
        $existing = $metaDataRepository->findByFileUid($fileUid);
        if ($existing === []) {
            $existing = $metaDataRepository->createMetaDataRecord($fileUid);
        }

        $data = $this->extractor->extractMetaData($file, $existing);
        if ($data !== []) {
            $record = $metaDataRepository->update($fileUid, $data);
            $this->pageCacheFlusher->flush([(int)($record['uid'] ?? 0)]);
        }

        $this->flash('sys_file_metadata.ai_rescan.done', ContextualFeedbackSeverity::OK);

        return new RedirectResponse($returnUrl);
    }

    /**
     * Whether the backend user may access the file's storage (admin = any).
     */
    private function userMayAccess(File $file): bool
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if ($backendUser === null) {
            return false;
        }
        if ($backendUser->isAdmin()) {
            return true;
        }
        $storageUid = (int)$file->getStorage()->getUid();
        foreach ($backendUser->getFileStorages() as $storage) {
            if ((int)$storage->getUid() === $storageUid) {
                return true;
            }
        }

        return false;
    }

    private function flash(string $key, ContextualFeedbackSeverity $severity): void
    {
        $message = GeneralUtility::makeInstance(
            FlashMessage::class,
            $GLOBALS['LANG']->sL(self::LL . $key),
            '',
            $severity,
            true
        );
        GeneralUtility::makeInstance(FlashMessageService::class)
            ->getMessageQueueByIdentifier()
            ->enqueue($message);
    }

    private function fallbackUrl(): string
    {
        return (string)GeneralUtility::getIndpEnv('TYPO3_SITE_URL') . 'typo3/';
    }
}
