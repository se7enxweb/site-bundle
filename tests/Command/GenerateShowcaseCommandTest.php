<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Tests\Command;

use Netgen\Bundle\SiteBundle\Command\GenerateShowcaseCommand;
use Netgen\Layouts\Block\BlockDefinition;
use Netgen\Layouts\Parameters\ParameterDefinition;
use Netgen\Layouts\Parameters\ParameterType\BooleanType;
use Netgen\Layouts\Parameters\ParameterType\ChoiceType;
use Netgen\Layouts\Parameters\ParameterType\Compound\BooleanType as CompoundBooleanType;
use Netgen\Layouts\Parameters\ParameterType\TextLineType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Covers the parameter lookup of the showcase generator against the Exponential Layouts 2.0
 * value objects (public properties instead of the 1.x getters).
 */
#[CoversClass(GenerateShowcaseCommand::class)]
#[RequiresMethod(BlockDefinition::class, 'fromArray')]
final class GenerateShowcaseCommandTest extends TestCase
{
    public function testParameterCombinationsIncludeParametersNestedInCompoundParameters(): void
    {
        $blockDefinition = BlockDefinition::fromArray(
            [
                'parameterDefinitions' => [
                    'style' => ParameterDefinition::fromArray(
                        [
                            'name' => 'style',
                            'type' => new ChoiceType(),
                            'options' => ['options' => ['Light' => 'light', 'Dark' => 'dark']],
                        ],
                    ),
                    'title' => ParameterDefinition::fromArray(['name' => 'title', 'type' => new TextLineType()]),
                    'background:enabled' => ParameterDefinition::fromArray(
                        [
                            'name' => 'background:enabled',
                            'type' => new CompoundBooleanType(),
                            'parameterDefinitions' => [
                                'background:full_width' => ParameterDefinition::fromArray(
                                    ['name' => 'background:full_width', 'type' => new BooleanType()],
                                ),
                            ],
                        ],
                    ),
                ],
            ],
        );

        $combinations = $this->invoke(
            'createParameterCombinations',
            $blockDefinition,
            ['style', 'title', 'background:full_width', 'unknown'],
        );

        self::assertSame(
            [
                ['style' => 'light', 'background:full_width' => true],
                ['style' => 'light', 'background:full_width' => false],
                ['style' => 'dark', 'background:full_width' => true],
                ['style' => 'dark', 'background:full_width' => false],
            ],
            $combinations,
        );
    }

    public function testUnknownParameterIsNotFound(): void
    {
        $blockDefinition = BlockDefinition::fromArray(['parameterDefinitions' => []]);

        self::assertNull($this->invoke('findParameterDefinition', $blockDefinition, 'unknown'));
    }

    private function invoke(string $method, mixed ...$arguments): mixed
    {
        $reflector = new ReflectionClass(GenerateShowcaseCommand::class);

        // The methods under test use no injected service, so the command is built without its constructor
        return $reflector->getMethod($method)->invoke($reflector->newInstanceWithoutConstructor(), ...$arguments);
    }
}
