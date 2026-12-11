<?php

declare(strict_types=1);

use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Hook\AfterScenario;
use Behat\Hook\BeforeScenario;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ServerException;
use PHPUnit\Framework\Assert;
use Psr\Http\Message\ResponseInterface;

/**
 * Steps for testing nc_advanced_privacy against a running Nextcloud.
 *
 * Structure follows the integration tests of nextcloud/tables.
 */
class FeatureContext implements Context {
	private const ADMIN_PASSWORD = 'admin';
	private const TEST_PASSWORD = 'Nap-Integration-Test-2026!';
	private const APP_ID = 'nc_advanced_privacy';

	private string $baseUrl;
	private ?ResponseInterface $response = null;
	private string $responseBody = '';

	/** @var list<string> */
	private array $createdUsers = [];
	/** @var list<string> */
	private array $createdGroups = [];

	public function __construct() {
		$this->baseUrl = rtrim((string)getenv('TEST_SERVER_URL') ?: 'http://localhost:8080/', '/') . '/';
	}

	#[BeforeScenario]
	public function setUp(): void {
		$this->createdUsers = [];
		$this->createdGroups = [];
		$this->response = null;
		$this->responseBody = '';
	}

	#[AfterScenario]
	public function cleanUp(): void {
		foreach ($this->createdUsers as $user) {
			$this->sendOcsRequest('admin', 'DELETE', '/cloud/users/' . $user);
		}
		foreach ($this->createdGroups as $group) {
			$this->sendOcsRequest('admin', 'DELETE', '/cloud/groups/' . $group);
		}
	}

	/*
	 * Setup
	 */

	#[Given('user :user exists with display name :displayName and email :email')]
	public function userExists(string $user, string $displayName, string $email): void {
		$this->sendOcsRequest('admin', 'GET', '/cloud/users/' . $user);
		if ($this->response->getStatusCode() === 200) {
			$this->sendOcsRequest('admin', 'DELETE', '/cloud/users/' . $user);
		}

		$this->sendOcsRequest('admin', 'POST', '/cloud/users', [
			'userid' => $user,
			'password' => self::TEST_PASSWORD,
			'displayName' => $displayName,
			'email' => $email,
		]);
		$this->assertStatusCode(200, 'Failed to create user ' . $user);
		$this->createdUsers[] = $user;

		// First login, so that the account is fully set up
		$this->sendOcsRequest($user, 'GET', '/cloud/users/' . $user);
		$this->assertStatusCode(200, 'Failed first login of ' . $user);
	}

	#[Given('group :group exists')]
	public function groupExists(string $group): void {
		$this->sendOcsRequest('admin', 'POST', '/cloud/groups', ['groupid' => $group]);
		Assert::assertContains(
			$this->ocsStatusCode(),
			[102, 200],
			'Failed to create group ' . $group . ': ' . $this->responseBody,
		);
		$this->createdGroups[] = $group;
	}

	#[Given('user :user is member of group :group')]
	public function userIsMemberOfGroup(string $user, string $group): void {
		$this->sendOcsRequest('admin', 'POST', "/cloud/users/$user/groups", ['groupid' => $group]);
		$this->assertStatusCode(200);
	}

	#[Given('hiding email addresses is disabled')]
	public function hidingDisabled(): void {
		$this->saveSettings('admin', false, []);
		$this->assertStatusCode(200);
	}

	#[Given('hiding email addresses is enabled')]
	public function hidingEnabled(): void {
		$this->saveSettings('admin', true, []);
		$this->assertStatusCode(200);
	}

	#[Given('hiding email addresses is enabled except for group :group')]
	public function hidingEnabledExcept(string $group): void {
		$this->saveSettings('admin', true, [$group]);
		$this->assertStatusCode(200);
	}

	/*
	 * Requests
	 */

	#[When('user :user saves the settings with hideEmails :hideEmails')]
	public function userSavesSettings(string $user, string $hideEmails): void {
		$this->saveSettings($user, $hideEmails === 'true', []);
	}

	#[When('user :user searches sharees for :search')]
	public function searchSharees(string $user, string $search): void {
		$this->sendOcsRequest($user, 'GET', '/apps/files_sharing/api/v1/sharees?' . http_build_query([
			'search' => $search,
			'itemType' => 'file',
			'perPage' => 50,
		]));
		$this->assertStatusCode(200);
	}

	#[When('user :user requests sharee recommendations')]
	public function recommendedSharees(string $user): void {
		$this->sendOcsRequest($user, 'GET', '/apps/files_sharing/api/v1/sharees_recommended?itemType=file');
		$this->assertStatusCode(200);
	}

	#[When('user :user autocompletes :search')]
	public function autocomplete(string $user, string $search): void {
		$this->sendOcsRequest($user, 'GET', '/core/autocomplete/get?' . http_build_query([
			'search' => $search,
			'itemType' => 'files',
			'itemId' => '1',
			'limit' => 50,
		]));
		$this->assertStatusCode(200);
	}

	#[When('user :user searches the contacts menu for :filter')]
	public function searchContactsMenu(string $user, string $filter): void {
		$this->sendRequest($user, 'POST', '/contactsmenu/contacts', ['filter' => $filter]);
		$this->assertStatusCode(200);
	}

	#[When('user :user looks up the contact with email :email')]
	public function findOneByEmail(string $user, string $email): void {
		$this->sendRequest($user, 'POST', '/contactsmenu/findOne', ['shareType' => 4, 'shareWith' => $email]);
	}

	#[When('user :user looks up the contact of user :uid')]
	public function findOneByUser(string $user, string $uid): void {
		$this->sendRequest($user, 'POST', '/contactsmenu/findOne', ['shareType' => 0, 'shareWith' => $uid]);
	}

	/*
	 * Assertions
	 */

	#[Then('the HTTP status code should be :code')]
	public function theHttpStatusCodeShouldBe(int $code): void {
		$this->assertStatusCode($code);
	}

	#[Then('the response should contain :text')]
	public function responseContains(string $text): void {
		Assert::assertStringContainsString($text, $this->decodedBody(), 'Response: ' . $this->responseBody);
	}

	#[Then('the response should not contain :text')]
	public function responseNotContains(string $text): void {
		Assert::assertStringNotContainsString($text, $this->decodedBody(), 'Response: ' . $this->responseBody);
	}

	/**
	 * | uid | shareWithDisplayNameUnique |
	 */
	#[Then('the sharee users should be')]
	public function shareeUsersShouldBe(TableNode $expected): void {
		$data = $this->ocsData();
		$users = array_merge($data['exact']['users'] ?? [], $data['users'] ?? []);
		$actual = array_map(fn (array $u) => [$u['value']['shareWith'], $u['shareWithDisplayNameUnique'] ?? ''], $users);

		$this->assertRowsForTestUsers($expected, $actual);
	}

	/**
	 * | id | shareWithDisplayNameUnique |
	 */
	#[Then('the autocomplete users should be')]
	public function autocompleteUsersShouldBe(TableNode $expected): void {
		$results = array_filter($this->ocsData(), fn (array $r) => $r['source'] === 'users');
		$actual = array_map(fn (array $r) => [$r['id'], $r['shareWithDisplayNameUnique'] ?? ''], $results);

		$this->assertRowsForTestUsers($expected, $actual);
	}

	/**
	 * | uid | emailAddresses | mail action |
	 */
	#[Then('the contacts menu users should be')]
	public function contactsMenuUsersShouldBe(TableNode $expected): void {
		$contacts = array_filter($this->jsonBody()['contacts'] ?? [], fn (array $c) => !empty($c['isUser']));
		$actual = array_map(fn (array $c) => [
			$c['uid'],
			implode(',', $c['emailAddresses']),
			$this->hasMailAction($c) ? 'yes' : 'no',
		], $contacts);

		$this->assertRowsForTestUsers($expected, $actual);
	}

	/** @param string $groups comma separated, empty for none */
	#[Then('the saved exempt groups should be :groups')]
	public function savedExemptGroupsShouldBe(string $groups): void {
		$this->assertStatusCode(200);
		Assert::assertSame(
			$groups === '' ? [] : explode(',', $groups),
			$this->jsonBody()['exemptGroups'] ?? null,
			$this->responseBody,
		);
	}

	#[Then('the contact should have no email address')]
	public function contactHasNoEmail(): void {
		$contact = $this->jsonBody();
		Assert::assertSame([], $contact['emailAddresses'], $this->responseBody);
		Assert::assertFalse($this->hasMailAction($contact), $this->responseBody);
	}

	/*
	 * Helpers
	 */

	/**
	 * Compares only rows of users created by this scenario, so existing
	 * accounts on the dev instance do not influence the result.
	 *
	 * @param list<array{0: string, ...}> $actual
	 */
	private function assertRowsForTestUsers(TableNode $expected, array $actual): void {
		$actual = array_values(array_filter($actual, fn (array $row) => in_array($row[0], $this->createdUsers, true)));
		$expectedRows = array_slice($expected->getRows(), 1);

		sort($actual);
		sort($expectedRows);
		Assert::assertSame($expectedRows, $actual, 'Response: ' . $this->responseBody);
	}

	private function hasMailAction(array $contact): bool {
		foreach ([$contact['topAction'] ?? null, ...($contact['actions'] ?? [])] as $action) {
			if (is_array($action) && str_starts_with((string)($action['hyperlink'] ?? ''), 'mailto:')) {
				return true;
			}
		}
		return false;
	}

	private function saveSettings(string $user, bool $hideEmails, array $exemptGroups): void {
		$this->sendRequest($user, 'PUT', '/apps/' . self::APP_ID . '/settings', null, [
			'json' => ['hideEmails' => $hideEmails, 'exemptGroups' => $exemptGroups],
		]);
	}

	private function sendRequest(string $user, string $verb, string $url, ?array $form = null, array $options = []): void {
		$this->sendRequestFullUrl($user, $verb, $this->baseUrl . 'index.php' . $url, $form, $options);
	}

	private function sendOcsRequest(string $user, string $verb, string $url, ?array $form = null): void {
		$this->sendRequestFullUrl($user, $verb, $this->baseUrl . 'ocs/v2.php' . $url, $form);
	}

	private function sendRequestFullUrl(string $user, string $verb, string $fullUrl, ?array $form = null, array $options = []): void {
		$options['auth'] = [$user, $user === 'admin' ? self::ADMIN_PASSWORD : self::TEST_PASSWORD];
		$options['headers'] = [
			'OCS-APIRequest' => 'true',
			'Accept' => 'application/json',
		];
		if ($form !== null) {
			$options['form_params'] = $form;
		}

		try {
			$this->response = (new Client())->request($verb, $fullUrl, $options);
		} catch (ClientException|ServerException $e) {
			$this->response = $e->getResponse();
		}
		$this->responseBody = (string)$this->response->getBody();
	}

	private function jsonBody(): array {
		$data = json_decode($this->responseBody, true);
		Assert::assertIsArray($data, 'No JSON response: ' . $this->responseBody);
		return $data;
	}

	/** Body with JSON escapes resolved, so text assertions also match e.g. "\/" or "ü" */
	private function decodedBody(): string {
		$data = json_decode($this->responseBody, true);
		return $data === null ? $this->responseBody : json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}

	private function ocsData(): array {
		return $this->jsonBody()['ocs']['data'] ?? [];
	}

	private function ocsStatusCode(): ?int {
		return $this->jsonBody()['ocs']['meta']['statuscode'] ?? null;
	}

	private function assertStatusCode(int $code, string $message = ''): void {
		Assert::assertSame(
			$code,
			$this->response?->getStatusCode(),
			($message !== '' ? $message . ': ' : '') . $this->responseBody,
		);
	}
}
