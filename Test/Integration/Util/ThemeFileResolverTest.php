<?php declare(strict_types=1);

namespace Yireo\ThemeOverrideChecker\Test\Integration\Util;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\ThemeOverrideChecker\Exception\ThemeFileResolveException;
use Yireo\ThemeOverrideChecker\Test\Integration\ThemeTestTrait;
use Yireo\ThemeOverrideChecker\Util\SplFileInfoBuilder;
use Yireo\ThemeOverrideChecker\Util\ThemeFileResolver;

class ThemeFileResolverTest extends TestCase
{
    use ThemeTestTrait;

    public static function getParentThemeFiles(): array
    {
        return [
            'luma stylesheet' => ['Magento/luma', 'Magento/blank', 'web/css/source/_theme.less'],
            'luma layout' => ['Magento/luma', 'Magento/blank', 'Magento_Theme/layout/default.xml'],
        ];
    }

    #[DataProvider('getParentThemeFiles')]
    public function testResolveOriginalFileFromParentTheme(string $themeName, string $parentThemeName, string $file): void
    {
        $theme = $this->getThemeOrSkip($themeName);
        $parentTheme = $this->getThemeOrSkip($parentThemeName);

        $resolved = $this->getResolver()->resolveOriginalFile($this->getThemeFile($theme->getPath(), $file), $theme);

        $this->assertSame(realpath($parentTheme->getPath() . '/' . $file), $resolved->getRealPath());
    }

    public static function getModuleFiles(): array
    {
        return [
            'luma template' => ['Magento/luma', 'Magento_LayeredNavigation', 'templates/layer/view.phtml'],
            'hyva template' => ['Hyva/default', 'Magento_Theme', 'templates/html/header.phtml'],
            'hyva csp template' => ['Hyva/default-csp', 'Magento_Theme', 'templates/html/header.phtml'],
        ];
    }

    #[DataProvider('getModuleFiles')]
    public function testResolveOriginalFileFromModule(string $themeName, string $moduleName, string $file): void
    {
        $theme = $this->getThemeOrSkip($themeName);
        $themeFile = $this->getThemeFile($theme->getPath(), $moduleName . '/' . $file);
        if (!is_file($themeFile->getPathname())) {
            $this->markTestSkipped('Theme "' . $themeName . '" has no file "' . $moduleName . '/' . $file . '"');
        }

        $modulePath = (new ComponentRegistrar())->getPath(ComponentRegistrar::MODULE, $moduleName);

        $resolved = $this->getResolver()->resolveOriginalFile($themeFile, $theme);

        $this->assertSame(realpath($modulePath . '/view/frontend/' . $file), $resolved->getRealPath());
    }

    public function testResolveOriginalFileRejectsPathTraversal(): void
    {
        $theme = $this->getThemeOrSkip('Magento/luma');

        $this->expectException(ThemeFileResolveException::class);
        $this->getResolver()->resolveOriginalFile(
            $this->getThemeFile($theme->getPath(), 'Magento_Theme/../../../../../app/etc/env.php'),
            $theme
        );
    }

    public function testResolveOriginalFileForUnknownFile(): void
    {
        $theme = $this->getThemeOrSkip('Magento/luma');

        $this->expectException(ThemeFileResolveException::class);
        $this->getResolver()->resolveOriginalFile(
            $this->getThemeFile($theme->getPath(), 'Yireo_Unknown/templates/unknown.phtml'),
            $theme
        );
    }

    private function getResolver(): ThemeFileResolver
    {
        return Bootstrap::getObjectManager()->create(ThemeFileResolver::class);
    }

    private function getThemeFile(string $themePath, string $file): \Symfony\Component\Finder\SplFileInfo
    {
        return Bootstrap::getObjectManager()->get(SplFileInfoBuilder::class)->create($themePath . '/' . $file, $themePath);
    }
}
