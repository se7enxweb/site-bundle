<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Tests\Templating\Twig;

use Twig\Node\Node;
use Twig\Token;
use Twig\TokenParser\AbstractTokenParser;

final class PrintedTokenParser extends AbstractTokenParser
{
    public function parse(Token $token): Node
    {
        $this->parser->getStream()->expect(Token::BLOCK_END_TYPE);

        return new PrintedNode([], [], $token->getLine());
    }

    public function getTag(): string
    {
        return 'part';
    }
}
