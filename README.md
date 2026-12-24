# Scouting Nederland Wordpress SOL Login

[![Wordpress-Supported](https://img.shields.io/wordpress/v/scouting-openid-connect.svg)](https://wordpress.org/plugins/scouting-openid-connect/)
[![Wordpress-Version](https://img.shields.io/wordpress/plugin/v/scouting-openid-connect.svg)](https://wordpress.org/plugins/scouting-openid-connect/)
[![Wordpress-Downloads](https://img.shields.io/wordpress/plugin/dt/scouting-openid-connect.svg)](https://wordpress.org/plugins/scouting-openid-connect/)
[![Wordpress-Active-Installs](https://img.shields.io/wordpress/plugin/installs/scouting-openid-connect.svg)](https://wordpress.org/plugins/scouting-openid-connect/)
[![License](https://img.shields.io/github/license/scouting-nl/scouting-openid-connect)](https://github.com/scouting-nl/scouting-openid-connect/blob/main/LICENSE)

[![CI](https://github.com/scouting-nl/scouting-openid-connect/actions/workflows/build-test.yml/badge.svg)](https://github.com/scouting-nl/scouting-openid-connect/actions/workflows/build-test.yml)
[![CodeQL](https://github.com/scouting-nl/scouting-openid-connect/actions/workflows/github-code-scanning/codeql/badge.svg)](https://github.com/scouting-nl/scouting-openid-connect/actions/workflows/github-code-scanning/codeql)

**Contributors:** [jobvk](https://github.com/jobvk) \
**Requires at least:** 6.9.5 \
**Tested up to:** 7.2 \
**Stable tag:** 2.7.2 \
**Tags:** scouting, scouting nederland, sol, openid connect, oidc \
**License:** GPLv3 \
**License URI:** <https://www.gnu.org/licenses/gpl-3.0.html>

Connect your Wordpress website to the Scouting Nederland OpenID Connect server.

## Index

* [Description](#description)
* [Documentation](#documentation)
* [Screenshots](#screenshots)
* [Installation](#installation)
* [Configuration](#configuration)
* [Shortcodes](#shortcodes)
* [Site Health](#site-health)
* [Frequently-Asked-Questions](#frequently-asked-questions)
* [Security](#security)
* [Translations](#translations)

## Description

This plugin allows users to authenticate and login to their WordPress websites using their Scouting Nederland OpenID Connect credentials.

It provides a secure and convenient way for Scouting Nederland members to access their WordPress sites without the need for separate login credentials.

With this plugin, users can seamlessly integrate their Scouting Nederland accounts with their WordPress websites, enhancing the user experience and simplifying the login process.

Bugs and feature requests can go to [GitHub](https://github.com/Scouting-nl/scouting-openid-connect/issues) or [WordPress](https://wordpress.org/support/plugin/scouting-openid-connect).

Do not report security vulnerabilities publicly. Follow the [security policy](.github/SECURITY.md) to submit a private report.

## Documentation

Detailed administrator, deployment, privacy, data-lifecycle, troubleshooting,
and developer documentation is available in the
[Scouting OpenID Connect Wiki](https://github.com/scouting-nl/scouting-openid-connect/wiki).

## Screenshots

### 1. wp-login.php with scouting-login

![wp-login.php with scouting-login](assets/screenshot-1.png)

### 2. Settings page

![settings page](assets/screenshot-2.png)

### 3. Shortcode page

![support page](assets/screenshot-3.png)

### 4. Support page

![support page](assets/screenshot-4.png)

## Installation

1. Log in to your WordPress admin dashboard.
2. Navigate to Plugins > Add New.
3. In the search bar, type the name of the plugin you want to install.
4. Find the plugin in the search results and click Install Now.
5. After the plugin is installed, click Activate.

## Configuration

Make sure you have the role `webmaster` in [SOL 3 (mijn.scouting.nl)](https://mijn.scouting.nl).

1. Go to [login.scouting.nl](https://login.scouting.nl), click on `Managed websites` and click on `Add OpenID Connect connection`.
2. Add the name of your group/website.
3. Add the Redirect URI, for example: <https://example.com/>.
4. Add the Post Logout Redirect URI, for example: <https://example.com/>.
5. Select the scopes you want to use. The `Email`, `Personal` and `Membership` scopes are required; \
    The `Address`, `Phone number`, and `Roles and memberships` scopes are optional. \
    Currently the `Parents/guardians` scope is not supported.
6. Select the organizations that can log in. \
    If your organization has sub-organizations, you can also select `Allow suborganizations.`
7. Select `Use of PKCE (code challenge) is required`.
8. Select `Refresh Token`. \
    Optional: without refresh tokens, profile data and SOL roles are only updated when a user signs in.
9. Press `Add OpenID Connect connection`.
10. Find the website you just created and click on ⓘ.
11. Copy the Client ID, Client secret, and the scopes to your website.
12. Fill in the OpenID Connect Settings with the copied data. Make sure the required scopes are present:
    * `openid` (Required)
    * `membership` (Required)
    * `profile` (Required)
    * `email` (Required)
    * `address` (Optional)
    * `phone` (Optional)
    * `roles` (Optional)
13. Fill in the General Settings.
14. Press `Save Settings`.
15. Log out and try to log in with the Scouts Login button.

Every scope requested in WordPress must also be enabled for this website under **Managed websites** at **login.scouting.nl**. If SOL 3 rejects a scope, enable it for that connection or remove it from WordPress if it is optional and unused. Keep `openid`, `membership`, `profile`, and `email` enabled in both places. Site Health and provider discovery cannot verify the permissions granted to your individual connection.

For a website you connected earlier, edit the connection at login.scouting.nl and select `Refresh Token` there. Users then sign out and back in once to start using them. No extra scope is needed.

To use SOL roles, enable the `roles` scope for your website at [Managed websites at login.scouting.nl](https://login.scouting.nl/managed-websites) as well as in the plugin. See the [plugin documentation](https://github.com/scouting-nl/scouting-openid-connect/wiki/) for setup guidance.

## Shortcodes

### Link

This shortcode will create a login url

`[scouting_oidc_link]`

### button

This shortcode will create a login button

`[scouting_oidc_button]`

## Site Health

Go to **Tools > Site Health** in WordPress to inspect the plugin's configuration and operational status.

The Status tab checks:

* Client ID and Client Secret configuration.
* HTTPS and PHP runtime requirements.
* Required scopes and optional scopes used by enabled profile fields.
* Provider discovery, issuer, required OpenID Connect capabilities, endpoints, and signing keys.
* The configured post-login redirect.
* The logging database table and schema.
* The daily log cleanup schedule and retention period.

The Info tab contains a **Scouting OpenID Connect** section that can be copied into a support report. It includes useful configuration, cache, user count, WooCommerce, logging, and cron details. Client secrets, user claims, log messages, and other personal data are never included.

## Profile and access synchronization

SOL sign-in creates a remembered WordPress session (14 days by default). If SOL issues a refresh token, the first normal visit after 24 hours refreshes profile data and enabled SOL roles. A successful refresh renews the WordPress session, but not beyond 30 days from the last interactive SOL sign-in. If the website allows a longer sign-in, that duration is kept. The 30-day limit is local to this plugin; SOL can reject the token earlier. Expired WordPress sessions cannot be restored by a refresh token. Sign out and back in once to enable renewal for a session created before this change.

Temporary failures do not extend the existing session; refresh is retried on a visit after an hour. This includes missing or invalid SOL role data; the roles from the last successful synchronization then stay in place. If SOL rejects the refresh token, automatic renewal stops. A matching deny rule on sign-in or refresh ends existing WordPress sessions and removes plugin-managed roles, preserving manual roles and the account. There is no background polling. See the [wiki](https://github.com/scouting-nl/scouting-openid-connect/wiki/Account-Management-and-Authorization#offboarding-and-access-removal) for access limitations and [data-lifecycle details](https://github.com/scouting-nl/scouting-openid-connect/wiki/Users-and-Data-Lifecycle).

## Use SOL roles in another plugin

The role functions and the action need the `roles` scope. They only use the role data that SOL sent at the last sign-in or session refresh.

### Check roles, units and organisations

Call these functions from the `init` action or later. Without a user ID they check the current user, and only active roles count.

| Function | Result |
| --- | --- |
| `scouting_oidc_is_sol_user( $user_id )` | Whether the account is linked to SOL. This also works without the `roles` scope |
| `scouting_oidc_get_role_assignments( $user_id )` | The roles of the user with their organisation, organisation unit and dates, or a `WP_Error` when there is no SOL role data for the user |
| `scouting_oidc_get_role_ids( $user_id )` | The SOL role IDs of the user, or a `WP_Error` when there is no SOL role data for the user |
| `scouting_oidc_user_has_role( $role_ids, $user_id )` | Whether the user has one of the roles |
| `scouting_oidc_user_has_unit( $unit_ids, $user_id )` | Whether the user has a role in one of the organisation units |
| `scouting_oidc_user_has_organisation( $organisation_ids, $user_id, $include_parents )` | Whether the user has a role in one of the organisations. Set `$include_parents` to `true` to also match parent organisations, such as the region |

The checks accept one ID or an array of IDs. They return `false` when there is no SOL role data for the user. Organisation IDs are text with six digits, such as `'001234'`.

`scouting_oidc_get_role_assignments()` returns a list with the same fields as `role_assignments` in the example below, without `parents_known`.

```php
if ( function_exists( 'scouting_oidc_user_has_unit' ) && scouting_oidc_user_has_unit( 12345 ) ) {
	// The current user has a role in this unit.
}
```

### Respond to updated roles

The `scouting_oidc_roles_synchronized` action runs at every SOL sign-in and every session refresh, also when the roles are the same as before:

```php
add_action(
	'scouting_oidc_roles_synchronized',
	static function ( string $user_login, WP_User $user, array $role_assignments, string $context ): void {
		if ( ! $role_assignments['available'] ) {
			return;
		}

		foreach ( $role_assignments['role_assignments'] as $role_assignment ) {
			$organisation      = $role_assignment['organisation'];
			$organisation_unit = $role_assignment['organisation_unit'];
			$role              = $role_assignment['role'];
		}
	},
	10,
	4
);
```

* `$context` is `login` or `refresh`.
* `available` is `false` when SOL did not send role data at sign-in. This does not mean that the user has no roles.
* The action also runs when a role-mapping rule denies access.
* At sign-in the user is not logged in yet. Use `$user`, not the current user.

The third parameter has this shape. The dates are in UTC, so this role starts on 1 January 2026 in the Netherlands:

```json
{
    "available": true,
    "role_assignments": [
        {
            "organisation": {
                "id": "001234",
                "name": "Example Group",
                "parents_known": true,
                "parents": [
                    {
                        "id": "005678",
                        "name": "Example Region"
                    }
                ]
            },
            "organisation_unit": {
                "id": 12345,
                "name": "Example Unit",
                "type": "Game Section",
                "game_section_type": "Roverscouts",
                "category": "Land",
                "nature": "Gemengd"
            },
            "role": {
                "id": 67890,
                "name": "Lid",
                "type": "Participant",
                "member_type": "Jeugdlid",
                "category": null
            },
            "start_date": "2025-12-31 23:00:00.000000",
            "end_date": null
        }
    ]
}
```

## Frequently Asked Questions

### Do I need to be part of Scouting Nederland to use this?

Yes, the OpenID Connect server is used to identify people and only allows access when they are members of the appropriate organization within Scouting Nederland. To set up the system at Scouting Nederland, you need webmaster privileges for your scouting group.

### Are there settings for this plugin?

Yes, there is a settings page where you can set up a redirect after login, configure the name the user gets in their profile, and enforce that.

### Can roles also be imported into WordPress from SOL?

Yes, roles can be imported into WordPress from SOL using the plugin's role mapping feature.

### Can my parents or guardian also sign in?

Currently not, but this is planned for a future update of this plugin.

## Security

Report suspected vulnerabilities privately through the repository's [security policy](.github/SECURITY.md). Do not include vulnerability details, secrets, tokens, or personal data in public issues or support topics.

## Translations

* Dutch
* English
