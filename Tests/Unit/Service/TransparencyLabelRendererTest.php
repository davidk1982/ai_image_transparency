<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Tests\Unit\Service;

use DavidKohr\AiImageTransparency\Service\MetadataDetectionService;
use DavidKohr\AiImageTransparency\Service\TransparencyLabelRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Localization\Locale;
use TYPO3\CMS\Core\Package\PackageInterface;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\MetaDataAspect;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Core\View\ViewInterface;
use TYPO3\CMS\Extbase\Domain\Model\FileReference as ExtbaseFileReference;

final class TransparencyLabelRendererTest extends TestCase
{
    private ViewFactoryInterface&MockObject $viewFactory;
    private ViewInterface&MockObject $view;
    private ExtensionConfiguration&MockObject $extensionConfiguration;
    private PageRenderer&MockObject $pageRenderer;
    private TransparencyLabelRenderer $subject;

    /**
     * @var array<string, mixed>
     */
    private array $assigned = [];

    private ?ViewFactoryData $viewFactoryData = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->view = $this->createMock(ViewInterface::class);
        $this->view->method('assignMultiple')->willReturnCallback(
            function (array $values): ViewInterface {
                $this->assigned = array_merge($this->assigned, $values);
                return $this->view;
            }
        );
        $this->view->method('assign')->willReturnCallback(
            function (string $key, mixed $value): ViewInterface {
                $this->assigned[$key] = $value;
                return $this->view;
            }
        );
        $this->viewFactory = $this->createMock(ViewFactoryInterface::class);
        $this->viewFactory->method('create')->willReturnCallback(
            function (ViewFactoryData $data): ViewInterface {
                $this->viewFactoryData = $data;
                return $this->view;
            }
        );
        $this->extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $this->pageRenderer = $this->createMock(PageRenderer::class);
        $this->subject = new TransparencyLabelRenderer($this->viewFactory, $this->extensionConfiguration, $this->pageRenderer);
        $this->registerLabels();

        $packageManager = $this->createMock(PackageManager::class);
        $packageManager->method('resolvePackagePath')->willReturnCallback(
            static fn(string $path): string => str_replace('EXT:ai_image_transparency/', '/var/www/ext/ai_image_transparency/', $path)
        );
        $package = $this->createMock(PackageInterface::class);
        $package->method('getPackagePath')->willReturn('/var/www/ext/ai_image_transparency/');
        $packageManager->method('getPackage')->willReturn($package);
        $packageManager->method('extractPackageKeyFromPackagePath')->willReturn('ai_image_transparency');
        ExtensionManagementUtility::setPackageManager($packageManager);
    }

    protected function tearDown(): void
    {
        $this->resetLabels();
        parent::tearDown();
    }

    #[Test]
    public function resolveFileReturnsFalObjectsAndTheOriginalResourceOfExtbaseReferences(): void
    {
        $file = $this->createMock(File::class);
        $reference = $this->createMock(FileReference::class);
        $extbaseReference = $this->createMock(ExtbaseFileReference::class);
        $extbaseReference->method('getOriginalResource')->willReturn($reference);

        self::assertSame($file, $this->subject->resolveFile($file));
        self::assertSame($reference, $this->subject->resolveFile($reference));
        self::assertSame($reference, $this->subject->resolveFile($extbaseReference));
        self::assertNull($this->subject->resolveFile('1:/image.jpg'));
        self::assertNull($this->subject->resolveFile(null));
        self::assertNull($this->subject->resolveFile(new \stdClass()));
    }

    /**
     * @return array<string, array{0: int, 1: string|null}>
     */
    public static function statusProvider(): array
    {
        return [
            'generated' => [MetadataDetectionService::STATUS_GENERATED, 'generated'],
            'modified' => [MetadataDetectionService::STATUS_MODIFIED, 'modified'],
            'original' => [MetadataDetectionService::STATUS_ORIGINAL, null],
            'unknown' => [MetadataDetectionService::STATUS_UNKNOWN, null],
            'invalid' => [7, null],
        ];
    }

    #[Test]
    #[DataProvider('statusProvider')]
    public function statusToConceptMapsTheStatus(int $status, ?string $expected): void
    {
        self::assertSame($expected, $this->subject->statusToConcept($status));
    }

    /**
     * @return array<string, array{0: mixed, 1: array{popoverMode: string, iconVariant: string, showIcon: bool}}>
     */
    public static function configurationProvider(): array
    {
        return [
            'valid values' => [
                ['popoverMode' => 'bs5', 'iconVariant' => 'white-50', 'showIcon' => '0'],
                ['popoverMode' => 'bs5', 'iconVariant' => 'white-50', 'showIcon' => false],
            ],
            'removed bootstrap 4 mode falls back to native' => [
                ['popoverMode' => 'bs4', 'iconVariant' => 'black', 'showIcon' => '1'],
                ['popoverMode' => 'native', 'iconVariant' => 'black', 'showIcon' => true],
            ],
            'invalid values fall back to the defaults' => [
                ['popoverMode' => 'tooltip', 'iconVariant' => 'red', 'showIcon' => '1'],
                ['popoverMode' => 'native', 'iconVariant' => 'black', 'showIcon' => true],
            ],
            'empty configuration' => [
                [],
                ['popoverMode' => 'native', 'iconVariant' => 'black', 'showIcon' => true],
            ],
            'non-array configuration' => [
                '',
                ['popoverMode' => 'native', 'iconVariant' => 'black', 'showIcon' => true],
            ],
        ];
    }

    /**
     * @param array{popoverMode: string, iconVariant: string, showIcon: bool} $expected
     */
    #[Test]
    #[DataProvider('configurationProvider')]
    public function getConfigurationValidatesTheExtensionConfiguration(mixed $raw, array $expected): void
    {
        $this->extensionConfiguration->method('get')->with('ai_image_transparency')->willReturn($raw);

        self::assertSame($expected, $this->subject->getConfiguration());
    }

    #[Test]
    public function getConfigurationFallsBackToTheDefaultsWhenTheConfigurationIsMissing(): void
    {
        $this->extensionConfiguration->method('get')->willThrowException(new \RuntimeException('missing', 1));

        self::assertSame(
            ['popoverMode' => 'native', 'iconVariant' => 'black', 'showIcon' => true],
            $this->subject->getConfiguration(),
        );
    }

    #[Test]
    public function buildPopoverHtmlEscapesTheContentAndAddsTheVerifiedLine(): void
    {
        self::assertSame('&lt;b&gt;A &amp; B&lt;/b&gt;', $this->subject->buildPopoverHtml('<b>A & B</b>', false, 'Verified'));
        self::assertSame(
            'Text<span class="ai-transparency__popover-verified">✓ &lt;Verified&gt;</span>',
            $this->subject->buildPopoverHtml('Text', true, '<Verified>'),
        );
        self::assertSame('Text', $this->subject->buildPopoverHtml('Text', true, ''));
    }

    #[Test]
    public function buildVariablesReturnsNullForOriginalAndUnknownImages(): void
    {
        $configuration = ['popoverMode' => 'native', 'iconVariant' => 'black', 'showIcon' => true];

        self::assertNull($this->subject->buildVariables($this->createFile(['ai_status' => 0]), $configuration, 'black'));
        self::assertNull($this->subject->buildVariables($this->createFile(['ai_status' => -1]), $configuration, 'black'));
        self::assertNull($this->subject->buildVariables($this->createFile([]), $configuration, 'black'));
    }

    #[Test]
    public function buildVariablesFallsBackToTheNoticeWithoutDescription(): void
    {
        $variables = $this->subject->buildVariables(
            $this->createFile(['ai_status' => 2, 'ai_description' => '  ', 'ai_c2pa_verified' => 1]),
            ['popoverMode' => 'bs5', 'iconVariant' => 'black', 'showIcon' => true],
            'white',
        );

        self::assertSame([
            'status' => 2,
            'concept' => 'generated',
            'variant' => 'white',
            'iconFileName' => 'generated-white.svg',
            'noticeText' => 'AI-generated image',
            'description' => '',
            'popoverContent' => 'AI-generated image',
            'popoverHtml' => 'AI-generated image<span class="ai-transparency__popover-verified">✓ Content Credentials verified</span>',
            'popoverId' => 'ai-transparency-popover-42',
            'popoverMode' => 'bs5',
            'showIcon' => true,
            'c2paVerified' => true,
            'verifiedLabel' => 'Content Credentials verified',
            'closeLabel' => 'Close',
        ], $variables);
    }

    #[Test]
    public function buildVariablesUsesTheDescriptionAsPopoverContent(): void
    {
        $variables = $this->subject->buildVariables(
            $this->createFile(['ai_status' => '1', 'ai_description' => ' Sky replaced <AI> ', 'ai_c2pa_verified' => 0]),
            ['popoverMode' => 'native', 'iconVariant' => 'black', 'showIcon' => false],
            'black-50',
        );

        self::assertNotNull($variables);
        self::assertSame('modified', $variables['concept']);
        self::assertSame('modified-black-50.svg', $variables['iconFileName']);
        self::assertSame('AI-modified image', $variables['noticeText']);
        self::assertSame('Sky replaced <AI>', $variables['popoverContent']);
        self::assertSame('Sky replaced &lt;AI&gt;', $variables['popoverHtml']);
        self::assertFalse($variables['c2paVerified']);
        self::assertFalse($variables['showIcon']);
    }

    #[Test]
    public function renderReturnsAnEmptyStringWithoutFileOrForOriginalImages(): void
    {
        $this->viewFactory->expects(self::never())->method('create');
        $this->pageRenderer->expects(self::never())->method('addCssFile');

        self::assertSame('', $this->subject->render('not a file', null, null));
        self::assertSame('', $this->subject->render($this->createFile(['ai_status' => 0]), null, null));
    }

    #[Test]
    public function renderRendersTheViewHelperTemplateAndAddsTheAssets(): void
    {
        $this->extensionConfiguration->method('get')->willReturn(['popoverMode' => 'native', 'iconVariant' => 'black', 'showIcon' => '1']);
        $this->view->method('render')->willReturn("  <span>label</span>\n");
        $this->pageRenderer->expects(self::once())->method('addCssFile')
            ->with('EXT:ai_image_transparency/Resources/Public/Css/ai-transparency.css');
        $this->pageRenderer->expects(self::once())->method('addJsFooterFile')
            ->with('EXT:ai_image_transparency/Resources/Public/JavaScript/ai-popover.js', 'text/javascript', false, false, '', true);
        $request = new ServerRequest('https://example.org/');

        $html = $this->subject->render($this->createFile(['ai_status' => 2, 'ai_description' => '']), 'white', $request);

        self::assertSame('<span>label</span>', $html);
        self::assertNotNull($this->viewFactoryData);
        self::assertSame($request, $this->viewFactoryData->request);
        self::assertSame(
            '/var/www/ext/ai_image_transparency/Resources/Private/Templates/ViewHelper/ImageTransparency.html',
            $this->viewFactoryData->templatePathAndFilename,
        );
        self::assertSame(['EXT:ai_image_transparency/Resources/Private/Templates/'], $this->viewFactoryData->templateRootPaths);
        self::assertSame('white', $this->assigned['variant']);
        self::assertSame('generated-white.svg', $this->assigned['iconFileName']);
    }

    #[Test]
    public function renderUsesTheConfiguredVariantWithoutOverride(): void
    {
        $this->extensionConfiguration->method('get')->willReturn(['iconVariant' => 'black-50']);
        $this->view->method('render')->willReturn('<span>label</span>');

        $this->subject->render($this->createFile(['ai_status' => 1]), '', null);

        self::assertSame('modified-black-50.svg', $this->assigned['iconFileName']);
    }

    #[Test]
    public function renderTagsThePageWithTheMetaDataRecordAlsoForOriginalImages(): void
    {
        $this->extensionConfiguration->method('get')->willReturn([]);
        $this->view->method('render')->willReturn('<span>label</span>');
        $collector = new CacheDataCollector();
        $request = (new ServerRequest('https://example.org/'))->withAttribute('frontend.cache.collector', $collector);

        $this->subject->render($this->createFile(['ai_status' => 2], 7), null, $request);
        $this->subject->render($this->createFile(['ai_status' => 0], 8), null, $request);

        self::assertSame(
            ['sys_file_metadata_7', 'sys_file_metadata_8'],
            array_values(array_map(static fn(CacheTag $tag): string => $tag->name, $collector->getCacheTags())),
        );
    }

    #[Test]
    public function addMetaDataCacheTagDoesNothingWithoutCollectorOrMetaDataRecord(): void
    {
        $collector = new CacheDataCollector();
        $request = (new ServerRequest('https://example.org/'))->withAttribute('frontend.cache.collector', $collector);

        $this->subject->addMetaDataCacheTag($this->createFile([], 7), null);
        $this->subject->addMetaDataCacheTag($this->createFile([], 7), new ServerRequest('https://example.org/'));
        $this->subject->addMetaDataCacheTag($this->createFile([], 0), $request);

        self::assertSame([], $collector->getCacheTags());
    }

    #[Test]
    public function renderBadgeRendersThePartialWithTheGivenPaths(): void
    {
        $this->extensionConfiguration->method('get')->willReturn(['popoverMode' => 'native', 'iconVariant' => 'white', 'showIcon' => '1']);
        $this->view->expects(self::once())->method('render')->with('ImageBadges/Render')->willReturn(' <span class="image-badge"></span> ');
        $this->pageRenderer->expects(self::once())->method('addCssFile');
        $this->pageRenderer->expects(self::once())->method('addJsFooterFile');
        $file = $this->createFile(['ai_status' => 2]);
        $paths = ['EXT:ai_image_transparency/Resources/Private/Partials/', 'EXT:my_theme/Partials/'];

        $html = $this->subject->renderBadge($file, new ServerRequest('https://example.org/'), $paths, ['context' => 'image']);

        self::assertSame('<span class="image-badge"></span>', $html);
        self::assertNotNull($this->viewFactoryData);
        self::assertSame($paths, $this->viewFactoryData->partialRootPaths);
        self::assertSame('ImageBadges/AiLabel', $this->assigned['partial']);
        self::assertSame('image', $this->assigned['context']);
        self::assertSame($file, $this->assigned['file']);
        self::assertSame('generated-white.svg', $this->assigned['iconFileName']);
    }

    #[Test]
    public function renderBadgeRendersNothingWhenTheIconIsDisabledOrTheImageIsOriginal(): void
    {
        $this->extensionConfiguration->method('get')->willReturnOnConsecutiveCalls(['showIcon' => '0'], ['showIcon' => '1']);
        $this->viewFactory->expects(self::never())->method('create');
        $request = new ServerRequest('https://example.org/');

        self::assertSame('', $this->subject->renderBadge($this->createFile(['ai_status' => 2]), $request, []));
        self::assertSame('', $this->subject->renderBadge($this->createFile(['ai_status' => 0]), $request, []));
    }

    /**
     * @param array<string, mixed> $properties
     */
    private function createFile(array $properties, int $metaDataUid = 0): File&MockObject
    {
        $metaData = $this->createMock(MetaDataAspect::class);
        $metaData->method('get')->willReturn($metaDataUid > 0 ? ['uid' => $metaDataUid] : []);
        $file = $this->createMock(File::class);
        $file->method('getMetaData')->willReturn($metaData);
        $file->method('hasProperty')->willReturnCallback(
            static fn(string $key): bool => isset($properties[$key])
        );
        $file->method('getProperty')->willReturnCallback(
            static fn(string $key): mixed => $properties[$key] ?? null
        );
        $file->method('getUid')->willReturn(42);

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
        if (method_exists(LanguageService::class, 'translate')) {
            $languageService->method('translate')->willReturnCallback(
                static fn(string $key): string => self::$labels[$key] ?? ''
            );
        }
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
