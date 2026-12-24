=== Scouting OpenID Connect ===
Contributors: jobvk
Tags: scouting, scouting nederland, sol, openid connect, oidc
Requires at least: 6.9.5
Tested up to: 7.2
Stable tag: 2.7.2
Requires PHP: 8.2
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

WordPress plugin for logging in with Scouting Nederland OpenID Connect Server.

== Description ==

A WordPress plugin for logging in with Scouting Nederland OpenID Connect Server.

This plugin allows users to authenticate and login to their WordPress websites using their Scouting Nederland OpenID Connect credentials.
It provides a secure and convenient way for Scouting Nederland members to access their WordPress sites without the need for separate login credentials.
With this plugin, users can seamlessly integrate their Scouting Nederland accounts with their WordPress websites, enhancing the user experience and simplifying the login process.

Do not report security vulnerabilities in a public issue or support topic. Follow the [security policy](https://github.com/Scouting-nl/scouting-openid-connect/security/policy) to submit a private report.

== Documentation ==

Detailed administrator, deployment, privacy, data-lifecycle, troubleshooting, and developer documentation is available in the project [wiki](https://github.com/scouting-nl/scouting-openid-connect/wiki).

== Installation ==

Make sure you have the role `webmaster` in [SOL 3 (mijn.scouting.nl)](https://mijn.scouting.nl).

1. Go to [https://login.scouting.nl](https://login.scouting.nl), click on `Managed websites` and click on `Add OpenID Connect connection`.
2. Add the name of your group/website.
3. Add the Redirect URI, for example: https://example.com/.
4. Add the Post Logout Redirect URI, for example: https://example.com/.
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
    - `openid` (Required)
    - `membership` (Required)
    - `profile` (Required)
    - `email` (Required)
    - `address` (Optional)
    - `phone` (Optional)
    - `roles` (Optional)
13. Fill in the General Settings.
14. Press `Save Settings`.
15. Log out and try to log in with the Scouts Login button.

Every scope requested in WordPress must also be enabled for this website under Managed websites at login.scouting.nl. If SOL 3 rejects a scope, enable it for that connection or remove it from WordPress if it is optional and unused. Keep openid, membership, profile, and email enabled in both places. Site Health and provider discovery cannot verify the permissions granted to your individual connection.

For a website you connected earlier, edit the connection at login.scouting.nl and select `Refresh Token` there. Users then sign out and back in once to start using them. No extra scope is needed.

To use SOL roles, enable the roles scope for your website at [Managed websites at login.scouting.nl](https://login.scouting.nl/managed-websites) as well as in the plugin. See the [plugin documentation](https://github.com/scouting-nl/scouting-openid-connect/wiki/) for setup guidance.

== Site Health ==

Go to Tools > Site Health in WordPress to inspect the plugin's configuration and operational status.

The Status tab checks:

* Client ID and Client Secret configuration.
* HTTPS and PHP runtime requirements.
* Required scopes and optional scopes used by enabled profile fields.
* Provider discovery, issuer, required OpenID Connect capabilities, endpoints, and signing keys.
* The configured post-login redirect.
* The logging database table and schema.
* The daily log cleanup schedule and retention period.

When cleanup is overdue, Site Health identifies whether automatic WP-Cron spawning is disabled and offers administrators a Run log cleanup now action. A manual run removes expired logs, records the successful run time, and recreates the daily schedule. The underlying WordPress cron or loopback problem must still be corrected for future automatic cleanup.

The Info tab contains a Scouting OpenID Connect section that can be copied into a support report. It includes useful configuration, cache, user count, WooCommerce, logging, and cron details. Client secrets, user claims, log messages, and other personal data are never included.

== Profile and access synchronization ==

SOL sign-in creates a remembered WordPress session (14 days by default). If SOL issues a refresh token, the first normal visit after 24 hours refreshes profile data and enabled SOL roles. A successful refresh renews the WordPress session, but not beyond 30 days from the last interactive SOL sign-in. If the website allows a longer sign-in, that duration is kept. The 30-day limit is local to this plugin; SOL can reject the token earlier. Expired WordPress sessions cannot be restored by a refresh token. Sign out and back in once to enable renewal for a session created before this change.

Temporary failures do not extend the existing session; refresh is retried on a visit after an hour. This includes missing or invalid SOL role data; the roles from the last successful synchronization then stay in place. If SOL rejects the refresh token, automatic renewal stops. A matching deny rule on sign-in or refresh ends existing WordPress sessions and removes plugin-managed roles, preserving manual roles and the account. There is no background polling. See the [wiki](https://github.com/scouting-nl/scouting-openid-connect/wiki/Account-Management-and-Authorization#offboarding-and-access-removal) for access limitations and [data-lifecycle details](https://github.com/scouting-nl/scouting-openid-connect/wiki/Users-and-Data-Lifecycle).

== Frequently Asked Questions ==

= Do i need to be part of Scouting Nederland to use this? =

Yes, the OpenID Connect server is used to identify people and only allows access when they are members of the appropriate organization within Scouting Nederland.
To set up the system at Scouting Nederland, you need webmaster privileges for your scouting group.

= Are there settings for this plugin? =

Yes, there is a settings page where you can set up a redirect after login, configure the name the user gets in their profile, and enforce that.

= Can roles also be imported into WordPress from SOL? =

Yes, roles can be imported into WordPress from SOL using the plugin's role mapping feature.

= Can my parents or guardian also sign in? =

Currently not, but this is planned for a future update of this plugin.

== Screenshots ==

1. Login Page
2. Settings Page
3. Shortcode Page
4. Support Page

== Changelog ==

= 2.7.2 =
* Added support for SOL refresh tokens. The first visit after 24 hours refreshes profile data and SOL roles and renews the WordPress login, up to 30 days after the last SOL sign-in. Select `Refresh Token` for your connection at login.scouting.nl, then sign out and back in once.
* Added the `Refresh Token` option to the setup guide and matched the other option names to login.scouting.nl.
* Logging out now also ends the SOL session when the sign-in was more than an hour ago.
* Added functions for other plugins to read and check a user's active SOL roles: `scouting_oidc_get_role_assignments()`, `scouting_oidc_get_role_ids()`, `scouting_oidc_user_has_role()`, `scouting_oidc_user_has_unit()` and `scouting_oidc_user_has_organisation()`.
* Added the `scouting_oidc_is_sol_user()` function to check whether an account is linked to SOL.
* Added the `scouting_oidc_roles_synchronized` action, which passes the user's current SOL roles, organisation units and organisations at every sign-in and session refresh.
* Fixed the login and logout redirects, which ended the request too early. The `scouting_oidc_wp_login` action and the `wp_login` and `wp_logout` actions of other plugins now run before the redirect.
* Tested up to: `7.2`.

= 2.7.1 =
* When a completed SOL login is denied by a role-mapping rule, existing WordPress sessions are ended and plugin-managed roles are removed. Manual roles and the account are preserved.
* Improved guidance for rejected OpenID Connect scopes, with direct links to the SOL website-scope settings and plugin documentation.
* Improved profile synchronization controls and notices, including clearer gender selection and limiting SOL profile fields to SOL-linked accounts.
* Improved SOL Role Explorer navigation and filtering, with more organization and unit details.

= 2.7.0 =
* Added SOL role mapping with searchable organisation, unit, and role selectors, allow and deny rules, rule duplication and reordering, accessible dialogs, a read-only user tester, and contextual help. Unmatched users use the WordPress default role.
* Added the SOL Role Explorer to browse synchronized organisations, units, roles, and user assignments.
* Added WooCommerce SOL Access with organisation and role allow/deny rules, optional descendant and same-assignment matching, and optional SOL sign-in requirements per product or globally under WooCommerce Products settings. Deny rules take precedence; restrictions apply to purchase availability, add-to-cart, and existing carts after logout.

= 2.6.2 =
* Preserved historical log entries when WordPress users are deleted.
* Added audit logging for SOL user deletions, including the initiating user or system process.
* Limited log user ID profile links to WordPress users that still exist.

= 2.6.1 =
* Fixed OIDC session creation before WordPress login form output.
* Improved authentication redirect validation to require HTTPS URLs.

= 2.6.0 =
* Refactored the plugin's PHP and JavaScript codebase for improved readability and consistency.
* Standardized source file names and the internal plugin structure.
* Tested up to: `7.1`.

= 2.5.0 =
* Added a `subject` property to the User class to store the OpenID Connect subject, enforced that it must be present.
* Fetch user claims from the discovered OpenID Connect UserInfo endpoint instead of the ID token.
* Add a `View in SOL` action to Scouting OpenID Connect users in the WordPress Users table.
* Add a Site Health check to verify the OpenID Connect provider's health and configuration.
* Fix cron job scheduling for clearing old logs to ensure it runs as expected.
* Added Code of Conduct, Contributing and Security policy to the plugin distribution.time.
* Tested up to: `7.0`.

= 2.4.1 =
* Fixed some spelling mistakes.

= 2.4.0 =
* Added logout support and dedicated handling for the OpenID Connect logout flow.
* Redefined the nonce-based login flow to harden authentication callbacks.
* Added logging pages and utilities to inspect plugin activity and support troubleshooting.
* Added redirect_back to current page for both shortcodes.

= 2.3.0 =
* Added a settings option to define how duplicated emails should be handled: plus addressing or return an error.
* When sending an email via WordPress, the plus addressing is removed so the user does not see it.
* Fixed fallback conditions for phone and address fields in WooCommerce.
* Added a custom hook for new user registration: `scouting_oidc_user_register`.

= 2.2.0 =
* Add support for `phone` and `address` scopes to store phone number and address data in user profiles.
* Require PKCE (Proof Key for Code Exchange) to be configured in OIDC.
* Update default scopes to include `address` and `phone` in addition to existing scopes.
* Add WooCommerce integration to automatically sync user data (name, phone, address) to WooCommerce billing and shipping fields.
* Hide phone and address fields from user profile when WooCommerce is active to prevent duplication.
* Improve user profile field rendering with `readonly` instead of `disabled` for better accessibility.

= 2.1.0 =
* Tested up to: `6.9`
* Add logout redirect host allowlist handling in `scouting_oidc_auth_logout_redirect()` to permit external logout URLs.
* Clear user cache after username updates (`clean_user_cache`) to avoid stale user data.
* Trigger core `wp_login` and plugin-specific `scouting_oidc_wp_login` actions when programmatically logging in.

= 2.0.1 =
* Make upgrading from `1.2.0` to `2.0.0` backwards compatible.

= 2.0.0 =
* Use version `2.0.1` instead for backward compatibility with version `1.2.0`.
* `membership` scope is now required to obtain the SOL Member ID.
* `infix` is removed from user this was conflicting with WooCommerce, the infix is now added before the last name.
* Removed the `prefix` field from the general settings.
* Removed the SOL ID field profile this is now the UserName of the WordPress User.
* Improved error messages and redirects for missing or invalid user data or OIDC scopes.
* Updated setup and support documentation to reflect the new identification model.

= 1.2.0 =
* Add custom redirect option for successful login.

= 1.1.0 =
* Add option to redirect only SOL users.

= 1.0.2 =
* Tested plugin up to WordPress 6.7.2 => 6.8.0

= 1.0.1 =
* Fixed hook wp_login
* Tested plugin up to WordPress 6.7.1 => 6.7.2

= 1.0.0 =
* Initial release

== Upgrade Notice ==

= 2.0.0 =
⚠️ `Breaking Changes`

This release introduces a major change in how WordPress users are identified.
The WordPress `UserName` now uses the `SOL ID` instead of the `SOL UserName`.

Use version `2.0.1` for backward compatibility with version `1.2.0`.

= 1.0.0 =
* Initial release
