<?php declare(strict_types=1);

namespace Yireo\ThemeOverrideChecker\Test\Integration\Console\Command;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\ThemeOverrideChecker\Console\Command\DiffOverrideCommand;
use Yireo\ThemeOverrideChecker\Test\Integration\ThemeTestTrait;

/**
 * @magentoAppArea frontend
 */
class DiffOverrideCommandTest extends TestCase
{
    use ThemeTestTrait;

    public function testDiffLumaFile(): void
    {
        $theme = $this->getThemeOrSkip('Magento/luma');
        $parentTheme = $this->getThemeOrSkip('Magento/blank');
        $file = 'web/css/source/_theme.less';

        $commandTester = $this->getCommandTester();
        $commandTester->execute(['theme' => 'Magento/luma', 'file' => $file]);

        $display = $commandTester->getDisplay();
        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $display);
        $this->assertStringContainsString('--- ' . realpath($parentTheme->getPath() . '/' . $file), $display);
        $this->assertStringContainsString('+++ ' . realpath($theme->getPath() . '/' . $file), $display);
        $this->assertMatchesRegularExpression('/^@@ /m', $display);
    }

    public static function getHyvaThemes(): array
    {
        return [
            'hyva' => ['Hyva/default'],
            'hyva csp' => ['Hyva/default-csp'],
        ];
    }

    #[DataProvider('getHyvaThemes')]
    public function testDiffHyvaFile(string $themeName): void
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
        $this->assertStringContainsString('--- ' . realpath($modulePath . '/view/frontend/templates/html/header.phtml'), $display);
        $this->assertStringContainsString('+++ ' . realpath($theme->getPath() . '/' . $file), $display);
        $this->assertMatchesRegularExpression('/^\+[^+]/m', $display);
    }

    public function testDiffUnknownFile(): void
    {
        $commandTester = $this->getCommandTester();
        $commandTester->execute(['theme' => 'Magento/luma', 'file' => 'web/css/unknown.less']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('File not found within theme', $commandTester->getDisplay());
    }

    private function getCommandTester(): CommandTester
    {
        return new CommandTester(Bootstrap::getObjectManager()->create(DiffOverrideCommand::class));
    }
}
