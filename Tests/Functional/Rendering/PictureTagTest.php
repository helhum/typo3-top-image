<?php
declare(strict_types=1);

namespace Functional\Rendering;

use Helhum\TopImage\Definition\ContentField;
use Helhum\TopImage\Definition\CropVariant;
use Helhum\TopImage\Definition\ImageFormat;
use Helhum\TopImage\Definition\ImageSource;
use Helhum\TopImage\Definition\ImageVariant;
use Helhum\TopImage\Definition\ImageVariantCollection;
use Helhum\TopImage\Rendering\PictureTag;
use Helhum\TopImage\Rendering\RenderedImage\Identifier;
use Helhum\TopImage\ViewHelpers\ResponsiveImageViewHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Imaging\ImageManipulation\CropVariantCollection;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Fluid\Fluid\Core\Rendering\RenderingContext;
use TYPO3Fluid\Fluid\Core\ViewHelper\ViewHelperInvoker;

class PictureTagTest extends FunctionalTestCase
{
    private const cropVariants = '{
      "image_test": {
        "cropArea": {
          "height": 0.69453125,
          "width": 0.5947916666666667,
          "x": 0.059895833333333336,
          "y": 0
        },
        "selectedRatio": "NaN",
        "focusArea": null
      },
      "other_image": {
        "cropArea": {
          "x": 0.3729166666666667,
          "y": 0.36484375,
          "width": 0.6265625,
          "height": 0.634375
        },
        "selectedRatio": "NaN",
        "focusArea": null
      }
    }';
    protected array $testExtensionsToLoad = [
        'helhum/typo3-top-image',
        'helhum/typo3-top-image-fixture-example-one',
    ];

    protected array $configurationToUseInTestInstance = [
        'GFX' => [
            'processor_path' => '/opt/homebrew/bin/',
            'imagefile_ext' => 'gif,jpg,jpeg,tif,tiff,bmp,pcx,tga,png,pdf,ai,svg,webp',
            'jpg_quality' => 70,
            // Keep the pre-v13 WebP quality for deterministic size comparisons.
            'webp_quality' => 75,
        ]
    ];

    #[Test]
    public function testExtensionsAreLoadedAsExpected(): void
    {
        $packageManager = GeneralUtility::makeInstance(PackageManager::class);
        self::assertTrue($packageManager->isPackageActive('top_image'));
        self::assertTrue($packageManager->isPackageActive('top_image_example_one'));
    }

    #[Test]
    public function sourceFileWithSingleWidth(): void
    {
        $fileReference = $this->createFileReference();
        $imageVariant = new ImageVariant(
            id: 'test',
            appliesTo: [
                new ContentField(
                    table: 'tt_content',
                    field: 'image',
                    type: 'image',
                )
            ],
            sources: [
                new ImageSource(
                    widths: [300],
                ),
            ],
        );

        $pictureTag = new PictureTag(
            imageVariant: $imageVariant,
            fileReference: $fileReference,
            additionalTagAttributes: ['class' => 'module_image'],
        );
        self::assertSame(sprintf('<picture><source srcset="%1$s 300w" width="300" height="200" /><img src="%1$s" width="300" height="200" alt="" class="module_image" /></picture>', $this->processExpectedFile($fileReference, 300)->getPublicUrl()), $pictureTag->build()->render());
    }

    #[Test]
    public function sourceFileWithSingleWidthButMultipleFormats(): void
    {
        $fileReference = $this->createFileReference();
        $imageVariant = new ImageVariant(
            id: 'test',
            appliesTo: [
                new ContentField(
                    table: 'tt_content',
                    field: 'image',
                    type: 'image',
                )
            ],
            sources: [
                new ImageSource(
                    widths: [300],
                ),
            ],
            targetFormats: [ImageFormat::WEBP, ImageFormat::JPG]
        );

        $pictureTag = new PictureTag(
            imageVariant: $imageVariant,
            fileReference: $fileReference,
            additionalTagAttributes: ['class' => 'module_image'],
        );
        self::assertSame(
            sprintf(
                '<picture><source srcset="%1$s 300w" type="image/webp" width="300" height="200" /><source srcset="%2$s 300w" width="300" height="200" /><img src="%2$s" width="300" height="200" alt="" class="module_image" /></picture>',
                $this->processExpectedFile(fileReference: $fileReference, width: 300, format: ImageFormat::WEBP)->getPublicUrl(),
                $this->processExpectedFile(fileReference: $fileReference, width: 300, format: ImageFormat::JPG)->getPublicUrl(),
            ),
            $pictureTag->build()->render()
        );
    }

    #[Test]
    public function sourceFileWithSingleWidthButMultipleFormatsWithWrongOrderingInDefinition(): void
    {
        $fileReference = $this->createFileReference();
        $imageVariant = new ImageVariant(
            id: 'test',
            appliesTo: [
                new ContentField(
                    table: 'tt_content',
                    field: 'image',
                    type: 'image',
                )
            ],
            sources: [
                new ImageSource(
                    widths: [300],
                ),
            ],
            targetFormats: [ImageFormat::JPG, ImageFormat::WEBP]
        );

        $pictureTag = new PictureTag(
            imageVariant: $imageVariant,
            fileReference: $fileReference,
            additionalTagAttributes: ['class' => 'module_image'],
        );
        self::assertSame(
            sprintf(
                '<picture><source srcset="%1$s 300w" type="image/webp" width="300" height="200" /><source srcset="%2$s 300w" width="300" height="200" /><img src="%2$s" width="300" height="200" alt="" class="module_image" /></picture>',
                $this->processExpectedFile(fileReference: $fileReference, width: 300, format: ImageFormat::WEBP)->getPublicUrl(),
                $this->processExpectedFile(fileReference: $fileReference, width: 300, format: ImageFormat::JPG)->getPublicUrl(),
            ),
            $pictureTag->build()->render()
        );
    }

    #[Test]
    public function sourceFileWithSingleWidthButMultipleFormatsSkipsWepSourceIfItIsLargerThanJpeg(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['GFX']['webp_quality'] = 'lossless';
        $fileReference = $this->createFileReference(imageName: 'image2.jpg');
        $imageVariant = new ImageVariant(
            id: 'test',
            appliesTo: [
                new ContentField(
                    table: 'tt_content',
                    field: 'image',
                    type: 'image',
                )
            ],
            sources: [
                new ImageSource(
                    widths: [539],
                ),
            ],
            targetFormats: [ImageFormat::WEBP, ImageFormat::JPG]
        );

        $pictureTag = new PictureTag(
            imageVariant: $imageVariant,
            fileReference: $fileReference,
            additionalTagAttributes: ['class' => 'module_image'],
        );
        self::assertSame(
            sprintf(
                '<picture><source srcset="%1$s 539w" width="539" height="539" /><img src="%1$s" width="539" height="539" alt="" class="module_image" /></picture>',
                $this->processExpectedFile(fileReference: $fileReference, width: 539, format: ImageFormat::JPG)->getPublicUrl(),
            ),
            $pictureTag->build()->render()
        );
    }

    #[Test]
    public function fetchingRenderedImagesFromResultReturnsProcessedFileOfCorrectSize(): void
    {
        $fileReference = $this->createFileReference();
        $source = new ImageSource(
            widths: [300],
        );
        $imageVariant = new ImageVariant(
            id: 'test',
            appliesTo: [
                new ContentField(
                    table: 'tt_content',
                    field: 'image',
                    type: 'image',
                )
            ],
            sources: [
                $source,
            ],
        );

        $pictureTag = new PictureTag(
            imageVariant: $imageVariant,
            fileReference: $fileReference,
            additionalTagAttributes: ['class' => 'module_image'],
        );
        $builtTag = $pictureTag->build();
        self::assertSame(300, $builtTag->renderedImages->get(new Identifier(source: $source, width: 300))->getProperty('width'));
    }

    /**
     * @return iterable<string, array{?array<ImageFormat>, ?ImageFormat}>
     */
    public static function fallbackFormats(): iterable
    {
        yield 'original format' => [null, null];
        yield 'JPEG target format' => [[ImageFormat::JPG], ImageFormat::JPG];
    }

    /**
     * @param ImageFormat[]|null $targetFormats
     */
    #[Test]
    #[DataProvider('fallbackFormats')]
    public function renderedImagesIncludeExplicitFallbackSource(?array $targetFormats, ?ImageFormat $expectedFormat): void
    {
        $fileReference = $this->createFileReference(imageName: 'image1_310.png');
        $source = new ImageSource(widths: [300]);
        $fallbackSource = new ImageSource\FallbackSource(width: 200);
        $pictureTag = new PictureTag(
            imageVariant: new ImageVariant(
                id: 'test',
                appliesTo: [],
                sources: [$source],
                fallbackSource: $fallbackSource,
                targetFormats: $targetFormats,
            ),
            fileReference: $fileReference,
        );

        $builtTag = $pictureTag->build();
        $processedFile = $builtTag->renderedImages->get(Identifier::fromFallbackSource($fallbackSource));

        self::assertSame(200, $processedFile->getProperty('width'));
        self::assertSame(
            $this->processExpectedFile(fileReference: $fileReference, width: 200, format: $expectedFormat)->getPublicUrl(),
            $processedFile->getPublicUrl(),
        );
        self::assertSame(
            $this->processExpectedFile(fileReference: $fileReference, width: 300, format: $expectedFormat)->getPublicUrl(),
            $builtTag->renderedImages->get(new Identifier(source: $source, width: 300, format: $expectedFormat))->getPublicUrl(),
        );
    }

    #[Test]
    public function lastRenderedImageIsAutomaticallySelectedFallback(): void
    {
        $fileReference = $this->createFileReference();
        $pictureTag = new PictureTag(
            imageVariant: new ImageVariant(
                id: 'test',
                appliesTo: [],
                sources: [
                    new ImageSource(widths: [300]),
                    new ImageSource(
                        widths: [600, 1100],
                        artDirection: new ImageSource\ArtDirection(cropVariant: 'image_test'),
                    ),
                ],
                cropVariants: [
                    new CropVariant(
                        id: 'image_test',
                        title: 'Image Test',
                        allowedAspectRatios: [new CropVariant\FreeRatio()],
                    ),
                ],
            ),
            fileReference: $fileReference,
        );

        $processedFile = $pictureTag->build()->renderedImages->last();

        self::assertSame(600, $processedFile->getProperty('width'));
        self::assertSame(467, $processedFile->getProperty('height'));
        self::assertSame(
            $this->processExpectedFile($fileReference, 600, 'image_test')->getPublicUrl(),
            $processedFile->getPublicUrl(),
        );
    }

    #[Test]
    public function sourceFileWithMultipleWidthsAndSizes(): void
    {
        $fileReference = $this->createFileReference();
        $cropVariant = 'image_test';

        $imageVariant = new ImageVariant(
            id: 'test',
            appliesTo: [
                new ContentField(
                    table: 'tt_content',
                    field: 'image',
                    type: 'image',
                )
            ],
            sources: [
                new ImageSource(
                    widths: [300, 600],
                    sizes: ['(min-width: 760px) 50vw', '100vw'],
                    artDirection: new ImageSource\ArtDirection(
                        cropVariant: $cropVariant,
                        media: '(max-width: 2048px)'
                    ),
                ),
                new ImageSource(
                    widths: [1100],
                    artDirection: new ImageSource\ArtDirection(
                        cropVariant: $cropVariant,
                    ),
                ),
            ],
            cropVariants: [
                new CropVariant(
                    id: 'image_test',
                    title: 'Image Test',
                    allowedAspectRatios: [
                        new CropVariant\FreeRatio()
                    ],
                ),
                new CropVariant(
                    id: 'other_image',
                    title: 'Other Image Test',
                    allowedAspectRatios: [
                        new CropVariant\FreeRatio()
                    ],
                ),
            ],
        );

        $pictureTag = new PictureTag(
            imageVariant: $imageVariant,
            fileReference: $fileReference,
        );

        self::assertSame(
            sprintf(
                '<picture><source srcset="%1$s 300w, %2$s 600w" sizes="(min-width: 760px) 50vw, 100vw" media="(max-width: 2048px)" width="600" height="467" /><source srcset="%3$s 1100w" width="1100" height="856" /><img src="%3$s" width="1100" height="856" alt="" /></picture>',
                $this->processExpectedFile($fileReference, 300, $cropVariant)->getPublicUrl(),
                $this->processExpectedFile($fileReference, 600, $cropVariant)->getPublicUrl(),
                $this->processExpectedFile($fileReference, 1100, $cropVariant)->getPublicUrl(),
            ),
            $pictureTag->build()->render(),
        );
    }

    #[Test]
    public function sourceFileWithMultipleWidthsAndSizesAndWebp(): void
    {
        $fileReference = $this->createFileReference();
        $cropVariant = 'image_test';

        $imageVariant = new ImageVariant(
            id: 'test',
            appliesTo: [
                new ContentField(
                    table: 'tt_content',
                    field: 'image',
                    type: 'image',
                )
            ],
            sources: [
                new ImageSource(
                    widths: [300, 600],
                    sizes: ['(min-width: 760px) 50vw', '100vw'],
                    artDirection: new ImageSource\ArtDirection(
                        cropVariant: $cropVariant,
                        media: '(max-width: 2048px)'
                    ),
                ),
                new ImageSource(
                    widths: [1100],
                    artDirection: new ImageSource\ArtDirection(
                        cropVariant: $cropVariant,
                    ),
                ),
            ],
            cropVariants: [
                new CropVariant(
                    id: 'image_test',
                    title: 'Image Test',
                    allowedAspectRatios: [
                        new CropVariant\FreeRatio()
                    ],
                ),
                new CropVariant(
                    id: 'other_image',
                    title: 'Other Image Test',
                    allowedAspectRatios: [
                        new CropVariant\FreeRatio()
                    ],
                ),
            ],
            targetFormats: [ImageFormat::WEBP, ImageFormat::JPG],
        );

        $pictureTag = new PictureTag(
            imageVariant: $imageVariant,
            fileReference: $fileReference,
        );

        self::assertSame(
            sprintf(
                '<picture><source srcset="%1$s 300w, %2$s 600w" sizes="(min-width: 760px) 50vw, 100vw" media="(max-width: 2048px)" type="image/webp" width="600" height="467" /><source srcset="%3$s 300w, %4$s 600w" sizes="(min-width: 760px) 50vw, 100vw" media="(max-width: 2048px)" width="600" height="467" /><source srcset="%5$s 1100w" type="image/webp" width="1100" height="856" /><source srcset="%6$s 1100w" width="1100" height="856" /><img src="%6$s" width="1100" height="856" alt="" /></picture>',
                $this->processExpectedFile($fileReference, 300, $cropVariant, ImageFormat::WEBP)->getPublicUrl(),
                $this->processExpectedFile($fileReference, 600, $cropVariant, ImageFormat::WEBP)->getPublicUrl(),
                $this->processExpectedFile($fileReference, 300, $cropVariant, ImageFormat::JPG)->getPublicUrl(),
                $this->processExpectedFile($fileReference, 600, $cropVariant, ImageFormat::JPG)->getPublicUrl(),
                $this->processExpectedFile($fileReference, 1100, $cropVariant, ImageFormat::WEBP)->getPublicUrl(),
                $this->processExpectedFile($fileReference, 1100, $cropVariant, ImageFormat::JPG)->getPublicUrl(),
            ),
            $pictureTag->build()->render(),
        );
    }

    #[Test]
    public function sourceFileWithMultipleWidthsAndSizesAndExplicitFallbackSource(): void
    {
        $fileReference = $this->createFileReference([
            'alternative' => 'alt of image',
            'title' => 'title of image',
        ]);
        $cropVariant = 'image_test';

        $imageVariant = new ImageVariant(
            id: 'test',
            appliesTo: [
                new ContentField(
                    table: 'tt_content',
                    field: 'image',
                    type: 'image',
                )
            ],
            sources: [
                new ImageSource(
                    widths: [300, 600],
                    sizes: ['(min-width: 760px) 50vw', '100vw'],
                    artDirection: new ImageSource\ArtDirection(
                        cropVariant: $cropVariant,
                        media: '(max-width: 2048px)'
                    ),
                ),
                new ImageSource(
                    widths: [1100],
                    artDirection: new ImageSource\ArtDirection(
                        cropVariant: $cropVariant,
                    ),
                ),
            ],
            fallbackSource: new ImageSource\FallbackSource(
                width: 300,
                cropVariant: $cropVariant,
            ),
            cropVariants: [
                new CropVariant(
                    id: 'image_test',
                    title: 'Image Test',
                    allowedAspectRatios: [
                        new CropVariant\FreeRatio()
                    ],
                ),
                new CropVariant(
                    id: 'other_image',
                    title: 'Other Image Test',
                    allowedAspectRatios: [
                        new CropVariant\FreeRatio()
                    ],
                ),
            ],
        );

        $pictureTag = new PictureTag(
            imageVariant: $imageVariant,
            fileReference: $fileReference,
        );

        self::assertSame(
            sprintf(
                '<picture><source srcset="%1$s 300w, %2$s 600w" sizes="(min-width: 760px) 50vw, 100vw" media="(max-width: 2048px)" width="600" height="467" /><source srcset="%3$s 1100w" width="1100" height="856" /><img src="%1$s" width="300" height="234" alt="alt of image" title="title of image" /></picture>',
                $this->processExpectedFile($fileReference, 300, $cropVariant)->getPublicUrl(),
                $this->processExpectedFile($fileReference, 600, $cropVariant)->getPublicUrl(),
                $this->processExpectedFile($fileReference, 1100, $cropVariant)->getPublicUrl(),
            ),
            $pictureTag->build()->render(),
        );
    }

    #[Test]
    public function viewHelperPassesUniversalAttributesToImage(): void
    {
        $fileReference = $this->createFileReference();
        $imageVariant = new ImageVariant(id: 'test', appliesTo: [], sources: [new ImageSource([300])]);
        $expected = (new PictureTag($imageVariant, $fileReference, ['class' => 'module_image', 'id' => 'example']))->build()->render();

        self::assertSame($expected, $this->renderViewHelper($imageVariant, $fileReference, ['class' => 'module_image', 'id' => 'example']));
    }

    #[Test]
    public function viewHelperPreservesExistingAttributeEscaping(): void
    {
        $fileReference = $this->createFileReference();
        $imageVariant = new ImageVariant(id: 'test', appliesTo: [], sources: [new ImageSource([300])]);
        // Preserve the existing double escaping; fixing it is a separate change.
        $expected = (new PictureTag($imageVariant, $fileReference, ['title' => 'A &amp; &quot;B&quot;']))->build()->render();

        self::assertSame($expected, $this->renderViewHelper($imageVariant, $fileReference, ['additionalAttributes' => ['title' => 'A & "B"']]));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function renderViewHelper(ImageVariant $imageVariant, FileReference $fileReference, array $arguments): string
    {
        $collection = self::createStub(ImageVariantCollection::class);
        $collection->method('get')->willReturn($imageVariant);
        $viewHelper = new ResponsiveImageViewHelper($collection);

        return (string)(new ViewHelperInvoker())->invoke($viewHelper, ['image' => $fileReference, 'imageVariant' => 'test'] + $arguments, new RenderingContext());
    }

    /**
     * @param array<non-empty-string, string|int> $additionalProperties
     */
    private function createFileReference(array $additionalProperties = [], string $imageName = 'image1.jpg'): FileReference
    {
        $storage = GeneralUtility::makeInstance(StorageRepository::class)->findByUid(1);
        self::assertInstanceOf(ResourceStorage::class, $storage);
        $file = $storage->addFile(localFilePath: __DIR__ . '/../../Fixtures/Files/' . $imageName, targetFolder: $storage->getRootLevelFolder(), removeOriginal: false);
        self::assertInstanceOf(File::class, $file);
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('sys_file_reference');
        $connection->insert(
            'sys_file_reference',
            array_replace([
                'uid' => 1,
                'uid_local' => $file->getUid(),
                'uid_foreign' => 1,
                'tablenames' => 'tt_content',
                'crop' => self::cropVariants,
            ], $additionalProperties)
        );
        return GeneralUtility::makeInstance(ResourceFactory::class)->getFileReferenceObject(1);
    }

    private function processExpectedFile(FileReference $fileReference, int $width, string $cropVariant = 'default', ?ImageFormat $format = null): ProcessedFile
    {
        $collection = CropVariantCollection::create(self::cropVariants);
        $cropArea = $collection->getCropArea($cropVariant);
        $processingInstructions = [
            'maxWidth' => $width,
            'crop' => $cropArea->isEmpty() ? null : $cropArea->makeAbsoluteBasedOnFile($fileReference->getOriginalFile()),
        ];
        if ($format !== null) {
            $processingInstructions['fileExtension'] = $format->value;
        }

        return $fileReference->getOriginalFile()->process(
            ProcessedFile::CONTEXT_IMAGECROPSCALEMASK,
            $processingInstructions
        );
    }
}
