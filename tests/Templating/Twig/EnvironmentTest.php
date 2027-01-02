<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Tests\Templating\Twig;

use Netgen\Bundle\SiteBundle\Templating\Twig\BaseDebugTemplate;
use Netgen\Bundle\SiteBundle\Templating\Twig\DebugTemplate;
use Netgen\Bundle\SiteBundle\Templating\Twig\Environment;
use Netgen\Bundle\SiteBundle\Templating\Twig\LegacyDebugTemplate;
use PHPUnit\Framework\TestCase;
use Twig\Loader\ArrayLoader;

/**
 * The classes of the debug mode load with the installed Twig, whatever its version and package are.
 */
final class EnvironmentTest extends TestCase
{
    private const TEMPLATES = [
        'layout' => '<main>{% block content %}{% endblock %}</main>',
        'page' => '{% extends "layout" %}{% block content %}{{ name }}{% endblock %}',
    ];

    public function testPageInDebugMode(): void
    {
        $twig = $this->createEnvironment(true);

        self::assertSame('<main>Foo</main>', $twig->render('page', ['name' => 'Foo']));
        self::assertInstanceOf(BaseDebugTemplate::class, $twig->load('page')->unwrap());
    }

    public function testPageOutOfDebugMode(): void
    {
        $twig = $this->createEnvironment(false);

        self::assertSame('<main>Foo</main>', $twig->render('page', ['name' => 'Foo']));
        self::assertNotInstanceOf(BaseDebugTemplate::class, $twig->load('page')->unwrap());
    }

    public function testClassesCanBeLoaded(): void
    {
        $twig = $this->createEnvironment(true);

        foreach ([new DebugTemplate($twig), new LegacyDebugTemplate($twig)] as $template) {
            self::assertSame('', $template->getTemplateName());
            self::assertSame('', $template->getSourceContext()->getCode());
            self::assertSame([], $template->getDebugInfo());
        }
    }

    private function createEnvironment(bool $debug): Environment
    {
        return new Environment(new ArrayLoader(self::TEMPLATES), ['debug' => $debug]);
    }
}
