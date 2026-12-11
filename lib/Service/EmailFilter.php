<?php

declare(strict_types=1);

namespace OCA\NcAdvancedPrivacy\Service;

use OCP\Accounts\IAccountManager;
use OCP\IUserManager;
use OCP\Share\IShare;

/**
 * Removes email addresses of Nextcloud accounts from search results and drops
 * results that only matched because of an account's email address.
 *
 * Entries of personal address books (non-account contacts) are left untouched.
 */
class EmailFilter {
	/** @var array<string, list<string>> */
	private array $emailCache = [];

	public function __construct(
		private IUserManager $userManager,
		private IAccountManager $accountManager,
	) {
	}

	/**
	 * Sharee search (files_sharing) and recommendations.
	 */
	public function filterShareeData(array $data, string $search): array {
		if (isset($data['users']) && is_array($data['users'])) {
			$data['users'] = $this->filterShareeUsers($data['users'], $search);
		}
		if (isset($data['exact']['users']) && is_array($data['exact']['users'])) {
			$data['exact']['users'] = $this->filterShareeUsers($data['exact']['users'], $search);
		}
		return $data;
	}

	/**
	 * Core autocompletion (comments, mentions, ...): a flat list of results.
	 */
	public function filterAutoCompleteData(array $data, string $search): array {
		$out = [];
		foreach ($data as $result) {
			if (!is_array($result) || ($result['source'] ?? null) !== 'users' || !is_string($result['id'] ?? null)) {
				$out[] = $result;
				continue;
			}

			$uid = $result['id'];
			$emails = $this->getEmailsOfUser($uid);
			$displayName = $this->userManager->getDisplayName($uid) ?? $uid;
			if ($this->matchesOnlyByEmail($search, $uid, $displayName, $emails)) {
				continue;
			}

			$out[] = $this->sanitizeResult($result, $uid, $displayName, $emails);
		}
		return $out;
	}

	/**
	 * Contacts menu: ['contacts' => Entry[]|array[], ...]
	 */
	public function filterContactsMenuData(array $data, string $filter): array {
		if (!isset($data['contacts']) || !is_array($data['contacts'])) {
			return $data;
		}

		$out = [];
		foreach ($data['contacts'] as $contact) {
			$serialized = $contact instanceof \JsonSerializable ? $contact->jsonSerialize() : $contact;
			if (!is_array($serialized)) {
				$out[] = $contact;
				continue;
			}

			$filtered = $this->filterContact($serialized, $filter);
			if ($filtered !== null) {
				$out[] = $filtered;
			}
		}
		$data['contacts'] = $out;
		return $data;
	}

	/**
	 * @return array|null the sanitized contact, or null if it must be dropped
	 */
	public function filterContact(array $contact, string $filter): ?array {
		if (empty($contact['isUser']) || !is_string($contact['uid'] ?? null)) {
			// Not a Nextcloud account (personal contact) – leave as is
			return $contact;
		}

		$uid = $contact['uid'];
		$emails = $this->getEmailsOfUser($uid);
		foreach ($contact['emailAddresses'] ?? [] as $address) {
			if (is_string($address)) {
				$emails[] = mb_strtolower($address);
			}
		}
		$emails = array_values(array_unique($emails));

		if ($this->matchesOnlyByEmail($filter, $uid, (string)($contact['fullName'] ?? ''), $emails)) {
			return null;
		}

		$contact['emailAddresses'] = [];

		$actions = array_values(array_filter(
			is_array($contact['actions'] ?? null) ? $contact['actions'] : [],
			fn ($action) => !$this->isMailAction($action),
		));
		if (isset($contact['topAction']) && $this->isMailAction($contact['topAction'])) {
			$contact['topAction'] = array_shift($actions);
		}
		$contact['actions'] = $actions;

		return $contact;
	}

	/**
	 * @return list<string> all (lowercased) email addresses of an account
	 */
	public function getEmailsOfUser(string $uid): array {
		if (isset($this->emailCache[$uid])) {
			return $this->emailCache[$uid];
		}

		$emails = [];
		$user = $this->userManager->get($uid);
		if ($user !== null) {
			$emails[] = $user->getSystemEMailAddress();
			$emails[] = $user->getPrimaryEMailAddress();
			$emails[] = $user->getEMailAddress();

			$account = $this->accountManager->getAccount($user);
			foreach ($account->getPropertyCollection(IAccountManager::COLLECTION_EMAIL)->getProperties() as $property) {
				$emails[] = $property->getValue();
			}
		}

		$emails = array_values(array_unique(array_map(
			'mb_strtolower',
			array_filter($emails, fn ($e) => is_string($e) && $e !== ''),
		)));

		return $this->emailCache[$uid] = $emails;
	}

	/**
	 * True if the search term is contained in one of the email addresses but
	 * neither in the user id nor in the display name.
	 *
	 * @param list<string> $emails lowercased
	 */
	public function matchesOnlyByEmail(string $search, string $uid, string $displayName, array $emails): bool {
		$term = mb_strtolower(trim($search));
		if ($term === '') {
			return false;
		}

		if (str_contains(mb_strtolower($uid), $term) || str_contains(mb_strtolower($displayName), $term)) {
			return false;
		}

		foreach ($emails as $email) {
			if (str_contains($email, $term)) {
				return true;
			}
		}
		return false;
	}

	private function filterShareeUsers(array $results, string $search): array {
		$out = [];
		foreach ($results as $result) {
			$uid = $result['value']['shareWith'] ?? null;
			$shareType = $result['value']['shareType'] ?? null;
			if (!is_array($result) || !is_string($uid) || (int)$shareType !== IShare::TYPE_USER) {
				$out[] = $result;
				continue;
			}

			$emails = $this->getEmailsOfUser($uid);
			$displayName = is_string($result['name'] ?? null)
				? $result['name']
				: ($this->userManager->getDisplayName($uid) ?? $uid);

			if ($this->matchesOnlyByEmail($search, $uid, $displayName, $emails)) {
				continue;
			}

			$out[] = $this->sanitizeResult($result, $uid, $displayName, $emails);
		}
		return $out;
	}

	/**
	 * @param list<string> $emails lowercased
	 */
	private function sanitizeResult(array $result, string $uid, string $displayName, array $emails): array {
		if (is_string($result['label'] ?? null)) {
			$label = $this->stripEmails($result['label'], $emails);
			$result['label'] = $label !== '' ? $label : $displayName;
		}

		if (is_string($result['shareWithDisplayNameUnique'] ?? null)
			&& in_array(mb_strtolower($result['shareWithDisplayNameUnique']), $emails, true)) {
			// Same fallback core uses for accounts without an email address
			$result['shareWithDisplayNameUnique'] = $uid;
		}

		return $result;
	}

	/**
	 * @param list<string> $emails lowercased
	 */
	private function stripEmails(string $text, array $emails): string {
		foreach ($emails as $email) {
			$text = str_ireplace(' (' . $email . ')', '', $text);
			$text = str_ireplace($email, '', $text);
		}
		return trim($text);
	}

	private function isMailAction(mixed $action): bool {
		return is_array($action)
			&& is_string($action['hyperlink'] ?? null)
			&& str_starts_with(strtolower($action['hyperlink']), 'mailto:');
	}
}
