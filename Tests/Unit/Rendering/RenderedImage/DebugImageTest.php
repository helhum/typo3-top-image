<?php
declare(strict_types=1);

namespace Helhum\TopImage\Tests\Unit\Rendering\RenderedImage;

use Helhum\TopImage\Definition\ImageSource;
use Helhum\TopImage\Rendering\RenderedImage\DebugImage;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Imaging\ImageResource;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Imaging\GifBuilder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class DebugImageTest extends UnitTestCase
{
    #[Test]
    public function debugModeUsesImageResourcePublicUrl(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['top_image']['debugMode'] = true;
        $resource = new ImageResource(300, 200, 'jpg', '/unused/debug.jpg', '/typo3temp/assets/images/debug.jpg');
        $gifBuilder = $this->getMockBuilder(GifBuilder::class)->disableOriginalConstructor()->onlyMethods(['start', 'gifBuild'])->getMock();
        $gifBuilder->expects(self::once())->method('start')->with(self::callback(static function (array $configuration): bool {
            return $configuration['XY'] === '300,200' && $configuration['30.']['text'] === 'format: jpg';
        }), []);
        $gifBuilder->expects(self::once())->method('gifBuild')->willReturn($resource);
        GeneralUtility::addInstance(GifBuilder::class, $gifBuilder);

        $debugImage = new DebugImage($this->createProcessedFileStub(), new ImageSource([300]));
        self::assertSame('/typo3temp/assets/images/debug.jpg', $debugImage->getPublicUrl());
    }

    #[Test]
    public function disabledDebugModeUsesProcessedFilePublicUrl(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['top_image']['debugMode'] = false;

        $debugImage = new DebugImage($this->createProcessedFileStub(), new ImageSource([300]));
        self::assertSame('/fileadmin/image.jpg', $debugImage->getPublicUrl());
    }

    #[Test]
    public function failedDebugImagePreservesEmptyResultUrl(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['top_image']['debugMode'] = true;
        $gifBuilder = $this->getMockBuilder(GifBuilder::class)->disableOriginalConstructor()->onlyMethods(['start', 'gifBuild'])->getMock();
        $gifBuilder->expects(self::once())->method('start');
        $gifBuilder->expects(self::once())->method('gifBuild')->willReturn(null);
        GeneralUtility::addInstance(GifBuilder::class, $gifBuilder);

        $debugImage = new DebugImage($this->createProcessedFileStub(), new ImageSource([300]));
        self::assertSame('/', $debugImage->getPublicUrl());
    }

    private function createProcessedFileStub(): ProcessedFile
    {
        $file = self::createStub(ProcessedFile::class);
        $file->method('getProperty')->willReturnMap([['width', 300], ['height', 200]]);
        $file->method('getPublicUrl')->willReturn('/fileadmin/image.jpg');
        return $file;
    }
}
