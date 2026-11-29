<?php declare(strict_types=1);

namespace Yireo\ThemeOverrideChecker\Test\Integration\Util;

use Magento\Framework\Exception\NotFoundException;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\ThemeOverrideChecker\Test\Integration\ThemeTestTrait;
use Yireo\ThemeOverrideChecker\Util\ThemeProvider;

class ThemeProviderTest extends TestCase
{
    use ThemeTestTrait;

    public static function getThemes(): array
    {
        return [
            'luma' => ['Magento/luma', 'frontend/Magento/blank'],
            'hyva' => ['Hyva/default', 'frontend/Hyva/reset'],
            'hyva csp' => ['Hyva/default-csp', null],
        ];
    }

    #[DataProvider('getThemes')]
    public function testGetParentThemeFromTheme(string $themeName, ?string $parentThemeKey): void
    {
        $theme = $this->getThemeOrSkip($themeName);
        $themeProvider = Bootstrap::getObjectManager()->get(ThemeProvider::class);

        $this->assertSame('frontend/' . $themeName, $theme->getKey());
        $this->assertFileExists($themeProvider->getThemePath($theme) . '/theme.xml');
        if ($parentThemeKey === null) {
            $this->expectException(NotFoundException::class);
        }

        $this->assertSame($parentThemeKey, $themeProvider->getParentThemeFromTheme($theme)->getKey());
    }

    public function testGetThemeWithAreaPrefix(): void
    {
        $theme = Bootstrap::getObjectManager()->get(ThemeProvider::class)->getTheme('frontend/Magento/luma');

        $this->assertSame('frontend/Magento/luma', $theme->getKey());
    }

    public function testGetParentThemeFromThemeWithoutParent(): void
    {
        $themeProvider = Bootstrap::getObjectManager()->get(ThemeProvider::class);

        $this->expectException(NotFoundException::class);
        $themeProvider->getParentThemeFromTheme($themeProvider->getTheme('Magento/blank'));
    }

    public function testGetUnknownTheme(): void
    {
        $this->expectException(NotFoundException::class);
        Bootstrap::getObjectManager()->get(ThemeProvider::class)->getTheme('Yireo/unknown');
    }
}
