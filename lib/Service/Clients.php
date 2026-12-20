<?php

declare(strict_types=1);

namespace OCA\ExternalPicker\Service;

use OCA\ExternalPicker\AppInfo\Application;
use OCP\IAppConfig;
use OCP\Security\ISecureRandom;

/** Websites allowed to open the picker, by origin, with a hash of their secret. */
class Clients {
	public function __construct(
		private IAppConfig $appConfig,
		private ISecureRandom $random,
	) {
	}

	/** @return string the new secret */
	public function add(string $origin): string {
		$secret = $this->random->generate(48, ISecureRandom::CHAR_ALPHANUMERIC);
		$clients = $this->load();
		$clients[$origin] = hash('sha256', $secret);
		$this->save($clients);
		return $secret;
	}

	public function remove(string $origin): bool {
		$clients = $this->load();
		if (!isset($clients[$origin])) {
			return false;
		}
		unset($clients[$origin]);
		$this->save($clients);
		return true;
	}

	/** @return list<string> */
	public function origins(): array {
		return array_keys($this->load());
	}

	public function isAllowed(string $origin): bool {
		return isset($this->load()[$origin]);
	}

	public function secretMatches(string $origin, string $secret): bool {
		$hash = $this->load()[$origin] ?? null;
		return $hash !== null && hash_equals($hash, hash('sha256', $secret));
	}

	/** `https://host[:port]` as browsers write it, or null. */
	public static function normaliseOrigin(string $value): ?string {
		$value = strtolower(rtrim($value, '/'));
		return preg_match('~^https?://[a-z0-9.-]+(:[0-9]+)?$~', $value) === 1 ? $value : null;
	}

	/** @return array<string, string> */
	private function load(): array {
		return $this->appConfig->getValueArray(Application::APP_ID, 'clients');
	}

	/** @param array<string, string> $clients */
	private function save(array $clients): void {
		$this->appConfig->setValueArray(Application::APP_ID, 'clients', $clients);
	}
}
