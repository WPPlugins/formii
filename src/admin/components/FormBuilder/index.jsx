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

		// ツアー中は最初のフィールドを自動選択し、フィールド設定パネル（適用ボタンを含む）を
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
		 * T244: 画面幅変更を検知してモバイル判定を更新
		 * FR-LAYOUT-012: ビューポート高さを計算してフォームビルダーに適用
		 */
		useEffect( () => {
			const updateLayout = () => {
				// モバイル判定
				setIsMobile( window.innerWidth < 768 );

				// FR-LAYOUT-012: ビューポート高さ計算
				// FormBuilder要素を取得
				const formBuilder = document.querySelector(
					'.formii-form-builder'
				);

				if ( ! formBuilder ) {
					return;
				}

				// FormBuilder要素の画面上の位置を取得
				const formBuilderRect = formBuilder.getBoundingClientRect();

				// WordPress管理画面フッターの高さを取得
				const wpFooter = document.getElementById( 'wpfooter' );
				const wpFooterHeight = wpFooter ? wpFooter.offsetHeight : 0;

				// FormBuilderとwpFooterの間のマージンを考慮（30px）
				const bottomMargin = 30;

				// 利用可能な高さ = ビューポート高さ - FormBuilder要素の上端位置 - wpfooterの高さ - 下部マージン
				const availableHeight =
					window.innerHeight -
					formBuilderRect.top -
					wpFooterHeight -
					bottomMargin;

				// 最小高さを確保（400px）
				const finalHeight = Math.max( availableHeight, 400 );

				// .formii-form-builderに高さを適用
				formBuilder.style.height = `${ finalHeight }px`;
			};

			// 初回チェック（DOMが完全にレンダリングされた後に実行）
			// より確実にDOMの準備を待つため、requestAnimationFrameを使用
			requestAnimationFrame( () => {
				requestAnimationFrame( updateLayout );
			} );

			// リサイズイベントリスナー
			window.addEventListener( 'resize', updateLayout );

			return () => {
				window.removeEventListener( 'resize', updateLayout );
			};
		}, [] );

		/**
		 * フィールドをキャンバスに追加
		 */
		const handleAddField = useCallback(
			( fieldType ) => {
				const newField = createField( fieldType );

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

		// サイドバーの未適用編集を追跡（re-renderを起こさないようrefで管理）
		const pendingSidebarEditRef = useRef( null );
		const fieldsRef = useRef( fields );
		useEffect( () => {
			fieldsRef.current = fields;
		}, [ fields ] );

		// "Save Form"クリック時に外部から呼び出されるフラッシュ関数
		useImperativeHandle( ref, () => ( {
			// 保存済みの項目に更新を当てる。編集パネルで開いている項目は、未適用の編集を
			// 確定させずに同じ更新を重ね、「適用」の検証を通るまで未適用のまま残す。
			updateFields: ( updater ) => {
				const next = updater( fieldsRef.current );
				onFieldsChange( next );
				const pending = pendingSidebarEditRef.current;
				if ( pending && editingField?.id === pending.id ) {
					const [ updatedPending ] = updater( [ pending ] );
					if ( updatedPending !== pending ) {
						pendingSidebarEditRef.current = updatedPending;
						setEditingField( updatedPending );
					}
				}
			},
			flushPendingEdits: () => {
				// 未適用のサイドバー編集が無ければ、現在のフィールド配列をそのまま返す。
				if ( ! pendingSidebarEditRef.current ) {
					return fieldsRef.current;
				}
				const updated = pendingSidebarEditRef.current;
				const newFields = fieldsRef.current.map( ( f ) =>
					f.id === updated.id ? updated : f
				);
				onFieldsChange( newFields );
				pendingSidebarEditRef.current = null;
				// setState は非同期のため、呼び出し側が即座に保存に使えるよう
				// 反映後のフィールド配列を返す（stale closure による取りこぼしを防ぐ）。
				return newFields;
			},
		} ) );

		// サイドバー変更をrefに保持
		const handleSidebarChange = useCallback( ( editedField ) => {
			pendingSidebarEditRef.current = editedField;
		}, [] );

		/**
		 * フィールド更新ハンドラー（サイドバーから）
		 */
		const handleUpdateField = useCallback(
			( updatedField ) => {
				const newFields = fields.map( ( f ) =>
					f.id === updatedField.id ? updatedField : f
				);
				onFieldsChange( newFields );
				// 適用した内容は確定済みなので、保存時に再び反映しない。
				// 残すと、適用後に同じ項目へ加えた変更を保存時に上書きしてしまう（#71）。
				pendingSidebarEditRef.current = null;
				// 保存後はプレースホルダーに戻る
				setEditingField( null );
			},
			[ fields, onFieldsChange ]
		);

		/**
		 * サイドバーキャンセルハンドラー
		 */
		const handleCancelEdit = useCallback( () => {
			// キャンセルした編集を、フォームの保存時に反映しない（#71）。
			pendingSidebarEditRef.current = null;
			// キャンセル時はプレースホルダーに戻る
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
								onSave={ handleUpdateField }
								onCancel={ handleCancelEdit }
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
