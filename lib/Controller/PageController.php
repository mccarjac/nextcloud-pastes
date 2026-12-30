<?php

declare(strict_types=1);

namespace OCA\Pastes\Controller;

use OCA\Pastes\AppInfo\Application;
use OCA\Pastes\Service\Forbidden;
use OCA\Pastes\Service\LoginRequired;
use OCA\Pastes\Service\NotFound;
use OCA\Pastes\Service\PasteService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\Template\PublicTemplateResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Http\TextPlainResponse;
use OCP\AppFramework\Services\IAppConfig;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\Util;

class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private ?string $userId,
		private PasteService $service,
		private IInitialState $initialState,
		private IAppConfig $config,
		private IURLGenerator $urls,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	private function assets(string $entry): void {
		// Optional shorter address for links, e.g. https://pastes.example.org (must forward /s/ and /raw/ here).
		$base = rtrim($this->config->getAppValueString('link_base'), '/');
		$this->initialState->provideInitialState('linkBase', $base);
		Util::addScript(Application::APP_ID, "pastes-$entry");
		Util::addStyle(Application::APP_ID, "pastes-$entry");
	}

	private function login(string $route, string $token): RedirectResponse {
		return new RedirectResponse($this->urls->linkToRoute('core.login.showLoginForm', [
			'redirect_url' => $this->urls->linkToRoute($route, ['token' => $token]),
		]));
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/')]
	public function index(): TemplateResponse {
		$this->assets('main');
		return new TemplateResponse(Application::APP_ID, 'main');
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: 'pastes_token')]
	#[FrontpageRoute(verb: 'GET', url: '/s/{token}')]
	public function show(string $token): Response {
		try {
			$paste = $this->service->peek($token, $this->userId)['paste'] ?? null;
		} catch (LoginRequired) {
			return $this->login('pastes.page.show', $token);
		} catch (NotFound) {
			$r = new TemplateResponse('core', '404', [], TemplateResponse::RENDER_AS_GUEST);
			$r->setStatus(Http::STATUS_NOT_FOUND);
			$r->throttle();
			return $r;
		}
		$this->initialState->provideInitialState('token', $token);
		$this->assets('public');
		$r = new PublicTemplateResponse(Application::APP_ID, 'main');
		$r->setHeaderTitle(($paste['title'] ?? '') ?: 'Paste');
		$r->addHeader('X-Robots-Tag', 'noindex, nofollow');
		return $r;
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: 'pastes_token')]
	#[FrontpageRoute(verb: 'GET', url: '/raw/{token}')]
	public function raw(string $token): Response {
		try {
			$r = new TextPlainResponse($this->service->raw($token, $this->userId));
		} catch (LoginRequired) {
			return $this->login('pastes.page.raw', $token);
		} catch (Forbidden $e) {
			$r = new TextPlainResponse($e->getMessage() . "\n", Http::STATUS_FORBIDDEN);
		} catch (NotFound) {
			$r = new TextPlainResponse("Not found\n", Http::STATUS_NOT_FOUND);
			$r->throttle();
		}
		$r->addHeader('X-Content-Type-Options', 'nosniff');
		$r->addHeader('X-Robots-Tag', 'noindex, nofollow');
		$r->addHeader('Cache-Control', 'no-store');
		return $r;
	}
}
