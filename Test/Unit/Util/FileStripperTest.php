<?php declare(strict_types=1);

namespace Yireo\ThemeOverrideChecker\Test\Unit\Util;

use PHPUnit\Framework\Attributes\DataProvider;
use Yireo\ThemeOverrideChecker\Util\FileStripper;
use PHPUnit\Framework\TestCase;

class FileStripperTest extends TestCase
{
    /**
     * @param string $filename
     * @param string $originalText
     * @param string $expectedText
     * @return void
     */
    #[DataProvider('getTestSnippets')]
    public function testStrip(string $filename, string $originalText, string $expectedText): void
    {
        $fileStripper = new FileStripper();
        $this->assertEquals($expectedText, $fileStripper->strip($filename, $originalText));
    }

    /**
     * @return array<int, array{string, string, string}>
     */
    public static function getTestSnippets(): array
    {
        return [
            [
                'test.html',
                "<!-- Comment -->\n<h1>Hello world</h1>",
                "\n<h1>Hello world</h1>",
            ],
            [
                'test.html',
                "<!-- Comment\n -->\n<h1>Hello world</h1>",
                "\n<h1>Hello world</h1>",
            ],
            [
                'test.xml',
                "<!-- One -->\n<a/>\n<!-- Two -->",
                "\n<a/>\n",
            ],
            [
                'test.js',
                "//test\nconsole.log('Hello');",
                "console.log('Hello');",
            ],
            [
                'test.css',
                "/*\ntest\n*/\nconsole.log('Hello');",
                "\nconsole.log('Hello');",
            ],
        ];
    }

    public static function getCodeBetweenComments(): array
    {
        return [
            'js block comments' => ['test.js', "a; /* c1 */ b; /* c2 */ c;", "a;  b;  c;"],
            'less block comments' => ['test.less', "a{} /* c1 */\nb{}\n/* c2 */ c{}", "a{} \nb{}\n c{}"],
            'js line comment on later line' => ['test.js', "a;\n// comment\nb;", "a;\nb;"],
            'indented line comment' => ['test.ts', "a;\n    // comment\nb;", "a;\nb;"],
            'less line comment on later line' => ['test.less', "a{}\n// comment\nb{}", "a{}\nb{}"],
            'url is kept' => ['test.css', "a{background:url(\"http://example.com/a.png\")}", "a{background:url(\"http://example.com/a.png\")}"],
            'unknown extension untouched' => ['test.php', "<?php\n// comment\n/* a */", "<?php\n// comment\n/* a */"],
            'uppercase extension' => ['TEST.JS', "a;\n// comment\nb;", "a;\nb;"],
        ];
    }

    #[DataProvider('getCodeBetweenComments')]
    public function testStripKeepsCodeOutsideOfComments(string $filename, string $originalText, string $expectedText): void
    {
        $this->assertSame($expectedText, (new FileStripper())->strip($filename, $originalText));
    }

    public function testStripUnterminatedHtmlCommentKeepsText(): void
    {
        $text = '<!--' . str_repeat(" \n", 200000);

        $this->assertSame($text, (new FileStripper())->strip('test.phtml', $text));
    }

    public function testStripUnterminatedJsCommentKeepsText(): void
    {
        $text = 'a;/*' . str_repeat(" \n", 200000);

        $this->assertSame($text, (new FileStripper())->strip('test.js', $text));
    }

    public function testStripLargeHtmlComment(): void
    {
        $text = '<!--' . str_repeat(" \n", 200000) . "-->\n<h1>Hello</h1>";

        $this->assertSame("\n<h1>Hello</h1>", (new FileStripper())->strip('test.phtml', $text));
    }
}
