<?php
/**
 * Public functions that other plugins and themes can use.
 *
 * @package ScoutingOIDC
 * @since Unreleased
 */

use ScoutingOIDC\RolesAuthorization;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks whether an account is linked to SOL.
 *
 * Unlike the other functions, this one does not need the roles scope.
 *
 * @since Unreleased
 *
 * @param int|null $user_id Optional. WordPress user ID. Default current user.
 * @return bool Whether the user has signed in with SOL.
 */
function scouting_oidc_is_sol_user( ?int $user_id = null ): bool {
	return 'true' === get_user_meta( $user_id ?? get_current_user_id(), 'scouting_oidc_user', true );
}

/**
 * Gets a user's active SOL roles with their organisation, organisation unit and dates.
 *
 * @since Unreleased
 *
 * @param int|null $user_id Optional. WordPress user ID. Default current user.
 * @return array[]|WP_Error {
 *     Active role assignments, or an error when the SOL role data is not available.
 *
 *     @type array       $organisation      The `id`, `name` and direct `parents` of the organisation.
 *     @type array       $organisation_unit The `id`, `name`, `type`, `game_section_type`, `category` and `nature` of the organisation unit.
 *     @type array       $role              The `id`, `name`, `type`, `member_type` and `category` of the role.
 *     @type string      $start_date        Start date and time in UTC.
 *     @type string|null $end_date          End date and time in UTC, or null when there is no end date.
 * }
 */
function scouting_oidc_get_role_assignments( ?int $user_id = null ): array|WP_Error {
	return RolesAuthorization::scouting_oidc_roles_authorization_get_assignment_details( $user_id ?? get_current_user_id() );
}

/**
 * Gets the IDs of a user's active SOL roles.
 *
 * @since Unreleased
 *
 * @param int|null $user_id Optional. WordPress user ID. Default current user.
 * @return int[]|WP_Error SOL role IDs, or an error when the SOL role data is not available.
 */
function scouting_oidc_get_role_ids( ?int $user_id = null ): array|WP_Error {
	$assignments = RolesAuthorization::scouting_oidc_roles_authorization_get_public_assignments( $user_id );

	return is_wp_error( $assignments ) ? $assignments : array_values( array_unique( array_column( $assignments, 'role_id' ) ) );
}

/**
 * Checks whether a user has at least one of the given active SOL roles.
 *
 * @since Unreleased
 *
 * @param int|int[] $role_ids SOL role ID or IDs.
 * @param int|null  $user_id Optional. WordPress user ID. Default current user.
 * @return bool Whether the user has one of the roles. False when the SOL role data is not available.
 */
function scouting_oidc_user_has_role( int|array $role_ids, ?int $user_id = null ): bool {
	$user_role_ids = scouting_oidc_get_role_ids( $user_id );

	return ! is_wp_error( $user_role_ids ) && array() !== array_intersect( (array) $role_ids, $user_role_ids );
}

/**
 * Checks whether a user has an active SOL role in at least one of the given organisation units.
 *
 * @since Unreleased
 *
 * @param int|int[] $unit_ids SOL organisation unit ID or IDs.
 * @param int|null  $user_id Optional. WordPress user ID. Default current user.
 * @return bool Whether the user has a role in one of the units. False when the SOL role data is not available.
 */
function scouting_oidc_user_has_unit( int|array $unit_ids, ?int $user_id = null ): bool {
	$assignments = RolesAuthorization::scouting_oidc_roles_authorization_get_public_assignments( $user_id );

	return ! is_wp_error( $assignments ) && array() !== array_intersect( (array) $unit_ids, array_column( $assignments, 'organisation_unit_id' ) );
}

/**
 * Checks whether a user has an active SOL role in at least one of the given organisations.
 *
 * @since Unreleased
 *
 * @param string|string[] $organisation_ids Six-digit SOL organisation ID or IDs, including leading zeros.
 * @param int|null        $user_id Optional. WordPress user ID. Default current user.
 * @param bool            $include_parents Optional. Whether a parent organisation, such as the region, also matches. Default false.
 * @return bool Whether the user has a role in one of the organisations. False when the SOL role data is not available.
 */
function scouting_oidc_user_has_organisation( string|array $organisation_ids, ?int $user_id = null, bool $include_parents = false ): bool {
	$assignments = RolesAuthorization::scouting_oidc_roles_authorization_get_public_assignments( $user_id );
	if ( is_wp_error( $assignments ) ) {
		return false;
	}

	$user_organisation_ids = $include_parents ? array_merge( array(), ...array_column( $assignments, 'organisation_ids' ) ) : array_column( $assignments, 'organisation_id' );

	return array() !== array_intersect( (array) $organisation_ids, $user_organisation_ids );
}
