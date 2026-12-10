<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Backend\FormEngine;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Form\Element\AbstractFormElement;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Custom FormEngine element rendering a "read AI metadata now" button in the
 * AI Metadata tab of a sys_file_metadata record. The button is a link to a
 * backend route, which runs the detection for this single file and redirects
 * back to the form.
 */
final class AiRescanButton extends AbstractFormElement
{
    private const LL = 'LLL:EXT:ai_image_transparency/Resources/Private/Language/locallang_db.xlf:';

    /**
     * @var array<string, array<string, string>>
     */
    protected $defaultFieldInformation = [
        'tcaDescription' => ['renderType' => 'tcaDescription'],
    ];

    /**
     * Renders the rescan button wrapped in the core fieldset/legend markup.
     *
     * @return array<string, mixed>
     */
    public function render(): array
    {
        $resultArray = $this->initializeResultArray();

        $fileUid = $this->resolveFileUid();
        if ($fileUid <= 0) {
            return $resultArray;
        }

        $uriBuilder = GeneralUtility::makeInstance(UriBuilder::class);
        $href = (string)$uriBuilder->buildUriFromRoute(
            'ai_image_transparency_rescan',
            ['fileUid' => $fileUid, 'returnUrl' => $this->currentUrl()]
        );

        $label = htmlspecialchars(
            $this->getLanguageService()->sL(self::LL . 'sys_file_metadata.ai_rescan.button'),
            ENT_QUOTES,
            'UTF-8'
        );

        $fieldInformationResult = $this->renderFieldInformation();
        $fieldInformationHtml = $fieldInformationResult['html'];
        $resultArray = $this->mergeChildReturnIntoExistingResult($resultArray, $fieldInformationResult, false);

        $button = '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" class="btn btn-default">'
            . '<typo3-backend-icon identifier="actions-refresh" size="small"></typo3-backend-icon> '
            . $label
            . '</a>';

        $resultArray['html'] = $this->wrapWithFieldsetAndLegend(
            '<div class="formengine-field-item t3js-formengine-field-item">'
            . $fieldInformationHtml
            . '<div class="form-wizards-wrap"><div class="form-wizards-item-element">' . $button . '</div></div>'
            . '</div>'
        );

        return $resultArray;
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
        $request = $this->data['request'] ?? null;
        if ($request instanceof ServerRequestInterface) {
            $params = $request->getAttribute('normalizedParams');
            if ($params !== null) {
                return $params->getRequestUri();
            }
        }

        return '';
    }
}
