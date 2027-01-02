<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Tests\Debug;

use ArrayIterator;
use Netgen\Bundle\SiteBundle\Debug\DebugProcessor;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\DependencyInjection\ServicesResetter;
use Symfony\Component\HttpKernel\Log\DebugLoggerInterface;

final class DebugProcessorTest extends TestCase
{
    /**
     * Symfony calls reset() on the service this class takes the place of, for example at the start of a request after
     * the container was built in the same process.
     */
    public function testTheServicesResetterEmptiesTheLogs(): void
    {
        $innerProcessor = new class implements DebugLoggerInterface {
            /** @var string[] */
            public array $logs = ['a message'];

            public function getLogs(?Request $request = null): array
            {
                return $this->logs;
            }

            public function countErrors(?Request $request = null): int
            {
                return 0;
            }

            public function clear(): void
            {
                $this->logs = [];
            }
        };

        $processor = new DebugProcessor($innerProcessor);
        self::assertSame(['a message'], $processor->getLogs());

        $resetter = new ServicesResetter(
            new ArrayIterator(['debug.log_processor' => $processor]),
            ['debug.log_processor' => ['reset']],
        );
        $resetter->reset();

        self::assertSame([], $processor->getLogs());
    }
}
