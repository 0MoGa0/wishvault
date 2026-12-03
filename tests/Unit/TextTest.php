<?php

declare(strict_types=1);

namespace WishVault\Tests\Unit;

use WishVault\Support\Text;
use WishVault\Tests\TestCase;

final class TextTest extends TestCase
{
    public function testPlainRemovesHtml(): void
    {
        self::assertSame(
            'Title A great game & "more". Line two',
            Text::plain("<h2>Title</h2><p>A <b>great</b> game &amp; &quot;more&quot;.</p><script>alert(1)</script>Line<br>two"),
        );
        self::assertSame("It's <fine>", Text::plain('It&#39;s &lt;fine&gt;'));
    }

    public function testPlainRemovesMarkdown(): void
    {
        $md = "# Heading\n\n**Bold** and *italic* and ~~gone~~ `code`.\n\n- one\n- two\n1. three\n> quote\n\n---\n"
            . "See [the site](https://example.com) ![shot](https://example.com/a.png)snake_case";
        self::assertSame('Heading Bold and italic and gone code. one two three quote See the site snake_case', Text::plain($md));
    }

    public function testPlainCollapsesWhitespace(): void
    {
        self::assertSame('a b c', Text::plain("  a\n\n\tb \u{00A0} c  "));
        self::assertSame('', Text::plain('<p> </p>'));
    }

    public function testTruncate(): void
    {
        self::assertSame('short', Text::truncate('short', 10));
        self::assertSame('exactly10!', Text::truncate('exactly10!', 10));
        self::assertSame('The quick brown…', Text::truncate('The quick brown fox jumps', 18));
        self::assertSame('Ünïcödé…', Text::truncate('Ünïcödé wörds here', 10));
        // no useful word boundary: hard cut
        self::assertSame('abcdefghi…', Text::truncate('abcdefghijklmnop', 10));
        self::assertSame('One, two…', Text::truncate('One, two, three', 10));
        self::assertLessThanOrEqual(10, mb_strlen(Text::truncate(str_repeat('word ', 10), 10)));
    }
}
