<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Tests\Command;

use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\SearchService;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Contracts\Core\Repository\Values\Content\Search\SearchHit;
use Ibexa\Contracts\Core\Repository\Values\Content\Search\SearchResult;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Contracts\Core\Variation\Values\Variation;
use Ibexa\Contracts\Core\Variation\VariationHandler;
use Ibexa\Core\FieldType\Date\Type as DateType;
use Ibexa\Core\FieldType\DateAndTime\Type as DateAndTimeType;
use Ibexa\Core\FieldType\Image\Type as ImageType;
use Ibexa\Core\FieldType\Image\Value as ImageValue;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinitionCollection;
use Netgen\Bundle\SiteBundle\Command\GenerateImageVariationsCommand;
use Netgen\Bundle\SiteBundle\Command\UpdatePublishDateCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Cache\Adapter\TagAwareAdapterInterface;
use Symfony\Component\Console\Helper\HelperSet;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The commands know the field types by the names that the installed core gives them.
 */
#[CoversClass(GenerateImageVariationsCommand::class)]
#[CoversClass(UpdatePublishDateCommand::class)]
final class FieldTypeNamesTest extends TestCase
{
    public function testVariationsAreGeneratedForPictures(): void
    {
        $content = new Content(
            [
                'versionInfo' => new VersionInfo(['contentInfo' => new ContentInfo(['id' => 42, 'mainLanguageCode' => 'eng-GB'])]),
                'internalFields' => [
                    new Field(
                        [
                            'fieldDefIdentifier' => 'image',
                            'fieldTypeIdentifier' => $this->getName(ImageType::class),
                            'languageCode' => 'eng-GB',
                            'value' => new ImageValue(['uri' => '/picture.png']),
                        ],
                    ),
                ],
            ],
        );

        $result = new SearchResult(['totalCount' => 1, 'searchHits' => [new SearchHit(['valueObject' => $content])]]);
        $searchService = self::createStub(SearchService::class);
        $searchService->method('findContentInfo')->willReturn($result);
        $searchService->method('findContent')->willReturn($result);

        $repository = self::createStub(Repository::class);
        $repository->method('getSearchService')->willReturn($searchService);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback): mixed => $callback($repository));

        $configResolver = self::createStub(ConfigResolverInterface::class);
        $configResolver->method('getParameter')->willReturn(['eng-GB']);

        $variationHandler = $this->createMock(VariationHandler::class);
        $variationHandler->expects(self::once())->method('getVariation')->willReturn(new Variation());

        $command = new GenerateImageVariationsCommand(
            $repository,
            $variationHandler,
            self::createStub(TagAwareAdapterInterface::class),
            $configResolver,
        );

        self::assertSame(0, (new CommandTester($command))->execute(['--variations' => 'small']));
    }

    /**
     * @param class-string $fieldType
     */
    #[DataProvider('provideThePublishDateComesFromADateFieldCases')]
    public function testThePublishDateComesFromADateField(string $fieldType): void
    {
        $contentType = new ContentType(
            [
                'fieldDefinitions' => new FieldDefinitionCollection(
                    [new FieldDefinition(['identifier' => 'date', 'fieldTypeIdentifier' => $this->getName($fieldType)])],
                ),
            ],
        );

        $contentTypeService = self::createStub(ContentTypeService::class);
        $contentTypeService->method('loadContentTypeByIdentifier')->willReturn($contentType);

        $searchService = self::createStub(SearchService::class);
        $searchService->method('findContent')->willReturn(new SearchResult(['totalCount' => 0]));

        $repository = self::createStub(Repository::class);
        $repository->method('getContentTypeService')->willReturn($contentTypeService);
        $repository->method('getSearchService')->willReturn($searchService);

        $command = new UpdatePublishDateCommand($repository);
        $command->setHelperSet(new HelperSet(['question' => new QuestionHelper()]));

        $tester = new CommandTester($command);
        $tester->execute(['--content-type' => 'article', '--field-def-identifier' => 'date']);

        self::assertStringContainsString('No content found', $tester->getDisplay());
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function provideThePublishDateComesFromADateFieldCases(): iterable
    {
        yield 'date' => [DateType::class];

        yield 'date and time' => [DateAndTimeType::class];
    }

    /**
     * @param class-string $fieldType
     */
    private function getName(string $fieldType): string
    {
        return (new ReflectionClass($fieldType))->newInstanceWithoutConstructor()->getFieldTypeIdentifier();
    }
}
