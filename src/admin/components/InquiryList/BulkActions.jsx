/**
 * BulkActions — スティッキー一括操作バー
 *
 * 無料コアが持つのは「n 件選択中」の表示と、差し込まれた操作を並べる器だけ。
 * 一括削除・CSV 書き出し・未読/既読や対応ステータスの一括変更は、Formii Pro が
 * registerInquiryBulkAction で差し込む（一覧ページは1件以上あるときだけこのバーを出す）。
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import { useSyncExternalStore, Fragment } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	subscribeInquiryListExtensions,
	getInquiryListExtensionsVersion,
	getInquiryBulkActions,
} from '../../data/inquiryListExtensions';

/**
 * @param {Object}   root0
 * @param {string[]} root0.selectedIds        選択中の問い合わせ ID
 * @param {Object}   [root0.queryParams]      一覧に今かかっている絞り込み（CSV 書き出し等が使う）
 * @param {Function} [root0.onClearSelection] 選択をすべて外す
 * @param {Object}   [root0.extensionProps]   差し込み部品へ渡す共通 props
 * @return {Element} 一括操作バー
 */
const BulkActions = ( {
	selectedIds = [],
	queryParams = {},
	onClearSelection,
	extensionProps = {},
} ) => {
	useSyncExternalStore(
		subscribeInquiryListExtensions,
		getInquiryListExtensionsVersion
	);
	const bulkActions = getInquiryBulkActions();

	const hasSelection = selectedIds.length > 0;

	return (
		<div
			className={ `formii-bulk-bar${
				hasSelection ? ' formii-bulk-bar--visible' : ''
			}` }
			aria-live="polite"
			aria-label={ __( 'Bulk actions', 'formii' ) }
		>
			{ /* 選択件数 */ }
			<div className="formii-bulk-bar__count">
				<i className="fa-solid fa-check-square" aria-hidden="true" />
				{ sprintf(
					/* translators: %d = number of selected items */
					__( '%d selected', 'formii' ),
					selectedIds.length
				) }
			</div>

			{ /* Formii Pro などが差し込む一括操作 */ }
			{ bulkActions.map( ( action ) => (
				<Fragment key={ action.key }>
					<span
						className="formii-bulk-bar__divider"
						aria-hidden="true"
					/>
					<div
						className="formii-bulk-bar__group"
						role="group"
						aria-label={ action.label }
					>
						<action.Component
							{ ...extensionProps }
							selectedIds={ selectedIds }
							queryParams={ queryParams }
							disabled={ ! hasSelection }
							clearSelection={ onClearSelection }
						/>
					</div>
				</Fragment>
			) ) }
		</div>
	);
};

export default BulkActions;
