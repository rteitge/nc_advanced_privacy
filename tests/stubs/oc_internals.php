<?php

declare(strict_types=1);

/**
 * Psalm stubs for Nextcloud internals that HideEmailsMiddleware hooks into.
 * Only the parts used by this app are declared.
 */

namespace OC\AppFramework\OCS {
	use OCP\AppFramework\Http\Response;

	abstract class BaseResponse extends Response {
		/** @var mixed */
		protected $data;
	}
}

namespace OC\Core\Controller {
	use OCP\AppFramework\Controller;
	use OCP\AppFramework\OCSController;

	class AutoCompleteController extends OCSController {
	}

	class ContactsMenuController extends Controller {
	}
}

namespace OCA\Files_Sharing\Controller {
	use OCP\AppFramework\OCSController;

	class ShareesAPIController extends OCSController {
	}
}
