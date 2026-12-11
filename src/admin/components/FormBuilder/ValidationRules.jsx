/**
 * バリデーションルールコンポーネント
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.0.0
 */

import { __ } from '@wordpress/i18n';

/**
 * バリデーションルールコンポーネント
 *
 * @param {Object}   props            - コンポーネントプロパティ
 * @param {Object}   props.validation - バリデーション設定
 * @param {string}   props.fieldType  - フィールドタイプ
 * @param {Function} props.onChange   - 変更ハンドラー
 * @return {Element} バリデーションルールコンポーネント
 */
const ValidationRules = ( { validation, fieldType, onChange } ) => {
	/**
	 * バリデーション値変更ハンドラー
	 * @param {string} key   変更するバリデーションキー
	 * @param {*}      value 変更後の値
	 */
	const handleChange = ( key, value ) => {
		onChange( {
			...validation,
			[ key ]: value,
		} );
	};

	// 文字数バリデーションはテキスト入力系フィールドのみ意味を持つ。
	// 評価・数値・日付・時刻・選択・ファイル・チェックボックス等では
	// 文字数の下限/上限は無意味なため表示しない。
	// email / email_confirm は型自体がメール形式を検証するため文字数は不要
	// （最小: 妥当なメールは必然的に一定長以上。最大: RFC 上限があり恣意的な
	//   上限は正当な長いアドレスを弾くリスク）。パターン検証と同じ理由で除外する。
	const LENGTH_VALIDATION_FIELD_TYPES = [
		'text',
		'textarea',
		'phone',
		'postal_code',
	];
	const showLengthValidation =
		LENGTH_VALIDATION_FIELD_TYPES.includes( fieldType );

	// 正規表現パターンは `text` のみに提供する。
	// email/email_confirm は型自体がメール形式を検証するため不要（二重・順序衝突の温床）。
	// textarea は複数行の自由記述で regex 制約がそぐわず、そもそも front で pattern 属性を
	// 出力しておらず検証も効かないため除外する。文字数（最小/最大）は各型で維持。
	const showPatternValidation = fieldType === 'text';

	// 表示できる設定項目が一つも無い場合は、バリデーションルール枠ごと非表示にする
	// （例: セレクト・ラジオ・チェックボックスなど文字数もパターンも持たない型）。
	const hasAnyValidationSetting =
		showLengthValidation || showPatternValidation || fieldType === 'file';
	if ( ! hasAnyValidationSetting ) {
		return null;
	}

	return (
		<div className="formii-validation-rules">
			{ /* サイドバー見出し（h2 #sidebar-title）の直下なので h3 にする */ }
			<h3 className="formii-validation-rules__title">
				<i className="fa-solid fa-list-check" aria-hidden="true" />
				{ __( 'Validation Rules', 'formii' ) }
			</h3>

			{ /* 最小文字数 */ }
			{ showLengthValidation && (
				<div className="formii-form-group">
					<label
						htmlFor="validation-min-length"
						className="formii-form-label"
					>
						{ __( 'Minimum Length', 'formii' ) }
					</label>
					<input
						id="validation-min-length"
						type="number"
						className="formii-form-input"
						min="0"
						value={ validation?.minLength || '' }
						onChange={ ( e ) =>
							handleChange(
								'minLength',
								e.target.value
									? parseInt( e.target.value, 10 )
									: null
							)
						}
						placeholder={ __( 'e.g., 2', 'formii' ) }
					/>
					<p className="formii-form-help">
						{ __(
							'Set the minimum required character length',
							'formii'
						) }
					</p>
				</div>
			) }

			{ /* 最大文字数 */ }
			{ showLengthValidation && (
				<div className="formii-form-group">
					<label
						htmlFor="validation-max-length"
						className="formii-form-label"
					>
						{ __( 'Maximum Length', 'formii' ) }
					</label>
					<input
						id="validation-max-length"
						type="number"
						className="formii-form-input"
						min="0"
						value={ validation?.maxLength || '' }
						onChange={ ( e ) =>
							handleChange(
								'maxLength',
								e.target.value
									? parseInt( e.target.value, 10 )
									: null
							)
						}
						placeholder={ __( 'e.g., 100', 'formii' ) }
					/>
					<p className="formii-form-help">
						{ __(
							'Set the maximum character length allowed',
							'formii'
						) }
					</p>
				</div>
			) }

			{ /* 正規表現パターン（＋パターン専用のカスタムエラーメッセージ） */ }
			{ showPatternValidation && (
				<div className="formii-form-group">
					<label
						htmlFor="validation-pattern"
						className="formii-form-label"
					>
						{ __( 'Regular Expression Pattern', 'formii' ) }
					</label>
					<input
						id="validation-pattern"
						type="text"
						className="formii-form-input"
						value={ validation?.pattern || '' }
						onChange={ ( e ) =>
							handleChange( 'pattern', e.target.value )
						}
						// eslint-disable-next-line @wordpress/i18n-hyphenated-range -- 正規表現の例のため、ハイフンをダッシュに置換してはならない。
						placeholder={ __(
							'e.g., ^[0-9]{3}-[0-9]{4}$',
							'formii'
						) }
					/>
					<p className="formii-form-help">
						{ __(
							'Enter a JavaScript regular expression pattern (without slashes)',
							'formii'
						) }
					</p>
					<details className="formii-form-details">
						<summary className="formii-form-summary">
							{ __( 'Pattern Examples', 'formii' ) }
						</summary>
						<ul className="formii-form-list">
							<li>
								<strong>
									{ __( 'Postal Code:', 'formii' ) }
								</strong>{ ' ' }
								<code>
									^\d{ '{3}' }-?\d{ '{4}' }$
								</code>
							</li>
							<li>
								<strong>
									{ __( 'Phone Number:', 'formii' ) }
								</strong>{ ' ' }
								<code>
									^\d{ '{2,4}' }-?\d{ '{2,4}' }-?\d{ '{4}' }$
								</code>
							</li>
							<li>
								<strong>
									{ __( 'Hiragana only:', 'formii' ) }
								</strong>{ ' ' }
								<code>^[ぁ-ん]+$</code>
							</li>
							<li>
								<strong>
									{ __( 'Katakana only:', 'formii' ) }
								</strong>{ ' ' }
								<code>^[ァ-ヶー]+$</code>
							</li>
							<li>
								<strong>
									{ __( 'Alphanumeric only:', 'formii' ) }
								</strong>{ ' ' }
								<code>^[a-zA-Z0-9]+$</code>
							</li>
						</ul>
					</details>

					{ /*
					 * カスタムエラーメッセージ。正規表現パターンに一致しない場合のみ
					 * 表示されるメッセージのため、パターン入力の直下にネストして配置する。
					 * 必須・文字数などのエラーには既定の定型メッセージが使われる。
					 */ }
					<div className="formii-validation-rules__pattern-message">
						<label
							htmlFor="validation-message"
							className="formii-form-label"
						>
							{ __(
								'Error message for pattern mismatch',
								'formii'
							) }
						</label>
						<textarea
							id="validation-message"
							className="formii-form-textarea"
							rows="2"
							value={ validation?.message || '' }
							onChange={ ( e ) =>
								handleChange( 'message', e.target.value )
							}
							placeholder={ __(
								'e.g., Please enter using hiragana only',
								'formii'
							) }
						/>
						<p className="formii-form-help">
							{ __(
								'Shown only when the input does not match the pattern above. Required and character-length errors use the standard messages.',
								'formii'
							) }
						</p>
					</div>
				</div>
			) }

			{ /* ファイルフィールド用の設定 */ }
			{ fieldType === 'file' && (
				<div className="formii-form-group">
					<label
						htmlFor="validation-file-types"
						className="formii-form-label"
					>
						{ __( 'Allowed File Types', 'formii' ) }
					</label>
					<input
						id="validation-file-types"
						type="text"
						className="formii-form-input"
						value={ validation?.acceptedFileTypes || '' }
						onChange={ ( e ) =>
							handleChange( 'acceptedFileTypes', e.target.value )
						}
						placeholder={ __( 'e.g., .jpg,.png,.pdf', 'formii' ) }
					/>
					<p className="formii-form-help">
						{ __(
							'Specify file extensions separated by commas. If left blank, only JPG, PNG, GIF, PDF, and Word files can be attached. Types that WordPress blocks, such as HTML, cannot be attached by visitors even if specified.',
							'formii'
						) }
					</p>

					<label
						htmlFor="validation-max-file-size"
						className="formii-form-label"
					>
						{ __( 'Maximum File Size (MB)', 'formii' ) }
					</label>
					<input
						id="validation-max-file-size"
						type="number"
						className="formii-form-input"
						min="0"
						step="0.1"
						value={ validation?.maxFileSize || '' }
						onChange={ ( e ) =>
							handleChange(
								'maxFileSize',
								e.target.value
									? parseFloat( e.target.value )
									: null
							)
						}
						placeholder={ __( 'e.g., 5', 'formii' ) }
					/>
					<p className="formii-form-help">
						{ __(
							'Specify the maximum uploadable file size in MB',
							'formii'
						) }
					</p>
				</div>
			) }
		</div>
	);
};

export default ValidationRules;
