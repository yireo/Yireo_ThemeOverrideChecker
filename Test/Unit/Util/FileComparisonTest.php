<?php declare(strict_types=1);

namespace Yireo\ThemeOverrideChecker\Test\Unit\Util;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\SplFileInfo;
use Yireo\ThemeOverrideChecker\Differ\DifferGenerator;
use Yireo\ThemeOverrideChecker\Util\FileComparison;
use Yireo\ThemeOverrideChecker\Util\FileInspector;
use Yireo\ThemeOverrideChecker\Util\FileInspectorFactory;
use Yireo\ThemeOverrideChecker\Util\FileStripper;

class FileComparisonTest extends TestCase
{
    private string $baseDir = '';

    protected function setUp(): void
    {
        $this->baseDir = sys_get_temp_dir() . '/file-comparison-' . uniqid();
        mkdir($this->baseDir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->baseDir . '/*') ?: []);
        rmdir($this->baseDir);
    }

    public static function getComparisons(): array
    {
        return [
            'same file' => ['file.phtml', "foobar1", "foobar1", 0, 0, 0],
            'removed duplicate line' => ['file.phtml', "foobar2\nfoobar2", "foobar2", 0, 1, 50],
            'only comments differ' => ['file.js', "// test\nfoobar3", "// test something else\nfoobar3", 0, 0, 0],
            'removed line' => ['file.phtml', "foobar4\nfoobar4a", "foobar4", 1, 1, 50],
            'added line' => ['file.phtml', "a", "a\nb", 0, 1, 200],
            'all lines changed' => ['file.phtml', "a\nb\nc", "x\ny\nz", 3, 0, 300],
            'empty original' => ['file.phtml', "", "a", 0, 1, 0],
        ];
    }

    #[DataProvider('getComparisons')]
    public function testComparison(
        string $fileName,
        string $originalContents,
        string $newContents,
        int $lineDifference,
        int $lineCountDifference,
        int $percentageDifference
    ): void {
        $originalFile = $this->createFile('original-' . $fileName, $originalContents);
        $newFile = $this->createFile('new-' . $fileName, $newContents);
        $fileComparison = $this->getFileComparison();

        $this->assertSame($lineDifference, $fileComparison->getLineDifference($newFile, $originalFile));
        $this->assertSame($lineCountDifference, $fileComparison->getLineCountDifference($newFile, $originalFile));
        $this->assertSame($percentageDifference, $fileComparison->getPercentageDifference($newFile, $originalFile));
    }

    public function testComparisonWithoutOriginalFile(): void
    {
        $newFile = $this->createFile('new.phtml', "a\nb");
        $fileComparison = $this->getFileComparison();

        $this->assertSame('', $fileComparison->getDiff($newFile));
        $this->assertSame(0, $fileComparison->getLineDifference($newFile));
        $this->assertSame(0, $fileComparison->getLineCountDifference($newFile));
        $this->assertSame(100, $fileComparison->getPercentageDifference($newFile));
    }

    public function testGetDiff(): void
    {
        $originalFile = $this->createFile('original.phtml', "a\nb\nc\n");
        $newFile = $this->createFile('new.phtml', "a\nx\nc\n");

        $diff = $this->getFileComparison()->getDiff($newFile, $originalFile);

        $this->assertStringContainsString('--- ' . $originalFile->getRealPath() . "\n", $diff);
        $this->assertStringContainsString('+++ ' . $newFile->getRealPath() . "\n", $diff);
        $this->assertStringContainsString("-b\n+x\n", $diff);
        $this->assertStringNotContainsString(' a', $diff);
    }

    public function testGetDiffOfEqualFilesIsEmpty(): void
    {
        $originalFile = $this->createFile('original.phtml', "a\n");
        $newFile = $this->createFile('new.phtml', "a\n");

        $this->assertSame('', $this->getFileComparison()->getDiff($newFile, $originalFile));
    }

    public function testGetDiffWithoutRealPath(): void
    {
        $originalFile = $this->createStub(SplFileInfo::class);
        $originalFile->method('getRealPath')->willReturn(false);
        $originalFile->method('getContents')->willReturn("a\n");
        $newFile = $this->createStub(SplFileInfo::class);
        $newFile->method('getRealPath')->willReturn(false);
        $newFile->method('getContents')->willReturn("b\n");

        $this->assertStringContainsString("-a\n+b\n", $this->getFileComparison()->getDiff($newFile, $originalFile));
    }

    private function getFileComparison(): FileComparison
    {
        $fileInspectorFactory = $this->createStub(FileInspectorFactory::class);
        $fileInspectorFactory->method('create')->willReturnCallback(
            fn (array $data) => new FileInspector($data['file'], new FileStripper())
        );

        return new FileComparison(new DifferGenerator(), $fileInspectorFactory);
    }

    private function createFile(string $fileName, string $contents): SplFileInfo
    {
        file_put_contents($this->baseDir . '/' . $fileName, $contents);

        return new SplFileInfo($this->baseDir . '/' . $fileName, '', $fileName);
    }
}
