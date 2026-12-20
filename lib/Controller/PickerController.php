<?php

declare(strict_types=1);

namespace OCA\ExternalPicker\Controller;

use OCA\ExternalPicker\AppInfo\Application;
use OCA\ExternalPicker\Service\Clients;
use OCA\ExternalPicker\Service\Tickets;
use OCA\ExternalPicker\Service\UserFiles;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Util;

class PickerController extends Controller {
	public function __construct(
		IRequest $request,
		private Clients $clients,
		private Tickets $tickets,
		private UserFiles $userFiles,
		private IUserSession $userSession,
		private IInitialState $initialState,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/pick')]
	public function pick(string $origin = '', string $mimetypes = '', bool $multiple = false): TemplateResponse {
		if (!$this->clients->isAllowed($origin)) {
			$response = new TemplateResponse(Application::APP_ID, 'pick', ['allowed' => false]);
			$response->setStatus(Http::STATUS_FORBIDDEN);
			return $response;
		}

		$this->initialState->provideInitialState('request', [
			'origin' => $origin,
			'mimetypes' => array_values(array_filter(array_map('trim', explode(',', $mimetypes)))),
			'multiple' => $multiple,
		]);
		Util::addScript(Application::APP_ID, 'external_picker-pick');
		Util::addStyle(Application::APP_ID, 'external_picker-pick');
		return new TemplateResponse(Application::APP_ID, 'pick', ['allowed' => true]);
	}

	/** @param array<mixed> $fileIds */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/tickets')]
	public function tickets(string $origin = '', array $fileIds = []): JSONResponse {
		if (!$this->clients->isAllowed($origin)) {
			return new JSONResponse([], Http::STATUS_FORBIDDEN);
		}

		$userId = $this->userSession->getUser()->getUID();
		$files = [];
		foreach ($fileIds as $fileId) {
			$file = is_int($fileId) ? $this->userFiles->findDownloadable($userId, $fileId) : null;
			if ($file === null) {
				return new JSONResponse([], Http::STATUS_NOT_FOUND);
			}
			$files[] = [
				'ticket' => $this->tickets->create($origin, $userId, $file->getId()),
				'name' => $file->getName(),
				'size' => $file->getSize(),
				'mimetype' => $file->getMimeType(),
			];
		}
		return new JSONResponse(['files' => $files]);
	}
}
