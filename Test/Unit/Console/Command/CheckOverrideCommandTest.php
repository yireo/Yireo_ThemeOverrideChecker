<?php declare(strict_types=1);

namespace Yireo\ThemeOverrideChecker\Test\Unit\Console\Command;

use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NotFoundException;
use Magento\Framework\View\Design\Theme\ThemePackage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Finder\SplFileInfo;
use Yireo\ThemeOverrideChecker\Console\Command\CheckOverrideCommand;
use Yireo\ThemeOverrideChecker\Exception\ThemeFileResolveException;
use Yireo\ThemeOverrideChecker\Util\ConsoleSanitizer;
use Yireo\ThemeOverrideChecker\Util\FileComparison;
use Yireo\ThemeOverrideChecker\Util\OverrideAdviser;
use Yireo\ThemeOverrideChecker\Util\ThemeFileResolver;
use Yireo\ThemeOverrideChecker\Util\ThemeProvider;

class CheckOverrideCommandTest extends TestCase
{
    private string $baseDir = '';

    protected function setUp(): void
    {
        $this->baseDir = sys_get_temp_dir() . '/check-override-' . uniqid();
        mkdir($this->baseDir . '/theme/templates', 0777, true);
        mkdir($this->baseDir . '/theme/web/css', 0777, true);
        file_put_contents($this->baseDir . '/theme/templates/file.phtml', 'theme');
        file_put_contents($this->baseDir . '/theme/web/css/styles.less', 'theme');
        file_put_contents($this->baseDir . '/secret.php', 'secret');
        symlink($this->baseDir . '/secret.php', $this->baseDir . '/theme/templates/link.phtml');
    }

    protected function tearDown(): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->baseDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($this->baseDir);
    }

    public function testFailsWithoutThemeArgument(): void
    {
        $commandTester = new CommandTester($this->getCommand());
        $commandTester->execute([]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('No theme argument given', $commandTester->getDisplay());
    }

    public static function getInvalidExtensions(): array
    {
        return [
            'glob' => ['*'],
            'brace expansion' => ['{php,phtml}'],
            'path' => ['../phtml'],
            'too long' => ['abcdefghijk'],
        ];
    }

    #[DataProvider('getInvalidExtensions')]
    public function testRejectsInvalidExtension(string $extension): void
    {
        $themeProvider = $this->createMock(ThemeProvider::class);
        $themeProvider->expects($this->never())->method('getTheme');

        $commandTester = new CommandTester($this->getCommand($themeProvider));
        $commandTester->execute(['theme' => 'Yireo/child', '--extension' => $extension]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Invalid extension', $commandTester->getDisplay());
    }

    public function testFailsWithUnknownTheme(): void
    {
        $themeProvider = $this->createStub(ThemeProvider::class);
        $themeProvider->method('getTheme')->willThrowException(new NotFoundException(__('Not found')));

        $commandTester = new CommandTester($this->getCommand($themeProvider));
        $commandTester->execute(['theme' => 'Yireo/<error>unknown']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('No theme found for theme "Yireo/<error>unknown"', $commandTester->getDisplay());
    }

    public function testFailsWithoutThemePath(): void
    {
        $themeProvider = $this->getThemeProvider();
        $themeProvider->method('getThemePath')->willThrowException(new LocalizedException(__('No path')));

        $commandTester = new CommandTester($this->getCommand($themeProvider));
        $commandTester->execute(['theme' => 'Yireo/child']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('No theme path found for theme "Yireo/child"', $commandTester->getDisplay());
    }

    public function testChecksThemeWithoutParentTheme(): void
    {
        $themeProvider = $this->getThemeProvider();
        $themeProvider->method('getThemePath')->willReturn($this->baseDir . '/theme');
        $themeProvider->method('getParentThemeFromTheme')->willThrowException(new NotFoundException(__('No parent')));

        $commandTester = new CommandTester($this->getCommand($themeProvider));
        $commandTester->execute(['theme' => 'Yireo/child']);

        $display = $commandTester->getDisplay();
        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('Theme path found: ' . $this->baseDir . '/theme', $display);
        $this->assertStringContainsString('No theme parent found', $display);
        $this->assertStringContainsString('templates/file.phtml', $display);
        $this->assertStringContainsString('web/css/styles.less', $display);
    }

    public function testRunsTwiceWithoutKeepingPreviousFilters(): void
    {
        $commandTester = new CommandTester($this->getCommand());
        $commandTester->execute(['theme' => 'Yireo/child', '--extension' => 'less']);
        $commandTester->execute(['theme' => 'Yireo/child', '--extension' => 'phtml']);

        $display = $commandTester->getDisplay();
        $this->assertStringContainsString('templates/file.phtml', $display);
        $this->assertStringNotContainsString('styles.less', $display);
    }

    public function testSkipsSymlinks(): void
    {
        $commandTester = new CommandTester($this->getCommand());
        $commandTester->execute(['theme' => 'Yireo/child', '--extension' => 'phtml']);

        $display = $commandTester->getDisplay();
        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('templates/file.phtml', $display);
        $this->assertStringNotContainsString('link.phtml', $display);
    }

    public function testFiltersByExtension(): void
    {
        $commandTester = new CommandTester($this->getCommand());
        $commandTester->execute(['theme' => 'Yireo/child', '--extension' => 'less']);

        $display = $commandTester->getDisplay();
        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('web/css/styles.less', $display);
        $this->assertStringNotContainsString('file.phtml', $display);
    }

    public function testListsAllFilesWithoutExtension(): void
    {
        $commandTester = new CommandTester($this->getCommand());
        $commandTester->execute(['theme' => 'Yireo/child']);

        $display = $commandTester->getDisplay();
        $this->assertStringContainsString('Theme parent found: ' . $this->baseDir . '/parent', $display);
        $this->assertStringContainsString('Theme file', $display);
        $this->assertStringContainsString('Parent theme file', $display);
        $this->assertStringContainsString('Advice', $display);
        $this->assertStringContainsString('web/css/styles.less', $display);
        $this->assertStringContainsString('templates/file.phtml', $display);
        $this->assertStringContainsString('No parent file found', $display);
    }

    public function testPassesComparisonToAdviser(): void
    {
        $parentFile = new SplFileInfo($this->baseDir . '/secret.php', '', 'parent/templates/file.phtml');
        $themeFileResolver = $this->createStub(ThemeFileResolver::class);
        $themeFileResolver->method('resolveOriginalFile')->willReturn($parentFile);

        $fileComparison = $this->createStub(FileComparison::class);
        $fileComparison->method('getLineDifference')->willReturn(3);
        $fileComparison->method('getLineCountDifference')->willReturn(1);

        $overrideAdviser = $this->createMock(OverrideAdviser::class);
        $overrideAdviser->expects($this->once())->method('advise')
            ->with($this->isInstanceOf(SplFileInfo::class), $parentFile, 3, 1)
            ->willReturn('<comment>Found 3 lines</comment>');

        $command = $this->getCommand(null, $themeFileResolver, $fileComparison, $overrideAdviser);
        $commandTester = new CommandTester($command);
        $commandTester->execute(['theme' => 'Yireo/child', '--extension' => 'phtml']);

        $display = $commandTester->getDisplay();
        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('parent/templates/file.phtml', $display);
        $this->assertStringContainsString('Found 3 lines', $display);
    }

    public function testSetsFrontendAreaCode(): void
    {
        $appState = $this->createMock(State::class);
        $appState->method('getAreaCode')->willThrowException(new LocalizedException(__('Area code is not set')));
        $appState->expects($this->once())->method('setAreaCode')->with('frontend');

        $commandTester = new CommandTester($this->getCommand(null, null, null, null, $appState));
        $commandTester->execute(['theme' => 'Yireo/child']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
    }

    public function testKeepsExistingAreaCode(): void
    {
        $appState = $this->createMock(State::class);
        $appState->method('getAreaCode')->willReturn('frontend');
        $appState->expects($this->never())->method('setAreaCode');

        $commandTester = new CommandTester($this->getCommand(null, null, null, null, $appState));
        $commandTester->execute(['theme' => 'Yireo/child']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
    }

    private function getThemeProvider(): ThemeProvider&Stub
    {
        $themeProvider = $this->createStub(ThemeProvider::class);
        $themeProvider->method('getTheme')->willReturn(
            new ThemePackage('frontend/Yireo/child', $this->baseDir . '/theme')
        );

        return $themeProvider;
    }

    private function getCommand(
        ?ThemeProvider $themeProvider = null,
        ?ThemeFileResolver $themeFileResolver = null,
        ?FileComparison $fileComparison = null,
        ?OverrideAdviser $overrideAdviser = null,
        ?State $appState = null
    ): CheckOverrideCommand {
        if ($themeProvider === null) {
            $themeProvider = $this->getThemeProvider();
            $themeProvider->method('getThemePath')->willReturn($this->baseDir . '/theme');
            $themeProvider->method('getParentThemeFromTheme')->willReturn(
                new ThemePackage('frontend/Yireo/parent', $this->baseDir . '/parent')
            );
        }

        if ($themeFileResolver === null) {
            $themeFileResolver = $this->createStub(ThemeFileResolver::class);
            $themeFileResolver->method('resolveOriginalFile')->willThrowException(
                new ThemeFileResolveException(__('Not found'))
            );
        }

        if ($overrideAdviser === null) {
            $overrideAdviser = $this->createStub(OverrideAdviser::class);
            $overrideAdviser->method('advise')->willReturn('Advice');
        }

        return new CheckOverrideCommand(
            $themeFileResolver,
            $themeProvider,
            $fileComparison ?? $this->createStub(FileComparison::class),
            $appState ?? $this->createStub(State::class),
            $overrideAdviser,
            new ConsoleSanitizer()
        );
    }
}
