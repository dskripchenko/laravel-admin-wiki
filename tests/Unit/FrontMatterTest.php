<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Tests\Unit;

use Dskripchenko\LaravelAdminWiki\Sync\FrontMatter;
use PHPUnit\Framework\TestCase;

final class FrontMatterTest extends TestCase
{
    public function test_compose_and_split_round_trip_the_body_byte_for_byte(): void
    {
        $body = "# Title: with colon\n\n---\n\nA rule above, \"quotes\", тест 👋\n\n";
        $meta = ['title' => 'Deploy: "blue/green" — шаги', 'slug' => 'deploy', 'labels' => ['ops', 'a, b', "it's"], 'position' => 3];

        $text = FrontMatter::compose($meta, $body);

        $this->assertStringStartsWith("---\ntitle: \"Deploy: \\\"blue/green\\\" — шаги\"\nslug: \"deploy\"\n", $text);
        [$read, $readBody] = FrontMatter::split($text);
        $this->assertSame($body, $readBody);
        $this->assertSame(['title' => $meta['title'], 'slug' => 'deploy', 'labels' => ['ops', 'a, b', "it's"], 'position' => '3'], $read);
    }

    public function test_text_without_front_matter_is_all_body(): void
    {
        $this->assertSame([[], "# Hello\n"], FrontMatter::split("# Hello\n"));
        $this->assertSame([[], "---\ntitle: never closed\n"], FrontMatter::split("---\ntitle: never closed\n"));
        $this->assertSame([[], ''], FrontMatter::split(''));
    }

    public function test_hand_written_front_matter(): void
    {
        $text = "---\r\n# a comment\r\ntitle: Plain title # trailing comment\r\nslug: 'it''s'\r\nlabels:\r\n  - one\r\n  - \"two words\"\r\nowner:\r\nempty_list: []\r\nnested: {a: 1}\r\n---\r\nBody";

        [$meta, $body] = FrontMatter::split($text);

        $this->assertSame('Body', $body);
        $this->assertSame('Plain title', $meta['title']);
        $this->assertSame("it's", $meta['slug']);
        $this->assertSame(['one', 'two words'], $meta['labels']);
        $this->assertSame([], $meta['owner']);
        $this->assertSame([], $meta['empty_list']);
        $this->assertSame('{a: 1}', $meta['nested'], 'outside the subset: read as a string');
    }

    public function test_an_empty_header_and_a_body_starting_with_a_rule(): void
    {
        [$meta, $body] = FrontMatter::split("---\n---\n---\nnot front matter\n");

        $this->assertSame([], $meta);
        $this->assertSame("---\nnot front matter\n", $body);
    }
}
