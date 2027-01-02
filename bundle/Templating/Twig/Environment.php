<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Templating\Twig;

use Twig\Environment as BaseEnvironment;
use Twig\Source;

use function sprintf;
use function str_replace;

final class Environment extends BaseEnvironment
{
    public function compileSource(Source $source): string
    {
        $compiledSource = parent::compileSource($source);

        if (!$this->isDebug()) {
            return $compiledSource;
        }

        // A compiled template brings every method that Twig asks for, with the return types of the installed Twig.
        // The base class declares none of them, so it fits every version, whatever package Twig comes from.
        return str_replace(
            ' extends Template',
            sprintf(' extends %s', BaseDebugTemplate::class),
            $compiledSource,
        );
    }
}
