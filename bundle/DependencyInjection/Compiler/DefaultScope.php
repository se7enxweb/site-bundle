<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\DependencyInjection\Compiler;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;

use function constant;
use function defined;
use function is_string;

/**
 * Name of the "default" configuration scope, for the compiler passes of this bundle.
 *
 * Current cores declare it on ConfigResolverInterface. Earlier 5.0 cores declare it only on
 * the ConfigResolver class, which upstream removed, so both are looked up in that order.
 *
 * @internal
 */
final class DefaultScope
{
    private const SOURCES = [
        ConfigResolverInterface::class . '::SCOPE_DEFAULT',
        'Ibexa\Bundle\Core\DependencyInjection\Configuration\ConfigResolver::SCOPE_DEFAULT',
    ];

    private const FALLBACK = 'default';

    public static function name(): string
    {
        foreach (self::SOURCES as $source) {
            if (!defined($source)) {
                continue;
            }

            $scope = constant($source);

            if (is_string($scope)) {
                return $scope;
            }
        }

        return self::FALLBACK;
    }
}
