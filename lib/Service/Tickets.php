<?php

declare(strict_types=1);

namespace OCA\ExternalPicker\Service;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Security\ICrypto;

/**
 * Signed, short-lived permission for one website to download one file as one user.
 * Format: base64url(JSON {o: origin, u: user, f: file id, e: expiry}) . base64url(HMAC)
 */
class Tickets {
	public const LIFETIME_SECONDS = 300;

	// Keeps these signatures apart from others made with the instance secret.
	private const SIGNING_PREFIX = 'external_picker.ticket.';

	public function __construct(
		private ICrypto $crypto,
		private ITimeFactory $time,
	) {
	}

	public function create(string $origin, string $userId, int $fileId): string {
		$payload = self::encode(json_encode([
			'o' => $origin,
			'u' => $userId,
			'f' => $fileId,
			'e' => $this->time->getTime() + self::LIFETIME_SECONDS,
		], JSON_THROW_ON_ERROR));
		return $payload . '.' . $this->sign($payload);
	}

	/** @return array{origin: string, userId: string, fileId: int}|null null if invalid or expired */
	public function read(string $ticket): ?array {
		$parts = explode('.', $ticket);
		if (count($parts) !== 2 || !hash_equals($this->sign($parts[0]), $parts[1])) {
			return null;
		}
		$data = json_decode(self::decode($parts[0]), true);
		if (!is_array($data) || !is_string($data['o'] ?? null) || !is_string($data['u'] ?? null)
			|| !is_int($data['f'] ?? null) || !is_int($data['e'] ?? null)) {
			return null;
		}
		if ($data['e'] < $this->time->getTime()) {
			return null;
		}
		return ['origin' => $data['o'], 'userId' => $data['u'], 'fileId' => $data['f']];
	}

	private function sign(string $payload): string {
		return self::encode($this->crypto->calculateHMAC(self::SIGNING_PREFIX . $payload));
	}

	private static function encode(string $bytes): string {
		return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
	}

	private static function decode(string $text): string {
		return base64_decode(strtr($text, '-_', '+/'), true) ?: '';
	}
}
