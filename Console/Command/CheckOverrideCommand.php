<?php declare(strict_types=1);

namespace Yireo\ThemeOverrideChecker\Console\Command;

use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NotFoundException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Finder\Finder;
use Yireo\ThemeOverrideChecker\Exception\ThemeFileResolveException;
use Yireo\ThemeOverrideChecker\Util\ConsoleSanitizer;
use Yireo\ThemeOverrideChecker\Util\FileComparison;
use Yireo\ThemeOverrideChecker\Util\OverrideAdviser;
use Yireo\ThemeOverrideChecker\Util\ThemeFileResolver;
use Yireo\ThemeOverrideChecker\Util\ThemeProvider;

class CheckOverrideCommand extends Command
{
    private Finder $finder;
    private ThemeFileResolver $themeFileResolver;
    private ThemeProvider $themeProvider;
    private FileComparison $fileComparison;
    private State $appState;
    private OverrideAdviser $overrideAdviser;
    private ConsoleSanitizer $consoleSanitizer;

    public function __construct(
        Finder $finder,
        ThemeFileResolver $themeFileResolver,
        ThemeProvider $themeProvider,
        FileComparison $fileComparison,
        State $appState,
        OverrideAdviser $overrideAdviser,
        ConsoleSanitizer $consoleSanitizer,
        ?string $name = null
    ) {
        parent::__construct($name);
        $this->finder = $finder;
        $this->themeFileResolver = $themeFileResolver;
        $this->themeProvider = $themeProvider;
        $this->fileComparison = $fileComparison;
        $this->appState = $appState;
        $this->overrideAdviser = $overrideAdviser;
        $this->consoleSanitizer = $consoleSanitizer;
    }

    /**
     * Initialization of the command.
     */
    protected function configure()
    {
        $this->setName('yireo:theme-overrides:check')
            ->setDescription('Check the overrides of a specified theme')
            ->addOption('extension', '-e', InputOption::VALUE_OPTIONAL, 'Filter the checked files by extension (for example xml, phtml, ...)')
            ->addArgument('theme', InputOption::VALUE_REQUIRED, 'Theme name');
    }

    /**
     * CLI command description.
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     * @throws LocalizedException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $themeName = $input->getArgument('theme');
        if (empty($themeName)) {
            $output->writeln('<error>No theme argument given</error>');

            return Command::FAILURE;
        }

        $extension = $input->getOption('extension');
        if (!empty($extension) && !preg_match('/^[a-zA-Z0-9]{1,10}$/', (string)$extension)) {
            $output->writeln('<error>Invalid extension, only use letters and digits (for example xml or phtml)</error>');

            return Command::FAILURE;
        }

        $this->setAreaCode();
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

        $output->writeln('Theme path found: '.$this->consoleSanitizer->clean($themePath));
        try {
            $parentTheme = $this->themeProvider->getParentThemeFromTheme($theme);
            $output->writeln('Theme parent found: '.$this->consoleSanitizer->clean($parentTheme->getPath()));
        } catch (NotFoundException $e) {
            $output->writeln('<error>No theme parent found</error>');

            return Command::FAILURE;
        }

        $table = new Table($output);
        $table->setHeaders([
            'Theme file',
            'Parent theme file',
            'Advice',
        ]);

        $themeFiles = $this->finder->in($themePath)->files();

        if (!empty($extension)) {
            $themeFiles->name('*.' . $extension);
        }

        foreach ($themeFiles as $themeFile) {
            if ($themeFile->isLink()) {
                continue;
            }

            $parentThemeFile = null;
            $lineDiff = 0;
            $lineCountDiff = 0;

            try {
                $parentThemeFile = $this->themeFileResolver->resolveOriginalFile($themeFile, $theme);
                $lineDiff = $this->fileComparison->getLineDifference($themeFile, $parentThemeFile);
                $lineCountDiff = $this->fileComparison->getLineCountDifference($themeFile, $parentThemeFile);
            } catch (ThemeFileResolveException $e) {
            }

            $themeCell = $this->consoleSanitizer->clean($themeFile->getRelativePathname());

            $parentCell = 'No parent file found';
            if ($parentThemeFile !== null) {
                $parentCell = $this->consoleSanitizer->clean($parentThemeFile->getRelativePathname());
            }

            $adviceCell = $this->overrideAdviser->advise(
                $themeFile,
                $parentThemeFile,
                $lineDiff,
                $lineCountDiff
            );

            $table->addRow([
                $themeCell,
                $parentCell,
                $adviceCell,
            ]);
        }

        $table->render();

        return Command::SUCCESS;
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
