/**
 * フィールド編集サイドバーコンポーネント
 *
 * User Story 9: フィールド編集の3カラムレイアウト表示
 * 右カラムに常時表示、フィールド選択時に編集フォームを表示
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.0.0
 */

import {
	useState,
	useEffect,
	useRef,
	useCallback,
	useSyncExternalStore,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import ValidationRules from './ValidationRules';
import {
	sanitizeMergeTag,
	suggestMergeTag,
	validateMergeTag,
	getFieldDataKey,
} from '../../utils/mergeTags';
import {
	getFieldTypeInfo,
	getFieldEditorPanels,
	subscribe,
	getRegistryVersion,
} from '../../data/fieldTypes';

/**
 * フィールド編集サイドバーコンポーネント
 *
 * 編集した内容は onChange でその場で親へ渡し、プレビューに反映する（「適用」ボタンは置かない）。
 *
 * @param {Object}   props          - コンポーネントプロパティ
 * @param {Object}   props.field    - 編集対象のフィールド
 * @param {Function} props.onClose  - パネルを閉じるハンドラー
 * @param {Array}    props.fields   - フォーム内の全フィールド一覧
 * @param {Function} props.onChange - フィールド変更時のコールバック
 * @return {Element} フィールド編集サイドバーコンポーネント
 */
const FieldEditorSidebar = ( { field, fields = [], onClose, onChange } ) => {
	// フィールドの編集状態
	const [ editedField, setEditedField ] = useState( field );
	const legacyKanaType = editedField.kanaOnly === false ? 'any' : 'katakana';

	// インラインバリデーションエラー。編集はその場で反映するため、入力のたびに判定して表示する。
	const errors = {
		label: ! ( editedField.label || '' ).trim()
			? __( 'Label is required', 'formii' )
			: '',
		options:
			[ 'select', 'radio', 'checkbox' ].includes( editedField.type ) &&
			( ! editedField.options || editedField.options.length === 0 )
				? __( 'Please add at least one option', 'formii' )
				: '',
		mergeTag:
			{
				invalid: __(
					'Use only letters, numbers, "_" and "-" (up to 50 characters).',
					'formii'
				),
				reserved: __(
					'This name is reserved for the email. Please use another name.',
					'formii'
				),
				duplicate: __(
					'Another field already uses this name. Please use another name.',
					'formii'
				),
			}[
				validateMergeTag(
					editedField.mergeTag || '',
					fields,
					editedField.id
				)
			] || '',
	};

	// 最初の入力フィールドへの参照
	const firstInputRef = useRef( null );

	// 最後に追加されたオプション入力への参照
	const lastOptionRef = useRef( null );
	const prevOptionCountRef = useRef( ( field.options || [] ).length );

	// Pro が registerFieldEditorPanel で登録した追加パネル（条件分岐等）を購読・取得する。
	useSyncExternalStore( subscribe, getRegistryVersion );
	const editorPanels = getFieldEditorPanels();

	/**
	 * 指定位置の追加パネルを描画する。
	 *
	 * @param {boolean} atEnd true のときサイドバー末尾（placement: 'end'）のパネルを描画する
	 * @return {Array<Element>} パネル要素の配列
	 */
	const renderEditorPanels = ( atEnd ) =>
		editorPanels
			.filter( ( panel ) => ( panel.placement === 'end' ) === atEnd )
			.map( ( panel ) => {
				const PanelComponent = panel.Component;
				return (
					<PanelComponent
						key={ panel.key }
						field={ editedField }
						onChange={ handleFieldChange }
						fields={ fields }
					/>
				);
			} );

	// fieldが変更されたら編集状態を更新し、最初の入力にフォーカス
	useEffect( () => {
		setEditedField( field );
		prevOptionCountRef.current = ( field.options || [] ).length;

		if ( firstInputRef.current ) {
			setTimeout( () => {
				// ツアーなどのモーダル（aria-modal）が開いている間はフォーカスを奪わない。
				const ownerDoc = firstInputRef.current?.ownerDocument;
				if ( ownerDoc?.querySelector( '[aria-modal="true"]' ) ) {
					return;
				}
				firstInputRef.current?.focus();
			}, 100 );
		}
	}, [ field ] );

	// オプションが追加されたら新しい入力にフォーカス
	useEffect( () => {
		const currentCount = ( editedField.options || [] ).length;
		if (
			currentCount > prevOptionCountRef.current &&
			lastOptionRef.current
		) {
			lastOptionRef.current.focus();
		}
		prevOptionCountRef.current = currentCount;
	}, [ editedField.options ] );

	/**
	 * フィールド値変更ハンドラー
	 *
	 * @param {string} key   - 変更対象のキー
	 * @param {*}      value - 新しい値
	 */
	const handleFieldChange = useCallback( ( key, value ) => {
		setEditedField( ( prev ) => ( { ...prev, [ key ]: value } ) );
	}, [] );

	/**
	 * ラベル変更ハンドラー
	 *
	 * 差し込み名が前のラベルから作った候補のままなら、新しいラベルに合わせて作り直す。
	 * 自分で書き換えた差し込み名と、空の差し込み名（既存の項目）は変えない。
	 *
	 * @param {string} label - 新しいラベル
	 */
	const handleLabelChange = ( label ) => {
		setEditedField( ( prev ) => {
			const next = { ...prev, label };
			if (
				prev.mergeTag &&
				prev.mergeTag === suggestMergeTag( prev.label, fields, prev.id )
			) {
				next.mergeTag = suggestMergeTag( label, fields, prev.id );
			}
			return next;
		} );
	};

	/**
	 * バリデーションルール変更ハンドラー
	 *
	 * @param {Object} validation - バリデーションルールオブジェクト
	 */
	const handleValidationChange = ( validation ) => {
		setEditedField( ( prev ) => ( {
			...prev,
			validation,
		} ) );
	};

	/**
	 * オプション変更ハンドラー
	 *
	 * @param {Array} options - オプション配列
	 */
	const handleOptionsChange = ( options ) => {
		setEditedField( ( prev ) => ( { ...prev, options } ) );
	};

	/**
	 * オプション追加ハンドラー
	 */
	const handleAddOption = () => {
		const newOption = {
			label: __( 'New Option', 'formii' ),
			value: `option_${ Date.now() }`,
		};
		handleOptionsChange( [ ...( editedField.options || [] ), newOption ] );
	};

	/**
	 * オプション削除ハンドラー
	 *
	 * @param {number} index - 削除対象のインデックス
	 */
	const handleDeleteOption = ( index ) => {
		const newOptions = editedField.options.filter(
			( _, i ) => i !== index
		);
		handleOptionsChange( newOptions );
	};

	/**
	 * オプション更新ハンドラー
	 *
	 * @param {number} index - 更新対象のインデックス
	 * @param {string} key   - 更新対象のキー
	 * @param {*}      value - 新しい値
	 */
	const handleUpdateOption = ( index, key, value ) => {
		const newOptions = editedField.options.map( ( opt, i ) =>
			i === index ? { ...opt, [ key ]: value } : opt
		);
		handleOptionsChange( newOptions );
	};

	/**
	 * Escキーでパネルを閉じる（編集内容は反映済みのまま残る）
	 */
	useEffect( () => {
		const handleEscape = ( e ) => {
			if ( e.key === 'Escape' ) {
				onClose();
			}
		};
		document.addEventListener( 'keydown', handleEscape );
		return () => document.removeEventListener( 'keydown', handleEscape );
	}, [ onClose ] );

	// 編集中の状態を親に通知し、その場でプレビューへ反映する
	useEffect( () => {
		if ( onChange ) {
			onChange( editedField );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ editedField ] );

	/**
	 * フィールドタイプの日本語ラベルを取得
	 *
	 * @param {string} fieldType - フィールドタイプ
	 * @return {string} 日本語ラベル
	 */
	const getFieldTypeLabel = ( fieldType ) => {
		const labels = {
			text: __( 'Text', 'formii' ),
			email: __( 'Email Address', 'formii' ),
			email_confirm: __( 'Email (with confirmation)', 'formii' ),
			textarea: __( 'Textarea', 'formii' ),
			checkbox: __( 'Checkbox', 'formii' ),
			radio: __( 'Radio Button', 'formii' ),
			select: __( 'Select', 'formii' ),
			gender: __( 'Gender', 'formii' ),
			file: __( 'File Attachment', 'formii' ),
			address: __( 'Address', 'formii' ),
			phone: __( 'Phone Number', 'formii' ),
			postal_code: __( 'Postal Code', 'formii' ),
			name: __( 'Full Name', 'formii' ),
			furigana: __( 'Furigana', 'formii' ),
			birthdate: __( 'Date of Birth', 'formii' ),
			consent: __( 'Consent', 'formii' ),
			date: __( 'Date', 'formii' ),
			time: __( 'Time', 'formii' ),
			datetime: __( 'Date & Time', 'formii' ),
			number: __( 'Number', 'formii' ),
			rating: __( 'Rating', 'formii' ),
			confirmation: __( 'Confirmation', 'formii' ),
			section: __( 'Section Header', 'formii' ),
			hidden: __( 'Hidden Field', 'formii' ),
		};
		return labels[ fieldType ] || __( 'Field', 'formii' );
	};

	// オプションフィールドかどうか（gender は radio 同様に選択肢を編集する）
	const hasOptions =
		editedField.type === 'select' ||
		editedField.type === 'radio' ||
		editedField.type === 'checkbox' ||
		editedField.type === 'gender';

	// 現在のプラン（無料）で扱えない Pro 型かどうか。Pro で作成したフォームを無料版で
	// 開いたケース。データは保持しつつ、設定の編集はさせず「Pro が必要」を明示する。
	const isProOnly = !! getFieldTypeInfo( editedField.type ).isProOnly;

	// 姓・名 / フリガナ（2 入力の複合フィールド）。プレースホルダー・既定値・
	// 標準バリデーションは出さず、サブラベル編集を提供する。
	const isNameComposite =
		editedField.type === 'name' || editedField.type === 'furigana';

	// プレースホルダー・既定値・標準バリデーションを出さない複合系
	// （姓名/フリガナ/生年月日）。
	const hidesBasicInputs =
		isNameComposite || editedField.type === 'birthdate';

	// プレースホルダー・既定値はテキスト入力系フィールドのための設定。
	// 星評価（rating）はテキストで初期値や例示を設定する対象がないため、
	// 複合系に加えて rating でもこれらの入力を出さない。
	const hidesTextValueInputs =
		hidesBasicInputs || editedField.type === 'rating';

	// セクション見出し（section）は入力ではなく表示専用（見出し＋区切り線）。
	// プレースホルダー・既定値・必須の各設定は意味を持たず、特に必須にすると
	// 送信時に値なしで必須エラーになるため、これらの設定自体を出さない。
	const isDisplayOnly = editedField.type === 'section';

	// 公開フォームに placeholder 属性を出力しないフィールド型。
	// 設定しても反映されないため、プレースホルダーの入力欄を出さない。
	const hidesPlaceholderInput = [
		'select',
		'radio',
		'checkbox',
		'gender',
		'hidden',
		'date',
		'time',
		'datetime',
		'file',
		'consent',
	].includes( editedField.type );

	return (
		<div
			className="formii-field-editor-sidebar"
			role="complementary"
			aria-label={ __( 'Field Settings', 'formii' ) }
		>
			{ /* ヘッダー */ }
			<div className="formii-sidebar__header">
				<div>
					<h2 id="sidebar-title" className="formii-sidebar__title">
						{ __( 'Field Settings', 'formii' ) }
					</h2>
					<p className="formii-sidebar__field-context">
						<span className="formii-sidebar__type-chip">
							{ getFieldTypeLabel( editedField.type ) }
						</span>
						{ editedField.label && (
							<span className="formii-sidebar__field-name">
								{ editedField.label }
							</span>
						) }
					</p>
				</div>
			</div>

			{ /* コンテンツ */ }
			<div className="formii-sidebar__content">
				{ isProOnly ? (
					/* Pro 無効化後に残った Pro 型の欄は編集フォームを出さず、編集できない理由だけを示す。
					   無料版では鍵・アップグレード誘導を出さない（specs/002 plan.md「無料版での Pro 機能の見せ方」）。 */
					<div
						className="formii-notice formii-notice--warning"
						role="note"
					>
						<i
							className="fa-solid fa-circle-info"
							aria-hidden="true"
						/>
						<div className="formii-notice__message">
							<strong>
								{ __(
									'This field requires Formii Pro',
									'formii'
								) }
							</strong>
							<p>
								{ __(
									'This field was created with Formii Pro. Its settings are preserved, but it cannot be edited while Formii Pro is inactive, and it is not shown on the public form.',
									'formii'
								) }
							</p>
						</div>
					</div>
				) : (
					<>
						{ /* ラベル */ }
						<div className="formii-form-group">
							<label
								htmlFor="field-label"
								className="formii-form-label"
							>
								{ __( 'Label', 'formii' ) }
								<span className="formii-form-required">*</span>
							</label>
							<input
								ref={ firstInputRef }
								id="field-label"
								type="text"
								className={ `formii-form-input${
									errors.label
										? ' formii-form-input--error'
										: ''
								}` }
								value={ editedField.label }
								onChange={ ( e ) =>
									handleLabelChange( e.target.value )
								}
								placeholder={ __( 'e.g. Name', 'formii' ) }
								aria-describedby={
									errors.label
										? 'field-label-error'
										: undefined
								}
								aria-invalid={ !! errors.label }
							/>
							{ errors.label && (
								<p
									id="field-label-error"
									className="formii-form-error"
									role="alert"
								>
									{ errors.label }
								</p>
							) }
						</div>

						{ /* 差し込み名（メールの件名・本文に回答を差し込むときの短い名前）*/ }
						{ ! isDisplayOnly && (
							<div className="formii-form-group">
								<label
									htmlFor="field-merge-tag"
									className="formii-form-label"
								>
									{ __( 'Merge name', 'formii' ) }
								</label>
								<input
									id="field-merge-tag"
									type="text"
									className={ `formii-form-input${
										errors.mergeTag
											? ' formii-form-input--error'
											: ''
									}` }
									value={ editedField.mergeTag || '' }
									onChange={ ( e ) =>
										handleFieldChange(
											'mergeTag',
											sanitizeMergeTag( e.target.value )
										)
									}
									placeholder={ getFieldDataKey(
										editedField
									) }
									aria-describedby={ `field-merge-tag-help${
										errors.mergeTag
											? ' field-merge-tag-error'
											: ''
									}` }
									aria-invalid={ !! errors.mergeTag }
								/>
								<p
									id="field-merge-tag-help"
									className="formii-form-help"
								>
									{ sprintf(
										/* translators: %s: 差し込みタグ（例: {company}） */
										__(
											'Write %s in an email subject or body to insert this answer.',
											'formii'
										),
										`{${
											( ! errors.mergeTag &&
												editedField.mergeTag ) ||
											getFieldDataKey( editedField )
										}}`
									) }
								</p>
								{ errors.mergeTag && (
									<p
										id="field-merge-tag-error"
										className="formii-form-error"
										role="alert"
									>
										{ errors.mergeTag }
									</p>
								) }
							</div>
						) }

						{ /* プレースホルダー（複合フィールド・星評価・見出し・placeholder を出力しない型は非表示）*/ }
						{ editedField.type !== 'address' &&
							! hidesTextValueInputs &&
							! isDisplayOnly &&
							! hidesPlaceholderInput && (
								<div className="formii-form-group">
									<label
										htmlFor="field-placeholder"
										className="formii-form-label"
									>
										{ __( 'Placeholder', 'formii' ) }
									</label>
									<input
										id="field-placeholder"
										type="text"
										className="formii-form-input"
										value={ editedField.placeholder || '' }
										onChange={ ( e ) =>
											handleFieldChange(
												'placeholder',
												e.target.value
											)
										}
										placeholder={ __(
											'e.g. John Smith',
											'formii'
										) }
									/>
								</div>
							) }

						{ /* デフォルト値（複合・ファイル・確認入力・星評価・見出しは非表示）*/ }
						{ editedField.type !== 'file' &&
							editedField.type !== 'address' &&
							! hidesTextValueInputs &&
							! isDisplayOnly &&
							editedField.type !== 'confirmation' && (
								<div className="formii-form-group">
									<label
										htmlFor="field-default"
										className="formii-form-label"
									>
										{ __( 'Default Value', 'formii' ) }
									</label>
									<input
										id="field-default"
										type="text"
										className="formii-form-input"
										value={ editedField.defaultValue || '' }
										onChange={ ( e ) =>
											handleFieldChange(
												'defaultValue',
												e.target.value
											)
										}
										aria-describedby={
											editedField.type === 'checkbox'
												? 'field-default-help'
												: undefined
										}
									/>
									{ /* チェックボックスは選択肢の値をカンマ区切りで複数指定できる */ }
									{ editedField.type === 'checkbox' && (
										<p
											id="field-default-help"
											className="formii-form-help"
										>
											{ __(
												'Enter option values separated by commas to check multiple options by default.',
												'formii'
											) }
										</p>
									) }
								</div>
							) }

						{ /* 必須フィールド（見出しは入力ではないため非表示）*/ }
						{ ! isDisplayOnly && (
							<div className="formii-form-group formii-form-group--checkbox">
								<label
									htmlFor="field-required"
									className="formii-form-checkbox"
								>
									<input
										id="field-required"
										type="checkbox"
										checked={ editedField.required }
										onChange={ ( e ) =>
											handleFieldChange(
												'required',
												e.target.checked
											)
										}
									/>
									<span>
										{ __(
											'Make this field required',
											'formii'
										) }
									</span>
								</label>
							</div>
						) }

						{ /* 住所: サブフィールドラベルのカスタマイズ */ }
						{ editedField.type === 'address' && (
							<div className="formii-form-group">
								{ /* サブフィールド一覧の見出し（個別入力に対応しないためlabelでなくspan） */ }
								<span className="formii-form-label">
									{ __( 'Subfield Labels', 'formii' ) }
								</span>
								<div className="formii-address-subfields">
									{ [
										{
											key: 'postal_code',
											defaultLabel: __(
												'Postal code',
												'formii'
											),
										},
										{
											key: 'prefecture',
											defaultLabel: __(
												'Prefecture',
												'formii'
											),
										},
										{
											key: 'city',
											defaultLabel: __(
												'City / Ward / Town',
												'formii'
											),
										},
										{
											key: 'town',
											defaultLabel: __(
												'Town / Street address',
												'formii'
											),
										},
										{
											key: 'building',
											defaultLabel: __(
												'Building / Room number',
												'formii'
											),
										},
									].map( ( { key, defaultLabel } ) => (
										<div
											key={ key }
											className="formii-address-subfield-row"
										>
											<span className="formii-address-subfield-name">
												{ defaultLabel }
											</span>
											<input
												type="text"
												className="formii-form-input formii-form-input--small"
												value={
													( editedField.addressLabels ||
														{} )[ key ] || ''
												}
												onChange={ ( e ) =>
													handleFieldChange(
														'addressLabels',
														{
															...( editedField.addressLabels ||
																{} ),
															[ key ]:
																e.target.value,
														}
													)
												}
												placeholder={ defaultLabel }
											/>
										</div>
									) ) }
								</div>
								<p className="formii-form-help">
									{ __(
										'Customize the label displayed above each subfield. Leave blank to use the default.',
										'formii'
									) }
								</p>
								<p className="formii-form-help formii-form-help--info">
									<i
										className="fa-solid fa-circle-info"
										aria-hidden="true"
									/>{ ' ' }
									{ __(
										'Prefecture is selected via dropdown (47 prefectures). City / Ward / Town auto-loads when a prefecture is selected.',
										'formii'
									) }
								</p>
							</div>
						) }

						{ /* 姓・名 / フリガナ: サブラベル編集＋カナ限定 */ }
						{ isNameComposite && (
							<>
								<div className="formii-form-group">
									{ /* サブフィールド一覧の見出し（個別入力に対応しないためlabelでなくspan） */ }
									<span className="formii-form-label">
										{ __( 'Subfield Labels', 'formii' ) }
									</span>
									<div className="formii-address-subfields">
										{ [
											{
												key: 'last',
												defaultLabel:
													editedField.type ===
													'furigana'
														? __(
																'Last name (kana)',
																'formii'
															)
														: __(
																'Last name',
																'formii'
															),
											},
											{
												key: 'first',
												defaultLabel:
													editedField.type ===
													'furigana'
														? __(
																'First name (kana)',
																'formii'
															)
														: __(
																'First name',
																'formii'
															),
											},
										].map( ( { key, defaultLabel } ) => (
											<div
												key={ key }
												className="formii-address-subfield-row"
											>
												<span className="formii-address-subfield-name">
													{ defaultLabel }
												</span>
												<input
													type="text"
													className="formii-form-input formii-form-input--small"
													value={
														( editedField.subLabels ||
															{} )[ key ] || ''
													}
													onChange={ ( e ) =>
														handleFieldChange(
															'subLabels',
															{
																...( editedField.subLabels ||
																	{} ),
																[ key ]:
																	e.target
																		.value,
															}
														)
													}
													placeholder={ defaultLabel }
												/>
											</div>
										) ) }
									</div>
									<p className="formii-form-help">
										{ __(
											'Customize the label displayed above each subfield. Leave blank to use the default.',
											'formii'
										) }
									</p>
								</div>
								{ /* 姓・名 / フリガナ: サブフィールドごとのプレースホルダー（任意） */ }
								<div className="formii-form-group">
									{ /* サブフィールド一覧の見出し（個別入力に対応しないためlabelでなくspan） */ }
									<span className="formii-form-label">
										{ __(
											'Subfield Placeholders',
											'formii'
										) }
									</span>
									<div className="formii-address-subfields">
										{ [
											{
												key: 'last',
												defaultLabel:
													editedField.type ===
													'furigana'
														? __(
																'Last name (kana)',
																'formii'
															)
														: __(
																'Last name',
																'formii'
															),
											},
											{
												key: 'first',
												defaultLabel:
													editedField.type ===
													'furigana'
														? __(
																'First name (kana)',
																'formii'
															)
														: __(
																'First name',
																'formii'
															),
											},
										].map( ( { key, defaultLabel } ) => (
											<div
												key={ key }
												className="formii-address-subfield-row"
											>
												<span className="formii-address-subfield-name">
													{ defaultLabel }
												</span>
												<input
													type="text"
													className="formii-form-input formii-form-input--small"
													value={
														( editedField.subPlaceholders ||
															{} )[ key ] || ''
													}
													onChange={ ( e ) =>
														handleFieldChange(
															'subPlaceholders',
															{
																...( editedField.subPlaceholders ||
																	{} ),
																[ key ]:
																	e.target
																		.value,
															}
														)
													}
													placeholder={ __(
														'Placeholder (optional)',
														'formii'
													) }
												/>
											</div>
										) ) }
									</div>
									<p className="formii-form-help">
										{ __(
											'Set placeholder text shown inside each subfield. Leave blank for none.',
											'formii'
										) }
									</p>
								</div>
								{ editedField.type === 'furigana' && (
									<div className="formii-form-group">
										<label
											htmlFor="field-kana-type"
											className="formii-form-label"
										>
											{ __( 'Character type', 'formii' ) }
										</label>
										<select
											id="field-kana-type"
											className="formii-form-select"
											value={
												[
													'katakana',
													'hiragana',
													'any',
												].includes(
													editedField.kanaType
												)
													? editedField.kanaType
													: legacyKanaType
											}
											onChange={ ( e ) => {
												handleFieldChange(
													'kanaType',
													e.target.value
												);
												handleFieldChange(
													'kanaOnly',
													e.target.value ===
														'katakana'
												);
											} }
										>
											<option value="katakana">
												{ __( 'Katakana', 'formii' ) }
											</option>
											<option value="hiragana">
												{ __( 'Hiragana', 'formii' ) }
											</option>
											<option value="any">
												{ __(
													'No restriction',
													'formii'
												) }
											</option>
										</select>
										<p className="formii-form-help">
											{ __(
												'Input in the other kana is converted automatically.',
												'formii'
											) }
										</p>
									</div>
								) }
							</>
						) }

						{ /* 生年月日: 年ドロップダウンの範囲 */ }
						{ editedField.type === 'birthdate' && (
							<div className="formii-form-group">
								{ /* 開始・終了2つの入力に対応する見出しのためlabelでなくspan */ }
								<span className="formii-form-label">
									{ __( 'Year Range', 'formii' ) }
								</span>
								<div className="formii-birthdate-range">
									<input
										type="number"
										className="formii-form-input formii-form-input--small"
										value={
											editedField.birthYearStart || ''
										}
										onChange={ ( e ) =>
											handleFieldChange(
												'birthYearStart',
												e.target.value
													? parseInt(
															e.target.value,
															10
														)
													: ''
											)
										}
										placeholder="1900"
										aria-label={ __(
											'Start year',
											'formii'
										) }
									/>
									<span className="formii-birthdate-range__sep">
										〜
									</span>
									<input
										type="number"
										className="formii-form-input formii-form-input--small"
										value={ editedField.birthYearEnd || '' }
										onChange={ ( e ) =>
											handleFieldChange(
												'birthYearEnd',
												e.target.value
													? parseInt(
															e.target.value,
															10
														)
													: ''
											)
										}
										placeholder={ String(
											new Date().getFullYear()
										) }
										aria-label={ __(
											'End year',
											'formii'
										) }
									/>
								</div>
								<p className="formii-form-help">
									{ __(
										'Range of years shown in the year dropdown. Leave the end year blank to use the current year.',
										'formii'
									) }
								</p>
							</div>
						) }

						{ /* 電話番号: 自動ハイフン挿入トグル */ }
						{ editedField.type === 'phone' && (
							<div className="formii-form-group formii-form-group--checkbox">
								<label
									htmlFor="field-auto-hyphen"
									className="formii-form-checkbox"
								>
									<input
										id="field-auto-hyphen"
										type="checkbox"
										checked={
											editedField.autoHyphen !== false
										}
										onChange={ ( e ) =>
											handleFieldChange(
												'autoHyphen',
												e.target.checked
											)
										}
									/>
									<span>
										{ __(
											'Auto-insert hyphens',
											'formii'
										) }
									</span>
								</label>
								<p className="formii-form-help">
									{ /* 電話番号の例であって数値の範囲ではない。ルールに従って
									   エンダッシュにすると「ハイフンを自動挿入する」という
									   説明と例が食い違うため、意図的に抑止する。 */ }
									{ /* eslint-disable-next-line @wordpress/i18n-hyphenated-range */ }
									{ __(
										'Automatically formats the phone number with hyphens (e.g. 090-0000-0000).',
										'formii'
									) }
								</p>
							</div>
						) }

						{ /* 住所: 郵便番号→住所オートフィルは Formii Pro（Small
				     Business 以上）の機能へ移設したため、無料コアでは案内を出さない。
				     Pro 有効時の案内は Pro 側が注入する。 */ }

						{ /* オプション設定（select/radio/checkbox） */ }
						{ hasOptions && (
							<div
								className="formii-form-group"
								aria-describedby={
									errors.options
										? 'field-options-error'
										: undefined
								}
							>
								{ /* 選択肢一覧の見出し（個別入力に対応しないためlabelでなくspan） */ }
								<span className="formii-form-label">
									{ __( 'Options', 'formii' ) }
									<span className="formii-form-required">
										*
									</span>
								</span>
								<div className="formii-options-list">
									{ ( editedField.options || [] ).map(
										( option, index ) => {
											const isLast =
												index ===
												( editedField.options || [] )
													.length -
													1;
											return (
												<div
													key={ index }
													className="formii-option-item"
												>
													<input
														ref={
															isLast
																? lastOptionRef
																: null
														}
														type="text"
														className="formii-form-input formii-form-input--small"
														value={ option.label }
														onChange={ ( e ) =>
															handleUpdateOption(
																index,
																'label',
																e.target.value
															)
														}
														placeholder={ __(
															'Display name',
															'formii'
														) }
													/>
													<input
														type="text"
														className="formii-form-input formii-form-input--small"
														value={ option.value }
														onChange={ ( e ) =>
															handleUpdateOption(
																index,
																'value',
																e.target.value
															)
														}
														placeholder={ __(
															'Value',
															'formii'
														) }
													/>
													<button
														type="button"
														className="formii-field-item__action-btn formii-field-item__action-btn--delete"
														onClick={ () =>
															handleDeleteOption(
																index
															)
														}
														aria-label={ __(
															'Delete option',
															'formii'
														) }
													>
														<i
															className="fa-solid fa-trash"
															aria-hidden="true"
														></i>
													</button>
												</div>
											);
										}
									) }
								</div>
								{ errors.options && (
									<p
										id="field-options-error"
										className="formii-form-error"
										role="alert"
									>
										{ errors.options }
									</p>
								) }
								<button
									type="button"
									className="formii-button formii-button--secondary"
									onClick={ handleAddOption }
								>
									{ __( '+ Add option', 'formii' ) }
								</button>
							</div>
						) }

						{ /* 同意チェックボックス: 同意文言・プライバシーポリシーURL */ }
						{ editedField.type === 'consent' && (
							<>
								<div className="formii-form-group">
									<label
										className="formii-form-label"
										htmlFor="consent-text"
									>
										{ __( 'Consent Text', 'formii' ) }
									</label>
									<input
										id="consent-text"
										type="text"
										className="formii-form-input"
										value={ editedField.consentText || '' }
										onChange={ ( e ) =>
											handleFieldChange(
												'consentText',
												e.target.value
											)
										}
										placeholder={ __(
											'I agree to the Privacy Policy',
											'formii'
										) }
									/>
									<p className="formii-form-help">
										{ __(
											'Use {link} to insert a link to the privacy policy.',
											'formii'
										) }
									</p>
								</div>
								<div className="formii-form-group">
									<label
										className="formii-form-label"
										htmlFor="privacy-url"
									>
										{ __( 'Privacy Policy URL', 'formii' ) }
									</label>
									<input
										id="privacy-url"
										type="url"
										className="formii-form-input"
										value={ editedField.privacyUrl || '' }
										onChange={ ( e ) =>
											handleFieldChange(
												'privacyUrl',
												e.target.value
											)
										}
										placeholder="https://example.com/privacy"
									/>
								</div>
							</>
						) }

						{ /* 高度型（Formii Pro が EditorComponent を登録）は委譲する。
				     無料コアには型別の編集 UI を持たない。 */ }
						{ ( () => {
							const info = getFieldTypeInfo( editedField.type );
							if ( ! info.EditorComponent ) {
								return null;
							}
							const EditorComponent = info.EditorComponent;
							return (
								<EditorComponent
									field={ editedField }
									onChange={ handleFieldChange }
									fields={ fields }
								/>
							);
						} )() }

						{ /* Pro が登録した型固有の追加パネル（フリガナ自動入力等）。型の設定のすぐ後ろに置く。 */ }
						{ renderEditorPanels( false ) }

						{ /* バリデーションルール（複合フィールドは非表示）*/ }
						{ editedField.type !== 'address' &&
							! hidesBasicInputs &&
							editedField.type !== 'section' &&
							editedField.type !== 'hidden' &&
							editedField.type !== 'confirmation' && (
								<ValidationRules
									validation={ editedField.validation }
									fieldType={ editedField.type }
									onChange={ handleValidationChange }
								/>
							) }

						{ /* Pro が登録した末尾配置のパネル（条件分岐等）。他フィールドに依存する設定のため最後に置く。 */ }
						{ renderEditorPanels( true ) }
					</>
				) }
			</div>

			{ /* フッター */ }
			<div className="formii-sidebar__footer">
				<button
					type="button"
					className="formii-button formii-button--secondary formii-sidebar__close"
					onClick={ onClose }
				>
					<i className="fa-solid fa-times" aria-hidden="true"></i>
					<span>{ __( 'Close', 'formii' ) }</span>
				</button>
			</div>
		</div>
	);
};

export default FieldEditorSidebar;
