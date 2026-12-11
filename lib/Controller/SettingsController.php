<?php

declare(strict_types=1);

namespace OCA\NcAdvancedPrivacy\Controller;

use OCA\NcAdvancedPrivacy\AppInfo\Application;
use OCA\NcAdvancedPrivacy\Service\PrivacyConfig;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;

/**
 * Admin only (no #[NoAdminRequired]), CSRF protected.
 */
class SettingsController extends Controller {
	public function __construct(
		IRequest $request,
		private PrivacyConfig $config,
		private IGroupManager $groupManager,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * @param list<string> $exemptGroups
	 */
	#[FrontpageRoute(verb: 'PUT', url: '/settings')]
	public function update(bool $hideEmails, array $exemptGroups = []): JSONResponse {
		$groups = array_values(array_unique(array_filter(
			$exemptGroups,
			fn ($gid) => is_string($gid) && $this->groupManager->groupExists($gid),
		)));

		$this->config->setHideEmailsEnabled($hideEmails);
		$this->config->setExemptGroups($groups);

		return new JSONResponse([
			'hideEmails' => $hideEmails,
			'exemptGroups' => $groups,
		]);
	}
}
