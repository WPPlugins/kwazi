/**
 * Data the whole app needs: the team (user names) and a one-time message after navigation.
 */
import {
	createContext,
	useContext,
	useEffect,
	useState,
} from '@wordpress/element';

export const AppContext = createContext( {
	team: [],
	teamNames: {},
	flash: null,
	setFlash: () => {},
} );

export const useApp = () => useContext( AppContext );

/**
 * The message left by the previous screen (e.g. "Contact saved"), shown once.
 *
 * @return {Array} [ message, setMessage ].
 */
export function useFlash() {
	const { flash, setFlash } = useApp();
	const [ message, setMessage ] = useState( flash );
	// eslint-disable-next-line react-hooks/exhaustive-deps
	useEffect( () => setFlash( null ), [] );
	return [ message, setMessage ];
}
