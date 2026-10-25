/**
 * 設定画面のエントリーポイント
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import { createRoot } from '@wordpress/element';
import SettingsPage from './pages/SettingsPage';

// DOM読み込み完了後にReactアプリをマウント
document.addEventListener( 'DOMContentLoaded', () => {
	const root = document.getElementById( 'formii-settings-root' );

	if ( root ) {
		createRoot( root ).render( <SettingsPage /> );
	}
} );
