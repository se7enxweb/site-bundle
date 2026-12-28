<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Tests\Templating\Twig;

use Netgen\Bundle\SiteBundle\Templating\Twig\BaseDebugTemplate;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Source;

use function implode;
use function iterator_to_array;

final class BaseDebugTemplateTest extends TestCase
{
    public function testTemplateFromFileIsNamed(): void
    {
        $html = $this->render(new Source('', '@site/foo.html.twig', __DIR__ . '/foo.html.twig'));

        self::assertStringContainsString('foo.html.twig (@site/foo.html.twig) -->', $html);
        self::assertStringContainsString('<p>Foo</p>', $html);
    }

    public function testTemplateWithoutFileIsShownAsItIs(): void
    {
        self::assertSame('<p>Foo</p>', $this->render(new Source('', 'design:foo.html.twig')));
    }

    private function render(Source $source): string
    {
        $template = new class(new Environment(new ArrayLoader()), $source) extends BaseDebugTemplate {
            private Source $testSource;

            public function __construct(Environment $env, Source $testSource)
            {
                parent::__construct($env);

                $this->testSource = $testSource;
            }

            public function getTemplateName(): string
            {
                return $this->testSource->getName();
            }

            public function getDebugInfo(): array
            {
                return [];
            }

            public function getSourceContext(): Source
            {
                return $this->testSource;
            }

            protected function doDisplay(array $context, array $blocks = []): iterable
            {
                yield '<p>Foo</p>';
            }
        };

        return implode('', iterator_to_array($template->yield([]), false));
    }
}
