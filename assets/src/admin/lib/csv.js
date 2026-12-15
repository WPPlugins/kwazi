/**
 * Reading CSV files in the browser before upload.
 */

export const MAX_BYTES = 5 * 1024 * 1024;

/**
 * File bytes to text. Excel on Windows still saves "CSV" as Windows-1252, so bytes that are
 * not valid UTF-8 are read as Windows-1252 instead of turning accents into "�".
 *
 * @param {ArrayBuffer} buffer File contents.
 * @return {string} Text.
 */
export function decodeCsv( buffer ) {
	try {
		return new TextDecoder( 'utf-8', { fatal: true } ).decode( buffer );
	} catch {
		return new TextDecoder( 'windows-1252' ).decode( buffer );
	}
}
