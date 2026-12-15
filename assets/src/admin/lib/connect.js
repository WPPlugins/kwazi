/**
 * Connect an AI assistant with one prompt (docs/specs/ai-koppelen.md): per program the text to paste,
 * with the Kwazi MCP server address and a Kwazi API key made just for it (docs/specs/kwazi-api-sleutels.md).
 * The key works for Kwazi only. Nothing here is stored.
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * The programs, in the order of the tabs.
 */
export const CLIENTS = [
	{ id: 'claude-code', label: 'Claude Code' },
	{ id: 'claude-desktop', label: 'Claude Desktop' },
	{ id: 'codex', label: 'Codex' },
	{ id: 'cursor', label: 'Cursor' },
	{ id: 'other', label: __( 'Other', 'kwazi' ) },
];

/**
 * The Authorization header for a Kwazi API key.
 *
 * @param {string} key API key (kwz_…).
 * @return {string} Header value.
 */
export function bearer( key ) {
	return 'Bearer ' + key.trim();
}

/**
 * Name of the server in the assistant: one per site.
 *
 * @param {string} site Address of the site.
 * @return {string} Name, e.g. kwazi-kwazi-eu.
 */
export function serverName( site ) {
	const host = new URL( site ).hostname.toLowerCase();
	return (
		'kwazi-' + host.replace( /[^a-z0-9]+/g, '-' ).replace( /^-|-$/g, '' )
	);
}

/**
 * The text to paste for a program.
 *
 * @param {string} client     Program id (CLIENTS).
 * @param {Object} setup      What the site gave.
 * @param {string} setup.url  Kwazi MCP server address.
 * @param {string} setup.site Address of the site.
 * @param {string} setup.key  Kwazi API key.
 * @return {string} Text.
 */
export function connectText( client, { url, site, key } ) {
	const name = serverName( site );
	const header = bearer( key );
	// The bridge for programs that start a local command (they need Node.js). The header goes
	// through an environment variable, without a space after the colon: args with spaces break on Windows.
	const bridge = {
		command: 'npx',
		args: [
			'-y',
			'mcp-remote@latest',
			url,
			'--header',
			'Authorization:${KWAZI_AUTH}',
		],
		env: { KWAZI_AUTH: header },
	};
	const json = ( server ) =>
		JSON.stringify( { mcpServers: { [ name ]: server } }, null, 2 );

	const lines = ( ...parts ) => parts.join( '\n' );

	if ( 'claude-code' === client ) {
		return lines(
			sprintf(
				/* translators: %s: site address */
				__(
					'Add the MCP server of my Kwazi CRM on %s to Claude Code, so you can work in it for me. Run this command:',
					'kwazi'
				),
				site
			),
			'',
			// Quoted: without pretty permalinks the address holds a "?" that a shell would expand.
			`claude mcp add --transport http --scope user ${ name } "${ url }" --header "Authorization: ${ header }"`,
			'',
			__(
				'Then run `claude mcp list` to check that it is connected, and tell me if I need to restart Claude Code.',
				'kwazi'
			)
		);
	}
	if ( 'claude-desktop' === client ) {
		return lines(
			sprintf(
				/* translators: %s: site address */
				__(
					'Kwazi CRM on %s in Claude Desktop (needs Node.js on this computer):',
					'kwazi'
				),
				site
			),
			'',
			__(
				'1. In Claude Desktop, open Settings → Developer → Edit Config.',
				'kwazi'
			),
			__(
				'2. Add this to claude_desktop_config.json (keep servers you already have inside “mcpServers”):',
				'kwazi'
			),
			'',
			json( bridge ),
			'',
			__( '3. Save the file and restart Claude Desktop.', 'kwazi' )
		);
	}
	if ( 'codex' === client ) {
		return lines(
			sprintf(
				/* translators: %s: site address */
				__(
					'Add the MCP server of my Kwazi CRM on %s to Codex, so you can work in it for me. Add this to ~/.codex/config.toml (it needs Node.js):',
					'kwazi'
				),
				site
			),
			'',
			`[mcp_servers.${ name }]`,
			'command = "npx"',
			`args = ${ JSON.stringify( bridge.args ) }`,
			'',
			`[mcp_servers.${ name }.env]`,
			...Object.entries( bridge.env ).map(
				( [ variable, value ] ) =>
					`${ variable } = ${ JSON.stringify( value ) }`
			),
			'',
			__( 'Then tell me to restart Codex.', 'kwazi' )
		);
	}
	if ( 'cursor' === client ) {
		return lines(
			sprintf(
				/* translators: %s: site address */
				__(
					'Add the MCP server of my Kwazi CRM on %s to Cursor, so you can work in it for me. Add this server to ~/.cursor/mcp.json (keep servers that are already there):',
					'kwazi'
				),
				site
			),
			'',
			json( { url, headers: { Authorization: header } } ),
			'',
			__(
				'Then tell me to check that it is on under Cursor Settings → MCP.',
				'kwazi'
			)
		);
	}
	return lines(
		/* translators: %s: server address */
		sprintf( __( 'Kwazi MCP server (HTTP): %s', 'kwazi' ), url ),
		/* translators: %s: API key */
		sprintf( __( 'Kwazi API key: %s', 'kwazi' ), key.trim() ),
		'',
		sprintf(
			/* translators: %s: header value */
			__( 'Send it as a header: Authorization: %s', 'kwazi' ),
			header
		)
	);
}
