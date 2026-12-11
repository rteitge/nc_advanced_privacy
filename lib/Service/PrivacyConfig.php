<?php

declare(strict_types=1);

namespace OCA\NcAdvancedPrivacy\Service;

use OCA\NcAdvancedPrivacy\AppInfo\Application;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;

class PrivacyConfig {
	public const KEY_HIDE_EMAILS = 'hide_emails';
	public const KEY_EXEMPT_GROUPS = 'exempt_groups';

	public function __construct(
		private IAppConfig $appConfig,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
	) {
	}

	public function isHideEmailsEnabled(): bool {
		return $this->appConfig->getValueBool(Application::APP_ID, self::KEY_HIDE_EMAILS, false);
	}

	public function setHideEmailsEnabled(bool $enabled): void {
		$this->appConfig->setValueBool(Application::APP_ID, self::KEY_HIDE_EMAILS, $enabled);
	}

	/** @return list<string> group ids */
	public function getExemptGroups(): array {
		$groups = $this->appConfig->getValueArray(Application::APP_ID, self::KEY_EXEMPT_GROUPS, []);
		return array_values(array_filter($groups, 'is_string'));
	}

	/** @param list<string> $groupIds */
	public function setExemptGroups(array $groupIds): void {
		$this->appConfig->setValueArray(Application::APP_ID, self::KEY_EXEMPT_GROUPS, $groupIds);
	}

	/**
	 * Whether email addresses must be hidden from the currently logged-in user.
	 */
	public function shouldHideEmailsForCurrentUser(): bool {
		if (!$this->isHideEmailsEnabled()) {
			return false;
		}

		$user = $this->userSession->getUser();
		if ($user === null) {
			return true;
		}

		$exempt = $this->getExemptGroups();
		if ($exempt === []) {
			return true;
		}

		return array_intersect($this->groupManager->getUserGroupIds($user), $exempt) === [];
	}
}
