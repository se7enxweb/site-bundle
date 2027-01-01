<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Tests\Templating\Twig;

use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\Node;

/**
 * A part of a template that is printed directly if "use_yield" is off, like a component with content.
 */
#[YieldReady]
final class PrintedNode extends Node
{
    public function compile(Compiler $compiler): void
    {
        $compiler->write($compiler->getEnvironment()->useYield() ? "yield '[part]';\n" : "echo '[part]';\n");
    }
}
