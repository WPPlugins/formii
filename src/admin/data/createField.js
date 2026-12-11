/**
 * フィールドの既定値を生成
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import { __ } from '@wordpress/i18n';

/**
 * フィールドタイプのデフォルトラベルを取得
 * @param {string} fieldType フィールドタイプ
 */
export const getDefaultFieldLabel = ( fieldType ) => {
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

export const createField = ( fieldType, overrides = {} ) => {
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

	return {
		id: `field_${ Date.now() }_${ Math.random().toString( 36 ).substr( 2, 9 ) }`,
		type: fieldType,
		label: getDefaultFieldLabel( fieldType ),
		placeholder: '',
		defaultValue: '',
		required: false,
		validation: defaultValidation,
		options: defaultOptions,
		...( subLabels ? { subLabels } : {} ),
		...( subPlaceholders ? { subPlaceholders } : {} ),
		...( kanaOnly !== undefined ? { kanaType: 'katakana', kanaOnly } : {} ),
		// 生年月日は開始年の既定を投入（終了年は未指定＝当年扱い）。
		...( fieldType === 'birthdate' ? { birthYearStart: 1900 } : {} ),
		...overrides,
	};
};
