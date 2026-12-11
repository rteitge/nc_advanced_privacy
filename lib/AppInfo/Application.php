<?php

declare(strict_types=1);

namespace OCA\NcAdvancedPrivacy\AppInfo;

use OCA\NcAdvancedPrivacy\Middleware\HideEmailsMiddleware;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

class Application extends App implements IBootstrap {
	public const APP_ID = 'nc_advanced_privacy';

	public function __construct(array $urlParams = []) {
		parent::__construct(self::APP_ID, $urlParams);
	}

	#[\Override]
	public function register(IRegistrationContext $context): void {
		// Global: runs for the controllers of all apps (incl. core and files_sharing)
		$context->registerMiddleware(HideEmailsMiddleware::class, true);
	}

	#[\Override]
	public function boot(IBootContext $context): void {
	}
}
