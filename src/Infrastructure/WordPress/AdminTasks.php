<?php
/**
 * Administration that only a person does in Kwazi itself (wp.org review 2026-10-25: no remote
 * administration). For each task the manual steps, so an AI agent or an API client can tell the
 * user where to do it (kwazi/explain-admin-task, and the 403 of a refused API call).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Infrastructure\WordPress\Admin\AdminApp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manual steps per administrative task.
 */
final class AdminTasks {

	/**
	 * Task keys, as ForbiddenException::unless_in_person() names them.
	 */
	public const KEYS = array( 'invite_staff', 'staff_role', 'staff_name', 'remove_staff', 'role_rights', 'api_access', 'apps', 'portal', 'privacy', 'ip_header', 'telemetry', 'support', 'feedback', 'api_key' );

	/**
	 * One task: what it is, why it is done in person, the steps and where.
	 *
	 * @param string $task Task key.
	 * @return array{task: string, title: string, why: string, steps: string[], url: string}|null
	 */
	public static function explain( string $task ): ?array {
		$why   = __( 'This changes who can do what on the website, so a person does it in Kwazi itself; an app or AI assistant cannot do it for you.', 'kwazi' );
		$tasks = array(
			'invite_staff'         => array(
				__( 'Invite a team member', 'kwazi' ),
				array(
					__( 'Open Kwazi → Services & team, tab Team.', 'kwazi' ),
					__( 'Choose “Invite team member”, fill in name and email address and choose a role.', 'kwazi' ),
					__( 'Kwazi emails the invitation; pending invitations can be revoked on the same tab.', 'kwazi' ),
				),
				'services/team',
			),
			'staff_role'           => array(
				__( 'Change the role of a team member', 'kwazi' ),
				array(
					__( 'Open Kwazi → Services & team, tab Team, and choose the team member.', 'kwazi' ),
					__( 'In the card “Role”, choose Website admin, Kwazi admin or Team member.', 'kwazi' ),
				),
				'services/team',
			),
			'staff_name'           => array(
				__( 'Change the name of a team member, also your own', 'kwazi' ),
				array( __( 'Open Kwazi → Services & team → Team, choose the person (or yourself) and change the name.', 'kwazi' ) ),
				'services/team',
			),
			'remove_staff'         => array(
				__( 'Remove a team member', 'kwazi' ),
				array(
					__( 'Open Kwazi → Services & team, tab Team, and choose the team member.', 'kwazi' ),
					__( 'Choose “Remove from team” and who takes over their appointments.', 'kwazi' ),
				),
				'services/team',
			),
			'role_rights'          => array(
				__( 'Change what a role may do', 'kwazi' ),
				array( __( 'Open Kwazi → Settings → Roles, choose the role and tick or untick its rights.', 'kwazi' ) ),
				'settings/roles',
			),
			'api_access'           => array(
				__( 'Choose who may use the API', 'kwazi' ),
				array( __( 'Open Kwazi → Integrations → API & keys and choose the roles under “Who can make API keys”.', 'kwazi' ) ),
				'integrations/api',
			),
			'apps'                 => array(
				__( 'Turn an app on or off', 'kwazi' ),
				array( __( 'Open Kwazi → Apps and use the switch of the app (Forms, Booking or an add-on).', 'kwazi' ) ),
				'apps',
			),
			'portal'               => array(
				__( 'Change the team portal', 'kwazi' ),
				array( __( 'Open Kwazi → Settings → Portal: its address, two-factor login, keeping the team out of wp-admin, sign-out after inactivity, logo and the booking page.', 'kwazi' ) ),
				'settings/portal',
			),
			'privacy'              => array(
				__( 'Change what happens to the data when Kwazi is deleted', 'kwazi' ),
				array( __( 'Open Kwazi → Settings → Privacy & data and choose under “When you delete the Kwazi plugin”.', 'kwazi' ) ),
				'settings/privacy',
			),
			'ip_header'            => array(
				__( 'Change how Kwazi reads visitor addresses behind a proxy', 'kwazi' ),
				array( __( 'Open Kwazi → Settings → General, “Visitor IP addresses (advanced)”, and choose the header. Only change it when your host or CDN tells you to.', 'kwazi' ) ),
				'settings/general',
			),
			'telemetry'            => array(
				__( 'Choose what you share with Kwazi', 'kwazi' ),
				array( __( 'Open Kwazi → Settings → Privacy & data, section “Share with Kwazi”, and tick or untick what you want to share.', 'kwazi' ) ),
				'settings/privacy',
			),
			'support'              => array(
				__( 'Ask the Kwazi team a question', 'kwazi' ),
				array( __( 'Open Kwazi → Help & support and choose “Ask Kwazi support”.', 'kwazi' ) ),
				'support',
			),
			'feedback'             => array(
				__( 'Tell Kwazi why you deactivate it', 'kwazi' ),
				array( __( 'On the Plugins screen of WordPress, choose “Deactivate” under Kwazi; Kwazi asks why, and you choose whether to send it.', 'kwazi' ) ),
				'',
			),
			'api_key'              => array(
				__( 'Make an API key (to connect Zapier, Make or an AI assistant)', 'kwazi' ),
				array(
					__( 'Open Kwazi → Integrations → API & keys and choose “+ New API key”.', 'kwazi' ),
					__( 'Give it the name of the app, for example Zapier, and copy the key right away: you see it only once.', 'kwazi' ),
					__( 'In the other app, connect with the address of your website and that key. A key only opens Kwazi, never the rest of your website, and you can revoke it on the same screen.', 'kwazi' ),
				),
				'integrations/api',
			),
		);
		if ( ! isset( $tasks[ $task ] ) ) {
			return null;
		}
		[ $title, $steps, $route ] = $tasks[ $task ];
		return array(
			'task'  => $task,
			'title' => $title,
			'why'   => $why,
			'steps' => $steps,
			'url'   => self::url( $route ),
		);
	}

	/**
	 * Where a task is done.
	 *
	 * @param string $route Kwazi screen, "" for the Plugins screen.
	 */
	private static function url( string $route ): string {
		if ( '' === $route ) {
			return admin_url( 'plugins.php' );
		}
		return admin_url( 'admin.php?page=' . AdminApp::SLUG . '#/' . $route );
	}
}
