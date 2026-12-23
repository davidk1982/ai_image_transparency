<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\ViewHelpers;

use DavidKohr\AiImageTransparency\Service\TransparencyLabelRenderer;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3Fluid\Fluid\Core\Rendering\RenderingContextInterface;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Renders the EU AI Act transparency notice for an image.
 *
 * Usage:  <ai:imageTransparency image="{image}" />
 *
 * The image argument accepts a FAL File or FileReference (core or Extbase).
 * Nothing is rendered for original / unknown images — only images flagged as
 * AI-generated or AI-modified produce output. The markup comes from an
 * overridable Fluid template (Resources/Private/Templates/ViewHelper).
 */
final class ImageTransparencyViewHelper extends AbstractViewHelper
{
    /**
     * @var bool
     */
    protected $escapeOutput = false;

    public function __construct(
        private readonly TransparencyLabelRenderer $labelRenderer,
    ) {
    }

    /**
     * Registers the ViewHelper arguments.
     */
    public function initializeArguments(): void
    {
        $this->registerArgument('image', 'object', 'FAL image: File or FileReference (core or Extbase)', true);
        $this->registerArgument('variant', 'string', 'EU icon variant override: black|white|black-50|white-50', false, null);
    }

    /**
     * Renders the transparency notice.
     *
     * @return string
     */
    public function render(): string
    {
        $request = $this->getRequest($this->renderingContext);
        $variant = $this->arguments['variant'] ?? null;

        return $this->labelRenderer->render(
            $this->arguments['image'],
            is_scalar($variant) ? (string)$variant : null,
            $request,
        );
    }

    private function getRequest(?RenderingContextInterface $context): ?ServerRequestInterface
    {
        if ($context === null || !$context->hasAttribute(ServerRequestInterface::class)) {
            return null;
        }

        return $context->getAttribute(ServerRequestInterface::class);
    }
}
