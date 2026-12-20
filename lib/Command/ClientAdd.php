<?php

declare(strict_types=1);

namespace OCA\ExternalPicker\Command;

use OCA\ExternalPicker\Service\Clients;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class ClientAdd extends Command {
	public function __construct(
		private Clients $clients,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('external-picker:client:add')
			->setDescription('Allow a website and print its new secret')
			->addArgument('origin', InputArgument::REQUIRED, 'e.g. https://example.org');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$origin = Clients::normaliseOrigin($input->getArgument('origin'));
		if ($origin === null) {
			$output->writeln('<error>Not an origin (e.g. https://example.org)</error>');
			return self::FAILURE;
		}
		if (str_starts_with($origin, 'http://')) {
			$output->writeln('<comment>Warning: unencrypted origin (http)</comment>');
		}
		if ($this->clients->isAllowed($origin)) {
			$output->writeln("Replaced the secret for $origin");
		}
		$secret = $this->clients->add($origin);
		$output->writeln("Secret for $origin (shown once):");
		$output->writeln($secret);
		return self::SUCCESS;
	}
}
