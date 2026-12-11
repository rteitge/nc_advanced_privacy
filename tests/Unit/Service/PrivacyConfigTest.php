<?php

declare(strict_types=1);

namespace OCA\NcAdvancedPrivacy\Tests\Unit\Service;

use OCA\NcAdvancedPrivacy\AppInfo\Application;
use OCA\NcAdvancedPrivacy\Service\PrivacyConfig;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class PrivacyConfigTest extends TestCase {
	private IAppConfig&MockObject $appConfig;
	private IUserSession&MockObject $userSession;
	private IGroupManager&MockObject $groupManager;
	private PrivacyConfig $config;

	protected function setUp(): void {
		parent::setUp();

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);

		$this->config = new PrivacyConfig($this->appConfig, $this->userSession, $this->groupManager);
	}

	private function configure(bool $enabled, array $exemptGroups = []): void {
		$this->appConfig->method('getValueBool')
			->with(Application::APP_ID, PrivacyConfig::KEY_HIDE_EMAILS, false)
			->willReturn($enabled);
		$this->appConfig->method('getValueArray')
			->with(Application::APP_ID, PrivacyConfig::KEY_EXEMPT_GROUPS, [])
			->willReturn($exemptGroups);
	}

	private function loginWithGroups(array $groups): void {
		$user = $this->createMock(IUser::class);
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('getUserGroupIds')->with($user)->willReturn($groups);
	}

	public function testDisabledNeverHides(): void {
		$this->configure(false, []);
		$this->loginWithGroups(['users']);

		$this->assertFalse($this->config->shouldHideEmailsForCurrentUser());
	}

	public function testEnabledHidesForAnonymous(): void {
		$this->configure(true, ['it']);
		$this->userSession->method('getUser')->willReturn(null);

		$this->assertTrue($this->config->shouldHideEmailsForCurrentUser());
	}

	public function testEnabledHidesWithoutExemptGroups(): void {
		$this->configure(true, []);
		$this->loginWithGroups(['admin']);

		$this->assertTrue($this->config->shouldHideEmailsForCurrentUser());
	}

	public function testEnabledHidesForNonExemptUser(): void {
		$this->configure(true, ['it', 'hr']);
		$this->loginWithGroups(['sales']);

		$this->assertTrue($this->config->shouldHideEmailsForCurrentUser());
	}

	public function testEnabledDoesNotHideForExemptUser(): void {
		$this->configure(true, ['it', 'hr']);
		$this->loginWithGroups(['sales', 'hr']);

		$this->assertFalse($this->config->shouldHideEmailsForCurrentUser());
	}

	public function testGetExemptGroupsIgnoresInvalidValues(): void {
		$this->configure(true, ['it', 42, null, 'hr']);

		$this->assertSame(['it', 'hr'], $this->config->getExemptGroups());
	}

	public function testSetters(): void {
		$this->appConfig->expects($this->once())->method('setValueBool')
			->with(Application::APP_ID, PrivacyConfig::KEY_HIDE_EMAILS, true);
		$this->appConfig->expects($this->once())->method('setValueArray')
			->with(Application::APP_ID, PrivacyConfig::KEY_EXEMPT_GROUPS, ['it']);

		$this->config->setHideEmailsEnabled(true);
		$this->config->setExemptGroups(['it']);
	}
}
