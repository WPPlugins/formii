/**
 * フォームキャンバスコンポーネント
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.0.0
 */

import { __ } from '@wordpress/i18n';
import { useRef, useEffect } from '@wordpress/element';
import FieldItem from './FieldItem';

/**
 * フォームキャンバスコンポーネント
 *
 * @param {Object}      props                - コンポーネントプロパティ
 * @param {Array}       props.fields         - フィールド配列
 * @param {string|null} props.editingFieldId - 編集中のフィールドID
 * @param {Function}    props.onEditField    - フィールド編集ハンドラー
 * @param {Function}    props.onDeleteField  - フィールド削除ハンドラー
 * @param {boolean}     props.isDragging     - ドラッグ中かどうか
 * @param {string|null} [props.justAddedId]  - 追加直後で強調表示するフィールドID
 * @param {string|null} [props.removingId]   - 削除中で退場アニメーション中のフィールドID
 * @return {Element} フォームキャンバスコンポーネント
 */
const FormCanvas = ( {
	fields,
	editingFieldId,
	onEditField,
	onDeleteField,
	isDragging = false,
	justAddedId = null,
	removingId = null,
} ) => {
	const fieldsContainerRef = useRef( null );

	// フィールド追加時、追加された要素（最下部）をビューにスクロールして見せる。
	useEffect( () => {
		if ( ! justAddedId || ! fieldsContainerRef.current ) {
			return;
		}
		const el = fieldsContainerRef.current.querySelector(
			'.formii-field-item--entering'
		);
		if ( el ) {
			// JS で明示した smooth は reduce でもブラウザが止めないため、ここで分岐する
			const reduced =
				typeof window.matchMedia === 'function' &&
				window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
			el.scrollIntoView( {
				behavior: reduced ? 'auto' : 'smooth',
				block: 'nearest',
			} );
		}
	}, [ justAddedId ] );
	// フィールドが空の場合のプレースホルダー
	if ( fields.length === 0 ) {
		return (
			<div className="formii-form-canvas">
				<div className="formii-form-canvas__empty">
					<div
						className="formii-form-canvas__empty-icon-wrap"
						aria-hidden="true"
					>
						<i className="fa-solid fa-file-lines" />
					</div>
					<h3 className="formii-form-canvas__empty-title">
						{ __( 'No fields', 'formii' ) }
					</h3>
					<p className="formii-form-canvas__empty-description">
						{ __(
							'Click a field type from the palette to add it, then drag to reorder.',
							'formii'
						) }
					</p>
				</div>
			</div>
		);
	}

	return (
		<div
			className={ `formii-form-canvas ${
				isDragging ? 'formii-form-canvas--dragging' : ''
			}` }
		>
			<div className="formii-form-canvas__header">
				<h3 className="formii-form-canvas__title">
					{ __( 'Form Canvas', 'formii' ) }
				</h3>
				<p className="formii-form-canvas__description">
					{ isDragging
						? __( 'Drop here to reorder', 'formii' )
						: __( 'Drag to reorder', 'formii' ) }
				</p>
			</div>

			<div
				className="formii-form-canvas__fields"
				ref={ fieldsContainerRef }
			>
				{ fields.map( ( field ) => (
					<FieldItem
						key={ field.id }
						field={ field }
						isEditing={ editingFieldId === field.id }
						isNew={ field.id === justAddedId }
						isRemoving={ field.id === removingId }
						onEdit={ () => onEditField( field.id ) }
						onDelete={ () => onDeleteField( field.id ) }
					/>
				) ) }
			</div>

			<div className="formii-form-canvas__footer">
				<p className="formii-form-canvas__hint">
					{ __( 'Fields:', 'formii' ) }{ ' ' }
					<strong>{ fields.length }</strong>
				</p>
			</div>
		</div>
	);
};

export default FormCanvas;
