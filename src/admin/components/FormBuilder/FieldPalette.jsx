/**
 * フィールドパレットコンポーネント
 *
 * フィールド型はレジストリ（data/fieldTypes.js）を単一の真実源とする。無料コアは
 * 標準・日本固有フィールドのみを登録し、高度フィールドは Formii Pro が
 * `window.formii.registerFieldType()` で注入する（プランで許可された型のみ）。
 * そのためパレット側にプランゲート/ロック表示は持たない。
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.0.0
 */

import { __, sprintf } from '@wordpress/i18n';
import { useSyncExternalStore } from '@wordpress/element';
import {
	getPaletteGroups,
	subscribe,
	getRegistryVersion,
} from '../../data/fieldTypes';

/**
 * フィールドパレットコンポーネント
 *
 * @param {Object}   props            - コンポーネントプロパティ
 * @param {Function} props.onAddField - フィールド追加ハンドラー
 * @return {Element} フィールドパレットコンポーネント
 */
const FieldPalette = ( { onAddField } ) => {
	// Pro が React マウント後に高度型を登録した場合も反映されるよう version を購読する。
	useSyncExternalStore( subscribe, getRegistryVersion );
	const paletteGroups = getPaletteGroups();

	// パレットのセクション定義（表示順・見出し・アイコン）。
	// advanced は Pro が型を登録したときのみ表示する。
	const paletteSections = [
		{
			key: 'general',
			title: __( 'General Fields', 'formii' ),
			icon: 'fa-solid fa-keyboard',
		},
		{
			key: 'specific',
			title: __( 'Specific-purpose Fields', 'formii' ),
			icon: 'fa-solid fa-clipboard-list',
		},
		{
			key: 'japanese',
			title: __( 'Japan-specific Fields', 'formii' ),
			icon: 'fa-solid fa-flag',
		},
		{
			key: 'advanced',
			title: __( 'Advanced Fields', 'formii' ),
			icon: 'fa-solid fa-wand-magic-sparkles',
			proOnly: true,
		},
	];

	/**
	 * フィールドアイテムをレンダリング
	 *
	 * @param {Array} fields フィールド定義配列
	 * @return {Element[]} フィールドボタン配列
	 */
	const renderFieldItems = ( fields ) => {
		return fields.map( ( field ) => (
			<button
				key={ field.type }
				type="button"
				className="formii-field-palette__item"
				onClick={ () => onAddField( field.type ) }
				aria-label={ sprintf(
					/* translators: %s = フィールドの名称 */
					__( 'Add field: %s', 'formii' ),
					field.label
				) }
			>
				<div
					className={ `formii-field-palette__item-icon-wrapper formii-field-palette__item--color-${ field.color }` }
				>
					<i
						className={ `formii-field-palette__item-icon ${ field.icon }` }
						aria-hidden="true"
					></i>
				</div>
				<div className="formii-field-palette__item-content">
					<span className="formii-field-palette__item-label">
						{ field.label }
					</span>
					<span className="formii-field-palette__item-description">
						{ field.description }
					</span>
				</div>
				<div className="formii-field-palette__item-drag-indicator">
					<i
						className="fa-solid fa-grip-vertical"
						aria-hidden="true"
					></i>
				</div>
			</button>
		) );
	};

	return (
		<div className="formii-field-palette">
			<div className="formii-field-palette__header">
				<h3 className="formii-field-palette__title">
					{ __( 'Fields', 'formii' ) }
				</h3>
				<p className="formii-field-palette__description">
					{ __( 'Click to add to form', 'formii' ) }
				</p>
			</div>

			{ paletteSections.map( ( section ) => {
				const fields = paletteGroups[ section.key ] || [];
				// advanced（Pro 注入）は型が無ければセクションごと非表示。
				if ( section.proOnly && fields.length === 0 ) {
					return null;
				}
				if ( fields.length === 0 ) {
					return null;
				}
				return (
					<div
						key={ section.key }
						className="formii-field-palette__section"
					>
						<h4 className="formii-field-palette__section-title">
							{ section.icon && (
								<>
									<i
										className={ section.icon }
										aria-hidden="true"
									></i>{ ' ' }
								</>
							) }
							{ section.title }
						</h4>
						<div className="formii-field-palette__items">
							{ renderFieldItems( fields ) }
						</div>
					</div>
				);
			} ) }
		</div>
	);
};

export default FieldPalette;
