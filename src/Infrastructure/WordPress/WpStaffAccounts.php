<?php
/**
 * Staff accounts as WordPress users (V7). Kwazi never sees a password: WordPress mails the new
 * user a link to choose one.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Booking\StaffAccounts;
use Kwazi\Infrastructure\WordPress\Portal\Portal;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress implementation of the StaffAccounts port.
 */
final class WpStaffAccounts implements StaffAccounts {

	private const INVITED = 'kwazi_invited';

	private const ROLE = 'kwazi_staff';

	/**
	 * The first login ends "invitation pending"; a deleted user takes their Kwazi traces along.
	 */
	public static function register(): void {
		add_action(
			'wp_login',
			static function ( string $login, \WP_User $user ): void {
				delete_user_meta( $user->ID, self::INVITED );
			},
			10,
			2
		);
		add_action( 'deleted_user', array( self::class, 'deleted' ), 10, 2 );
	}

	/**
	 * A deleted user leaves no services, hours or absences, and owns nothing: a later user with the
	 * same id inherits none of it (security pass 2026-10-16). Their contacts and organizations go to
	 * whoever WordPress attributes the content to, and so do their appointments; without such a user the
	 * appointments keep the id for their history.
	 * ponytail: on multisite only this site's tables; remove_user_from_blog when multisite matters.
	 *
	 * @param int      $user_id  Deleted user.
	 * @param int|null $reassign User who gets their content, or null.
	 */
	public static function deleted( int $user_id, $reassign = null ): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables; there is no WordPress API or object cache for them.
		$p = $wpdb->prefix . 'kwazi_';
		foreach ( array( 'staff_services', 'availability', 'availability_exceptions' ) as $table ) {
			$wpdb->delete( $p . $table, array( 'user_id' => $user_id ), array( '%d' ) );
		}
		$owner = is_numeric( $reassign ) && (int) $reassign > 0 ? (int) $reassign : null;
		foreach ( array( 'contacts', 'organizations' ) as $table ) {
			$wpdb->update( $p . $table, array( 'owner_user_id' => $owner ), array( 'owner_user_id' => $user_id ) );
		}
		if ( null !== $owner ) {
			// Their appointments too, so a later user with the same id never sees them (review of the fixes).
			$wpdb->update( $p . 'appointments', array( 'staff_user_id' => $owner ), array( 'staff_user_id' => $user_id ) );
		}
		// phpcs:enable
	}

	/**
	 * The user with this email address, or null.
	 *
	 * @param string $email Email address.
	 */
	public function by_email( string $email ): ?int {
		$user = get_user_by( 'email', $email );
		return false === $user ? null : (int) $user->ID;
	}

	/**
	 * Creates a staff user with a random password nobody knows and sends the Kwazi invitation to choose one.
	 * ponytail: on multisite the user is created for the network and this site only through the role; check when multisite matters.
	 *
	 * @param string   $name       Display name.
	 * @param string   $email      Email address.
	 * @param int|null $invited_by User who invites, or null.
	 *
	 * @throws \RuntimeException When WordPress refuses the user.
	 */
	public function create( string $name, string $email, ?int $invited_by = null ): int {
		$base  = sanitize_user( (string) strstr( $email, '@', true ), true );
		$base  = '' === $base ? 'staff' : $base;
		$login = $base;
		$i     = 1;
		while ( username_exists( $login ) ) {
			$login = $base . ( ++$i );
		}
		$parts = explode( ' ', $name, 2 );
		$id    = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 32, true, true ),
				'display_name' => $name,
				'first_name'   => $parts[0],
				'last_name'    => $parts[1] ?? '',
				'role'         => self::ROLE,
			)
		);
		if ( is_wp_error( $id ) ) {
			throw new \RuntimeException( 'Could not create the user.' );
		}
		update_user_meta( $id, self::INVITED, 1 );
		return (int) $id;
	}

	/**
	 * The invitation in the Kwazi layout, instead of WordPress' "Login Details": a link to choose a
	 * password, then where to sign in. The reset key is only in the link, never stored or logged.
	 *
	 * @param int      $user_id    New user.
	 * @param int|null $invited_by User who invites, or null.
	 * @return bool Whether the mail left.
	 */
	public function invite_account( int $user_id, ?int $invited_by ): bool {
		$user = get_userdata( $user_id );
		$key  = false === $user ? false : get_password_reset_key( $user );
		if ( false === $user || is_wp_error( $key ) ) {
			return false;
		}
		$business = Plugin::services()->booking_setup()->business()['name'];
		$inviter  = null === $invited_by ? false : get_userdata( $invited_by );
		$hours    = max( 1, (int) round( (int) apply_filters( 'password_reset_expiration', DAY_IN_SECONDS ) / HOUR_IN_SECONDS ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress' own filter.
		$first    = '' !== $user->first_name ? $user->first_name : $user->display_name;

		return MailLayout::send(
			$user->user_email,
			/* translators: %s: business name */
			sprintf( __( '%s added you to the team', 'kwazi' ), $business ),
			array(
				/* translators: %s: first name */
				sprintf( __( 'Hello %s,', 'kwazi' ), $first ),
				false === $inviter
					/* translators: %s: business name */
					? sprintf( __( 'You were added to the team of %s in Kwazi. Choose a password to get started.', 'kwazi' ), $business )
					/* translators: 1: name of who invites, 2: business name */
					: sprintf( __( '%1$s added you to the team of %2$s in Kwazi. Choose a password to get started.', 'kwazi' ), Team::is_login( $inviter ) ? $business : $inviter->display_name, $business ),
				array(
					'button' => __( 'Choose your password', 'kwazi' ),
					'url'    => network_site_url( 'wp-login.php?action=rp&key=' . $key . '&login=' . rawurlencode( $user->user_login ), 'login' ),
				),
				/* translators: %d: number of hours */
				array( 'small' => sprintf( _n( 'This link works for %d hour.', 'This link works for %d hours.', $hours, 'kwazi' ), $hours ) ),
				/* translators: 1: address of the portal, 2: username */
				sprintf( __( "Then sign in at:\n%1\$s\n\nYour username: %2\$s", 'kwazi' ), Portal::url(), $user->user_login ),
			)
		);
	}

	/**
	 * Adds the staff role; other roles stay.
	 *
	 * @param int $user_id User id.
	 */
	public function add_staff_role( int $user_id ): void {
		( new \WP_User( $user_id ) )->add_role( self::ROLE );
	}

	/**
	 * The create_users capability.
	 *
	 * @param int $actor_id User id of the actor.
	 */
	public function may_create( int $actor_id ): bool {
		return user_can( $actor_id, 'create_users' );
	}

	/**
	 * The promote_user meta capability for that user, as on the Users screen.
	 *
	 * @param int $actor_id User id of the actor.
	 * @param int $user_id  User to change.
	 */
	public function may_promote( int $actor_id, int $user_id ): bool {
		return user_can( $actor_id, 'promote_user', $user_id );
	}

	/**
	 * Invited and not logged in yet.
	 *
	 * @param int $user_id User id.
	 */
	public function invited( int $user_id ): bool {
		return (bool) get_user_meta( $user_id, self::INVITED, true );
	}

	/**
	 * The edit_user meta capability for that user, as on the Users screen.
	 *
	 * @param int $actor_id User id of the actor.
	 * @param int $user_id  User to change.
	 */
	public function may_rename( int $actor_id, int $user_id ): bool {
		return user_can( $actor_id, 'edit_user', $user_id );
	}

	/**
	 * Sets the display name.
	 *
	 * @param int    $user_id User id.
	 * @param string $name    New name.
	 *
	 * @throws \RuntimeException When WordPress refuses it.
	 */
	public function rename( int $user_id, string $name ): void {
		if ( is_wp_error(
			wp_update_user(
				array(
					'ID'           => $user_id,
					'display_name' => $name,
				)
			)
		) ) {
			throw new \RuntimeException( 'Could not rename the user.' );
		}
	}

	/**
	 * Display name equal to the login name.
	 *
	 * @param int $user_id User id.
	 */
	public function name_is_login( int $user_id ): bool {
		$user = get_userdata( $user_id );
		return false !== $user && Team::is_login( $user );
	}

	/**
	 * The three roles, highest first.
	 */
	private const ACCESS = array(
		'site_admin'  => 'administrator',
		'kwazi_admin' => Install\Capabilities::MANAGER_ROLE,
		'staff'       => self::ROLE,
	);

	/**
	 * Which of the three roles the user has.
	 *
	 * @param int $user_id User id.
	 */
	public function access( int $user_id ): ?string {
		$user = get_userdata( $user_id );
		if ( false === $user ) {
			return null;
		}
		foreach ( self::ACCESS as $access => $role ) {
			if ( in_array( $role, (array) $user->roles, true ) ) {
				return $access;
			}
		}
		return null;
	}

	/**
	 * One of the three roles in place of the other two.
	 *
	 * @param int    $user_id User id.
	 * @param string $access  site_admin, kwazi_admin or staff.
	 */
	public function set_access( int $user_id, string $access ): void {
		$user = new \WP_User( $user_id );
		$user->add_role( self::ACCESS[ $access ] );
		foreach ( self::ACCESS as $other => $role ) {
			if ( $other !== $access ) {
				$user->remove_role( $role );
			}
		}
	}

	/**
	 * Website admins of this site.
	 */
	public function site_admins(): int {
		return count(
			get_users(
				array(
					'role'   => 'administrator',
					'fields' => 'ID',
				)
			)
		);
	}

	/**
	 * Only with WordPress' delete_user for this account, as on the Users screen (wp.org review
	 * 2026-12-01), and only an account without content of its own and no role outside Kwazi's three.
	 *
	 * @param int $user_id  User id.
	 * @param int $actor_id Who removes them.
	 */
	public function deletable( int $user_id, int $actor_id ): bool {
		$user = get_userdata( $user_id );
		if ( false === $user || array() !== array_diff( (array) $user->roles, array_values( self::ACCESS ) ) ) {
			return false;
		}
		if ( ! user_can( $actor_id, 'delete_user', $user_id ) ) {
			return false;
		}
		// Every post type, drafts and private ones too: nothing of theirs may disappear.
		return 0 === (int) count_user_posts( $user_id, get_post_types(), false ) && array() === get_posts(
			array(
				'author'      => $user_id,
				'post_type'   => 'any',
				'post_status' => 'any',
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
	}

	/**
	 * Deletes the account (WordPress hands everything to the successor through deleted()), or takes
	 * the Kwazi role away and hands over the same way.
	 *
	 * @param int  $user_id   User.
	 * @param int  $successor Who takes over.
	 * @param bool $delete    Delete the account.
	 *
	 * @throws \RuntimeException When WordPress refuses.
	 */
	public function remove( int $user_id, int $successor, bool $delete ): void {
		if ( $delete ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			if ( ! wp_delete_user( $user_id, $successor ) ) {
				throw new \RuntimeException( 'Could not delete the user.' );
			}
			return;
		}
		self::deleted( $user_id, $successor );
		$user = new \WP_User( $user_id );
		foreach ( self::ACCESS as $access => $role ) {
			if ( 'site_admin' !== $access ) {
				$user->remove_role( $role );
			}
		}
	}

	/**
	 * An account for an accepted invitation, with its role and no mail.
	 *
	 * @param string $name   Display name.
	 * @param string $email  Email address.
	 * @param string $access Role.
	 *
	 * @throws \RuntimeException When WordPress refuses the user.
	 */
	public function create_accepted( string $name, string $email, string $access ): int {
		// Never an administrator from the public invitation page (ScheduleService::accept_invitation()).
		if ( 'site_admin' === $access ) {
			throw new \RuntimeException( 'site_admin' );
		}
		$base  = sanitize_user( (string) strstr( $email, '@', true ), true );
		$base  = '' === $base ? 'staff' : $base;
		$login = $base;
		$i     = 1;
		while ( username_exists( $login ) ) {
			$login = $base . ( ++$i );
		}
		$parts = explode( ' ', $name, 2 );
		$id    = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 32, true, true ),
				'display_name' => $name,
				'first_name'   => $parts[0],
				'last_name'    => $parts[1] ?? '',
				'role'         => self::ACCESS[ $access ],
			)
		);
		if ( is_wp_error( $id ) ) {
			throw new \RuntimeException( 'Could not create the user.' );
		}
		return (int) $id;
	}

	/**
	 * WordPress' own "choose a password" link.
	 *
	 * @param int $user_id User id.
	 */
	public function password_url( int $user_id ): string {
		$user = new \WP_User( $user_id );
		$key  = get_password_reset_key( $user );
		return is_wp_error( $key ) ? wp_lostpassword_url() : network_site_url( 'wp-login.php?action=rp&key=' . $key . '&login=' . rawurlencode( $user->user_login ), 'login' );
	}

	/**
	 * The invitation mail in the Kwazi layout.
	 *
	 * @param string $email      Address.
	 * @param string $name       Name of the person.
	 * @param int    $invited_by Who invited.
	 * @param string $key        Single-use key.
	 * @return bool Whether the mail left.
	 */
	public function send_invitation( string $email, string $name, int $invited_by, string $key ): bool {
		$business = Plugin::services()->booking_setup()->business()['name'];
		$inviter  = get_userdata( $invited_by );
		return MailLayout::send(
			$email,
			/* translators: %s: business name */
			sprintf( __( '%s invited you to the team', 'kwazi' ), $business ),
			array(
				/* translators: %s: first name */
				sprintf( __( 'Hello %s,', 'kwazi' ), strtok( $name, ' ' ) ),
				false === $inviter
					/* translators: %s: business name */
					? sprintf( __( 'You are invited to the team of %s in Kwazi.', 'kwazi' ), $business )
					/* translators: 1: name of who invites, 2: business name */
					: sprintf( __( '%1$s invited you to the team of %2$s in Kwazi.', 'kwazi' ), Team::is_login( $inviter ) ? $business : $inviter->display_name, $business ),
				array(
					'button' => __( 'Accept invitation', 'kwazi' ),
					'url'    => InvitationPage::url( $key ),
				),
				/* translators: %d: number of days */
				array( 'small' => sprintf( _n( 'This invitation works for %d day. Already have an account on this website? Sign in with it when asked.', 'This invitation works for %d days. Already have an account on this website? Sign in with it when asked.', \Kwazi\Domain\Booking\Invitation::DAYS, 'kwazi' ), \Kwazi\Domain\Booking\Invitation::DAYS ) ),
			)
		);
	}
}
