/**
 * フィールド編集プレースホルダーコンポーネント
 *
 * フィールドが選択されていない初期状態で表示される
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.0.0
 */

import { __ } from '@wordpress/i18n';

const TIPS = [
	{
		icon: 'fa-solid fa-plus',
		text: () => __( 'Add fields from the left palette', 'formii' ),
	},
	{
		icon: 'fa-solid fa-pencil',
		text: () => __( 'Click a field to open its settings', 'formii' ),
	},
	{
		icon: 'fa-solid fa-grip-vertical',
		text: () => __( 'Drag handles to reorder', 'formii' ),
	},
];

/**
 * フィールド編集プレースホルダーコンポーネント
 *
 * @return {Element} プレースホルダーコンポーネント
 */
const FieldEditorPlaceholder = () => {
	return (
		<div
			className="formii-field-editor-placeholder"
			role="status"
			aria-live="polite"
			aria-label={ __( 'No field selected', 'formii' ) }
		>
			{ /* サイドバーヘッダー — FieldEditorSidebar と同じデザイントークンを使用 */ }
			<div className="formii-sidebar__header">
				<div>
					<h3 className="formii-sidebar__title">
						{ __( 'Field Settings', 'formii' ) }
					</h3>
					<p className="formii-field-editor-placeholder__subtitle">
						{ __( 'Select a field to configure', 'formii' ) }
					</p>
				</div>
			</div>

			{ /* ボディ */ }
			<div className="formii-field-editor-placeholder__body">
				{ /* アイコン */ }
				<div
					className="formii-field-editor-placeholder__icon-wrap"
					aria-hidden="true"
				>
					<i className="fa-solid fa-sliders" />
				</div>

				<h4 className="formii-field-editor-placeholder__heading">
					{ __( 'No field selected', 'formii' ) }
				</h4>
				<p className="formii-field-editor-placeholder__desc">
					{ __(
						'Click a field placed on the form canvas to configure its settings.',
						'formii'
					) }
				</p>

				{ /* クイックヒント */ }
				<ul
					className="formii-field-editor-placeholder__tips"
					aria-label={ __( 'Tips', 'formii' ) }
				>
					{ TIPS.map( ( tip, idx ) => (
						<li
							key={ idx }
							className="formii-field-editor-placeholder__tip"
						>
							<span
								className="formii-field-editor-placeholder__tip-icon"
								aria-hidden="true"
							>
								<i className={ tip.icon } />
							</span>
							<span>{ tip.text() }</span>
						</li>
					) ) }
				</ul>
			</div>
		</div>
	);
};

export default FieldEditorPlaceholder;
