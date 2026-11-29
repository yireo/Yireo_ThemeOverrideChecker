<?php declare(strict_types=1);

namespace Yireo\ThemeOverrideChecker\Test\Integration\Console\Command;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\ThemeOverrideChecker\Console\Command\CheckOverrideCommand;
use Yireo\ThemeOverrideChecker\Test\Integration\ThemeTestTrait;

/**
 * @magentoAppArea frontend
 */
class CheckOverrideCommandTest extends TestCase
{
    use ThemeTestTrait;

    public static function getThemeFiles(): array
    {
        return [
            'luma stylesheets' => ['Magento/luma', 'Magento/blank', 'less', 'web/css/source/_theme.less', '.phtml'],
            'luma templates' => [
                'Magento/luma',
                'Magento/blank',
                'phtml',
                'Magento_LayeredNavigation/templates/layer/view.phtml',
                '.less',
            ],
            'hyva templates' => ['Hyva/default', 'Hyva/reset', 'phtml', 'Magento_Theme/templates/html/header.phtml', '.less'],
            'hyva csp templates' => ['Hyva/default-csp', null, 'phtml', 'Magento_Theme/templates/html/header.phtml', '.less'],
        ];
    }

    #[DataProvider('getThemeFiles')]
    public function testCheckTheme(
        string $themeName,
        ?string $parentThemeName,
        string $extension,
        string $file,
        string $filteredExtension
    ): void
    {
        $theme = $this->getThemeOrSkip($themeName);
        $parentTheme = $parentThemeName !== null ? $this->getThemeOrSkip($parentThemeName) : null;
        if (!is_file($theme->getPath() . '/' . $file)) {
            $this->markTestSkipped('Theme "' . $themeName . '" has no file "' . $file . '"');
        }

        $commandTester = $this->getCommandTester();
        $commandTester->execute(['theme' => $themeName, '--extension' => $extension]);

        $display = $commandTester->getDisplay();
        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $display);
        $this->assertStringContainsString('Theme path found: ' . $theme->getPath(), $display);
        $this->assertStringContainsString(
            $parentTheme ? 'Theme parent found: ' . $parentTheme->getPath() : 'No theme parent found',
            $display
        );
        $this->assertMatchesRegularExpression('/' . preg_quote($file, '/') . '\s+\|\s+\S+/', $display);
        $this->assertStringNotContainsString(
            '| ' . $file . ' | No parent file found',
            preg_replace('/\s+\|/', ' |', $display)
        );
        $this->assertStringNotContainsString($filteredExtension, $display);
    }

    public function testCheckUnknownTheme(): void
    {
        $commandTester = $this->getCommandTester();
        $commandTester->execute(['theme' => 'Yireo/unknown']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('No theme found for theme "Yireo/unknown"', $commandTester->getDisplay());
    }

    public function testCheckThemeWithoutParent(): void
    {
        $commandTester = $this->getCommandTester();
        $commandTester->execute(['theme' => 'Magento/blank', '--extension' => 'phtml']);

        $display = $commandTester->getDisplay();
        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $display);
        $this->assertStringContainsString('No theme parent found', $display);
        $this->assertStringContainsString('Parent theme file', $display);
    }

    private function getCommandTester(): CommandTester
    {
        return new CommandTester(Bootstrap::getObjectManager()->create(CheckOverrideCommand::class));
    }
}
