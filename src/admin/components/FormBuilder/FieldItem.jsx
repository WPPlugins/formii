/**
 * FieldItem — フォームビルダー中央カラムのフィールドカード
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.0.0
 */

import { __ } from '@wordpress/i18n';
import { useSortable } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { getFieldTypeInfo } from '../../data/fieldTypes';

/**
 * FieldItem コンポーネント
 *
 * @param {Object}   props
 * @param {Object}   props.field        フィールドデータ
 * @param {boolean}  props.isEditing    編集中かどうか
 * @param {Function} props.onEdit       編集ハンドラー
 * @param {Function} props.onDelete     削除ハンドラー
 * @param {boolean}  [props.isNew]      追加直後で強調表示するか
 * @param {boolean}  [props.isRemoving] 削除中で退場アニメーション中か
 */
const FieldItem = ( {
	field,
	isEditing,
	isNew = false,
	isRemoving = false,
	onEdit,
	onDelete,
} ) => {
	const {
		attributes,
		listeners,
		setNodeRef,
		transform,
		transition,
		isDragging,
	} = useSortable( { id: field.id } );

	const style = {
		transform: CSS.Transform.toString( transform ),
		transition,
		opacity: isDragging ? 0.5 : 1,
	};

	const typeInfo = getFieldTypeInfo( field.type );

	// 現在のプラン（無料）で扱えない Pro 型は視覚的に区別する。
	const isProOnly = !! typeInfo.isProOnly;

	const classes = [
		'formii-field-item',
		isDragging ? 'formii-field-item--dragging' : '',
		isEditing ? 'formii-field-item--editing' : '',
		isProOnly ? 'formii-field-item--pro-locked' : '',
		isNew ? 'formii-field-item--entering' : '',
		isRemoving ? 'formii-field-item--leaving' : '',
		`formii-field-item--color-${ typeInfo.color }`,
	]
		.filter( Boolean )
		.join( ' ' );

	// 行自体は操作要素にしない（中に編集・削除ボタンがあり、操作要素の入れ子になるため）。
	// 行のクリックはマウス用の補助で、キーボードでは中の編集・削除ボタンで操作する。
	return (
		/* eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions -- キーボード経路は中の編集ボタンで担保済み。 */
		<div
			ref={ setNodeRef }
			style={ style }
			className={ classes }
			onClick={ onEdit }
		>
			{ /* ドラッグハンドル — キーボードでの並べ替えは未対応のため、従来どおり Tab 順・読み上げから外す */ }
			<button
				type="button"
				className="formii-field-item__drag-handle"
				{ ...attributes }
				{ ...listeners }
				onClick={ ( e ) => e.stopPropagation() }
				aria-label={ __( 'Drag to reorder', 'formii' ) }
				aria-hidden="true"
				tabIndex={ -1 }
			>
				<i className="fa-solid fa-grip-vertical" aria-hidden="true" />
			</button>

			{ /* フィールドタイプ アイコン */ }
			<div className="formii-field-item__icon-wrap" aria-hidden="true">
				<i className={ typeInfo.icon } />
			</div>

			{ /* コンテンツ */ }
			<div className="formii-field-item__content">
				<span className="formii-field-item__type-chip">
					{ typeInfo.label }
				</span>

				{ isProOnly && (
					<span
						className="formii-field-item__pro-badge"
						title={ __(
							'This field type requires Formii Pro. It is kept but cannot be edited on the free plan.',
							'formii'
						) }
					>
						<i
							className="fa-solid fa-circle-info"
							aria-hidden="true"
						/>
						{ __( 'Formii Pro required', 'formii' ) }
					</span>
				) }

				<p className="formii-field-item__label">{ field.label }</p>

				{ field.required && (
					<span className="formii-field-item__required-badge">
						{ __( 'Required', 'formii' ) }
					</span>
				) }

				{ field.options?.length > 0 && (
					<span className="formii-field-item__options-chip">
						{ field.options.length } { __( 'options', 'formii' ) }
					</span>
				) }

				{ field.validation?.minLength && (
					<span className="formii-field-item__validation-rule">
						{ __( 'Min', 'formii' ) }:{ field.validation.minLength }
					</span>
				) }

				{ field.validation?.maxLength && (
					<span className="formii-field-item__validation-rule">
						{ __( 'Max', 'formii' ) }:{ field.validation.maxLength }
					</span>
				) }

				{ field.validation?.pattern && (
					<span className="formii-field-item__validation-rule">
						<i className="fa-solid fa-code" aria-hidden="true" />
						{ __( 'Pattern', 'formii' ) }
					</span>
				) }

				{ field.conditional?.enabled &&
					field.conditional?.rules?.length > 0 && (
						<span className="formii-field-item__conditional-badge">
							<i
								className="fa-solid fa-code-branch"
								aria-hidden="true"
							/>
							{ __( 'Condition', 'formii' ) }
						</span>
					) }

				{ typeInfo.badge &&
					( field.type !== 'phone' ||
						field.autoHyphen !== false ) && (
						<span className="formii-field-item__badge">
							{ typeInfo.badge }
						</span>
					) }
			</div>

			{ /* アクションボタン — キーボード操作の入口。どの行のボタンか分かるようフィールド名を添える */ }
			{ /* eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions -- ボタン間の余白のクリックで行の編集が開かないよう止めるだけ。 */ }
			<div
				className="formii-field-item__actions"
				onClick={ ( e ) => e.stopPropagation() }
			>
				<button
					type="button"
					className="formii-field-item__action-btn formii-field-item__action-btn--edit"
					onClick={ ( e ) => {
						e.stopPropagation();
						onEdit();
					} }
					aria-label={ `${ __( 'Edit field', 'formii' ) }: ${
						field.label
					}` }
					aria-pressed={ isEditing }
				>
					<i className="fa-solid fa-pen" aria-hidden="true" />
				</button>
				<button
					type="button"
					className="formii-field-item__action-btn formii-field-item__action-btn--delete"
					onClick={ ( e ) => {
						e.stopPropagation();
						onDelete();
					} }
					aria-label={ `${ __( 'Delete field', 'formii' ) }: ${
						field.label
					}` }
				>
					<i className="fa-solid fa-trash" aria-hidden="true" />
				</button>
			</div>
		</div>
	);
};

export default FieldItem;
