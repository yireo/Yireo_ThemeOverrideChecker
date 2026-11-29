<?php declare(strict_types=1);

namespace Yireo\ThemeOverrideChecker\Test\Integration;

use Magento\Framework\Exception\NotFoundException;
use Magento\Framework\View\Design\Theme\ThemePackage;
use Magento\TestFramework\Helper\Bootstrap;
use Yireo\ThemeOverrideChecker\Util\ThemeProvider;

trait ThemeTestTrait
{
    private function getThemeOrSkip(string $themeName): ThemePackage
    {
        try {
            return Bootstrap::getObjectManager()->get(ThemeProvider::class)->getTheme($themeName);
        } catch (NotFoundException $e) {
            $this->markTestSkipped('Theme "' . $themeName . '" is not installed');
        }
    }
}
