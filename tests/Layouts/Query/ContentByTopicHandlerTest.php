<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Tests\Layouts\Query;

use Netgen\Bundle\SiteBundle\Layouts\Query\ContentByTopicHandler;
use Netgen\Layouts\API\Values\Collection\Query;
use Netgen\Layouts\Parameters\Parameter;
use Netgen\Layouts\Parameters\ParameterList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(ContentByTopicHandler::class)]
#[RequiresMethod(Query::class, 'fromArray')]
final class ContentByTopicHandlerTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, mixed, bool}>
     */
    public static function contextualProvider(): iterable
    {
        yield 'topic from current content' => [true, false, true];

        yield 'current location' => [false, true, true];

        yield 'both' => [true, true, true];

        yield 'neither' => [false, false, false];

        yield 'only strict true counts' => [1, null, false];
    }

    #[DataProvider('contextualProvider')]
    public function testIsContextual(mixed $useTopicFromCurrentContent, mixed $useCurrentLocation, bool $expected): void
    {
        $query = Query::fromArray(
            [
                'parameters' => new ParameterList(
                    [
                        'use_topic_from_current_content' => Parameter::fromArray(
                            ['name' => 'use_topic_from_current_content', 'value' => $useTopicFromCurrentContent],
                        ),
                        'use_current_location' => Parameter::fromArray(
                            ['name' => 'use_current_location', 'value' => $useCurrentLocation],
                        ),
                    ],
                ),
            ],
        );

        // isContextual() reads only the query parameters; none of the injected services are needed
        $handler = (new ReflectionClass(ContentByTopicHandler::class))->newInstanceWithoutConstructor();

        self::assertSame($expected, $handler->isContextual($query));
    }
}
