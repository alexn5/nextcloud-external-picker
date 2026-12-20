<?php

declare(strict_types=1);

namespace OCA\ExternalPicker\Command;

use OCA\ExternalPicker\Service\Clients;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class ClientRemove extends Command {
	public function __construct(
		private Clients $clients,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('external-picker:client:remove')
			->setDescription('Remove an allowed website')
			->addArgument('origin', InputArgument::REQUIRED, 'e.g. https://example.org');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$origin = Clients::normaliseOrigin($input->getArgument('origin'));
		if ($origin === null) {
			$output->writeln('<error>Not an origin (e.g. https://example.org)</error>');
			return self::FAILURE;
		}
		if (!$this->clients->remove($origin)) {
			$output->writeln('<error>Not an allowed website</error>');
			return self::FAILURE;
		}
		$output->writeln("Removed $origin.");
		return self::SUCCESS;
	}
}
