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
use Yireo\ThemeOverrideChecker\Console\Command\ShowOverrideCommand;
use Yireo\ThemeOverrideChecker\Differ\DifferGenerator;
use Yireo\ThemeOverrideChecker\Exception\ThemeFileResolveException;
use Yireo\ThemeOverrideChecker\Util\ConsoleSanitizer;
use Yireo\ThemeOverrideChecker\Util\FileComparison;
use Yireo\ThemeOverrideChecker\Util\FileInspector;
use Yireo\ThemeOverrideChecker\Util\FileInspectorFactory;
use Yireo\ThemeOverrideChecker\Util\FileStripper;
use Yireo\ThemeOverrideChecker\Util\OverrideAdviser;
use Yireo\ThemeOverrideChecker\Util\PathGuard;
use Yireo\ThemeOverrideChecker\Util\SplFileInfoBuilder;
use Yireo\ThemeOverrideChecker\Util\ThemeFileResolver;
use Yireo\ThemeOverrideChecker\Util\ThemeProvider;

class ShowOverrideCommandTest extends TestCase
{
    private string $baseDir = '';

    protected function setUp(): void
    {
        $this->baseDir = sys_get_temp_dir() . '/show-override-' . uniqid();
        mkdir($this->baseDir . '/theme/templates', 0777, true);
        mkdir($this->baseDir . '/parent/templates', 0777, true);
        file_put_contents($this->baseDir . '/theme/templates/file.phtml', "a\nb\nc\nd");
        file_put_contents($this->baseDir . '/parent/templates/file.phtml', "a\nb\nx");
        file_put_contents($this->baseDir . '/secret.php', 'secret');
    }

    protected function tearDown(): void
    {
        @unlink($this->baseDir . '/theme/templates/file.phtml');
        @unlink($this->baseDir . '/parent/templates/file.phtml');
        @unlink($this->baseDir . '/secret.php');
        @rmdir($this->baseDir . '/theme/templates');
        @rmdir($this->baseDir . '/parent/templates');
        @rmdir($this->baseDir . '/theme');
        @rmdir($this->baseDir . '/parent');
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
        $commandTester = new CommandTester($this->getCommand());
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

    public function testFailsGracefullyWithUnknownTheme(): void
    {
        $themeProvider = $this->createStub(ThemeProvider::class);
        $themeProvider->method('getTheme')->willThrowException(new NotFoundException(__('Theme not found')));

        $commandTester = new CommandTester($this->getCommand(null, $themeProvider));
        $commandTester->execute(['theme' => 'Yireo/<error>unknown', 'file' => 'templates/file.phtml']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('No theme found for theme "Yireo/<error>unknown"', $commandTester->getDisplay());
    }

    public function testFailsGracefullyWithoutThemePath(): void
    {
        $themeProvider = $this->createStub(ThemeProvider::class);
        $themeProvider->method('getTheme')->willReturn($this->getTheme());
        $themeProvider->method('getThemePath')->willThrowException(new LocalizedException(__('No path')));

        $commandTester = new CommandTester($this->getCommand(null, $themeProvider));
        $commandTester->execute(['theme' => 'Yireo/child', 'file' => 'templates/file.phtml']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('No theme path found for theme "Yireo/child"', $commandTester->getDisplay());
    }

    public function testShowsOverrideDetails(): void
    {
        $overrideAdviser = $this->createMock(OverrideAdviser::class);
        $overrideAdviser->expects($this->once())->method('advise')
            ->with($this->isInstanceOf(SplFileInfo::class), $this->isInstanceOf(SplFileInfo::class), 1, 1)
            ->willReturn('Inspect manually');

        $commandTester = new CommandTester($this->getCommand(null, null, null, $overrideAdviser));
        $commandTester->execute(['theme' => 'Yireo/child', 'file' => 'templates/file.phtml']);

        $display = $commandTester->getDisplay();
        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertMatchesRegularExpression('/Theme name\s+\|\s+Yireo\/child/', $display);
        $this->assertMatchesRegularExpression('/Theme path\s+\|\s+' . preg_quote($this->baseDir, '/') . '\/theme/', $display);
        $this->assertStringContainsString($this->baseDir . '/theme/templates/file.phtml', $display);
        $this->assertMatchesRegularExpression('/Theme file line count\s+\|\s+4\s/', $display);
        $this->assertMatchesRegularExpression('/Parent theme name\s+\|\s+Yireo\/parent/', $display);
        $this->assertMatchesRegularExpression('/Parent theme path\s+\|\s+' . preg_quote($this->baseDir, '/') . '\/parent/', $display);
        $this->assertStringContainsString($this->baseDir . '/parent/templates/file.phtml', $display);
        $this->assertMatchesRegularExpression('/Original file line count\s+\|\s+3\s/', $display);
        $this->assertMatchesRegularExpression('/Total line count difference\s+\|\s+1\s/', $display);
        $this->assertMatchesRegularExpression('/Lines found to be different\s+\|\s+1\s/', $display);
        $this->assertMatchesRegularExpression('/Advice\s+\|\s+Inspect manually/', $display);
    }

    public function testShowsNotAvailableWithoutParentTheme(): void
    {
        $themeProvider = $this->createStub(ThemeProvider::class);
        $themeProvider->method('getTheme')->willReturn($this->getTheme());
        $themeProvider->method('getThemePath')->willReturn($this->baseDir . '/theme');
        $themeProvider->method('getParentThemeFromTheme')->willThrowException(new NotFoundException(__('No parent')));

        $commandTester = new CommandTester($this->getCommand(null, $themeProvider));
        $commandTester->execute(['theme' => 'Yireo/child', 'file' => 'templates/file.phtml']);

        $display = $commandTester->getDisplay();
        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertMatchesRegularExpression('/Parent theme name\s+\|\s+n\/a/', $display);
        $this->assertMatchesRegularExpression('/Parent theme path\s+\|\s+n\/a/', $display);
    }

    public function testFailsGracefullyWithoutOriginalFile(): void
    {
        $commandTester = new CommandTester($this->getCommand($this->getFailingThemeFileResolver()));
        $commandTester->execute(['theme' => 'Yireo/child', 'file' => 'templates/file.phtml']);

        $display = $commandTester->getDisplay();
        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('No original file found for "templates/file.phtml"', $display);
        $this->assertStringNotContainsString('/var/www', $display);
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

        $commandTester = new CommandTester($this->getCommand(null, null, $appState));
        $commandTester->execute(['theme' => 'Yireo/child', 'file' => 'templates/file.phtml']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
    }

    public function testKeepsExistingAreaCode(): void
    {
        $appState = $this->createMock(State::class);
        $appState->method('getAreaCode')->willReturn('frontend');
        $appState->expects($this->never())->method('setAreaCode');

        $commandTester = new CommandTester($this->getCommand(null, null, $appState));
        $commandTester->execute(['theme' => 'Yireo/child', 'file' => 'templates/file.phtml']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
    }

    private function getFailingThemeFileResolver(): ThemeFileResolver
    {
        $themeFileResolver = $this->createStub(ThemeFileResolver::class);
        $themeFileResolver->method('resolveOriginalFile')->willThrowException(
            new ThemeFileResolveException(__('Parent theme file for "%1" not found. Tried: %2', 'x', '/var/www/<error>'))
        );

        return $themeFileResolver;
    }

    private function getTheme(): ThemePackage
    {
        return new ThemePackage('frontend/Yireo/child', $this->baseDir . '/theme');
    }

    private function getCommand(
        ?ThemeFileResolver $themeFileResolver = null,
        ?ThemeProvider $themeProvider = null,
        ?State $appState = null,
        ?OverrideAdviser $overrideAdviser = null
    ): ShowOverrideCommand {
        if ($themeProvider === null) {
            $themeProvider = $this->createStub(ThemeProvider::class);
            $themeProvider->method('getTheme')->willReturn($this->getTheme());
            $themeProvider->method('getThemePath')->willReturn($this->baseDir . '/theme');
            $themeProvider->method('getParentThemeFromTheme')->willReturn(
                new ThemePackage('frontend/Yireo/parent', $this->baseDir . '/parent')
            );
        }

        if ($themeFileResolver === null) {
            $themeFileResolver = $this->createStub(ThemeFileResolver::class);
            $themeFileResolver->method('resolveOriginalFile')->willReturn(
                new SplFileInfo($this->baseDir . '/parent/templates/file.phtml', '', 'templates/file.phtml')
            );
        }

        if ($overrideAdviser === null) {
            $overrideAdviser = $this->createStub(OverrideAdviser::class);
            $overrideAdviser->method('advise')->willReturn('Advice');
        }

        $fileInspectorFactory = $this->createStub(FileInspectorFactory::class);
        $fileInspectorFactory->method('create')->willReturnCallback(
            fn (array $data) => new FileInspector($data['file'], new FileStripper())
        );

        $splFileInfoBuilder = $this->createStub(SplFileInfoBuilder::class);
        $splFileInfoBuilder->method('create')->willReturnCallback(
            fn (string $file, ?string $relativePath = '') => new SplFileInfo(
                $file,
                (string)$relativePath,
                ltrim(substr($file, strlen((string)$relativePath)), '/')
            )
        );

        return new ShowOverrideCommand(
            $themeFileResolver,
            $themeProvider,
            new FileComparison(new DifferGenerator(), $fileInspectorFactory),
            $splFileInfoBuilder,
            $appState ?? $this->createStub(State::class),
            $overrideAdviser,
            $fileInspectorFactory,
            new PathGuard(),
            new ConsoleSanitizer()
        );
    }
}
