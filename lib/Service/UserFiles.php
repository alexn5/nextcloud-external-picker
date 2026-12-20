<?php

declare(strict_types=1);

namespace OCA\ExternalPicker\Service;

use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\Storage\ISharedStorage;
use OCP\IUserManager;

class UserFiles {
	public function __construct(
		private IRootFolder $rootFolder,
		private IUserManager $userManager,
	) {
	}

	/** The file, if the user may download it from Nextcloud right now. */
	public function findDownloadable(string $userId, int $fileId): ?File {
		$user = $this->userManager->get($userId);
		if ($user === null || !$user->isEnabled()) {
			return null;
		}
		try {
			$nodes = $this->rootFolder->getUserFolder($userId)->getById($fileId);
		} catch (NotFoundException|NotPermittedException) {
			return null;
		}
		foreach ($nodes as $node) {
			if ($node instanceof File && $node->isReadable() && $this->mayDownload($node)) {
				return $node;
			}
		}
		return null;
	}

	// Check for view-only shares
	private function mayDownload(File $file): bool {
		$storage = $file->getStorage();
		if (!$storage->instanceOfStorage(ISharedStorage::class)) {
			return true;
		}
		/** @var ISharedStorage $storage */
		return $storage->getShare()->canDownload();
	}
}
