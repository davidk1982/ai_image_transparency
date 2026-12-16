<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\EventListener;

use DavidKohr\AiImageTransparency\Constants;
use DavidKohr\AiImageTransparency\Service\TransparencyLabelRenderer;
use DavidKohr\ThemeBase\Event\CollectImageBadgesEvent;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;

/**
 * Adds the EU AI Act transparency label as an image badge of EXT:theme_base to every image whose
 * file metadata is flagged as AI-generated or AI-modified.
 *
 * EXT:theme_base is optional: the listener is registered in Configuration/Services.yaml with the
 * event class name as a string and depends on no theme_base class, so the container also builds
 * without theme_base. The badge is rendered by the partial ImageBadges/AiLabel.
 */
final class ThemeBaseImageBadgeListener
{
    public function __construct(
        private readonly TransparencyLabelRenderer $labelRenderer,
    ) {}

    /**
     * Adds the AI label badge when the file is flagged as AI-generated or AI-modified.
     *
     * @param CollectImageBadgesEvent $event
     */
    public function __invoke(CollectImageBadgesEvent $event): void
    {
        $html = $this->labelRenderer->renderBadge(
            $event->getFile(),
            $event->getRequest(),
            $this->getPartialRootPaths($event->getRequest()),
            ['context' => $event->getContext()],
        );
        if ($html !== '') {
            $event->addBadge(Constants::IMAGE_BADGE_IDENTIFIER, $html, Constants::IMAGE_BADGE_PRIORITY);
        }
    }

    /**
     * Returns the partial root paths of the badge, lowest priority first: the extension's own
     * path, then every path of the TypoScript "lib.contentElement.partialRootPaths" in key order.
     *
     * @param ServerRequestInterface $request Current frontend request
     * @return list<string>
     */
    public function getPartialRootPaths(ServerRequestInterface $request): array
    {
        $paths = [Constants::IMAGE_BADGE_PARTIAL_ROOT_PATH];
        $typoScript = $request->getAttribute('frontend.typoscript');
        if (!$typoScript instanceof FrontendTypoScript || !$typoScript->hasSetup()) {
            return $paths;
        }

        $configured = $typoScript->getSetupArray();
        foreach (Constants::IMAGE_BADGE_PARTIAL_ROOT_PATHS_TYPOSCRIPT as $key) {
            $configured = is_array($configured) ? ($configured[$key] ?? null) : null;
        }
        if (!is_array($configured)) {
            return $paths;
        }

        ksort($configured, SORT_NUMERIC);
        foreach ($configured as $path) {
            if (is_string($path) && trim($path) !== '') {
                $paths[] = trim($path);
            }
        }

        return array_values(array_unique($paths));
    }
}
