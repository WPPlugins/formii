/**
 * 問い合わせ一覧画面のエントリーポイント
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import { createRoot } from '@wordpress/element';
// Formii Pro が React のマウント前に部品を登録できるよう、差し込み口を先に用意する。
import './data/inquiryListExtensions';
import InquiryListPage from './pages/InquiryListPage';

// DOM読み込み完了後にReactアプリをマウント
document.addEventListener( 'DOMContentLoaded', () => {
	const root = document.getElementById( 'formii-inquiry-list-root' );

	if ( root ) {
		createRoot( root ).render( <InquiryListPage /> );
	}
} );
