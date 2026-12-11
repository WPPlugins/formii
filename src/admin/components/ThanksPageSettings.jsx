/**
 * サンクスページ設定コンポーネント
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.0.0
 */

import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * URLバリデーション関数
 *
 * @param {string} url - 検証するURL
 * @return {boolean} URLが有効かどうか
 */
const validateUrl = ( url ) => {
	if ( ! url || url.trim() === '' ) {
		return true; // 空文字列は許可
	}

	try {
		const urlObj = new URL( url );
		// http, https のみ許可（javascript:, data: などの危険なプロトコルを除外）
		return urlObj.protocol === 'http:' || urlObj.protocol === 'https:';
	} catch {
		return false;
	}
};

/**
 * サンクスページ設定コンポーネント
 *
 * @param {Object}   props                   - コンポーネントプロパティ
 * @param {string}   props.thanksPageType    - サンクスページタイプ ('message' | 'redirect')
 * @param {string}   props.thanksPageUrl     - リダイレクトURL
 * @param {string}   props.thanksPageMessage - 完了メッセージ
 * @param {Function} props.onSettingsChange  - 設定変更時のコールバック
 * @return {Element} サンクスページ設定コンポーネント
 */
const ThanksPageSettings = ( {
	thanksPageType = 'message',
	thanksPageUrl = '',
	thanksPageMessage = '',
	onSettingsChange,
} ) => {
	const [ type, setType ] = useState( thanksPageType );
	const [ url, setUrl ] = useState( thanksPageUrl );
	const [ message, setMessage ] = useState(
		thanksPageMessage || __( 'Thank you for your inquiry.', 'formii' )
	);
	const [ urlError, setUrlError ] = useState( '' );
	const [ messageError, setMessageError ] = useState( '' );

	// 初期値の設定
	useEffect( () => {
		setType( thanksPageType );
		setUrl( thanksPageUrl );
		setMessage(
			thanksPageMessage || __( 'Thank you for your inquiry.', 'formii' )
		);
	}, [ thanksPageType, thanksPageUrl, thanksPageMessage ] );

	/**
	 * サンクスページタイプ変更ハンドラー
	 * @param {string} newType 変更後のタイプ（'message' | 'redirect'）
	 */
	const handleTypeChange = ( newType ) => {
		setType( newType );
		setUrlError( '' );
		setMessageError( '' );

		// 親コンポーネントに変更を通知
		if ( onSettingsChange ) {
			onSettingsChange( {
				thanksPageType: newType,
				thanksPageUrl: url,
				thanksPageMessage: message,
			} );
		}
	};

	/**
	 * URL変更ハンドラー（リアルタイムバリデーション）
	 * @param {Event} e input要素のchangeイベント
	 */
	const handleUrlChange = ( e ) => {
		const newUrl = e.target.value;
		setUrl( newUrl );

		// URLバリデーション
		if ( newUrl && ! validateUrl( newUrl ) ) {
			setUrlError(
				__(
					'Please enter a valid URL format (http:// or https://)',
					'formii'
				)
			);
		} else {
			setUrlError( '' );
		}

		// 親コンポーネントに変更を通知
		if ( onSettingsChange ) {
			onSettingsChange( {
				thanksPageType: type,
				thanksPageUrl: newUrl,
				thanksPageMessage: message,
			} );
		}
	};

	/**
	 * メッセージ変更ハンドラー（最大1000文字）
	 * @param {Event} e textarea要素のchangeイベント
	 */
	const handleMessageChange = ( e ) => {
		const newMessage = e.target.value;

		// 最大1000文字制限
		if ( newMessage.length > 1000 ) {
			setMessageError(
				__( 'Message must be 1000 characters or less', 'formii' )
			);
			return;
		}

		setMessage( newMessage );
		setMessageError( '' );

		// 親コンポーネントに変更を通知
		if ( onSettingsChange ) {
			onSettingsChange( {
				thanksPageType: type,
				thanksPageUrl: url,
				thanksPageMessage: newMessage,
			} );
		}
	};

	return (
		// 設定タブの3つの節のうち「送信後の動作」にあたる。
		<section
			className="formii-thanks-page-settings"
			aria-labelledby="formii-thanks-page-settings-title"
		>
			<h3
				id="formii-thanks-page-settings-title"
				className="formii-thanks-page-settings__title"
			>
				{ __( 'After Submission', 'formii' ) }
			</h3>
			<p className="formii-thanks-page-settings__description">
				{ __(
					'Select how to display after form submission.',
					'formii'
				) }
			</p>

			{ /* サンクスページタイプ選択（ラジオボタン） */ }
			<div
				className="formii-thanks-page-settings__group"
				role="radiogroup"
				aria-labelledby="formii-thanks-page-type-label"
			>
				<p
					id="formii-thanks-page-type-label"
					className="formii-thanks-page-settings__legend"
				>
					{ __( 'Display Method', 'formii' ) }
				</p>

				<div className="formii-thanks-page-settings__radio-group">
					<label
						htmlFor="formii-thanks-page-type-message"
						className="formii-thanks-page-settings__radio-label"
					>
						<input
							id="formii-thanks-page-type-message"
							type="radio"
							name="thanksPageType"
							value="message"
							checked={ type === 'message' }
							onChange={ () => handleTypeChange( 'message' ) }
							className="formii-thanks-page-settings__radio"
						/>
						<span className="formii-thanks-page-settings__radio-text">
							{ __( 'Display message on same page', 'formii' ) }
						</span>
					</label>

					<label
						htmlFor="formii-thanks-page-type-redirect"
						className="formii-thanks-page-settings__radio-label"
					>
						<input
							id="formii-thanks-page-type-redirect"
							type="radio"
							name="thanksPageType"
							value="redirect"
							checked={ type === 'redirect' }
							onChange={ () => handleTypeChange( 'redirect' ) }
							className="formii-thanks-page-settings__radio"
						/>
						<span className="formii-thanks-page-settings__radio-text">
							{ __( 'Redirect to dedicated page', 'formii' ) }
						</span>
					</label>
				</div>
			</div>

			{ /* type='redirect'時にURL入力フィールド表示 */ }
			{ type === 'redirect' && (
				<div className="formii-thanks-page-settings__field">
					<label
						htmlFor="formii-thanks-page-url"
						className="formii-thanks-page-settings__label"
					>
						{ __( 'Redirect URL', 'formii' ) }
					</label>
					<input
						id="formii-thanks-page-url"
						type="url"
						value={ url }
						onChange={ handleUrlChange }
						placeholder="https://example.com/thanks/"
						className={ `formii-thanks-page-settings__input ${
							urlError
								? 'formii-thanks-page-settings__input--error'
								: ''
						}` }
						aria-invalid={ urlError ? 'true' : 'false' }
						aria-describedby={
							urlError
								? 'formii-thanks-page-url-error'
								: undefined
						}
					/>
					{ urlError && (
						<p
							id="formii-thanks-page-url-error"
							className="formii-thanks-page-settings__error"
							role="alert"
							aria-live="polite"
						>
							{ urlError }
						</p>
					) }
					<p className="formii-thanks-page-settings__help">
						{ __(
							'Enter URL starting with http:// or https://',
							'formii'
						) }
					</p>
					{ /* 自動返信を上限で止めたときに付くパラメータと、お知らせの出し方 */ }
					<p className="formii-thanks-page-settings__help">
						{ __(
							'If the auto-reply was not sent because many inquiries were received in a short period, "formii_notice=auto_reply_limited" is added to this URL. For a page on this site, place the [formii_notice] shortcode on the page to show the notice. For an external page, read this parameter and show the notice yourself.',
							'formii'
						) }
					</p>
				</div>
			) }

			{ /* type='message'時にメッセージ入力フィールド表示 */ }
			{ type === 'message' && (
				<div className="formii-thanks-page-settings__field">
					<label
						htmlFor="formii-thanks-page-message"
						className="formii-thanks-page-settings__label"
					>
						{ __( 'Completion Message', 'formii' ) }
					</label>
					<textarea
						id="formii-thanks-page-message"
						value={ message }
						onChange={ handleMessageChange }
						rows={ 5 }
						maxLength={ 1000 }
						className={ `formii-thanks-page-settings__textarea ${
							messageError
								? 'formii-thanks-page-settings__textarea--error'
								: ''
						}` }
						aria-invalid={ messageError ? 'true' : 'false' }
						aria-describedby="formii-thanks-page-message-help formii-thanks-page-message-count"
					/>
					<div className="formii-thanks-page-settings__meta">
						<p
							id="formii-thanks-page-message-help"
							className="formii-thanks-page-settings__help"
						>
							{ __( 'HTML tags can be used.', 'formii' ) }
						</p>
						<p
							id="formii-thanks-page-message-count"
							className="formii-thanks-page-settings__character-count"
						>
							{ message.length } / 1000
						</p>
					</div>
					{ messageError && (
						<p
							className="formii-thanks-page-settings__error"
							role="alert"
							aria-live="polite"
						>
							{ messageError }
						</p>
					) }
				</div>
			) }
		</section>
	);
};

export default ThanksPageSettings;
