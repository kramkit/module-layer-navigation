<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Console;

use KramKit\LayerNavigation\Model\Management\Archive;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

class Import extends Command
{
    public function __construct(private readonly Archive $archive)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:navigation:import')
            ->setDescription('Replace the navigation records for one explicit scope from a version 1 archive')
            ->addArgument('file', InputArgument::REQUIRED, 'Path to the JSON archive')
            ->addArgument('scope', InputArgument::REQUIRED, 'default, websites, or stores')
            ->addArgument('code', InputArgument::REQUIRED, 'The configuration scope code')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Validate without writing configuration');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $file = realpath((string) $input->getArgument('file'));
            if (!$file || !is_file($file) || !is_readable($file)) {
                throw new RuntimeException('Pass a readable local JSON file.');
            }
            $json = file_get_contents($file, false, null, 0, Archive::MAX_BYTES + 1);
            if ($json === false) {
                throw new RuntimeException('Unable to read the JSON file.');
            }
            $dryRun = (bool) $input->getOption('dry-run');
            $counts = $this->archive->import(
                $json,
                (string) $input->getArgument('scope'),
                (string) $input->getArgument('code'),
                $dryRun
            );
            $report = json_encode(['dry_run' => $dryRun, 'records' => $counts], JSON_THROW_ON_ERROR);
            $output->writeln($report, OutputInterface::OUTPUT_RAW);
            return self::SUCCESS;
        } catch (Throwable $exception) {
            $error = method_exists($output, 'getErrorOutput') ? $output->getErrorOutput() : $output;
            $error->writeln('<error>' . OutputFormatter::escape($exception->getMessage()) . '</error>');
            return self::FAILURE;
        }
    }
}
