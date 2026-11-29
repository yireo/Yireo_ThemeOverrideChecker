<?php declare(strict_types=1);

namespace Yireo\ThemeOverrideChecker\Test\Unit\Util;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\SplFileInfo;
use Yireo\ThemeOverrideChecker\Util\FileInspector;
use Yireo\ThemeOverrideChecker\Util\FileInspectorFactory;
use Yireo\ThemeOverrideChecker\Util\FileStripper;
use Yireo\ThemeOverrideChecker\Util\OverrideAdviser;

class OverrideAdviserTest extends TestCase
{
    private string $baseDir = '';

    protected function setUp(): void
    {
        $this->baseDir = sys_get_temp_dir() . '/override-adviser-' . uniqid();
        mkdir($this->baseDir);
    }

    protected function tearDown(): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->baseDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($this->baseDir);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function getFileNames(): array
    {
        return [
            'template' => ['file.phtml'],
            'layout' => ['file.xml'],
            'stylesheet' => ['file.less'],
        ];
    }

    #[DataProvider('getFileNames')]
    public function testAdviseWarnsAboutFilesThatAreTheSameAsTheOriginal(string $fileName): void
    {
        $themeFile = $this->createFile('theme-' . $fileName, "<div>\nHello\n</div>");
        $parentFile = $this->createFile('parent-' . $fileName, "<div>\nHello\n</div>");

        $advice = $this->getOverrideAdviser()->advise($themeFile, $parentFile);

        $this->assertStringContainsString('File is the same as the original', $advice);
    }

    public function testAdviseReportsDifferentLines(): void
    {
        $themeFile = $this->createFile('theme.phtml', "<div>\nHello\n</div>");
        $parentFile = $this->createFile('parent.phtml', "<div>\nWorld\n</div>");

        $advice = $this->getOverrideAdviser()->advise($themeFile, $parentFile, 1, 0);

        $this->assertStringContainsString('Found 1 lines to be different', $advice);
    }

    public function testAdviseFallsBackToLineCountDifference(): void
    {
        $themeFile = $this->createFile('theme.phtml', "<div>\nHello\n\n</div>\n<p/>\n<p/>");
        $parentFile = $this->createFile('parent.phtml', "<div>\nHello\n</div>");

        $advice = $this->getOverrideAdviser()->advise($themeFile, $parentFile, 0, 2);

        $this->assertSame('<comment>Found 2 lines to be different. Inspect them manually.</comment>', $advice);
    }

    public function testAdviseReportsNoDifferences(): void
    {
        $themeFile = $this->createFile('theme.phtml', "<!-- one -->\n<div/>");
        $parentFile = $this->createFile('parent.phtml', "<!-- two -->\n<div/>");

        $this->assertSame('No differences', $this->getOverrideAdviser()->advise($themeFile, $parentFile));
    }

    public function testAdviseWithoutParentFile(): void
    {
        $themeFile = $this->createFile('theme.phtml', "<div/>");

        $this->assertSame('No differences', $this->getOverrideAdviser()->advise($themeFile));
    }

    public function testAdviseTreatsEmptyParentFileAsMissing(): void
    {
        $themeFile = $this->createFile('theme.phtml', "\n");
        $parentFile = $this->createFile('parent.phtml', "\n");

        $this->assertSame('No differences', $this->getOverrideAdviser()->advise($themeFile, $parentFile));
    }

    public function testAdviseForLayoutFile(): void
    {
        $themeFile = $this->createFile('Magento_Theme/layout/default.xml', "<page>\n<body/>\n</page>");
        $parentFile = $this->createFile('parent/default.xml', "<page>\n</page>");

        $advice = $this->getOverrideAdviser()->advise($themeFile, $parentFile, 1, 1);

        $this->assertSame('Inspect the XML layout instructions manually.', $advice);
    }

    public static function getSkippedFiles(): array
    {
        return [
            'markdown' => ['README.md'],
            'text' => ['docs/notes.txt'],
            'composer.json' => ['composer.json'],
            'registration.php' => ['registration.php'],
            'theme.xml' => ['theme.xml'],
        ];
    }

    #[DataProvider('getSkippedFiles')]
    public function testAdviseSkipsFiles(string $fileName): void
    {
        $themeFile = $this->createFile($fileName, "same");
        $parentFile = $this->createFile('parent/' . basename($fileName), "same");

        $this->assertSame('Skipped file', $this->getOverrideAdviser()->advise($themeFile, $parentFile, 3, 3));
    }

    public function testAdviseSkipsSmallViewXml(): void
    {
        $themeFile = $this->createFile('etc/view.xml', str_repeat("<var/>\n", 200));

        $this->assertSame('Skipped file', $this->getOverrideAdviser()->advise($themeFile));
    }

    public function testAdviseWarnsAboutLargeViewXml(): void
    {
        $themeFile = $this->createFile('etc/view.xml', str_repeat("<var/>\n", 201));

        $this->assertStringContainsString(
            'Only override those definitions that are different',
            $this->getOverrideAdviser()->advise($themeFile)
        );
    }

    private function getOverrideAdviser(): OverrideAdviser
    {
        $fileInspectorFactory = $this->createStub(FileInspectorFactory::class);
        $fileInspectorFactory->method('create')->willReturnCallback(
            fn (array $data) => new FileInspector($data['file'], new FileStripper())
        );

        return new OverrideAdviser($fileInspectorFactory);
    }

    private function createFile(string $fileName, string $contents): SplFileInfo
    {
        if (!is_dir(dirname($this->baseDir . '/' . $fileName))) {
            mkdir(dirname($this->baseDir . '/' . $fileName), 0777, true);
        }

        file_put_contents($this->baseDir . '/' . $fileName, $contents);

        return new SplFileInfo($this->baseDir . '/' . $fileName, '', $fileName);
    }
}
