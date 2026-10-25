/**
 * フォームビルダー画面のエントリーポイント
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import { createRoot } from '@wordpress/element';
import FormBuilderPage from './pages/FormBuilderPage';
import FormEditorPage from './pages/FormEditorPage';

// URLパラメータを取得
const getUrlParam = ( name ) => {
	const urlParams = new URLSearchParams( window.location.search );
	return urlParams.get( name );
};

// DOM読み込み完了後にReactアプリをマウント
document.addEventListener( 'DOMContentLoaded', () => {
	const root = document.getElementById( 'formii-form-builder-root' );

	if ( root ) {
		const action = getUrlParam( 'action' );
		const formId = getUrlParam( 'form_id' );

		// アクションに応じてページを切り替え
		if ( action === 'edit' && formId ) {
			createRoot( root ).render(
				<FormEditorPage formId={ parseInt( formId, 10 ) } />
			);
		} else {
			createRoot( root ).render( <FormBuilderPage /> );
		}
	}
} );
