<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Backend\FormEngine;

use TYPO3\CMS\Backend\Form\Element\AbstractFormElement;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Custom FormEngine element rendering a "read AI metadata now" button in the
 * AI Metadata tab of a sys_file_metadata record. The button is a plain link to
 * a backend route (no JavaScript, no Bootstrap classes → renders identically on
 * the v11/BS4 and v12.4+/BS5 backends), which runs the detection for this single
 * file and redirects back to the form.
 */
final class AiRescanButton extends AbstractFormElement
{
    private const LL = 'LLL:EXT:ai_image_transparency/Resources/Private/Language/locallang_db.xlf:';

    /**
     * @return array<string, mixed>
     */
    public function render(): array
    {
        $result = $this->initializeResultArray();

        $fileUid = $this->resolveFileUid();
        if ($fileUid <= 0) {
            return $result;
        }

        $returnUrl = $this->currentUrl();
        $uriBuilder = GeneralUtility::makeInstance(UriBuilder::class);
        $href = (string)$uriBuilder->buildUriFromRoute(
            'ai_image_transparency_rescan',
            ['fileUid' => $fileUid, 'returnUrl' => $returnUrl]
        );

        $label = htmlspecialchars($this->getLanguageService()->sL(self::LL . 'sys_file_metadata.ai_rescan.button'));

        $style = 'display:inline-flex;align-items:center;gap:.4em;padding:.35em .8em;'
            . 'border:1px solid rgba(0,0,0,.25);border-radius:4px;text-decoration:none;'
            . 'background:rgba(0,0,0,.03);color:inherit;cursor:pointer;';

        $result['html'] = '<a href="' . htmlspecialchars($href) . '" style="' . $style . '">'
            . '<span aria-hidden="true">⟳</span> ' . $label . '</a>';

        return $result;
    }

    /**
     * The sys_file uid this metadata record belongs to.
     */
    private function resolveFileUid(): int
    {
        $file = $this->data['databaseRow']['file'] ?? 0;
        if (is_array($file)) {
            $file = $file[0] ?? 0;
        }

        return (int)$file;
    }

    private function currentUrl(): string
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        if ($request !== null) {
            $params = $request->getAttribute('normalizedParams');
            if ($params !== null) {
                return $params->getRequestUri();
            }
        }

        return (string)GeneralUtility::getIndpEnv('REQUEST_URI');
    }
}
