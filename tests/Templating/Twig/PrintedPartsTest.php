<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Tests\Templating\Twig;

use Netgen\Bundle\SiteBundle\Templating\Twig\Environment;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;
use Twig\TwigFunction;

use function iterator_to_array;
use function ob_get_level;

/**
 * In debug mode a page keeps the order of its parts, also of those that are printed and not yielded.
 */
final class PrintedPartsTest extends TestCase
{
    private const TEMPLATES = [
        'page' => 'one {% part %} two',
        'outer' => 'start {% include "page" %} end {% part %}',
        'layout' => '<main>{% block content %}{% endblock %}</main>{% part %}',
        'child' => '{% extends "layout" %}{% block content %}a {% part %} b{% include "page" %}{% endblock %}',
        'broken' => 'one {% part %}{% include "failing" %}',
        'failing' => 'two {% part %}{{ fail() }}',
    ];

    public function testOrderWithPrintedParts(): void
    {
        $this->checkOrder(false);
    }

    public function testOrderWithYieldedParts(): void
    {
        $this->checkOrder(true);
    }

    public function testExceptionClosesTheBuffers(): void
    {
        $level = ob_get_level();
        $message = '';

        try {
            iterator_to_array($this->createEnvironment(false)->load('broken')->unwrap()->yield([]), false);
        } catch (RuntimeError $e) {
            $message = $e->getMessage();
        }

        self::assertStringContainsString('failed on purpose', $message);
        self::assertSame($level, ob_get_level());
        $this->expectOutputString('');
    }

    private function checkOrder(bool $useYield): void
    {
        $twig = $this->createEnvironment($useYield);

        self::assertSame('one [part] two', $twig->render('page'));
        self::assertSame('start one [part] two end [part]', $twig->render('outer'));
        self::assertSame('<main>a [part] bone [part] two</main>[part]', $twig->render('child'));
        $this->expectOutputString('');
    }

    private function createEnvironment(bool $useYield): Environment
    {
        $twig = new Environment(new ArrayLoader(self::TEMPLATES), ['debug' => true, 'use_yield' => $useYield]);
        $twig->addTokenParser(new PrintedTokenParser());
        $twig->addFunction(new TwigFunction('fail', static function (): void {
            throw new RuntimeException('failed on purpose');
        }));

        return $twig;
    }
}
