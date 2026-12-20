<?php

declare(strict_types=1);

namespace OCA\ExternalPicker\Controller;

use OCA\ExternalPicker\AppInfo\Application;
use OCA\ExternalPicker\Service\Clients;
use OCA\ExternalPicker\Service\Tickets;
use OCA\ExternalPicker\Service\UserFiles;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\StreamResponse;
use OCP\IRequest;

class DownloadController extends Controller {
	public function __construct(
		IRequest $request,
		private Clients $clients,
		private Tickets $tickets,
		private UserFiles $userFiles,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	// Called by the website's server, with ticket and secret in the request body
	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: 'external_picker_download')]
	#[FrontpageRoute(verb: 'POST', url: '/download')]
	public function download(string $ticket = '', string $secret = ''): Response {
		$data = $this->tickets->read($ticket);
		if ($data === null || !$this->clients->secretMatches($data['origin'], $secret)) {
			$response = new Response(Http::STATUS_NOT_FOUND);
			$response->throttle();
			return $response;
		}

		$file = $this->userFiles->findDownloadable($data['userId'], $data['fileId']);
		$stream = $file?->fopen('rb');
		if (!$stream) {
			return new Response(Http::STATUS_NOT_FOUND);
		}

		$response = new StreamResponse($stream);
		$response->addHeader('Content-Type', 'application/octet-stream');
		$response->addHeader('Content-Disposition', 'attachment');
		$response->addHeader('Content-Length', (string)$file->getSize());
		return $response;
	}
}
