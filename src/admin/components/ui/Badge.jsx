/**
 * FormiiBadge — 未読・既読の表示（詳細モーダルで使う）
 *
 * 無料版の問い合わせの状態は「未読 / 既読」の2つだけ。status が unread 以外
 * （Formii Pro の移行前に残った in_progress などを含む）はすべて既読として扱う。
 * 対応ステータス（未対応・対応中・完了・スパム・カスタム）の表示は Formii Pro が受け持つ。
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import { __ } from '@wordpress/i18n';

/**
 * status の値を未読/既読に丸める。
 *
 * @param {string} status 問い合わせの status
 * @return {'unread'|'read'} 未読なら unread、それ以外は read
 */
export const normalizeReadStatus = ( status ) =>
	status === 'unread' ? 'unread' : 'read';

const READ_STATUS_LABELS = {
	unread: __( 'Unread', 'formii' ),
	read: __( 'Read', 'formii' ),
};

/**
 * 読み取り専用のバッジ（未読/既読）
 *
 * @param {Object} props             プロパティ
 * @param {string} props.status      問い合わせの status
 * @param {string} [props.className] 追加の class
 * @return {Element} バッジ
 */
export function FormiiBadge( { status, className = '' } ) {
	const value = normalizeReadStatus( status );
	return (
		<span
			className={ `formii-badge formii-badge--${ value } ${ className }`.trim() }
		>
			{ READ_STATUS_LABELS[ value ] }
		</span>
	);
}
