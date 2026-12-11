<?php

declare(strict_types=1);

namespace OCA\NcAdvancedPrivacy\Tests\Unit\Middleware;

use OC\AppFramework\OCS\BaseResponse;
use OC\Core\Controller\AutoCompleteController;
use OC\Core\Controller\ContactsMenuController;
use OCA\Files_Sharing\Controller\ShareesAPIController;
use OCA\NcAdvancedPrivacy\Middleware\HideEmailsMiddleware;
use OCA\NcAdvancedPrivacy\Service\EmailFilter;
use OCA\NcAdvancedPrivacy\Service\PrivacyConfig;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class HideEmailsMiddlewareTest extends TestCase {
	private IRequest&MockObject $request;
	private PrivacyConfig&MockObject $config;
	private EmailFilter&MockObject $filter;
	private HideEmailsMiddleware $middleware;

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->config = $this->createMock(PrivacyConfig::class);
		$this->filter = $this->createMock(EmailFilter::class);

		$this->middleware = new HideEmailsMiddleware($this->request, $this->config, $this->filter);
	}

	private function params(array $params): void {
		$this->request->method('getParam')
			->willReturnCallback(fn (string $key, mixed $default = null) => $params[$key] ?? $default);
	}

	/** OCS controllers hand the middleware an already converted V1/V2 response */
	private static function ocsResponse(mixed $data): BaseResponse {
		return new class($data) extends BaseResponse {
			public function __construct(mixed $data) {
				parent::__construct();
				$this->data = $data;
			}

			public function payload(): mixed {
				return $this->data;
			}
		};
	}

	public function testIgnoresOtherControllers(): void {
		$this->config->expects($this->never())->method('shouldHideEmailsForCurrentUser');
		$response = new DataResponse(['users' => []]);

		$result = $this->middleware->afterController($this->createMock(Controller::class), 'search', $response);

		$this->assertSame($response, $result);
	}

	public function testIgnoresOtherMethods(): void {
		$this->config->expects($this->never())->method('shouldHideEmailsForCurrentUser');
		$response = new DataResponse([]);

		$this->middleware->afterController($this->createMock(ShareesAPIController::class), 'somethingElse', $response);
	}

	public function testIgnoresNonDataResponses(): void {
		$this->config->expects($this->never())->method('shouldHideEmailsForCurrentUser');
		$response = $this->createMock(TemplateResponse::class);

		$this->assertSame(
			$response,
			$this->middleware->afterController($this->createMock(ContactsMenuController::class), 'index', $response),
		);
	}

	public function testDoesNothingWhenNotHiddenForUser(): void {
		$this->config->method('shouldHideEmailsForCurrentUser')->willReturn(false);
		$this->filter->expects($this->never())->method($this->anything());
		$response = new DataResponse(['users' => [['label' => 'x']]]);

		$result = $this->middleware->afterController($this->createMock(ShareesAPIController::class), 'search', $response);

		$this->assertSame(['users' => [['label' => 'x']]], $result->getData());
	}

	public function testFiltersShareeSearchOcsResponse(): void {
		$this->config->method('shouldHideEmailsForCurrentUser')->willReturn(true);
		$this->params(['search' => 'example']);
		$this->filter->expects($this->once())->method('filterShareeData')
			->with(['users' => ['raw']], 'example')
			->willReturn(['users' => ['filtered']]);

		$response = self::ocsResponse(['users' => ['raw']]);
		$result = $this->middleware->afterController($this->createMock(ShareesAPIController::class), 'search', $response);

		$this->assertSame($response, $result);
		$this->assertSame(['users' => ['filtered']], $response->payload());
	}

	public function testFiltersShareeRecommendationsWithoutSearch(): void {
		$this->config->method('shouldHideEmailsForCurrentUser')->willReturn(true);
		$this->params([]);
		$this->filter->expects($this->once())->method('filterShareeData')
			->with(['users' => []], '')
			->willReturn(['users' => []]);

		$this->middleware->afterController(
			$this->createMock(ShareesAPIController::class),
			'findRecommended',
			new DataResponse(['users' => []]),
		);
	}

	public function testFiltersAutoComplete(): void {
		$this->config->method('shouldHideEmailsForCurrentUser')->willReturn(true);
		$this->params(['search' => 'ali']);
		$this->filter->expects($this->once())->method('filterAutoCompleteData')
			->with([['id' => 'alice']], 'ali')
			->willReturn([]);

		$response = self::ocsResponse([['id' => 'alice']]);
		$this->middleware->afterController($this->createMock(AutoCompleteController::class), 'get', $response);

		$this->assertSame([], $response->payload());
	}

	public function testFiltersContactsMenu(): void {
		$this->config->method('shouldHideEmailsForCurrentUser')->willReturn(true);
		$this->params(['filter' => 'bob']);
		$this->filter->expects($this->once())->method('filterContactsMenuData')
			->with(['contacts' => ['raw']], 'bob')
			->willReturn(['contacts' => []]);

		$response = new JSONResponse(['contacts' => ['raw']]);
		$this->middleware->afterController($this->createMock(ContactsMenuController::class), 'index', $response);

		$this->assertSame(['contacts' => []], $response->getData());
	}

	public function testFindOneByEmailOfAccountReturnsNotFound(): void {
		$this->config->method('shouldHideEmailsForCurrentUser')->willReturn(true);
		$this->params(['shareType' => (string)IShare::TYPE_EMAIL]);
		$this->filter->expects($this->never())->method('filterContact');

		$result = $this->middleware->afterController(
			$this->createMock(ContactsMenuController::class),
			'findOne',
			new JSONResponse(['isUser' => true, 'uid' => 'alice', 'emailAddresses' => ['alice@example.com']]),
		);

		$this->assertSame(Http::STATUS_NOT_FOUND, $result->getStatus());
		$this->assertSame([], $result->getData());
	}

	public function testFindOneByUserIsSanitized(): void {
		$this->config->method('shouldHideEmailsForCurrentUser')->willReturn(true);
		$this->params(['shareType' => (string)IShare::TYPE_USER]);
		$contact = ['isUser' => true, 'uid' => 'alice', 'emailAddresses' => ['alice@example.com']];
		$this->filter->expects($this->once())->method('filterContact')
			->with($contact, '')
			->willReturn(['isUser' => true, 'uid' => 'alice', 'emailAddresses' => []]);

		$response = new JSONResponse($contact);
		$result = $this->middleware->afterController($this->createMock(ContactsMenuController::class), 'findOne', $response);

		$this->assertSame(Http::STATUS_OK, $result->getStatus());
		$this->assertSame([], $result->getData()['emailAddresses']);
	}

	public function testFindOneOfPersonalContactByEmailIsKept(): void {
		$this->config->method('shouldHideEmailsForCurrentUser')->willReturn(true);
		$this->params(['shareType' => (string)IShare::TYPE_EMAIL]);
		$contact = ['isUser' => false, 'emailAddresses' => ['leon@example.com']];
		$this->filter->method('filterContact')->willReturnArgument(0);

		$result = $this->middleware->afterController(
			$this->createMock(ContactsMenuController::class),
			'findOne',
			new JSONResponse($contact),
		);

		$this->assertSame($contact, $result->getData());
	}
}
