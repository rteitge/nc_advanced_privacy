<?php

declare(strict_types=1);

namespace OCA\NcAdvancedPrivacy\Middleware;

use OC\AppFramework\OCS\BaseResponse;
use OC\Core\Controller\AutoCompleteController;
use OC\Core\Controller\ContactsMenuController;
use OCA\Files_Sharing\Controller\ShareesAPIController;
use OCA\NcAdvancedPrivacy\Service\EmailFilter;
use OCA\NcAdvancedPrivacy\Service\PrivacyConfig;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\IRequest;
use OCP\Share\IShare;

/**
 * Filters email addresses of accounts out of the responses of the sharee
 * search, the core autocompletion and the contacts menu.
 *
 * For OCS controllers the dispatcher already converted the DataResponse into
 * a BaseResponse (V1/V2) before any middleware runs; its data is only
 * rendered later, so it is read and replaced via a closure bound to
 * BaseResponse. Exceptions are not caught on purpose: a failing filter
 * results in a failed request instead of leaking addresses.
 */
class HideEmailsMiddleware extends Middleware {
	public function __construct(
		private IRequest $request,
		private PrivacyConfig $config,
		private EmailFilter $filter,
	) {
	}

	#[\Override]
	public function afterController(Controller $controller, string $methodName, Response $response): Response {
		if (!($response instanceof DataResponse || $response instanceof JSONResponse || $response instanceof BaseResponse)) {
			return $response;
		}

		$isSharees = $controller instanceof ShareesAPIController
			&& in_array($methodName, ['search', 'findRecommended'], true);
		$isAutoComplete = $controller instanceof AutoCompleteController && $methodName === 'get';
		$isContactsMenu = $controller instanceof ContactsMenuController
			&& in_array($methodName, ['index', 'findOne'], true);

		if (!($isSharees || $isAutoComplete || $isContactsMenu)) {
			return $response;
		}

		if (!$this->config->shouldHideEmailsForCurrentUser()) {
			return $response;
		}

		$data = $this->getData($response);

		if ($isSharees && is_array($data)) {
			$this->setData($response, $this->filter->filterShareeData($data, $this->stringParam('search')));
		} elseif ($isAutoComplete && is_array($data)) {
			$this->setData($response, $this->filter->filterAutoCompleteData($data, $this->stringParam('search')));
		} elseif ($isContactsMenu && $methodName === 'index' && is_array($data)) {
			$this->setData($response, $this->filter->filterContactsMenuData($data, $this->stringParam('filter')));
		} elseif ($isContactsMenu && $methodName === 'findOne') {
			return $this->filterFindOne($response, $data);
		}

		return $response;
	}

	private function getData(DataResponse|JSONResponse|BaseResponse $response): mixed {
		if ($response instanceof BaseResponse) {
			/** @psalm-suppress InaccessibleProperty closure is bound to BaseResponse scope */
			return (\Closure::bind(fn (BaseResponse $r) => $r->data, null, BaseResponse::class))($response);
		}
		return $response->getData();
	}

	private function setData(DataResponse|JSONResponse|BaseResponse $response, mixed $data): void {
		if ($response instanceof BaseResponse) {
			(\Closure::bind(function (BaseResponse $r, mixed $d): void {
				/** @psalm-suppress InaccessibleProperty closure is bound to BaseResponse scope */
				$r->data = $d;
			}, null, BaseResponse::class))($response, $data);
			return;
		}
		$response->setData($data);
	}

	private function filterFindOne(DataResponse|JSONResponse|BaseResponse $response, mixed $data): Response {
		$contact = $data instanceof \JsonSerializable ? $data->jsonSerialize() : $data;
		if (!is_array($contact)) {
			return $response;
		}

		// Looking up an account by its email address would reveal which
		// account an address belongs to.
		$isUser = !empty($contact['isUser']);
		if ($isUser && (int)$this->request->getParam('shareType') === IShare::TYPE_EMAIL) {
			return new JSONResponse([], Http::STATUS_NOT_FOUND);
		}

		$filtered = $this->filter->filterContact($contact, '');
		if ($filtered === null) {
			return new JSONResponse([], Http::STATUS_NOT_FOUND);
		}

		$this->setData($response, $filtered);
		return $response;
	}

	private function stringParam(string $name): string {
		$value = $this->request->getParam($name, '');
		return is_string($value) ? $value : '';
	}
}
