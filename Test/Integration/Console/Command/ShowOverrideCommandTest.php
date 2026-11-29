<?php declare(strict_types=1);

namespace Yireo\ThemeOverrideChecker\Test\Integration\Console\Command;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\ThemeOverrideChecker\Console\Command\ShowOverrideCommand;
use Yireo\ThemeOverrideChecker\Test\Integration\ThemeTestTrait;

/**
 * @magentoAppArea frontend
 */
class ShowOverrideCommandTest extends TestCase
{
    use ThemeTestTrait;

    public function testShowLumaFile(): void
    {
        $theme = $this->getThemeOrSkip('Magento/luma');
        $parentTheme = $this->getThemeOrSkip('Magento/blank');

        $commandTester = $this->getCommandTester();
        $commandTester->execute(['theme' => 'Magento/luma', 'file' => 'web/css/source/_theme.less']);

        $display = $commandTester->getDisplay();
        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $display);
        $this->assertMatchesRegularExpression('/Theme name\s+\|\s+Magento\/luma\s/', $display);
        $this->assertStringContainsString(realpath($theme->getPath() . '/web/css/source/_theme.less'), $display);
        $this->assertMatchesRegularExpression('/Parent theme name\s+\|\s+Magento\/blank\s/', $display);
        $this->assertStringContainsString($parentTheme->getPath() . '/web/css/source/_theme.less', $display);
        $this->assertMatchesRegularExpression('/Theme file line count\s+\|\s+[1-9][0-9]*\s/', $display);
        $this->assertMatchesRegularExpression('/Original file line count\s+\|\s+[1-9][0-9]*\s/', $display);
        $this->assertMatchesRegularExpression('/Advice\s+\|\s+\S+/', $display);
    }

    public static function getHyvaThemes(): array
    {
        return [
            'hyva' => ['Hyva/default', 'Hyva/reset'],
            'hyva csp' => ['Hyva/default-csp', 'n/a'],
        ];
    }

    #[DataProvider('getHyvaThemes')]
    public function testShowHyvaFile(string $themeName, string $parentThemeName): void
    {
        $theme = $this->getThemeOrSkip($themeName);
        $file = 'Magento_Theme/templates/html/header.phtml';
        if (!is_file($theme->getPath() . '/' . $file)) {
            $this->markTestSkipped('Theme "' . $themeName . '" has no file "' . $file . '"');
        }

        $modulePath = (new ComponentRegistrar())->getPath(ComponentRegistrar::MODULE, 'Magento_Theme');

        $commandTester = $this->getCommandTester();
        $commandTester->execute(['theme' => $themeName, 'file' => $file]);

        $display = $commandTester->getDisplay();
        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $display);
        $this->assertMatchesRegularExpression('/Parent theme name\s+\|\s+' . preg_quote($parentThemeName, '/') . '\s/', $display);
        $this->assertStringContainsString($modulePath . '/view/frontend/templates/html/header.phtml', $display);
        $this->assertMatchesRegularExpression('/Lines found to be different\s+\|\s+[1-9][0-9]*\s/', $display);
    }

    public function testShowFileOutsideOfTheme(): void
    {
        $commandTester = $this->getCommandTester();
        $commandTester->execute(['theme' => 'Magento/luma', 'file' => '../../../../../app/etc/env.php']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('File not found within theme', $commandTester->getDisplay());
        $this->assertStringNotContainsString('crypt', $commandTester->getDisplay());
    }

    private function getCommandTester(): CommandTester
    {
        return new CommandTester(Bootstrap::getObjectManager()->create(ShowOverrideCommand::class));
    }
}
