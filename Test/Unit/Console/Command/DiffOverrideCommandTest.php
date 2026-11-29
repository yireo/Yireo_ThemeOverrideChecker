<?php declare(strict_types=1);

namespace Yireo\ThemeOverrideChecker\Test\Unit\Console\Command;

use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NotFoundException;
use Magento\Framework\View\Design\Theme\ThemePackage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Finder\SplFileInfo;
use Yireo\ThemeOverrideChecker\Console\Command\DiffOverrideCommand;
use Yireo\ThemeOverrideChecker\Exception\ThemeFileResolveException;
use Yireo\ThemeOverrideChecker\Util\ConsoleSanitizer;
use Yireo\ThemeOverrideChecker\Util\FileComparison;
use Yireo\ThemeOverrideChecker\Util\PathGuard;
use Yireo\ThemeOverrideChecker\Util\SplFileInfoBuilder;
use Yireo\ThemeOverrideChecker\Util\ThemeFileResolver;
use Yireo\ThemeOverrideChecker\Util\ThemeProvider;

class DiffOverrideCommandTest extends TestCase
{
    private string $baseDir = '';

    protected function setUp(): void
    {
        $this->baseDir = sys_get_temp_dir() . '/diff-override-' . uniqid();
        mkdir($this->baseDir . '/theme/templates', 0777, true);
        file_put_contents($this->baseDir . '/theme/templates/file.phtml', 'theme');
        file_put_contents($this->baseDir . '/secret.php', 'secret');
    }

    protected function tearDown(): void
    {
        @unlink($this->baseDir . '/theme/templates/file.phtml');
        @unlink($this->baseDir . '/secret.php');
        @rmdir($this->baseDir . '/theme/templates');
        @rmdir($this->baseDir . '/theme');
        @rmdir($this->baseDir);
    }

    public static function getMissingArguments(): array
    {
        return [
            'no theme' => [[], 'No theme argument given'],
            'no file' => [['theme' => 'Yireo/child'], 'No file argument given'],
        ];
    }

    #[DataProvider('getMissingArguments')]
    public function testFailsWithMissingArguments(array $arguments, string $expectedMessage): void
    {
        $commandTester = new CommandTester($this->getCommand($this->createStub(ThemeFileResolver::class)));
        $commandTester->execute($arguments);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString($expectedMessage, $commandTester->getDisplay());
    }

    public static function getUnsafeFiles(): array
    {
        return [
            'parent traversal' => ['../secret.php'],
            'absolute path' => ['/etc/passwd'],
            'missing file' => ['templates/missing.phtml'],
        ];
    }

    #[DataProvider('getUnsafeFiles')]
    public function testRejectsFilesOutsideTheme(string $file): void
    {
        $themeFileResolver = $this->createMock(ThemeFileResolver::class);
        $themeFileResolver->expects($this->never())->method('resolveOriginalFile');

        $commandTester = new CommandTester($this->getCommand($themeFileResolver));
        $commandTester->execute(['theme' => 'Yireo/child', 'file' => $file]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('File not found within theme', $commandTester->getDisplay());
        $this->assertStringNotContainsString('secret', $commandTester->getDisplay());
    }

    public function testEscapesDiffOutput(): void
    {
        $fileComparison = $this->createStub(FileComparison::class);
        $fileComparison->method('getDiff')->willReturn(
            "+<href=https://example.com>click</>\n-\e]52;c;aGk=\x07\n <error>context</error>"
        );

        $commandTester = new CommandTester($this->getCommand($this->getResolvingThemeFileResolver(), $fileComparison));
        $commandTester->execute(['theme' => 'Yireo/child', 'file' => 'templates/file.phtml']);

        $display = $commandTester->getDisplay();
        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('+<href=https://example.com>click</>', $display);
        $this->assertStringContainsString('-]52;c;aGk=', $display);
        $this->assertStringContainsString(' <error>context</error>', $display);
        $this->assertStringNotContainsString("\e", $display);
    }

    public function testColorsAddedAndRemovedLines(): void
    {
        $fileComparison = $this->createStub(FileComparison::class);
        $fileComparison->method('getDiff')->willReturn("+added\n-removed\n unchanged");

        $commandTester = new CommandTester($this->getCommand($this->getResolvingThemeFileResolver(), $fileComparison));
        $commandTester->execute(['theme' => 'Yireo/child', 'file' => 'templates/file.phtml'], ['decorated' => true]);

        $display = $commandTester->getDisplay();
        $this->assertStringContainsString("\e[32m+added\e[39m", $display);
        $this->assertStringContainsString("\e[33m-removed\e[39m", $display);
        $this->assertStringContainsString(" unchanged\n", $display);
    }

    public function testFailsGracefullyWithUnknownTheme(): void
    {
        $themeProvider = $this->createStub(ThemeProvider::class);
        $themeProvider->method('getTheme')->willThrowException(new NotFoundException(__('Theme not found')));

        $command = $this->getCommand($this->createStub(ThemeFileResolver::class), null, $themeProvider);
        $commandTester = new CommandTester($command);
        $commandTester->execute(['theme' => 'Yireo/<error>unknown', 'file' => 'templates/file.phtml']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('No theme found for theme "Yireo/<error>unknown"', $commandTester->getDisplay());
    }

    public function testFailsGracefullyWithoutThemePath(): void
    {
        $themeProvider = $this->createStub(ThemeProvider::class);
        $themeProvider->method('getTheme')->willReturn(new ThemePackage('frontend/Yireo/child', $this->baseDir . '/theme'));
        $themeProvider->method('getThemePath')->willThrowException(new LocalizedException(__('No path')));

        $command = $this->getCommand($this->createStub(ThemeFileResolver::class), null, $themeProvider);
        $commandTester = new CommandTester($command);
        $commandTester->execute(['theme' => 'Yireo/child', 'file' => 'templates/file.phtml']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('No theme path found for theme "Yireo/child"', $commandTester->getDisplay());
    }

    public function testFailsGracefullyWithoutOriginalFile(): void
    {
        $commandTester = new CommandTester($this->getCommand($this->getFailingThemeFileResolver()));
        $commandTester->execute(['theme' => 'Yireo/child', 'file' => 'templates/file.phtml']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('No original file found for "templates/file.phtml"', $commandTester->getDisplay());
        $this->assertStringNotContainsString('/var/www', $commandTester->getDisplay());
    }

    public function testShowsResolverTraceWhenVerbose(): void
    {
        $commandTester = new CommandTester($this->getCommand($this->getFailingThemeFileResolver()));
        $commandTester->execute(
            ['theme' => 'Yireo/child', 'file' => 'templates/file.phtml'],
            ['verbosity' => OutputInterface::VERBOSITY_VERBOSE]
        );

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('/var/www/<error>', $commandTester->getDisplay());
    }

    public function testSetsFrontendAreaCode(): void
    {
        $appState = $this->createMock(State::class);
        $appState->method('getAreaCode')->willThrowException(new LocalizedException(__('Area code is not set')));
        $appState->expects($this->once())->method('setAreaCode')->with('frontend');

        $commandTester = new CommandTester($this->getCommand($this->getResolvingThemeFileResolver(), null, null, $appState));
        $commandTester->execute(['theme' => 'Yireo/child', 'file' => 'templates/file.phtml']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
    }

    public function testKeepsExistingAreaCode(): void
    {
        $appState = $this->createMock(State::class);
        $appState->method('getAreaCode')->willReturn('frontend');
        $appState->expects($this->never())->method('setAreaCode');

        $commandTester = new CommandTester($this->getCommand($this->getResolvingThemeFileResolver(), null, null, $appState));
        $commandTester->execute(['theme' => 'Yireo/child', 'file' => 'templates/file.phtml']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
    }

    private function getResolvingThemeFileResolver(): ThemeFileResolver
    {
        $themeFileResolver = $this->createStub(ThemeFileResolver::class);
        $themeFileResolver->method('resolveOriginalFile')->willReturn(
            new SplFileInfo($this->baseDir . '/theme/templates/file.phtml', '', 'file.phtml')
        );

        return $themeFileResolver;
    }

    private function getFailingThemeFileResolver(): ThemeFileResolver
    {
        $themeFileResolver = $this->createStub(ThemeFileResolver::class);
        $themeFileResolver->method('resolveOriginalFile')->willThrowException(
            new ThemeFileResolveException(__('Parent theme file for "%1" not found. Tried: %2', 'x', '/var/www/<error>'))
        );

        return $themeFileResolver;
    }

    private function getCommand(
        ThemeFileResolver $themeFileResolver,
        ?FileComparison $fileComparison = null,
        ?ThemeProvider $themeProvider = null,
        ?State $appState = null
    ): DiffOverrideCommand {
        if ($themeProvider === null) {
            $themeProvider = $this->createStub(ThemeProvider::class);
            $themeProvider->method('getTheme')->willReturn(
                new ThemePackage('frontend/Yireo/child', $this->baseDir . '/theme')
            );
            $themeProvider->method('getThemePath')->willReturn($this->baseDir . '/theme');
        }

        $splFileInfoBuilder = $this->createStub(SplFileInfoBuilder::class);
        $splFileInfoBuilder->method('create')->willReturnCallback(
            fn (string $file) => new SplFileInfo($file, '', basename($file))
        );

        return new DiffOverrideCommand(
            $themeFileResolver,
            $themeProvider,
            $fileComparison ?? $this->createStub(FileComparison::class),
            $splFileInfoBuilder,
            $appState ?? $this->createStub(State::class),
            new PathGuard(),
            new ConsoleSanitizer()
        );
    }
}
