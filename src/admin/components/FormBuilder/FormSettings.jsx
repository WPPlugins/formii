/**
 * フォーム設定パネルコンポーネント
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.0.0
 */

import { __, sprintf } from '@wordpress/i18n';
import { useRef, useSyncExternalStore } from '@wordpress/element';
import { findInvalidEmails } from '../../utils/emailList';
import { getMergeTagItems, getFieldTokens } from '../../utils/mergeTags';
import MergeTagInserter from './MergeTagInserter';
import {
	subscribeFormSettingsPanels,
	getFormSettingsPanelsVersion,
	getFormSettingsPanels,
} from '../../data/formSettingsPanels';

/**
 * 差し込まれた設定欄の描画枠。
 *
 * render をコンポーネントとして描くことで、設定欄内の hooks が
 * FormSettings 本体ではなく、設定欄ごとのインスタンスに属する。
 *
 * @param {Object} props       - コンポーネントプロパティ
 * @param {Object} props.panel - 設定欄の定義
 * @return {Element} 設定欄の中身
 */
const FormSettingsPanelSlot = ( { panel, ...props } ) => panel.render( props );

/**
 * フォーム設定パネルコンポーネント
 *
 * @param {Object}   props                  - コンポーネントプロパティ
 * @param {Object}   props.formSettings     - フォーム設定
 * @param {Function} props.onSettingsChange - 設定変更ハンドラー
 * @param {Object}   props.formConfig       - フォーム設定データ全体（差し込まれた設定欄へ渡す）
 * @param {Function} props.onConfigChange   - 差し込まれた設定欄の変更（form_config の最上位キーへのマージ）
 * @param {Object}   props.plan             - 現在のプラン（window.formiiAdmin.plan）
 * @param {number}   [props.formId]         - フォーム ID（差し込まれた設定欄へ渡す。新規作成中は未定義）
 * @param {Element}  [props.afterSubmit]    - 「基本設定」と「メール」の間に置く「送信後の動作」の節
 * @return {Element} フォーム設定パネルコンポーネント
 */
const FormSettings = ( {
	formSettings,
	onSettingsChange,
	formConfig = {},
	onConfigChange = () => {},
	plan = {},
	formId,
	afterSubmit = null,
} ) => {
	// Formii Pro が後から登録した設定欄も描けるよう、登録の版を購読する。
	useSyncExternalStore(
		subscribeFormSettingsPanels,
		getFormSettingsPanelsVersion
	);
	const panels = getFormSettingsPanels();

	// 差し込みタグの挿入先（ボタンを押したときのカーソル位置を読むため）。
	const autoReplySubjectRef = useRef( null );
	const autoReplyHeadingRef = useRef( null );
	const autoReplyBodyRef = useRef( null );
	const autoReplyClosingRef = useRef( null );
	const adminSubjectRef = useRef( null );

	// 項目の差し込み（差し込み名があればそれ、なければ従来の {項目ID}）。
	// 見出しなど値を持たない型は除く。置換は PHP の apply_auto_reply_placeholders() が行う。
	const fieldItems = getMergeTagItems( formConfig.fields );
	const fieldTokens = getFieldTokens( formConfig.fields );

	// 項目以外の差し込み。PHP が置換する名前に合わせる。
	const formNameItem = {
		key: 'form_name',
		token: '{form_name}',
		label: __( 'Form name', 'formii' ),
	};
	const senderItems = [
		{ key: 'name', token: '{name}', label: __( 'Sender name', 'formii' ) },
		{
			key: 'email',
			token: '{email}',
			label: __( 'Sender email', 'formii' ),
		},
	];
	const messageItem = {
		key: 'message',
		token: '{message}',
		label: __( 'Inquiry message', 'formii' ),
	};
	// 送信データを使う欄で置換されるタグ（旧来の名前も含む。警告を出さないため）。
	const legacyTokens = [ '{sender_name}', '{site_name}', '{inquiry_id}' ];
	const adminSubjectItems = [ formNameItem, ...senderItems, ...fieldItems ];
	const autoReplyItems = [
		...senderItems,
		messageItem,
		formNameItem,
		...fieldItems,
	];
	// 挿入ボタンは差し込み先の種類ごとにまとめる。並びは4つの欄で同じにする。
	const senderGroupLabel = __( 'Sender', 'formii' );
	const formGroupLabel = __( 'Form', 'formii' );
	const fieldGroupLabel = __( 'Fields', 'formii' );
	const formGroup = {
		key: 'form',
		label: formGroupLabel,
		items: [ formNameItem ],
	};
	const fieldGroup = {
		key: 'fields',
		label: fieldGroupLabel,
		items: fieldItems,
	};
	const autoReplySubjectGroups = [ formGroup ];
	const autoReplyGroups = [
		{
			key: 'sender',
			label: senderGroupLabel,
			items: [ ...senderItems, messageItem ],
		},
		formGroup,
		fieldGroup,
	];
	const adminSubjectGroups = [
		{ key: 'sender', label: senderGroupLabel, items: senderItems },
		formGroup,
		fieldGroup,
	];
	const autoReplyTokens = [
		...autoReplyItems.map( ( item ) => item.token ),
		...fieldTokens,
		...legacyTokens,
	];
	const adminSubjectTokens = [
		...adminSubjectItems.map( ( item ) => item.token ),
		messageItem.token,
		...fieldTokens,
		...legacyTokens,
	];

	/**
	 * 設定値変更ハンドラー
	 * @param {string} key   変更する設定キー
	 * @param {*}      value 変更後の値
	 */
	const handleChange = ( key, value ) => {
		onSettingsChange( {
			...formSettings,
			[ key ]: value,
		} );
	};

	// 設定は「基本設定」「送信後の動作」「メール」の3つの節に分ける。
	// 送信後の動作（サンクスページ）は呼び出し側が afterSubmit で渡す。
	return (
		<>
			<section
				className="formii-form-settings"
				aria-labelledby="formii-form-settings-basic-title"
			>
				<div className="formii-form-settings__header">
					<h3
						id="formii-form-settings-basic-title"
						className="formii-form-settings__title"
					>
						{ __( 'Basic Settings', 'formii' ) }
					</h3>
					<p className="formii-form-settings__description">
						{ __(
							'Basic behavior of the form, such as the submit button and the confirmation screen.',
							'formii'
						) }
					</p>
				</div>

				<div className="formii-form-settings__content">
					{ /* 送信ボタンテキスト */ }
					<div className="formii-form-group">
						<label
							htmlFor="submit-label"
							className="formii-form-label"
						>
							{ __( 'Submit Button Text', 'formii' ) }
						</label>
						<input
							id="submit-label"
							type="text"
							className="formii-form-input"
							value={ formSettings.submitLabel || '' }
							onChange={ ( e ) =>
								handleChange( 'submitLabel', e.target.value )
							}
							placeholder={ __( 'Submit', 'formii' ) }
						/>
						<p className="formii-form-help">
							{ __(
								'Text displayed on the form submit button',
								'formii'
							) }
						</p>
					</div>

					{ /* 確認画面の有効化 */ }
					<div className="formii-form-group formii-form-group--checkbox">
						<label
							htmlFor="enable-confirmation"
							className="formii-form-checkbox"
						>
							<input
								id="enable-confirmation"
								type="checkbox"
								checked={
									formSettings.enableConfirmation || false
								}
								onChange={ ( e ) =>
									handleChange(
										'enableConfirmation',
										e.target.checked
									)
								}
							/>
							<span>
								{ __( 'Enable confirmation screen', 'formii' ) }
							</span>
						</label>
						<p className="formii-form-help">
							{ __(
								'Show a confirmation screen before submission',
								'formii'
							) }
						</p>
					</div>

					{ /* 確認画面メッセージ（確認画面が有効な場合のみ）。
				     プレースホルダーには、空欄のとき公開側（form-confirmation.php）が出す既定の文を見せる。 */ }
					{ formSettings.enableConfirmation && (
						<div className="formii-form-group formii-form-group--indent">
							<label
								htmlFor="confirmation-message"
								className="formii-form-label"
							>
								{ __(
									'Confirmation Screen Message',
									'formii'
								) }
							</label>
							<textarea
								id="confirmation-message"
								className="formii-form-textarea"
								rows="4"
								value={ formSettings.confirmationMessage || '' }
								onChange={ ( e ) =>
									handleChange(
										'confirmationMessage',
										e.target.value
									)
								}
								placeholder={ `${ __(
									'Please check the details below before submitting.',
									'formii'
								) }\n${ __(
									'If you need to make changes, click the Back button.',
									'formii'
								) }` }
							/>
							<p className="formii-form-help">
								{ __(
									'Message displayed on the confirmation screen before submission',
									'formii'
								) }
								<br />
								{ __(
									'If left blank, the default message shown in the box is used.',
									'formii'
								) }
							</p>
						</div>
					) }
				</div>

				{ /* Formii Pro などが registerFormSettingsPanel で差し込んだ設定欄（受付期間・定員など） */ }
				{ panels.map( ( panel ) => (
					<section
						key={ panel.id }
						className="formii-form-settings__panel"
						aria-labelledby={ `formii-form-settings-panel-${ panel.id }` }
					>
						<h4
							id={ `formii-form-settings-panel-${ panel.id }` }
							className="formii-form-settings__panel-title"
						>
							{ panel.title }
							{ typeof panel.renderBadge === 'function' &&
								panel.renderBadge( { plan } ) }
						</h4>
						<FormSettingsPanelSlot
							panel={ panel }
							formConfig={ formConfig }
							onChange={ onConfigChange }
							plan={ plan }
							formId={ formId }
						/>
					</section>
				) ) }
			</section>

			{ afterSubmit }

			<section
				className="formii-form-settings"
				aria-labelledby="formii-form-settings-email-title"
			>
				<div className="formii-form-settings__header">
					<h3
						id="formii-form-settings-email-title"
						className="formii-form-settings__title"
					>
						{ __( 'Email', 'formii' ) }
					</h3>
					<p className="formii-form-settings__description">
						{ __(
							'Auto-reply email to the sender and notification email to the administrator.',
							'formii'
						) }
					</p>
				</div>

				<div className="formii-form-settings__content">
					{ /* 自動返信メール */ }
					<div className="formii-form-group formii-form-group--checkbox">
						<label
							htmlFor="enable-auto-reply"
							className="formii-form-checkbox"
						>
							<input
								id="enable-auto-reply"
								type="checkbox"
								checked={
									formSettings.enableAutoReply || false
								}
								onChange={ ( e ) =>
									handleChange(
										'enableAutoReply',
										e.target.checked
									)
								}
							/>
							<span>
								{ __( 'Send auto-reply email', 'formii' ) }
							</span>
						</label>
						<p className="formii-form-help">
							{ __(
								'Send an auto-reply email to the sender',
								'formii'
							) }
						</p>
					</div>

					{ /* 自動返信メール件名 */ }
					{ formSettings.enableAutoReply && (
						<div className="formii-form-group formii-form-group--indent">
							<label
								htmlFor="auto-reply-subject"
								className="formii-form-label"
							>
								{ __( 'Auto-reply Email Subject', 'formii' ) }
							</label>
							<input
								id="auto-reply-subject"
								ref={ autoReplySubjectRef }
								type="text"
								className="formii-form-input"
								value={ formSettings.autoReplySubject || '' }
								onChange={ ( e ) =>
									handleChange(
										'autoReplySubject',
										e.target.value
									)
								}
								placeholder={ __(
									'Thank you for your inquiry',
									'formii'
								) }
							/>
							<p className="formii-form-help">
								{ __(
									'The site name is added to the beginning of the subject automatically, like "[Site Name] Subject". You do not need to include it.',
									'formii'
								) }
							</p>
							<MergeTagInserter
								inputRef={ autoReplySubjectRef }
								value={ formSettings.autoReplySubject }
								onChange={ ( value ) =>
									handleChange( 'autoReplySubject', value )
								}
								groups={ autoReplySubjectGroups }
								knownTokens={ [ '{form_name}', '{site_name}' ] }
								id="auto-reply-subject-tags"
							/>
						</div>
					) }

					{ /* 自動返信メール見出し */ }
					{ formSettings.enableAutoReply && (
						<div className="formii-form-group formii-form-group--indent">
							<label
								htmlFor="auto-reply-heading"
								className="formii-form-label"
							>
								{ __( 'Auto-reply Email Heading', 'formii' ) }
							</label>
							<input
								id="auto-reply-heading"
								ref={ autoReplyHeadingRef }
								type="text"
								className="formii-form-input"
								value={ formSettings.autoReplyHeading || '' }
								onChange={ ( e ) =>
									handleChange(
										'autoReplyHeading',
										e.target.value
									)
								}
								placeholder={ __(
									'Thank you for your inquiry',
									'formii'
								) }
							/>
							<p className="formii-form-help">
								{ __(
									'Shown at the top of the email. Leave empty to use the default text.',
									'formii'
								) }
							</p>
							<MergeTagInserter
								inputRef={ autoReplyHeadingRef }
								value={ formSettings.autoReplyHeading }
								onChange={ ( value ) =>
									handleChange( 'autoReplyHeading', value )
								}
								groups={ autoReplyGroups }
								knownTokens={ autoReplyTokens }
								id="auto-reply-heading-tags"
							/>
						</div>
					) }

					{ /* 自動返信メール本文 */ }
					{ formSettings.enableAutoReply && (
						<div className="formii-form-group formii-form-group--indent">
							<label
								htmlFor="auto-reply-body"
								className="formii-form-label"
							>
								{ __( 'Auto-reply Email Body', 'formii' ) }
							</label>
							<textarea
								id="auto-reply-body"
								ref={ autoReplyBodyRef }
								className="formii-form-textarea"
								rows="6"
								value={ formSettings.autoReplyBody || '' }
								onChange={ ( e ) =>
									handleChange(
										'autoReplyBody',
										e.target.value
									)
								}
								placeholder={
									/* textarea の placeholder なので \n は実際に改行として
								   描画される。HTML 本文のように空白へ潰れないため、
								   訳文でも改行を保ってよい。 */
									// eslint-disable-next-line @wordpress/i18n-no-collapsible-whitespace -- 複数行プレースホルダーとして意図的な改行。
									__(
										'Thank you for your inquiry.\nWe will review your message and get back to you soon.',
										'formii'
									)
								}
							/>
							<MergeTagInserter
								inputRef={ autoReplyBodyRef }
								value={ formSettings.autoReplyBody }
								onChange={ ( value ) =>
									handleChange( 'autoReplyBody', value )
								}
								groups={ autoReplyGroups }
								knownTokens={ autoReplyTokens }
								id="auto-reply-body-tags"
							/>
						</div>
					) }

					{ /* 自動返信メール結び文 */ }
					{ formSettings.enableAutoReply && (
						<div className="formii-form-group formii-form-group--indent">
							<label
								htmlFor="auto-reply-closing"
								className="formii-form-label"
							>
								{ __( 'Auto-reply Closing Text', 'formii' ) }
							</label>
							<textarea
								id="auto-reply-closing"
								ref={ autoReplyClosingRef }
								className="formii-form-textarea"
								rows="3"
								value={ formSettings.autoReplyClosing || '' }
								onChange={ ( e ) =>
									handleChange(
										'autoReplyClosing',
										e.target.value
									)
								}
								placeholder={
									// eslint-disable-next-line @wordpress/i18n-no-collapsible-whitespace -- 同上。複数行プレースホルダー。
									__(
										'We will review your inquiry and a representative will contact you shortly.\nThank you for your patience.',
										'formii'
									)
								}
							/>
							<p className="formii-form-help">
								{ __(
									'Shown after the submitted content. Leave empty to use the default text.',
									'formii'
								) }
							</p>
							<MergeTagInserter
								inputRef={ autoReplyClosingRef }
								value={ formSettings.autoReplyClosing }
								onChange={ ( value ) =>
									handleChange( 'autoReplyClosing', value )
								}
								groups={ autoReplyGroups }
								knownTokens={ autoReplyTokens }
								id="auto-reply-closing-tags"
							/>
						</div>
					) }

					{ /* 管理者通知メール */ }
					<div className="formii-form-group">
						<label
							htmlFor="admin-email"
							className="formii-form-label"
						>
							{ __( 'Notification Email Address', 'formii' ) }
						</label>
						<input
							id="admin-email"
							type="email"
							className="formii-form-input"
							value={ formSettings.adminEmail || '' }
							onChange={ ( e ) =>
								handleChange( 'adminEmail', e.target.value )
							}
							placeholder={ __( 'admin@example.com', 'formii' ) }
						/>
						<p className="formii-form-help">
							{ __(
								'Email address to receive inquiry notifications (comma-separated for multiple)',
								'formii'
							) }
						</p>
					</div>

					{ /* 管理者通知の件名（差し込みは自動返信の本文と同じ書式） */ }
					<div className="formii-form-group">
						<label
							htmlFor="admin-subject"
							className="formii-form-label"
						>
							{ __( 'Notification Email Subject', 'formii' ) }
						</label>
						<input
							id="admin-subject"
							ref={ adminSubjectRef }
							type="text"
							className="formii-form-input"
							value={ formSettings.adminSubject || '' }
							onChange={ ( e ) =>
								handleChange( 'adminSubject', e.target.value )
							}
							placeholder={ __(
								'New inquiry received',
								'formii'
							) }
							aria-describedby="admin-subject-help"
						/>
						<p id="admin-subject-help" className="formii-form-help">
							{ __(
								'Leave empty to use the default subject. The site name is added to the beginning automatically.',
								'formii'
							) }
						</p>
						<MergeTagInserter
							inputRef={ adminSubjectRef }
							value={ formSettings.adminSubject }
							onChange={ ( value ) =>
								handleChange( 'adminSubject', value )
							}
							groups={ adminSubjectGroups }
							knownTokens={ adminSubjectTokens }
							id="admin-subject-tags"
						/>
					</div>

					{ /* 管理者通知の CC・BCC（カンマ区切り。形式の合わないアドレスはその場で知らせる） */ }
					{ [
						{
							key: 'adminCc',
							id: 'admin-cc',
							label: __( 'Notification Email CC', 'formii' ),
						},
						{
							key: 'adminBcc',
							id: 'admin-bcc',
							label: __( 'Notification Email BCC', 'formii' ),
						},
					].map( ( copy ) => {
						const invalid = findInvalidEmails(
							formSettings[ copy.key ]
						);
						return (
							<div className="formii-form-group" key={ copy.key }>
								<label
									htmlFor={ copy.id }
									className="formii-form-label"
								>
									{ copy.label }
								</label>
								<input
									id={ copy.id }
									type="text"
									inputMode="email"
									className="formii-form-input"
									value={ formSettings[ copy.key ] || '' }
									onChange={ ( e ) =>
										handleChange( copy.key, e.target.value )
									}
									placeholder="cc@example.com"
									aria-invalid={ invalid.length > 0 }
									aria-describedby={ `${ copy.id }-help` }
								/>
								<p
									id={ `${ copy.id }-help` }
									className="formii-form-help"
								>
									{ invalid.length > 0
										? sprintf(
												/* translators: %s: 形式の合わないメールアドレス（カンマ区切り） */
												__(
													'This email address is not valid: %s',
													'formii'
												),
												invalid.join( ', ' )
											)
										: __(
												'Optional. Separate multiple addresses with commas.',
												'formii'
											) }
								</p>
							</div>
						);
					} ) }

					{ /* スパム対策（ハニーポット / reCAPTCHA 等）は Formii Pro が提供する */ }
				</div>
			</section>
		</>
	);
};

export default FormSettings;
