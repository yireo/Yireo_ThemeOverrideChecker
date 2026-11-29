<?php declare(strict_types=1);

namespace Yireo\ThemeOverrideChecker\Console\Command;

use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NotFoundException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Finder\SplFileInfo;
use Yireo\ThemeOverrideChecker\Exception\ThemeFileResolveException;
use Yireo\ThemeOverrideChecker\Util\ConsoleSanitizer;
use Yireo\ThemeOverrideChecker\Util\FileComparison;
use Yireo\ThemeOverrideChecker\Util\PathGuard;
use Yireo\ThemeOverrideChecker\Util\SplFileInfoBuilder;
use Yireo\ThemeOverrideChecker\Util\ThemeFileResolver;
use Yireo\ThemeOverrideChecker\Util\ThemeProvider;

class DiffOverrideCommand extends Command
{
    private ThemeFileResolver $themeFileResolver;
    private ThemeProvider $themeProvider;
    private FileComparison $fileComparison;
    private SplFileInfoBuilder $splFileInfoBuilder;
    private State $appState;
    private PathGuard $pathGuard;
    private ConsoleSanitizer $consoleSanitizer;

    public function __construct(
        ThemeFileResolver $themeFileResolver,
        ThemeProvider $themeProvider,
        FileComparison $fileComparison,
        SplFileInfoBuilder $splFileInfoBuilder,
        State $appState,
        PathGuard $pathGuard,
        ConsoleSanitizer $consoleSanitizer,
        ?string $name = null
    ) {
        parent::__construct($name);
        $this->themeFileResolver = $themeFileResolver;
        $this->themeProvider = $themeProvider;
        $this->fileComparison = $fileComparison;
        $this->splFileInfoBuilder = $splFileInfoBuilder;
        $this->appState = $appState;
        $this->pathGuard = $pathGuard;
        $this->consoleSanitizer = $consoleSanitizer;
    }

    /**
     * Initialization of the command.
     */
    protected function configure()
    {
        $this->setName('yireo:theme-overrides:diff')
            ->setDescription('Show the diff betweenspecific file and its parent file')
            ->addArgument('theme', InputOption::VALUE_REQUIRED, 'Theme name')
            ->addArgument('file', InputOption::VALUE_REQUIRED, 'Theme file');
    }

    /**
     * CLI command description.
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $themeName = $input->getArgument('theme');
        if (empty($themeName)) {
            $output->writeln('<error>No theme argument given</error>');

            return Command::FAILURE;
        }

        $fileName = $input->getArgument('file');
        if (empty($fileName)) {
            $output->writeln('<error>No file argument given</error>');

            return Command::FAILURE;
        }

        try {
            $theme = $this->themeProvider->getTheme($themeName);
        } catch (NotFoundException $e) {
            $output->writeln('<error>No theme found for theme "'.$this->consoleSanitizer->clean($themeName).'"</error>');

            return Command::FAILURE;
        }

        try {
            $themePath = $this->themeProvider->getThemePath($theme);
        } catch (NotFoundException|LocalizedException $e) {
            $output->writeln('<error>No theme path found for theme "'.$this->consoleSanitizer->clean($themeName).'"</error>');
            return Command::FAILURE;
        }

        if (!$this->isFileInTheme($fileName, $themePath)) {
            $output->writeln('<error>File not found within theme</error>');
            return Command::FAILURE;
        }

        /** @var SplFileInfo $file */
        $file = $this->splFileInfoBuilder->create($themePath . '/' .$fileName, $themePath);

        $this->setAreaCode();
        try {
            $parentFile = $this->themeFileResolver->resolveOriginalFile($file, $theme);
        } catch (ThemeFileResolveException $e) {
            $output->writeln('<error>No original file found for "'.$this->consoleSanitizer->clean($fileName).'"</error>');
            if ($output->isVerbose()) {
                $output->writeln($this->consoleSanitizer->clean($e->getMessage()));
            }

            return Command::FAILURE;
        }
        $diff = $this->fileComparison->getDiff($file, $parentFile);

        $diffLines = explode("\n", $diff);
        foreach ($diffLines as $diffLine) {
            $diffLine = $this->consoleSanitizer->clean($diffLine);
            if (preg_match('/^\+/', $diffLine)) {
                $output->writeln('<info>'.$diffLine.'</info>');
                continue;
            }

            if (preg_match('/^\-/', $diffLine)) {
                $output->writeln('<comment>'.$diffLine.'</comment>');
                continue;
            }

            $output->writeln($diffLine);
        }

        return Command::SUCCESS;
    }

    /**
     * @param string $fileName
     * @param string $themePath
     * @return bool
     */
    private function isFileInTheme(string $fileName, string $themePath): bool
    {
        try {
            $this->pathGuard->assertSafeRelativePath($fileName);
        } catch (ThemeFileResolveException $e) {
            return false;
        }

        return $this->pathGuard->isInside($themePath . '/' . $fileName, $themePath);
    }

    private function setAreaCode(): void
    {
        try {
            $this->appState->getAreaCode();
        } catch (LocalizedException $e) {
            $this->appState->setAreaCode('frontend');
        }
    }
}
