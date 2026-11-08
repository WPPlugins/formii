/**
 * FormPreview — Phase 16 T341 フォームビルダー リアルタイムプレビュー (US12)
 *
 * フォームビルダー管理画面内で、編集中のフォームをフロントエンドと
 * 同様のHTML要素として描画するプレビューコンポーネント。
 * フォームは送信不可（プレビューのみ）。
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.0.0
 */

import { __ } from '@wordpress/i18n';
import FormiiEmptyState from '../ui/EmptyState';
import { getFieldTypeInfo } from '../../data/fieldTypes';

/**
 * フィールドを実際のHTML要素として描画する
 *
 * @param {Object} props           コンポーネントプロパティ
 * @param {Object} props.field     フィールド設定
 * @param {Array}  props.allFields フォーム内の全フィールド一覧
 * @return {Element} プレビュー要素
 */
const PreviewField = ( { field, allFields = [] } ) => {
	const {
		id,
		type,
		label,
		placeholder = '',
		required = false,
		options = [],
		addressLabels = {},
	} = field;
	const inputId = `formii-preview-${ id }`;

	const labelEl = (
		<label className="formii-form-label" htmlFor={ inputId }>
			{ label }
			{ required && (
				<span
					className="formii-required"
					aria-label={ __( 'Required', 'formii' ) }
				>
					*
				</span>
			) }
		</label>
	);

	// 高度型（Formii Pro が registerFieldType で PreviewComponent を登録）は
	// レジストリの描画コンポーネントへ委譲する。無料コアには描画コードを持たない。
	const typeInfo = getFieldTypeInfo( type );
	if ( typeInfo.PreviewComponent ) {
		const PreviewComponent = typeInfo.PreviewComponent;
		return (
			<PreviewComponent
				field={ field }
				allFields={ allFields }
				inputId={ inputId }
				labelEl={ labelEl }
			/>
		);
	}

	let control;

	// 高度な入力コントロール型（Pro が PreviewControl を登録）は、標準ラッパー
	// （ラベル・必須マーク）は無料コアで描画し、コントロール部のみ委譲する。
	const PreviewControl = typeInfo.PreviewControl;
	if ( PreviewControl ) {
		control = (
			<PreviewControl
				field={ field }
				inputId={ inputId }
				allFields={ allFields }
				placeholder={ placeholder }
				required={ required }
				label={ label }
			/>
		);
	} else if ( type === 'textarea' ) {
		control = (
			<textarea
				id={ inputId }
				className="formii-form-textarea"
				placeholder={ placeholder }
				required={ required }
				aria-required={ required || undefined }
				rows={ 5 }
				readOnly
			/>
		);
	} else if ( type === 'select' ) {
		control = (
			<select
				id={ inputId }
				className="formii-form-select"
				required={ required }
				aria-required={ required || undefined }
			>
				<option value="">{ __( 'Please select', 'formii' ) }</option>
				{ ( options || [] ).map( ( opt, i ) => (
					<option key={ i } value={ opt.value }>
						{ opt.label }
					</option>
				) ) }
			</select>
		);
	} else if ( type === 'radio' || type === 'gender' ) {
		// 性別（gender）はラジオと同一表示（既定選択肢は追加時に投入済み）。
		control = (
			<div
				className="formii-radio-group"
				role="group"
				aria-labelledby={ `${ inputId }-legend` }
			>
				{ ( options || [] ).map( ( opt, i ) => (
					<label
						key={ i }
						htmlFor={ `${ inputId }-${ i }` }
						className="formii-radio-label"
					>
						<input
							id={ `${ inputId }-${ i }` }
							type="radio"
							name={ id }
							value={ opt.value }
							readOnly
						/>
						{ opt.label }
					</label>
				) ) }
			</div>
		);
	} else if ( type === 'email_confirm' ) {
		// メール入力＋確認用の再入力。フロント/サーバで一致を検証する。
		control = (
			<div className="formii-email-confirm">
				<input
					id={ inputId }
					type="email"
					className="formii-form-input"
					placeholder={ placeholder || 'example@example.com' }
					required={ required }
					aria-required={ required || undefined }
					readOnly
				/>
				<input
					type="email"
					className="formii-form-input formii-email-confirm__retype"
					placeholder={ __( 'Re-enter for confirmation', 'formii' ) }
					required={ required }
					aria-required={ required || undefined }
					readOnly
				/>
			</div>
		);
	} else if ( type === 'checkbox' ) {
		control = (
			<div className="formii-checkbox-group" role="group">
				{ ( options || [] ).map( ( opt, i ) => (
					<label
						key={ i }
						htmlFor={ `${ inputId }-${ i }` }
						className="formii-checkbox-label"
					>
						<input
							id={ `${ inputId }-${ i }` }
							type="checkbox"
							name={ id }
							value={ opt.value }
							readOnly
						/>
						{ opt.label }
					</label>
				) ) }
			</div>
		);
	} else if ( type === 'birthdate' ) {
		// 生年月日は 年/月/日 の 3 セレクト。年は降順（開始年〜終了年、既定 1900〜当年）。
		const currentYear = new Date().getFullYear();
		const yStart = parseInt( field.birthYearStart, 10 ) || 1900;
		const yEnd = parseInt( field.birthYearEnd, 10 ) || currentYear;
		const years = [];
		for ( let y = yEnd; y >= yStart; y-- ) {
			years.push( y );
		}
		const nums = ( n ) => Array.from( { length: n }, ( _, i ) => i + 1 );
		const parts = [
			{ opts: years, unit: __( 'Year', 'formii' ) },
			{ opts: nums( 12 ), unit: __( 'Month', 'formii' ) },
			{ opts: nums( 31 ), unit: __( 'Day', 'formii' ) },
		];
		control = (
			<div className="formii-birthdate-group" id={ inputId }>
				{ parts.map( ( part, idx ) => (
					<span key={ idx } className="formii-birthdate-part">
						<select
							className="formii-form-select"
							required={ required }
							aria-required={ required || undefined }
						>
							<option value="">--</option>
							{ part.opts.map( ( v ) => (
								<option key={ v } value={ v }>
									{ v }
								</option>
							) ) }
						</select>
						<span className="formii-birthdate-unit">
							{ part.unit }
						</span>
					</span>
				) ) }
			</div>
		);
	} else if ( type === 'name' || type === 'furigana' ) {
		// 姓・名（およびフリガナ）は 2 入力の複合フィールド。
		const subLabels = field.subLabels || {};
		const lastLabel =
			subLabels.last ||
			( type === 'furigana'
				? __( 'Last name (kana)', 'formii' )
				: __( 'Last name', 'formii' ) );
		const firstLabel =
			subLabels.first ||
			( type === 'furigana'
				? __( 'First name (kana)', 'formii' )
				: __( 'First name', 'formii' ) );
		const subPlaceholders = field.subPlaceholders || {};
		control = (
			<div className="formii-name-group" id={ inputId }>
				<div className="formii-name-part">
					<span className="formii-name-sublabel">{ lastLabel }</span>
					<input
						type="text"
						className="formii-form-input"
						placeholder={ subPlaceholders.last || '' }
						required={ required }
						aria-required={ required || undefined }
						readOnly
					/>
				</div>
				<div className="formii-name-part">
					<span className="formii-name-sublabel">{ firstLabel }</span>
					<input
						type="text"
						className="formii-form-input"
						placeholder={ subPlaceholders.first || '' }
						required={ required }
						aria-required={ required || undefined }
						readOnly
					/>
				</div>
			</div>
		);
	} else if ( type === 'postal_code' ) {
		control = (
			<div className="formii-postal-code-field" id={ inputId }>
				<div className="formii-postal-code-inner">
					<span className="formii-postal-code-prefix">〒</span>
					<input
						type="text"
						className="formii-form-input formii-postal-code-input"
						placeholder="000-0000"
						required={ required }
						aria-required={ required || undefined }
						readOnly
					/>
					<button type="button" disabled>
						{ __( 'Auto-fill address', 'formii' ) }
					</button>
				</div>
			</div>
		);
	} else if ( type === 'phone' ) {
		control = (
			<input
				id={ inputId }
				type="tel"
				className="formii-form-input"
				placeholder={ placeholder || '090-0000-0000' }
				required={ required }
				aria-required={ required || undefined }
				readOnly
			/>
		);
	} else if ( type === 'address' ) {
		const prefectures = [
			'北海道',
			'青森県',
			'岩手県',
			'宮城県',
			'秋田県',
			'山形県',
			'福島県',
			'茨城県',
			'栃木県',
			'群馬県',
			'埼玉県',
			'千葉県',
			'東京都',
			'神奈川県',
			'新潟県',
			'富山県',
			'石川県',
			'福井県',
			'山梨県',
			'長野県',
			'岐阜県',
			'静岡県',
			'愛知県',
			'三重県',
			'滋賀県',
			'京都府',
			'大阪府',
			'兵庫県',
			'奈良県',
			'和歌山県',
			'鳥取県',
			'島根県',
			'岡山県',
			'広島県',
			'山口県',
			'徳島県',
			'香川県',
			'愛媛県',
			'高知県',
			'福岡県',
			'佐賀県',
			'長崎県',
			'熊本県',
			'大分県',
			'宮崎県',
			'鹿児島県',
			'沖縄県',
		];
		const postalLabel =
			addressLabels.postal_code || __( 'Postal code', 'formii' );
		const prefLabel =
			addressLabels.prefecture || __( 'Prefecture', 'formii' );
		const cityLabel =
			addressLabels.city || __( 'City / Ward / Town', 'formii' );
		const townLabel =
			addressLabels.town || __( 'Town / Street address', 'formii' );
		const buildingLabel =
			addressLabels.building || __( 'Building / Room number', 'formii' );

		control = (
			<div className="formii-preview-address" id={ inputId }>
				{ /* 郵便番号（フロントと同じ並びにそろえる） */ }
				<div className="formii-preview-address__subfield">
					<span className="formii-preview-address__sublabel">
						{ postalLabel }
					</span>
					<input
						type="text"
						className="formii-form-input formii-preview-address__postal-code"
						placeholder="123-4567"
						readOnly
					/>
				</div>
				{ /* 都道府県 */ }
				<div className="formii-preview-address__subfield">
					<span className="formii-preview-address__sublabel">
						{ prefLabel }
					</span>
					<select
						className="formii-form-select formii-preview-address__prefecture"
						aria-label={ prefLabel }
						required={ required }
					>
						<option value="">
							{ __( 'Select prefecture', 'formii' ) }
						</option>
						{ prefectures.map( ( pref ) => (
							<option key={ pref } value={ pref }>
								{ pref }
							</option>
						) ) }
					</select>
				</div>
				{ /* 市区町村 */ }
				<div className="formii-preview-address__subfield">
					<span className="formii-preview-address__sublabel">
						{ cityLabel }
					</span>
					<input
						type="text"
						className="formii-form-input formii-preview-address__city"
						placeholder={ cityLabel }
						readOnly
					/>
				</div>
				{ /* 町名・番地 */ }
				<div className="formii-preview-address__subfield">
					<span className="formii-preview-address__sublabel">
						{ townLabel }
					</span>
					<input
						type="text"
						className="formii-form-input formii-preview-address__town"
						placeholder={ townLabel }
						readOnly
					/>
				</div>
				{ /* 建物名・部屋番号 */ }
				<div className="formii-preview-address__subfield">
					<span className="formii-preview-address__sublabel">
						{ buildingLabel }
					</span>
					<input
						type="text"
						className="formii-form-input formii-preview-address__building"
						placeholder={ buildingLabel }
						readOnly
					/>
				</div>
			</div>
		);
	} else if ( type === 'consent' ) {
		const privacyUrl = String( field.privacyUrl || '' ).trim();
		// URL があるときに既定文を使うと、リンクが文の後ろへ重ねて付くため {link} 入りの文にする。
		const consentText =
			field.consentText ||
			( privacyUrl
				? __( 'I agree to the {link}', 'formii' )
				: __( 'I agree to the Privacy Policy', 'formii' ) );
		control = (
			<label htmlFor={ inputId } className="formii-consent-label">
				<input
					id={ inputId }
					type="checkbox"
					className="formii-consent-checkbox"
					required={ required }
					readOnly
				/>
				<span className="formii-consent-text">
					{ privacyUrl ? (
						<>
							{ consentText.split( '{link}' )[ 0 ] }
							<a
								href={ privacyUrl }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __( 'Privacy Policy', 'formii' ) }
							</a>
							{ consentText.split( '{link}' )[ 1 ] || '' }
						</>
					) : (
						consentText.replace(
							'{link}',
							__( 'Privacy Policy', 'formii' )
						)
					) }
				</span>
			</label>
		);
	} else {
		// text, email, url など
		control = (
			<input
				id={ inputId }
				type={ type }
				className="formii-form-input"
				placeholder={ placeholder }
				required={ required }
				aria-required={ required || undefined }
				readOnly
			/>
		);
	}

	const isLabelless = type === 'hidden' || type === 'consent';

	return (
		<div className="formii-form-field">
			{ type !== 'radio' &&
				type !== 'checkbox' &&
				! isLabelless &&
				labelEl }
			{ type === 'radio' && (
				<span
					id={ `${ inputId }-legend` }
					className="formii-form-label"
				>
					{ label }
					{ required && (
						<span
							className="formii-required"
							aria-label={ __( 'Required', 'formii' ) }
						>
							*
						</span>
					) }
				</span>
			) }
			{ type === 'checkbox' && labelEl }
			{ control }
		</div>
	);
};

/**
 * FormPreview コンポーネント
 *
 * @param {Object} props
 * @param {Array}  props.fields       フィールド配列
 * @param {Object} props.formSettings フォーム設定（submitLabel 等）
 * @return {Element} プレビュー要素
 */
const FormPreview = ( { fields = [], formSettings = {} } ) => {
	const submitLabel = formSettings.submitLabel || __( 'Submit', 'formii' );

	return (
		<div className="formii-form-preview">
			{ /* プレビューバナー */ }
			<div
				className="formii-form-preview__banner"
				role="status"
				aria-live="polite"
			>
				<i className="fa-solid fa-eye" aria-hidden="true" />
				<span>
					{ __( 'Preview Mode', 'formii' ) }
					{ ' — ' }
					{ __(
						'Actual display may vary depending on your theme.',
						'formii'
					) }
				</span>
			</div>

			{ fields.length === 0 ? (
				<FormiiEmptyState
					icon="fa-solid fa-file-lines"
					title={ __( 'No fields added', 'formii' ) }
					description={ __(
						'Switch to the Fields tab to add fields and see a preview here.',
						'formii'
					) }
				/>
			) : (
				<div className="formii-form-preview__form-wrap">
					<form
						className="formii-form formii-form-preview__form"
						onSubmit={ ( e ) => e.preventDefault() }
						noValidate
					>
						{ fields.map( ( field ) => (
							<PreviewField
								key={ field.id }
								field={ field }
								allFields={ fields }
							/>
						) ) }

						<div className="formii-form-submit-wrapper">
							<button
								type="submit"
								className="formii-form-submit"
								disabled
								aria-disabled="true"
							>
								{ submitLabel }
							</button>
						</div>
					</form>
				</div>
			) }
		</div>
	);
};

export default FormPreview;
