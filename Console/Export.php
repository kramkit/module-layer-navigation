<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Console;

use KramKit\LayerNavigation\Model\Management\Archive;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

class Export extends Command
{
    public function __construct(private readonly Archive $archive)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('kramkit:navigation:export')
            ->setDescription('Export the effective navigation records for one scope to stdout')
            ->addArgument('scope', InputArgument::REQUIRED, 'default, websites, or stores')
            ->addArgument('code', InputArgument::REQUIRED, 'The configuration scope code');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $json = $this->archive->export((string) $input->getArgument('scope'), (string) $input->getArgument('code'));
            $output->writeln($json, OutputInterface::OUTPUT_RAW);
            return self::SUCCESS;
        } catch (Throwable $exception) {
            $error = method_exists($output, 'getErrorOutput') ? $output->getErrorOutput() : $output;
            $error->writeln('<error>' . OutputFormatter::escape($exception->getMessage()) . '</error>');
            return self::FAILURE;
        }
    }
}
