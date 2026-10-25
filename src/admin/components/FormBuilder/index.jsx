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

/**
 * フォームビルダーメインコンポーネント
 *
 * @param {Object}   props                - コンポーネントプロパティ
 * @param {Array}    props.fields         - フィールド配列
 * @param {Function} props.onFieldsChange - フィールド変更ハンドラー
 * @param {boolean}  props.isTourActive   - スポットライトツアー実行中フラグ
 * @return {Element} フォームビルダーコンポーネント
 */
const FormBuilder = forwardRef(
	( { fields = [], onFieldsChange, isTourActive = false }, ref ) => {
		// ローカルステートは削除し、propsから直接使用

		// UI状態
		const [ activeId, setActiveId ] = useState( null );
		const [ editingField, setEditingField ] = useState( null );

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
				const defaultValidation = {
					minLength: null,
					maxLength: null,
					pattern: null,
					message: '',
				};
				// メール系（メール／入力確認付きメール）はメール書式パターンを既定投入。
				if ( fieldType === 'email' || fieldType === 'email_confirm' ) {
					defaultValidation.pattern =
						'^[a-zA-Z0-9._%+\\-]+@[a-zA-Z0-9.\\-]+\\.[a-zA-Z]{2,}$';
					defaultValidation.message = __(
						'Please enter a valid email address',
						'formii'
					);
				}

				// 選択肢の既定値。gender は既定の性別選択肢を投入（編集可）。
				let defaultOptions = null;
				if (
					fieldType === 'select' ||
					fieldType === 'radio' ||
					fieldType === 'checkbox'
				) {
					defaultOptions = [
						{ label: __( 'Option 1', 'formii' ), value: 'option1' },
					];
				} else if ( fieldType === 'gender' ) {
					// value=label にして確認画面・通知メールに選択肢名がそのまま出るようにする
					// （radio 同様に保存値がそのまま表示されるため）。編集は可能。
					const male = __( 'Male', 'formii' );
					const female = __( 'Female', 'formii' );
					const other = __( 'Other', 'formii' );
					const noAnswer = __( 'Prefer not to say', 'formii' );
					defaultOptions = [
						{ label: male, value: male },
						{ label: female, value: female },
						{ label: other, value: other },
						{ label: noAnswer, value: noAnswer },
					];
				}

				// 複合の姓名/フリガナはサブラベルの既定値を投入。フリガナは既定でカタカナ限定。
				// サブフィールドごとのプレースホルダーは任意のため空で初期化する。
				let subLabels = null;
				let subPlaceholders = null;
				let kanaOnly;
				if ( fieldType === 'name' ) {
					subLabels = {
						last: __( 'Last name', 'formii' ),
						first: __( 'First name', 'formii' ),
					};
					subPlaceholders = { last: '', first: '' };
				} else if ( fieldType === 'furigana' ) {
					subLabels = {
						last: __( 'Last name (kana)', 'formii' ),
						first: __( 'First name (kana)', 'formii' ),
					};
					subPlaceholders = { last: '', first: '' };
					kanaOnly = true;
				}

				const newField = {
					id: `field_${ Date.now() }_${ Math.random()
						.toString( 36 )
						.substr( 2, 9 ) }`,
					type: fieldType,
					label: getDefaultLabel( fieldType ),
					placeholder: '',
					defaultValue: '',
					required: false,
					validation: defaultValidation,
					options: defaultOptions,
					...( subLabels ? { subLabels } : {} ),
					...( subPlaceholders ? { subPlaceholders } : {} ),
					...( kanaOnly !== undefined ? { kanaOnly } : {} ),
					// 生年月日は開始年の既定を投入（終了年は未指定＝当年扱い）。
					...( fieldType === 'birthdate'
						? { birthYearStart: 1900 }
						: {} ),
				};

				onFieldsChange( [ ...fields, newField ] );

				// 追加アニメーション（入場＋最下部ハイライト）を発火。
				// ハイライト(1.2s)が途中で切れないよう、それより長く保持してから解除する。
				setJustAddedId( newField.id );
				setTimeout( () => setJustAddedId( null ), 1400 );
			},
			[ fields, onFieldsChange ]
		);

		/**
		 * フィールドタイプのデフォルトラベルを取得
		 * @param {string} fieldType フィールドタイプ
		 */
		const getDefaultLabel = ( fieldType ) => {
			const labels = {
				text: __( 'Text', 'formii' ),
				email: __( 'Email Address', 'formii' ),
				email_confirm: __( 'Email Address', 'formii' ),
				textarea: __( 'Inquiry Details', 'formii' ),
				checkbox: __( 'Checkbox', 'formii' ),
				radio: __( 'Radio Button', 'formii' ),
				select: __( 'Select', 'formii' ),
				gender: __( 'Gender', 'formii' ),
				file: __( 'File Attachment', 'formii' ),
				phone: __( 'Phone Number', 'formii' ),
				address: __( 'Address', 'formii' ),
				name: __( 'Full Name', 'formii' ),
				furigana: __( 'Furigana', 'formii' ),
				birthdate: __( 'Date of Birth', 'formii' ),
				// 同意確認と Pro 型は、編集サイドバーの型名と同じ文言を既定ラベルにする。
				consent: __( 'Consent', 'formii' ),
				section: __( 'Section Header', 'formii' ),
				hidden: __( 'Hidden Field', 'formii' ),
				number: __( 'Number', 'formii' ),
				date: __( 'Date', 'formii' ),
				time: __( 'Time', 'formii' ),
				datetime: __( 'Date & Time', 'formii' ),
				confirmation: __( 'Confirmation', 'formii' ),
				rating: __( 'Rating', 'formii' ),
			};
			return labels[ fieldType ] || __( 'Field', 'formii' );
		};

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
			setTimeout( () => {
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
		}, [ deleteConfirmDialog.fieldId, onFieldsChange, editingField ] );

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
				// 保存後はプレースホルダーに戻る
				setEditingField( null );
			},
			[ fields, onFieldsChange ]
		);

		/**
		 * サイドバーキャンセルハンドラー
		 */
		const handleCancelEdit = useCallback( () => {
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
