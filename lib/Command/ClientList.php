<?php

declare(strict_types=1);

namespace OCA\ExternalPicker\Command;

use OCA\ExternalPicker\Service\Clients;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class ClientList extends Command {
	public function __construct(
		private Clients $clients,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('external-picker:client:list')
			->setDescription('List allowed websites');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		foreach ($this->clients->origins() as $origin) {
			$output->writeln($origin);
		}
		return self::SUCCESS;
	}
}
