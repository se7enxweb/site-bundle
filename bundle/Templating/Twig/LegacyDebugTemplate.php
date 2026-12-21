<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Templating\Twig;

use Twig\Source;

class LegacyDebugTemplate extends BaseDebugTemplate
{
    /**
     * @return string
     */
    public function getTemplateName()
    {
        return '';
    }

    /**
     * @return \Twig\Source
     */
    public function getSourceContext()
    {
        return new Source('', '');
    }

    /**
     * @return array<int, int>
     */
    public function getDebugInfo()
    {
        return [];
    }

    /**
     * Without a return type, like the compiled templates of Twig before 3.12 that extend this class.
     *
     * @param array<string, mixed> $context
     * @param array<string, mixed> $blocks
     *
     * @return iterable<string>
     */
    protected function doDisplay(array $context, array $blocks = [])
    {
        return [];
    }
}
