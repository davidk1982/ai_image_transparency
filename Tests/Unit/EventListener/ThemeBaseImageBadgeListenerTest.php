<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Tests\Unit\EventListener;

use DavidKohr\AiImageTransparency\EventListener\ThemeBaseImageBadgeListener;
use DavidKohr\AiImageTransparency\Service\TransparencyLabelRenderer;
use DavidKohr\ThemeBase\Event\CollectImageBadgesEvent;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Localization\Locale;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Core\View\ViewInterface;

final class ThemeBaseImageBadgeListenerTest extends TestCase
{
    private ViewInterface&MockObject $view;
    private ExtensionConfiguration&MockObject $extensionConfiguration;
    private ThemeBaseImageBadgeListener $subject;
    private ?ViewFactoryData $viewFactoryData = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (!class_exists(CollectImageBadgesEvent::class)) {
            self::markTestSkipped('EXT:theme_base is not installed.');
        }
        $this->view = $this->createMock(ViewInterface::class);
        $viewFactory = $this->createMock(ViewFactoryInterface::class);
        $viewFactory->method('create')->willReturnCallback(
            function (ViewFactoryData $data): ViewInterface {
                $this->viewFactoryData = $data;
                return $this->view;
            }
        );
        $this->extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $this->subject = new ThemeBaseImageBadgeListener(new TransparencyLabelRenderer(
            $viewFactory,
            $this->extensionConfiguration,
            $this->createMock(PageRenderer::class),
        ));
        $this->registerLabels();
    }

    protected function tearDown(): void
    {
        $this->resetLabels();
        parent::tearDown();
    }

    #[Test]
    public function getPartialRootPathsStartsWithTheOwnPathWithoutTypoScript(): void
    {
        self::assertSame(
            ['EXT:ai_image_transparency/Resources/Private/Partials/'],
            $this->subject->getPartialRootPaths(new ServerRequest('https://example.org/')),
        );
    }

    #[Test]
    public function getPartialRootPathsAppendsTheContentElementPathsInKeyOrder(): void
    {
        $request = $this->createRequest([
            'lib.' => ['contentElement.' => ['partialRootPaths.' => [
                '20' => 'EXT:theme/Partials/',
                '0' => 'EXT:fluid_styled_content/Resources/Private/Partials/',
                '10' => ' ',
                '30' => 'EXT:theme/Partials/',
            ]]],
        ]);

        self::assertSame(
            [
                'EXT:ai_image_transparency/Resources/Private/Partials/',
                'EXT:fluid_styled_content/Resources/Private/Partials/',
                'EXT:theme/Partials/',
            ],
            $this->subject->getPartialRootPaths($request),
        );
    }

    #[Test]
    public function invokeAddsTheBadgeForAiImages(): void
    {
        $this->extensionConfiguration->method('get')->willReturn(['showIcon' => '1']);
        $this->view->method('render')->willReturn('<span class="image-badge image-badge--ai"></span>');
        $event = new CollectImageBadgesEvent($this->createFile(2), $this->createRequest([]), 'image');
        $event->addBadge('copyright', '<span class="image-badge image-badge--copyright"></span>', 50);

        ($this->subject)($event);

        self::assertSame(
            [
                'ai-transparency' => '<span class="image-badge image-badge--ai"></span>',
                'copyright' => '<span class="image-badge image-badge--copyright"></span>',
            ],
            $event->getBadges(),
        );
        self::assertNotNull($this->viewFactoryData);
        self::assertSame(['EXT:ai_image_transparency/Resources/Private/Partials/'], $this->viewFactoryData->partialRootPaths);
    }

    #[Test]
    public function invokeAddsNoBadgeForOriginalImages(): void
    {
        $this->extensionConfiguration->method('get')->willReturn(['showIcon' => '1']);
        $event = new CollectImageBadgesEvent($this->createFile(0), new ServerRequest('https://example.org/'), 'image');

        ($this->subject)($event);

        self::assertFalse($event->hasBadge('ai-transparency'));
    }

    /**
     * @param array<string, mixed> $setup
     */
    private function createRequest(array $setup): ServerRequest
    {
        $typoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $typoScript->setSetupTree(new RootNode());
        $typoScript->setSetupArray($setup);

        return (new ServerRequest('https://example.org/'))->withAttribute('frontend.typoscript', $typoScript);
    }

    private function createFile(int $status): File&MockObject
    {
        $file = $this->createMock(File::class);
        $file->method('hasProperty')->willReturnCallback(static fn(string $key): bool => $key === 'ai_status');
        $file->method('getProperty')->willReturnCallback(static fn(string $key): mixed => $key === 'ai_status' ? $status : null);
        $file->method('getUid')->willReturn(7);

        return $file;
    }

    /**
     * @var array<string, string>
     */
    private static array $labels = [
        'fe.notice.generated' => 'AI-generated image',
        'fe.notice.modified' => 'AI-modified image',
        'fe.verified' => 'Content Credentials verified',
        'fe.close' => 'Close',
    ];

    private function registerLabels(): void
    {
        /** @var array<string, mixed> $storage */
        $storage = [];
        $runtimeCache = $this->createMock(FrontendInterface::class);
        $runtimeCache->method('get')->willReturnCallback(
            static function (string $identifier) use (&$storage): mixed {
                return $storage[$identifier] ?? false;
            }
        );
        $runtimeCache->method('set')->willReturnCallback(
            static function (string $identifier, mixed $data) use (&$storage): void {
                $storage[$identifier] = $data;
            }
        );
        $cacheManager = $this->createMock(CacheManager::class);
        $cacheManager->method('getCache')->with('runtime')->willReturn($runtimeCache);
        GeneralUtility::setSingletonInstance(CacheManager::class, $cacheManager);

        $languageService = $this->createMock(LanguageService::class);
        $languageService->method('getLocale')->willReturn(new Locale('en'));
        $languageService->method('sL')->willReturnCallback(
            static function (string $input): string {
                $key = substr($input, (int)strrpos($input, ':') + 1);
                return self::$labels[$key] ?? '';
            }
        );
        $languageServiceFactory = $this->createMock(LanguageServiceFactory::class);
        $languageServiceFactory->method('create')->willReturn($languageService);
        $languageServiceFactory->method('createFromUserPreferences')->willReturn($languageService);
        for ($i = 0; $i < 20; $i++) {
            GeneralUtility::addInstance(LanguageServiceFactory::class, $languageServiceFactory);
        }
    }

    private function resetLabels(): void
    {
        GeneralUtility::purgeInstances();
        GeneralUtility::resetSingletonInstances([]);
    }
}
