<?php declare(strict_types=1);

namespace Yireo\ThemeOverrideChecker\Test\Unit\Util;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\SplFileInfo;
use Yireo\ThemeOverrideChecker\Util\FileInspector;
use Yireo\ThemeOverrideChecker\Util\FileStripper;

class FileInspectorTest extends TestCase
{
    private string $baseDir = '';

    protected function setUp(): void
    {
        $this->baseDir = sys_get_temp_dir() . '/file-inspector-' . uniqid();
        mkdir($this->baseDir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->baseDir . '/*') ?: []);
        rmdir($this->baseDir);
    }

    public function testGetContents(): void
    {
        $inspector = $this->getFileInspector('file.phtml', "<div>\n</div>");

        $this->assertSame("<div>\n</div>", $inspector->getContents());
    }

    public static function getFiles(): array
    {
        return [
            'plain lines' => ['file.phtml', "a\nb\nc", ['a', 'b', 'c']],
            'blank lines are ignored' => ['file.phtml', "a\n\n   \n\t\nb\n", ['a', 'b']],
            'windows line endings' => ['file.phtml', "a\r\n\r\nb\r\n", ["a\r", "b\r"]],
            'zero line is kept' => ['file.phtml', "a\n0\nb", ['a', '0', 'b']],
            'html comments are ignored' => ['file.phtml', "<!-- comment -->\n<div/>", ['<div/>']],
            'js comments are ignored' => ['file.js', "// comment\na;\n/* b */\nc;", ['a;', 'c;']],
            'less comments are ignored' => ['file.less', "/* a */\n.a{}\n// b\n.b{}", ['.a{}', '.b{}']],
            'empty file' => ['file.phtml', '', []],
        ];
    }

    #[DataProvider('getFiles')]
    public function testGetLines(string $fileName, string $contents, array $expectedLines): void
    {
        $inspector = $this->getFileInspector($fileName, $contents);

        $this->assertSame($expectedLines, array_values($inspector->getLines()));
        $this->assertSame(count($expectedLines), $inspector->getLineCount());
    }

    private function getFileInspector(string $fileName, string $contents): FileInspector
    {
        file_put_contents($this->baseDir . '/' . $fileName, $contents);
        $file = new SplFileInfo($this->baseDir . '/' . $fileName, '', $fileName);

        return new FileInspector($file, new FileStripper());
    }
}
