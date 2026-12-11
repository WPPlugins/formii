/**
 * フォームビルダーメインコンポーネント
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.0.0
 */

import {
	useState,
	useCallback,
	useEffect,
	useRef,
	forwardRef,
	useImperativeHandle,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { DndContext, DragOverlay, closestCenter } from '@dnd-kit/core';
import {
	SortableContext,
	arrayMove,
	verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import FieldPalette from './FieldPalette';
import FormCanvas from './FormCanvas';
import FieldEditorSidebar from './FieldEditorSidebar';
import FieldEditorPlaceholder from './FieldEditorPlaceholder';
import ConfirmDialog from '../ConfirmDialog';
import { createField } from '../../data/createField';
import { suggestMergeTag } from '../../utils/mergeTags';

/**
 * フォームビルダーメインコンポーネント
 *
 * @param {Object}      props                           - コンポーネントプロパティ
 * @param {Array}       props.fields                    - フィールド配列
 * @param {Function}    props.onFieldsChange            - フィールド変更ハンドラー
 * @param {boolean}     props.isTourActive              - スポットライトツアー実行中フラグ
 * @param {string|null} props.editFieldRequest          - 編集する項目の ID
 * @param {Function}    props.onEditFieldRequestHandled - 編集要求の処理完了ハンドラー
 * @return {Element} フォームビルダーコンポーネント
 */
const FormBuilder = forwardRef(
	(
		{
			fields = [],
			onFieldsChange,
			isTourActive = false,
			editFieldRequest = null,
			onEditFieldRequestHandled,
		},
		ref
	) => {
		// ローカルステートは削除し、propsから直接使用

		// UI状態
		const [ activeId, setActiveId ] = useState( null );
		const [ editingField, setEditingField ] = useState( null );

		// 編集画面の案内から指定された項目を、編集パネルで開く。
		useEffect( () => {
			if ( ! editFieldRequest ) {
				return;
			}
			const field = fields.find( ( f ) => f.id === editFieldRequest );
			if ( field ) {
				setEditingField( field );
			}
			onEditFieldRequestHandled?.();
			// eslint-disable-next-line react-hooks/exhaustive-deps
		}, [ editFieldRequest ] );

		// ツアー中は最初のフィールドを自動選択し、フィールド設定パネルを
		// 常時DOMに存在させてハイライトできるようにする。ツアー終了時には、ツアーが自動選択した
		// フィールドがそのまま選択されている場合のみ解除する（ユーザーが編集中だった選択は保持）。
		const wasTourActiveRef = useRef( false );
		const tourAutoSelectedIdRef = useRef( null );
		useEffect( () => {
			if ( isTourActive ) {
				if ( ! editingField && fields.length > 0 ) {
					tourAutoSelectedIdRef.current = fields[ 0 ].id;
					setEditingField( fields[ 0 ] );
				}
			} else if ( wasTourActiveRef.current ) {
				if (
					tourAutoSelectedIdRef.current &&
					editingField?.id === tourAutoSelectedIdRef.current
				) {
					setEditingField( null );
				}
				tourAutoSelectedIdRef.current = null;
			}
			wasTourActiveRef.current = isTourActive;
		}, [ isTourActive, editingField, fields ] );

		// 削除確認ダイアログ状態
		const [ deleteConfirmDialog, setDeleteConfirmDialog ] = useState( {
			isOpen: false,
			fieldId: null,
		} );

		// T244: レスポンシブ対応 - 画面幅検知
		const [ isMobile, setIsMobile ] = useState( false );

		// フィールド追加/削除アニメーション用。追加直後・削除中のフィールドIDを保持する。
		const [ justAddedId, setJustAddedId ] = useState( null );
		const [ removingId, setRemovingId ] = useState( null );

		// アニメーション用の setTimeout のIDを保持し、アンマウント時にまとめて解除する。
		// 解除しないと、アンマウント後（テストでは環境の破棄後）に setState が走る。
		const animationTimersRef = useRef( new Set() );
		const scheduleAnimationTimer = useCallback( ( callback, delay ) => {
			const timerId = setTimeout( () => {
				animationTimersRef.current.delete( timerId );
				callback();
			}, delay );
			animationTimersRef.current.add( timerId );
		}, [] );
		useEffect( () => {
			const timers = animationTimersRef.current;
			return () => {
				timers.forEach( ( timerId ) => clearTimeout( timerId ) );
				timers.clear();
			};
		}, [] );

		/**
		 * T244: 画面幅変更を検知してモバイル判定を更新する。
		 * あわせて、3列に使える高さを測って CSS 変数 --formii-builder-columns-h に入れる。
		 * 3列の上にある WP の管理画面通知は件数も高さも決まらないため、決め打ちせずに実測する。
		 * 列をこの高さに収め、足りない分は各列の中でスクロールさせて、ページ全体の縦スクロールを出さない。
		 */
		useEffect( () => {
			// 通知が非常に多いときも、列が潰れて操作できなくならないようにする下限。
			const MIN_COLUMNS_HEIGHT = 240;

			const updateLayout = () => {
				setIsMobile( window.innerWidth < 768 );

				const content = document.querySelector(
					'.formii-form-builder__content'
				);
				if ( ! content ) {
					return;
				}
				const contentRect = content.getBoundingClientRect();
				// 3列の上端（ページの先頭から）。管理バー・通知・編集バー・タブの高さをすべて含む。
				const contentTop = contentRect.top + window.scrollY;
				// 3列の下にある余白（管理画面のフッター分の余白など）。3列の高さに左右されない。
				const wpBodyContent =
					document.getElementById( 'wpbody-content' );
				const bottomGap = wpBodyContent
					? Math.max(
							0,
							wpBodyContent.getBoundingClientRect().bottom -
								contentRect.bottom
						)
					: 0;
				const available =
					document.documentElement.clientHeight -
					contentTop -
					bottomGap;
				content.style.setProperty(
					'--formii-builder-columns-h',
					`${ Math.max(
						MIN_COLUMNS_HEIGHT,
						Math.floor( available )
					) }px`
				);
			};

			updateLayout();
			window.addEventListener( 'resize', updateLayout );

			// 通知の追加・削除（閉じるボタン）や編集バーの折り返しで上端が動いたら測り直す。
			// 列の高さを変えると #wpbody-content の高さも変わるが、測り直した値は同じになるので繰り返さない。
			let observer = null;
			const wpBodyContent = document.getElementById( 'wpbody-content' );
			if (
				wpBodyContent &&
				typeof window.ResizeObserver === 'function'
			) {
				observer = new window.ResizeObserver( updateLayout );
				observer.observe( wpBodyContent );
			}

			return () => {
				window.removeEventListener( 'resize', updateLayout );
				observer?.disconnect();
			};
		}, [] );

		/**
		 * フィールドをキャンバスに追加
		 */
		const handleAddField = useCallback(
			( fieldType ) => {
				const created = createField( fieldType );
				// 見出し以外は、ラベルから差し込み名の候補を作って持たせる。
				const newField =
					created.type === 'section'
						? created
						: {
								...created,
								mergeTag: suggestMergeTag(
									created.label,
									fields,
									created.id
								),
							};

				onFieldsChange( [ ...fields, newField ] );

				// 追加アニメーション（入場＋最下部ハイライト）を発火。
				// ハイライト(1.2s)が途中で切れないよう、それより長く保持してから解除する。
				setJustAddedId( newField.id );
				scheduleAnimationTimer( () => setJustAddedId( null ), 1400 );
			},
			[ fields, onFieldsChange, scheduleAnimationTimer ]
		);

		/**
		 * ドラッグ開始ハンドラー
		 */
		const handleDragStart = useCallback( ( event ) => {
			setActiveId( event.active.id );
		}, [] );

		/**
		 * ドラッグ終了ハンドラー
		 */
		const handleDragEnd = useCallback(
			( event ) => {
				const { active, over } = event;

				if ( over && active.id !== over.id ) {
					const oldIndex = fields.findIndex(
						( item ) => item.id === active.id
					);
					const newIndex = fields.findIndex(
						( item ) => item.id === over.id
					);
					const newFields = arrayMove( fields, oldIndex, newIndex );
					onFieldsChange( newFields );
				}

				setActiveId( null );
			},
			[ fields, onFieldsChange ]
		);

		/**
		 * フィールド編集ハンドラー（鉛筆アイコンクリック）
		 */
		const handleEditField = useCallback(
			( fieldId ) => {
				const field = fields.find( ( f ) => f.id === fieldId );
				if ( field ) {
					setEditingField( field );
					// isSidebarOpenは不要（3カラムレイアウトでは常時表示）
				}
			},
			[ fields ]
		);

		/**
		 * フィールド削除ハンドラー
		 */
		const handleDeleteField = useCallback( ( fieldId ) => {
			setDeleteConfirmDialog( {
				isOpen: true,
				fieldId,
			} );
		}, [] );

		/**
		 * 削除確認ダイアログ - 確認ボタンクリック
		 */
		const handleConfirmDelete = useCallback( () => {
			const fieldId = deleteConfirmDialog.fieldId;

			// 先にダイアログを閉じる。
			setDeleteConfirmDialog( {
				isOpen: false,
				fieldId: null,
			} );

			if ( ! fieldId ) {
				return;
			}

			// 退場アニメーションを見せてから実データを削除する。
			setRemovingId( fieldId );
			scheduleAnimationTimer( () => {
				const newFields = fieldsRef.current.filter(
					( f ) => f.id !== fieldId
				);
				onFieldsChange( newFields );

				// 削除したフィールドが編集中だった場合、編集状態をクリア
				if ( editingField?.id === fieldId ) {
					setEditingField( null );
				}
				setRemovingId( null );
			}, 300 );
		}, [
			deleteConfirmDialog.fieldId,
			onFieldsChange,
			editingField,
			scheduleAnimationTimer,
		] );

		/**
		 * 削除確認ダイアログ - キャンセルボタンクリック
		 */
		const handleCancelDelete = useCallback( () => {
			setDeleteConfirmDialog( {
				isOpen: false,
				fieldId: null,
			} );
		}, [] );

		// 最新のフィールド配列。続けて届いた更新が古い配列を基にしないよう、更新時にも書き換える。
		const fieldsRef = useRef( fields );
		useEffect( () => {
			fieldsRef.current = fields;
		}, [ fields ] );

		/**
		 * フィールド配列を更新して親へ渡す
		 *
		 * @param {Array} next 新しいフィールド配列
		 */
		const commitFields = useCallback(
			( next ) => {
				fieldsRef.current = next;
				onFieldsChange( next );
			},
			[ onFieldsChange ]
		);

		useImperativeHandle( ref, () => ( {
			// 編集画面の別の操作から項目を更新する。編集パネルで開いている項目が変わったときは、
			// パネルの表示も新しい内容に合わせる（古い内容のまま次の入力で上書きしないため）。
			updateFields: ( updater ) => {
				const prev = fieldsRef.current;
				const next = updater( prev );
				commitFields( next );
				if ( editingField ) {
					const before = prev.find(
						( f ) => f.id === editingField.id
					);
					const after = next.find(
						( f ) => f.id === editingField.id
					);
					if ( after && after !== before ) {
						setEditingField( after );
					}
				}
			},
		} ) );

		/**
		 * 編集パネルの変更を、その場でフィールド配列へ反映する
		 *
		 * @param {Object} editedField 編集中のフィールド
		 */
		const handleSidebarChange = useCallback(
			( editedField ) => {
				// パネルを開いた直後の通知は、開いた時点の内容そのものなので反映しない。
				if ( editedField === editingField ) {
					return;
				}
				const current = fieldsRef.current;
				if (
					! current.some(
						( f ) => f.id === editedField.id && f !== editedField
					)
				) {
					return;
				}
				commitFields(
					current.map( ( f ) =>
						f.id === editedField.id ? editedField : f
					)
				);
			},
			[ editingField, commitFields ]
		);

		/**
		 * 編集パネルを閉じる（編集内容は反映済みのまま）
		 */
		const handleCloseEditor = useCallback( () => {
			setEditingField( null );
		}, [] );

		return (
			<div className="formii-form-builder">
				{ /* メインコンテンツ: 3カラムレイアウト */ }
				<div
					className={ `formii-form-builder__content ${
						isMobile && editingField
							? 'formii-form-builder__content--sidebar-open'
							: ''
					}` }
				>
					<DndContext
						collisionDetection={ closestCenter }
						onDragStart={ handleDragStart }
						onDragEnd={ handleDragEnd }
					>
						{ /* 左カラム: フィールドパレット */ }
						<aside
							className="formii-form-builder__sidebar formii-form-builder__sidebar--left"
							role="navigation"
							aria-label={ __( 'Field Palette', 'formii' ) }
						>
							<FieldPalette onAddField={ handleAddField } />
						</aside>

						{ /* 中央カラム: フォームキャンバス（WP コアの #wpbody が role="main" を持つため section にする） */ }
						<section
							className="formii-form-canvas"
							aria-label={ __( 'Form Preview', 'formii' ) }
						>
							<SortableContext
								items={ fields.map( ( f ) => f.id ) }
								strategy={ verticalListSortingStrategy }
							>
								<FormCanvas
									fields={ fields }
									editingFieldId={ editingField?.id || null }
									onEditField={ handleEditField }
									onDeleteField={ handleDeleteField }
									isDragging={ !! activeId }
									justAddedId={ justAddedId }
									removingId={ removingId }
								/>
							</SortableContext>
						</section>

						{ /* ドラッグオーバーレイ */ }
						<DragOverlay>
							{ activeId ? (
								<div className="formii-field-item formii-field-item--drag-overlay">
									<div className="formii-field-item__drag-handle">
										<i
											className="fa-solid fa-grip-vertical"
											aria-hidden="true"
										></i>
									</div>
									<div className="formii-field-item__content">
										<div className="formii-field-item__header">
											<i
												className="formii-field-item__icon fa-solid fa-arrows-up-down"
												aria-hidden="true"
											></i>
											<div className="formii-field-item__info">
												<p className="formii-field-item__label">
													{ fields.find(
														( f ) =>
															f.id === activeId
													)?.label ||
														__(
															'Field',
															'formii'
														) }
												</p>
											</div>
										</div>
									</div>
								</div>
							) : null }
						</DragOverlay>
					</DndContext>

					{ /* 右カラム: フィールド編集パネル (常時表示) */ }
					<aside
						className="formii-form-builder__sidebar formii-form-builder__sidebar--right"
						tabIndex={ 0 }
						aria-label={ __( 'Field settings panel', 'formii' ) }
					>
						{ editingField ? (
							<FieldEditorSidebar
								field={ editingField }
								fields={ fields }
								onClose={ handleCloseEditor }
								onChange={ handleSidebarChange }
							/>
						) : (
							<FieldEditorPlaceholder />
						) }
					</aside>
				</div>

				{ /* 削除確認ダイアログ */ }
				<ConfirmDialog
					isOpen={ deleteConfirmDialog.isOpen }
					title={ __( 'Confirm Field Deletion', 'formii' ) }
					message={
						<>
							{ __(
								'Are you sure you want to delete this field?',
								'formii'
							) }
							<br />
							{ __( 'This action cannot be undone.', 'formii' ) }
						</>
					}
					onConfirm={ handleConfirmDelete }
					onCancel={ handleCancelDelete }
					confirmText={ __( 'Delete', 'formii' ) }
					confirmStyle="danger"
				/>
			</div>
		);
	}
);

export default FormBuilder;
