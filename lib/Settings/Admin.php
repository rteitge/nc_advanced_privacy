<?php

declare(strict_types=1);

namespace OCA\NcAdvancedPrivacy\Settings;

use OCA\NcAdvancedPrivacy\AppInfo\Application;
use OCA\NcAdvancedPrivacy\Service\PrivacyConfig;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IGroupManager;
use OCP\Settings\ISettings;
use OCP\Util;

class Admin implements ISettings {
	public function __construct(
		private PrivacyConfig $config,
		private IInitialState $initialState,
		private IGroupManager $groupManager,
	) {
	}

	#[\Override]
	public function getForm(): TemplateResponse {
		$exemptGroups = [];
		foreach ($this->config->getExemptGroups() as $gid) {
			$group = $this->groupManager->get($gid);
			if ($group !== null) {
				$exemptGroups[] = ['id' => $gid, 'displayname' => $group->getDisplayName()];
			}
		}

		$this->initialState->provideInitialState('admin-settings', [
			'hideEmails' => $this->config->isHideEmailsEnabled(),
			'exemptGroups' => $exemptGroups,
		]);

		Util::addScript(Application::APP_ID, Application::APP_ID . '-admin-settings');

		return new TemplateResponse(Application::APP_ID, 'admin', [], '');
	}

	#[\Override]
	public function getSection(): string {
		return 'sharing';
	}

	#[\Override]
	public function getPriority(): int {
		return 90;
	}
}
