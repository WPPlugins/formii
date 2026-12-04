/**
 * カンマ区切りのメールアドレス欄（管理者通知の CC・BCC など）の検査
 *
 * サーバー側（Formii_Sanitizer::sanitize_email_list）は is_email() を通らない
 * アドレスを捨てて保存する。黙って消えないよう、保存の前に画面で知らせるために使う。
 * 判定はサーバーと食い違わないよう、WordPress の is_email() と同じ規則で行う。
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.10.0
 */

// 引用符とバッククォートは \x27・\x60 で書く（文言検査のテストが文字列の始まりと誤認しないように）。
const LOCAL_PATTERN = /^[a-zA-Z0-9!#$%&\x27*+\/=?^_\x60{|}~.-]+$/;
const LABEL_PATTERN = /^[a-z0-9-]+$/i;

/**
 * 前後の空白を除く。JS の \s は全角スペース（U+3000）も含むため、サーバー側の区切り処理と揃う。
 *
 * @param {string} text 文字列
 * @return {string} 前後の空白を除いた文字列
 */
const trimSpaces = ( text ) => text.replace( /^\s+|\s+$/g, '' );

/**
 * WordPress の is_email() と同じ規則でアドレスを判定する。
 *
 * @param {string} email メールアドレス
 * @return {boolean} 形式が正しければ true
 */
export const isValidEmail = ( email ) => {
	if ( typeof email !== 'string' || email.length < 6 ) {
		return false;
	}
	const at = email.indexOf( '@', 1 );
	if ( at === -1 ) {
		return false;
	}
	if ( ! LOCAL_PATTERN.test( email.slice( 0, at ) ) ) {
		return false;
	}
	const domain = email.slice( at + 1 );
	if ( domain.includes( '..' ) ) {
		return false;
	}
	if ( /^[\s.]|[\s.]$/.test( domain ) ) {
		return false;
	}
	const labels = domain.split( '.' );
	if ( labels.length < 2 ) {
		return false;
	}
	return labels.every(
		( label ) =>
			! /^[\s-]|[\s-]$/.test( label ) && LABEL_PATTERN.test( label )
	);
};

/**
 * カンマ（または改行）区切りの値から、形式に合わないアドレスを返す。
 *
 * 空欄・空要素は対象外（空欄は「付けない」の意味）。
 *
 * @param {string} value カンマ区切りのメールアドレス
 * @return {string[]} 形式に合わないアドレス
 */
export const findInvalidEmails = ( value ) => {
	if ( typeof value !== 'string' || trimSpaces( value ) === '' ) {
		return [];
	}
	return value
		.split( /[,\r\n]+/ )
		.map( trimSpaces )
		.filter( ( item ) => item !== '' && ! isValidEmail( item ) );
};
