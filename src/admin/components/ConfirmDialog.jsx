/**
 * 確認ダイアログコンポーネント
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import { __ } from '@wordpress/i18n';
import { useRef } from '@wordpress/element';

import FormiiDialog from './ui/Dialog';

const VALID_VARIANTS = [ 'confirm', 'destructive', 'alert' ];

/**
 * variant を解決する。
 *
 * 未指定・不明な値のときは confirmStyle から後方互換で推測する
 * （confirmStyle="danger" は destructive 相当として扱う。それ以外は confirm）。
 *
 * @param {string} variant      指定された variant
 * @param {string} confirmStyle 確認ボタンのスタイル
 * @return {string} 'confirm' | 'destructive' | 'alert'
 */
function resolveVariant( variant, confirmStyle ) {
	if ( VALID_VARIANTS.includes( variant ) ) {
		return variant;
	}
	return confirmStyle === 'danger' ? 'destructive' : 'confirm';
}

/**
 * 確認ダイアログ
 *
 * FR-ACCESSIBILITY-006: 確認ダイアログが表示された際、フォーカスは確認ボタンまたはキャンセルボタンに自動的に移動し、
 * Escキーまたはオーバーレイクリックでキャンセルできなければならない
 *
 * FormiiDialog（ui/Dialog）の上に実装し、見た目・フォーカストラップ・Esc・
 * フォーカス復帰は FormiiDialog 側に一本化する。
 *
 * @param {Object}          props                プロパティ
 * @param {boolean}         props.isOpen         ダイアログが開いているか
 * @param {string}          props.title          ダイアログタイトル
 * @param {React.ReactNode} props.message        確認メッセージ
 * @param {Function}        props.onConfirm      確認ボタンクリック時のコールバック
 * @param {Function}        props.onCancel       キャンセルボタンクリック時のコールバック（閉じる操作全般にも使う）
 * @param {string}          [props.confirmText]  確認ボタンのテキスト（デフォルト: 削除）
 * @param {string}          [props.confirmStyle] 確認ボタンのスタイル（デフォルト: danger）
 * @param {string}          [props.variant]      'confirm' | 'destructive' | 'alert'（デフォルトは confirmStyle から推測）
 * @return {Element|null} 確認ダイアログコンポーネント
 */
const ConfirmDialog = ( {
	isOpen,
	title,
	message,
	onConfirm,
	onCancel,
	confirmText = __( 'Delete', 'formii' ),
	confirmStyle = 'danger',
	variant,
} ) => {
	const cancelButtonRef = useRef( null );
	const confirmButtonRef = useRef( null );

	const resolvedVariant = resolveVariant( variant, confirmStyle );
	const isAlert = resolvedVariant === 'alert';
	// destructive（破壊的操作）だけキャンセルへ初期フォーカスし、誤操作の「間」を作る。
	const initialFocusRef =
		resolvedVariant === 'destructive' ? cancelButtonRef : confirmButtonRef;

	const footer = (
		<>
			{ ! isAlert && (
				<button
					ref={ cancelButtonRef }
					type="button"
					className="formii-btn formii-btn--ghost"
					onClick={ onCancel }
				>
					{ __( 'Cancel', 'formii' ) }
				</button>
			) }
			<button
				ref={ confirmButtonRef }
				type="button"
				className={ `formii-btn formii-btn--${ confirmStyle }` }
				onClick={ onConfirm }
			>
				{ confirmText }
			</button>
		</>
	);

	return (
		<FormiiDialog
			open={ isOpen }
			onClose={ onCancel }
			title={ title }
			description={ message }
			footer={ footer }
			initialFocusRef={ initialFocusRef }
		/>
	);
};

export default ConfirmDialog;
