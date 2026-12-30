<?php

declare(strict_types=1);

namespace OCA\Pastes\Controller;

use OCA\Pastes\AppInfo\Application;
use OCA\Pastes\Service\BadRequest;
use OCA\Pastes\Service\DirectoryService;
use OCA\Pastes\Service\Forbidden;
use OCA\Pastes\Service\LoginRequired;
use OCA\Pastes\Service\NotFound;
use OCA\Pastes\Service\PasteService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

class ApiController extends OCSController {
	public function __construct(
		IRequest $request,
		private ?string $userId,
		private PasteService $service,
		private DirectoryService $directory,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/** Runs $fn and maps service exceptions to HTTP statuses. */
	private function wrap(callable $fn, bool $throttle = false): DataResponse {
		try {
			return new DataResponse($fn() ?? []);
		} catch (NotFound|Forbidden|BadRequest|LoginRequired $e) {
			$r = new DataResponse(['message' => $e->getMessage()], match (true) {
				$e instanceof NotFound => Http::STATUS_NOT_FOUND,
				$e instanceof Forbidden => Http::STATUS_FORBIDDEN,
				$e instanceof LoginRequired => Http::STATUS_UNAUTHORIZED,
				default => Http::STATUS_BAD_REQUEST,
			});
			// Count guesses at links and passwords against the visitor's address.
			if ($throttle && !$e instanceof LoginRequired) {
				$r->throttle();
			}
			return $r;
		}
	}

	// ---- own pastes ----

	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/pastes')]
	public function index(): DataResponse {
		return $this->wrap(fn () => $this->service->listFor($this->userId));
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/pastes')]
	public function create(string $content = '', string $title = '', string $language = '', string $visibility = 'private',
		string $password = '', array $shares = [], string $expires = '', bool $burn = false): DataResponse {
		return $this->wrap(fn () => $this->service->create($this->userId, $title, $content, $language, $visibility, $password, $shares, $expires, $burn));
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/pastes/{id}')]
	public function show(int $id): DataResponse {
		return $this->wrap(fn () => $this->service->getOwned($id, $this->userId));
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/pastes/{id}')]
	public function update(int $id, string $content = '', string $title = '', string $language = '', string $visibility = 'private',
		string $password = '', array $shares = [], string $expires = '', bool $burn = false): DataResponse {
		return $this->wrap(fn () => $this->service->update($id, $this->userId, $title, $content, $language, $visibility, $password, $shares, $expires, $burn));
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/pastes/{id}')]
	public function destroy(int $id): DataResponse {
		return $this->wrap(function () use ($id) {
			$this->service->delete($id, $this->userId);
			return [];
		});
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/search')]
	public function search(string $q = ''): DataResponse {
		return $this->wrap(fn () => $this->directory->search(trim($q)));
	}

	// ---- reading by link ----

	#[PublicPage]
	#[AnonRateLimit(limit: 120, period: 60)]
	#[BruteForceProtection(action: 'pastes_token')]
	#[ApiRoute(verb: 'GET', url: '/api/v1/view/{token}')]
	public function peek(string $token): DataResponse {
		return $this->wrap(fn () => $this->service->peek($token, $this->userId), true);
	}

	#[PublicPage]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[UserRateLimit(limit: 60, period: 60)]
	#[BruteForceProtection(action: 'pastes_open')]
	#[ApiRoute(verb: 'POST', url: '/api/v1/view/{token}')]
	public function open(string $token, string $password = ''): DataResponse {
		return $this->wrap(fn () => $this->service->open($token, $this->userId, $password), true);
	}
}
