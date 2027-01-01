<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Tests\Layouts\Block\Plugin;

use Ibexa\Core\Base\Exceptions\NotFoundException;
use Netgen\Bundle\SiteBundle\Layouts\Block\Plugin\BackgroundImagePlugin;
use Netgen\IbexaSiteApi\API\LoadService;
use Netgen\IbexaSiteApi\API\Values\Content;
use Netgen\Layouts\API\Values\Block\Block;
use Netgen\Layouts\Block\DynamicParameters;
use Netgen\Layouts\Parameters\Parameter;
use Netgen\Layouts\Parameters\ParameterList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\TestCase;

#[CoversClass(BackgroundImagePlugin::class)]
#[RequiresMethod(Block::class, 'fromArray')]
final class BackgroundImagePluginTest extends TestCase
{
    public function testNoImageWhenTheParameterIsEmpty(): void
    {
        $loadService = $this->createMock(LoadService::class);
        $loadService->expects(self::never())->method('loadContent');

        $params = new DynamicParameters();
        (new BackgroundImagePlugin($loadService))->getDynamicParameters($params, $this->createBlock(null, true));

        self::assertTrue($params->offsetExists('background_image:image_content'));
        self::assertNull($params['background_image:image_content']);
    }

    public function testImageContentIsLoadedFromTheParameterValue(): void
    {
        $content = self::createStub(Content::class);

        $loadService = $this->createMock(LoadService::class);
        $loadService->expects(self::once())->method('loadContent')->with(42)->willReturn($content);

        $params = new DynamicParameters();
        (new BackgroundImagePlugin($loadService))->getDynamicParameters($params, $this->createBlock(42, false));

        self::assertSame($content, $params['background_image:image_content']);
    }

    public function testMissingImageContentLeavesNoImage(): void
    {
        $loadService = self::createStub(LoadService::class);
        $loadService->method('loadContent')->willThrowException(new NotFoundException('content', 42));

        $params = new DynamicParameters();
        (new BackgroundImagePlugin($loadService))->getDynamicParameters($params, $this->createBlock(42, false));

        self::assertNull($params['background_image:image_content']);
    }

    private function createBlock(?int $value, bool $isEmpty): Block
    {
        return Block::fromArray(
            [
                'parameters' => new ParameterList(
                    [
                        'background_image:image' => Parameter::fromArray(
                            [
                                'name' => 'background_image:image',
                                'value' => $value,
                                'isEmpty' => $isEmpty,
                            ],
                        ),
                    ],
                ),
            ],
        );
    }
}
