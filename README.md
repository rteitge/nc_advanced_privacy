# Advanced Privacy for Nextcloud

Adds privacy features to Nextcloud that limit which personal data of accounts is visible to other users.

All features are disabled by default and are enabled by admins in the administration settings.

## Features

### Hide email addresses

By default, Nextcloud shows the email addresses of other accounts in several places. Any user can also find accounts by searching for (parts of) their email address. For example, searching for `example.com` lists everyone with an address at that domain.

When this feature is enabled:

- **Sharing dialog**: Accounts are shown without their email address.
- **Autocompletion** (comments, mentions): Accounts are shown without their email address.
- **Contacts menu** (top right): The email address and the "send email" action are removed.
- **Search**: Accounts can no longer be found by their email address. A result is dropped if the search term only matches an email address of the account, not its user ID or display name. Additional email addresses of an account count as well.
- **Contact lookup**: Looking up an account by its email address returns *not found*.

Configuration:

- **Exempt groups**: Members of the selected groups still see email addresses, e.g. for helpdesk staff.
- **Personal contacts are not affected**: Entries in a user's own address book keep their email addresses, so sharing by email still works.

## Requirements

- Nextcloud 35
- PHP 8.3 – 8.5

## Installation

The app is not yet available in the Nextcloud app store. To install it from source:

```bash
cd /path/to/nextcloud/apps   # or another configured apps directory, e.g. custom_apps
git clone https://github.com/rteitge/nc_advanced_privacy.git
cd nc_advanced_privacy
npm ci && npm run build
cd ../..
php occ app:enable nc_advanced_privacy
```

The built JavaScript (`js/`) is not part of the repository, so the `npm run build` step is required.

## Configuration

Go to **Administration settings → Sharing → Advanced Privacy**:

1. Enable **Hide email addresses in search**.
2. Optionally select **groups that can still see email addresses**.

Changes are saved automatically.

Alternatively, use `occ`:

```bash
php occ config:app:set nc_advanced_privacy hide_emails --value=true --type=boolean
php occ config:app:set nc_advanced_privacy exempt_groups --value='["helpdesk"]' --type=array
```

## How it works

The app registers a global [middleware](https://docs.nextcloud.com/server/latest/developer_manual/basics/middlewares.html). It filters the responses of these endpoints before they are sent to the client:

| Endpoint | Controller |
|---|---|
| `/ocs/v2.php/apps/files_sharing/api/v1/sharees` and `sharees_recommended` | `OCA\Files_Sharing\Controller\ShareesAPIController` |
| `/ocs/v2.php/core/autocomplete/get` | `OC\Core\Controller\AutoCompleteController` |
| `/index.php/contactsmenu/contacts` and `findOne` | `OC\Core\Controller\ContactsMenuController` |

Nextcloud core is not modified.

### Limitations

- The middleware relies on Nextcloud internals: the controller classes above and the internal OCS response class. They can change between Nextcloud versions, so each new major version must be tested. The app is currently marked as compatible with Nextcloud 35 only.
- Filtering happens after core applied its result limit, so a result page can contain fewer entries than requested.
- Not covered yet:
  - the system address book via CardDAV
  - unified search
  - the profile page (governed by the account's own visibility settings)
  - search in other apps such as Talk

## Development

The steps below assume a Nextcloud development instance with this app in an apps directory, for example a [DDEV](https://ddev.com) setup that mounts the repository as `apps-extra/nc_advanced_privacy`.

```bash
# PHP dependencies (dev tools)
composer install

# Frontend
npm ci
npm run build     # production build
npm run watch     # rebuild on change
```

### Checks and tests

```bash
composer lint              # PHP syntax
composer cs:check          # coding standard (cs:fix to apply)
composer psalm             # static analysis
composer test:unit         # PHPUnit, no running Nextcloud needed
composer test:integration  # Behat, against a real Nextcloud instance
```

**Unit tests** (`tests/Unit/`) mock the Nextcloud API. Nextcloud internals used by the middleware are provided as stubs in `tests/stubs/`.

**Integration tests** (`tests/integration/`) follow the setup of [nextcloud/tables](https://github.com/nextcloud/tables/tree/main/tests/integration):

- **Requirements**: the app must live inside a Nextcloud installation (e.g. `<nextcloud>/apps-extra/nc_advanced_privacy`), and an admin account `admin`/`admin` must exist.
- **What `run.sh` does**:
  - starts a PHP built-in server on `localhost:8080`; set `TEST_SERVER_URL` to use an already running server instead
  - creates its own `nap-*` test users and groups and deletes them after each scenario
  - restores the app configuration when it finishes
- **Running a single feature**:

```bash
tests/integration/run.sh features/sharees.feature
```

### Translations

Translations live in `l10n/`; currently German (`de`, `de_DE`) and British English (`en_GB`) are available. The app summary and description are translated in `appinfo/info.xml` via `lang` attributes.

## License

[AGPL-3.0-or-later](https://www.gnu.org/licenses/agpl-3.0.html)
