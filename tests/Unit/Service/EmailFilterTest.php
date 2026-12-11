<?php

declare(strict_types=1);

namespace OCA\NcAdvancedPrivacy\Tests\Unit\Service;

use OCA\NcAdvancedPrivacy\Service\EmailFilter;
use OCP\Accounts\IAccount;
use OCP\Accounts\IAccountManager;
use OCP\Accounts\IAccountProperty;
use OCP\Accounts\IAccountPropertyCollection;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class EmailFilterTest extends TestCase {
	private IUserManager&MockObject $userManager;
	private IAccountManager&MockObject $accountManager;
	private EmailFilter $filter;

	/** uid => [display name, primary email, additional emails] */
	private const USERS = [
		'alice' => ['Alice Admin', 'alice@example.com', ['a.admin@corp.test']],
		'bob' => ['Bob Becker', 'bob@example.com', []],
		'carol' => ['Carol Schmidt', 'carol@example.com', []],
		'nomail' => ['No Mail', null, []],
	];

	protected function setUp(): void {
		parent::setUp();

		$this->userManager = $this->createMock(IUserManager::class);
		$this->accountManager = $this->createMock(IAccountManager::class);

		$users = [];
		foreach (self::USERS as $uid => [$displayName, $email, $additional]) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$user->method('getDisplayName')->willReturn($displayName);
			$user->method('getSystemEMailAddress')->willReturn($email);
			$user->method('getPrimaryEMailAddress')->willReturn($email);
			$user->method('getEMailAddress')->willReturn($email);
			$users[$uid] = $user;
		}

		$this->userManager->method('get')
			->willReturnCallback(fn (string $uid) => $users[$uid] ?? null);
		$this->userManager->method('getDisplayName')
			->willReturnCallback(fn (string $uid) => self::USERS[$uid][0] ?? null);

		$this->accountManager->method('getAccount')
			->willReturnCallback(function (IUser $user): IAccount {
				$properties = array_map(function (string $value): IAccountProperty {
					$property = $this->createMock(IAccountProperty::class);
					$property->method('getValue')->willReturn($value);
					return $property;
				}, self::USERS[$user->getUID()][2]);

				$collection = $this->createMock(IAccountPropertyCollection::class);
				$collection->method('getProperties')->willReturn($properties);

				$account = $this->createMock(IAccount::class);
				$account->method('getPropertyCollection')
					->with(IAccountManager::COLLECTION_EMAIL)
					->willReturn($collection);
				return $account;
			});

		$this->filter = new EmailFilter($this->userManager, $this->accountManager);
	}

	public function testGetEmailsOfUserIncludesAdditionalAddressesLowercased(): void {
		$this->assertSame(
			['alice@example.com', 'a.admin@corp.test'],
			$this->filter->getEmailsOfUser('alice'),
		);
	}

	public function testGetEmailsOfUnknownUserIsEmpty(): void {
		$this->assertSame([], $this->filter->getEmailsOfUser('ghost'));
	}

	public function testGetEmailsOfUserIsCached(): void {
		$this->accountManager->expects($this->once())->method('getAccount');

		$this->filter->getEmailsOfUser('bob');
		$this->filter->getEmailsOfUser('bob');
	}

	public static function matchesOnlyByEmailProvider(): array {
		$emails = ['alice@example.com', 'a.admin@corp.test'];
		return [
			'empty search' => ['', $emails, false],
			'whitespace search' => ['  ', $emails, false],
			'matches uid' => ['alice', $emails, false],
			'matches display name' => ['Admin', $emails, false],
			'matches display name case-insensitive' => ['aLiCe AdMiN', $emails, false],
			'matches domain only' => ['example.com', $emails, true],
			'matches full email' => ['alice@example.com', $emails, true],
			'matches additional email' => ['corp.test', $emails, true],
			'email match is case-insensitive' => ['EXAMPLE', $emails, true],
			'matches nothing' => ['zzz', $emails, false],
			'no emails' => ['example', [], false],
		];
	}

	#[DataProvider('matchesOnlyByEmailProvider')]
	public function testMatchesOnlyByEmail(string $search, array $emails, bool $expected): void {
		$this->assertSame($expected, $this->filter->matchesOnlyByEmail($search, 'alice', 'Alice Admin', $emails));
	}

	public function testFilterShareeDataSanitizesUsers(): void {
		$data = [
			'exact' => ['users' => [], 'groups' => []],
			'users' => [
				$this->userSharee('alice', 'Alice Admin', 'alice@example.com'),
				$this->userSharee('bob', 'Bob Becker (bob@example.com)', 'bob@example.com'),
				$this->userSharee('nomail', 'No Mail', 'nomail'),
			],
		];

		// Recommendations: no search term, nothing gets dropped
		$result = $this->filter->filterShareeData($data, '');

		$this->assertSame(
			[
				['Alice Admin', 'alice'],
				['Bob Becker', 'bob'],
				['No Mail', 'nomail'],
			],
			array_map(fn (array $u) => [$u['label'], $u['shareWithDisplayNameUnique']], $result['users']),
		);
	}

	public function testFilterShareeDataDropsEmailOnlyMatchesAndReindexes(): void {
		$data = [
			'exact' => ['users' => [$this->userSharee('carol', 'Carol Schmidt', 'carol@example.com')]],
			'users' => [
				$this->userSharee('alice', 'Alice Admin', 'alice@example.com'),
				$this->userSharee('bob', 'Bob Becker', 'bob@example.com'),
			],
		];

		$result = $this->filter->filterShareeData($data, 'example.com');

		$this->assertSame([], $result['exact']['users']);
		$this->assertSame([], $result['users']);

		// Searching for alice's address: alice is dropped, the others are untouched by the search
		$result = $this->filter->filterShareeData($data, 'alice@');
		$this->assertSame(['carol'], array_map(fn (array $u) => $u['value']['shareWith'], $result['exact']['users']));
		$this->assertSame([0], array_keys($result['users']));
		$this->assertSame('bob', $result['users'][0]['value']['shareWith']);

		// 'a' only occurs in bob's email address, not in his uid or display name
		$result = $this->filter->filterShareeData($data, 'a');
		$this->assertSame(['carol'], array_map(fn (array $u) => $u['value']['shareWith'], $result['exact']['users']));
		$this->assertSame(['alice'], array_map(fn (array $u) => $u['value']['shareWith'], $result['users']));
	}

	public function testFilterShareeDataKeepsNonUserResults(): void {
		$emailShare = [
			'label' => 'leon@example.com',
			'value' => ['shareType' => IShare::TYPE_EMAIL, 'shareWith' => 'leon@example.com'],
		];
		$data = [
			'users' => [],
			'emails' => [$emailShare],
			'groups' => [['label' => 'example', 'value' => ['shareType' => IShare::TYPE_GROUP, 'shareWith' => 'example']]],
		];

		$this->assertSame($data, $this->filter->filterShareeData($data, 'example'));
	}

	public function testFilterAutoCompleteData(): void {
		$data = [
			['id' => 'alice', 'label' => 'Alice Admin', 'source' => 'users', 'shareWithDisplayNameUnique' => 'alice@example.com'],
			['id' => 'carol', 'label' => 'Carol Schmidt', 'source' => 'users', 'shareWithDisplayNameUnique' => 'carol@example.com'],
			['id' => 'example', 'label' => 'example', 'source' => 'groups', 'shareWithDisplayNameUnique' => ''],
		];

		$result = $this->filter->filterAutoCompleteData($data, 'alice@example');
		$this->assertSame(
			[['carol', 'carol'], ['example', '']],
			array_map(fn (array $r) => [$r['id'], $r['shareWithDisplayNameUnique']], $result),
		);
	}

	public function testFilterContactsMenuDataStripsAccountEmails(): void {
		$entry = new class(self::contact('alice', 'Alice Admin', ['alice@example.com'])) implements \JsonSerializable {
			public function __construct(
				private array $data,
			) {
			}

			public function jsonSerialize(): array {
				return $this->data;
			}
		};

		$result = $this->filter->filterContactsMenuData(['contacts' => [$entry], 'contactsAppEnabled' => true], '');

		$contact = $result['contacts'][0];
		$this->assertSame([], $contact['emailAddresses']);
		$this->assertSame(['https://cloud.test/u/alice', '#'], self::hyperlinks($contact));
		$this->assertTrue($result['contactsAppEnabled']);
	}

	public function testFilterContactsMenuDataReplacesMailTopAction(): void {
		$contact = self::contact('bob', 'Bob Becker', ['bob@example.com']);
		$contact['topAction'] = ['title' => 'bob@example.com', 'hyperlink' => 'mailto:bob@example.com'];
		$contact['actions'] = [['title' => 'Time', 'hyperlink' => '#']];

		$result = $this->filter->filterContact($contact, '');

		$this->assertSame('#', $result['topAction']['hyperlink']);
		$this->assertSame([], $result['actions']);
	}

	public function testFilterContactsMenuDataKeepsPersonalContacts(): void {
		$personal = self::contact('leon', 'Leon Green', ['leon@example.com']);
		$personal['isUser'] = false;

		$result = $this->filter->filterContactsMenuData(['contacts' => [$personal]], 'example.com');

		$this->assertSame([$personal], $result['contacts']);
	}

	public function testFilterContactsMenuDataDropsEmailOnlyMatches(): void {
		$data = ['contacts' => [
			self::contact('alice', 'Alice Admin', ['alice@example.com']),
			self::contact('bob', 'Bob Becker', ['bob@example.com']),
		]];

		$this->assertSame([], $this->filter->filterContactsMenuData($data, 'example.com')['contacts']);
		$this->assertSame(
			['bob'],
			array_column($this->filter->filterContactsMenuData($data, 'alice@')['contacts'], 'uid'),
		);
	}

	public function testFilterContactsMenuDataUsesEmailsFromTheCard(): void {
		// Address only known from the address book card, not from the account
		$data = ['contacts' => [self::contact('bob', 'Bob Becker', ['private@home.test'])]];

		$this->assertSame([], $this->filter->filterContactsMenuData($data, 'home.test')['contacts']);
	}

	private function userSharee(string $uid, string $label, string $unique): array {
		return [
			'label' => $label,
			'subline' => '',
			'icon' => 'icon-user',
			'value' => ['shareType' => IShare::TYPE_USER, 'shareWith' => $uid],
			'shareWithDisplayNameUnique' => $unique,
			'status' => [],
		];
	}

	private static function contact(string $uid, string $fullName, array $emails): array {
		return [
			'id' => $uid,
			'fullName' => $fullName,
			'topAction' => ['title' => 'View profile', 'hyperlink' => 'https://cloud.test/u/' . $uid],
			'actions' => [
				['title' => 'Time', 'hyperlink' => '#'],
				...array_map(fn (string $e) => ['title' => $e, 'hyperlink' => 'mailto:' . $e], $emails),
			],
			'emailAddresses' => $emails,
			'isUser' => true,
			'uid' => $uid,
		];
	}

	private static function hyperlinks(array $contact): array {
		return array_column(array_filter([$contact['topAction'], ...$contact['actions']]), 'hyperlink');
	}
}
