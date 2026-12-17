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
**Tested up to:** 7.1 \
**Stable tag:** 2.7.1 \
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
    The `Address`, `Phone number` scope is optional. \
    Currently the `Parents/guardians` scope is not supported.
6. Select the organizations that can log in. \
    If your organization has sub-organizations, you can also select `Allow suborganizations.`
7. Select to use the PKCE (code challenge).
8. Press `Add Website`.
9. Find the website you just created and click on ⓘ.
10. Copy the Client ID, Client secret, and the scopes to your website.
11. Fill in the OpenID Connect Settings with the copied data. Make sure the required scopes are present:
    * `openid` (Required)
    * `membership` (Required)
    * `profile` (Required)
    * `email` (Required)
    * `address` (Optional)
    * `phone` (Optional)
    * `roles` (Optional)
12. Fill in the General Settings.
13. Press `Save Settings`.
14. Log out and try to log in with the Scouts Login button.

Every scope requested in WordPress must also be enabled for this website under **Managed websites** at **login.scouting.nl**. If SOL 3 rejects a scope, enable it for that connection or remove it from WordPress if it is optional and unused. Keep `openid`, `membership`, `profile`, and `email` enabled in both places. Site Health and provider discovery cannot verify the permissions granted to your individual connection.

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

Profile data and enabled SOL roles are refreshed during SOL sign-in, not on return visits. A matching login deny rule ends existing WordPress sessions and removes plugin-managed roles, preserving manual roles and the account. The plugin does not independently detect SOL revocations. See the [wiki](https://github.com/scouting-nl/scouting-openid-connect/wiki/Account-Management-and-Authorization#offboarding-and-access-removal) for access limitations and [data-lifecycle details](https://github.com/scouting-nl/scouting-openid-connect/wiki/Users-and-Data-Lifecycle).

### Developer role assignments login hook

The `scouting_oidc_wp_login_role_assignments` action runs after the
authentication cookie is created and before post-login redirects. The
existing `scouting_oidc_wp_login` action remains unchanged with its original
two arguments and ordering, so existing integrations do not need changes:

```php
add_action(
	'scouting_oidc_wp_login_role_assignments',
	static function ( string $user_login, WP_User $user, array $login_role_assignments ): void {
		if ( ! $login_role_assignments['available'] ) {
			return;
		}

		foreach ( $login_role_assignments['role_assignments'] as $role_assignment ) {
			$organisation      = $role_assignment['organisation'];
			$organisation_unit = $role_assignment['organisation_unit'];
			$role              = $role_assignment['role'];
		}
	},
	10,
	3
);
```

For example, the callback can receive this shape (done using wp_json_encode) :

```json

Save New Duplicate & Edit Raw Text
{
    "user_login": "1234567",
    "available": true,
    "role_assignments": [
        {
            "organisation": {
                "id": "001038",
                "name": "St. George",
                "parents_known": true,
                "parents": [
                    {
                        "id": "001037",
                        "name": "Scouting Regio Drenthe"
                    }
                ]
            },
            "organisation_unit": {
                "id": 41807,
                "name": "Draeckenstam",
                "type": "Game Section",
                "game_section_type": "Roverscouts",
                "category": "Land",
                "nature": "Gemengd"
            },
            "role": {
                "id": 138887,
                "name": "Lid",
                "type": "Participant",
                "member_type": "Jeugdlid",
                "category": null
            },
            "start_date": "2024-02-02 23:00:00.000000",
            "end_date": null
        },
        {
            "organisation": {
                "id": "001304",
                "name": "Noordelijk PinksterKamp",
                "parents_known": true,
                "parents": [
                    {
                        "id": "351904",
                        "name": "Interregionale activiteiten"
                    }
                ]
            },
            "organisation_unit": {
                "id": 51555,
                "name": "Materiaal",
                "type": "Committee",
                "game_section_type": null,
                "category": null,
                "nature": "Gemengd"
            },
            "role": {
                "id": 399845,
                "name": "Vrijwilliger",
                "type": "Function",
                "member_type": "Kaderlid",
                "category": "Vrijwilliger"
            },
            "start_date": "2026-05-14 22:00:00.000000",
            "end_date": null
        }
    ]
}
```
`available` is `false` when the `roles` scope or role claims were
unavailable; this must not be interpreted as proof that the user has no role
assignments.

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
