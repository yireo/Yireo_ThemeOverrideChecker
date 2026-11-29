<?php declare(strict_types=1);

namespace Yireo\ThemeOverrideChecker\Test\Integration\Console\Command;

use Magento\Framework\Console\CommandListInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\ThemeOverrideChecker\Console\Command\CheckOverrideCommand;
use Yireo\ThemeOverrideChecker\Console\Command\DiffOverrideCommand;
use Yireo\ThemeOverrideChecker\Console\Command\ShowOverrideCommand;

class CommandListTest extends TestCase
{
    public static function getCommands(): array
    {
        return [
            'check' => [
                'yireo_themeoverridechecker_check_override_command',
                CheckOverrideCommand::class,
                'yireo:theme-overrides:check',
            ],
            'show' => [
                'yireo_themeoverridechecker_show_override_command',
                ShowOverrideCommand::class,
                'yireo:theme-overrides:show',
            ],
            'diff' => [
                'yireo_themeoverridechecker_diff_override_command',
                DiffOverrideCommand::class,
                'yireo:theme-overrides:diff',
            ],
        ];
    }

    #[DataProvider('getCommands')]
    public function testCommandIsRegistered(string $key, string $className, string $commandName): void
    {
        $commands = Bootstrap::getObjectManager()->get(CommandListInterface::class)->getCommands();

        $this->assertArrayHasKey($key, $commands);
        $this->assertInstanceOf($className, $commands[$key]);
        $this->assertSame($commandName, $commands[$key]->getName());
    }
}
