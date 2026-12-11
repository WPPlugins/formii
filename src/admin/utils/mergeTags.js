/**
 * 差し込みタグ（メールの件名・本文に入れる {名前}）のユーティリティ
 *
 * 項目ごとに任意の「差し込み名」（field.mergeTag）を付けられる。
 * 差し込み名を付けても、従来の {項目ID} のタグはそのまま使える。
 * 置換は PHP の Formii_Email_Notification::apply_auto_reply_placeholders() が行う。
 *
 * @package
 * @license https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.12.0
 */

/** 差し込み名の最大文字数（PHP の get_field_merge_tags() と同じ）。 */
export const MERGE_TAG_MAX_LENGTH = 50;

/**
 * 項目の差し込み名に使えない名前（メール側で別の意味を持つ差し込み）。
 * 大文字・小文字を区別せずに比べる。
 */
export const RESERVED_MERGE_TAGS = [
	'name',
	'email',
	'message',
	'sender_name',
	'form_name',
	'site_name',
	'inquiry_id',
];

const VALID_MERGE_TAG = /^[\p{L}\p{N}_-]+$/u;

/**
 * 入力された差し込み名を、使える文字だけに整える。
 *
 * 空白は「_」に置き換え、それ以外の使えない文字（{} や記号）は取り除く。
 *
 * @param {string} value 入力値
 * @return {string} 整えた差し込み名
 */
export function sanitizeMergeTag( value ) {
	return Array.from(
		String( value ?? '' )
			.replace( /\s+/gu, '_' )
			.replace( /[^\p{L}\p{N}_-]/gu, '' )
	)
		.slice( 0, MERGE_TAG_MAX_LENGTH )
		.join( '' );
}

/**
 * 項目の送信データのキー（従来の {項目ID} タグの中身）を返す。
 *
 * PHP の sanitize_key( name ?? id ) に合わせる。
 *
 * @param {Object} field 項目
 * @return {string} 送信データのキー
 */
export function getFieldDataKey( field ) {
	return String( field?.name ?? field?.id ?? '' )
		.toLowerCase()
		.replace( /[^a-z0-9_-]/g, '' );
}

/**
 * 差し込みの対象になる項目（値を持たない見出しは除く）。
 *
 * @param {Array} fields 項目の一覧
 * @return {Array} 対象の項目
 */
function getInputFields( fields ) {
	return ( Array.isArray( fields ) ? fields : [] ).filter(
		( field ) => field?.id && field.type !== 'section'
	);
}

/**
 * 差し込み名がほかの名前と重なるかを調べる。
 *
 * @param {string} tag    差し込み名
 * @param {Array}  fields 項目の一覧
 * @param {string} selfId 調べている項目の ID（自分自身は除く）
 * @return {boolean} 重なるとき true
 */
function isTagTaken( tag, fields, selfId ) {
	const lower = tag.toLowerCase();
	if ( RESERVED_MERGE_TAGS.includes( lower ) ) {
		return true;
	}
	return getInputFields( fields ).some(
		( field ) =>
			field.id !== selfId &&
			( String( field.mergeTag ?? '' ).toLowerCase() === lower ||
				getFieldDataKey( field ) === lower )
	);
}

/**
 * ラベルから差し込み名の候補を作る。重なるときは _2・_3 … を付ける。
 *
 * @param {string} label  項目のラベル
 * @param {Array}  fields 項目の一覧
 * @param {string} selfId 対象の項目の ID
 * @return {string} 差し込み名の候補
 */
export function suggestMergeTag( label, fields, selfId ) {
	const base = sanitizeMergeTag( String( label ?? '' ).trim() ) || 'field';
	if ( ! isTagTaken( base, fields, selfId ) ) {
		return base;
	}
	for ( let i = 2; i < 1000; i++ ) {
		const suffix = `_${ i }`;
		const candidate =
			Array.from( base )
				.slice( 0, MERGE_TAG_MAX_LENGTH - suffix.length )
				.join( '' ) + suffix;
		if ( ! isTagTaken( candidate, fields, selfId ) ) {
			return candidate;
		}
	}
	return '';
}

/**
 * 差し込み名の誤りを調べる。
 *
 * @param {string} tag    差し込み名（空なら誤りなし）
 * @param {Array}  fields 項目の一覧
 * @param {string} selfId 対象の項目の ID
 * @return {''|'invalid'|'reserved'|'duplicate'} 誤りの種類（なければ空文字）
 */
export function validateMergeTag( tag, fields, selfId ) {
	if ( ! tag ) {
		return '';
	}
	if (
		! VALID_MERGE_TAG.test( tag ) ||
		Array.from( tag ).length > MERGE_TAG_MAX_LENGTH
	) {
		return 'invalid';
	}
	if ( RESERVED_MERGE_TAGS.includes( tag.toLowerCase() ) ) {
		return 'reserved';
	}
	return isTagTaken( tag, fields, selfId ) ? 'duplicate' : '';
}

/**
 * 挿入ボタンに並べる項目の差し込み。
 *
 * 正しい差し込み名があればそれを、なければ従来の {項目ID} を使う。
 *
 * @param {Array} fields 項目の一覧
 * @return {Array<{key: string, token: string, label: string}>} 差し込みの一覧
 */
export function getMergeTagItems( fields ) {
	const list = getInputFields( fields );
	return list
		.map( ( field ) => {
			const dataKey = getFieldDataKey( field );
			const tag = String( field.mergeTag ?? '' );
			const usable =
				tag && validateMergeTag( tag, list, field.id ) === '';
			const name = usable ? tag : dataKey;
			return {
				key: String( field.id ),
				token: name ? `{${ name }}` : '',
				label: field.label || field.type,
			};
		} )
		.filter( ( item ) => item.token !== '' );
}

/**
 * 項目の差し込みとして使えるタグをすべて返す（{項目ID} と正しい差し込み名の両方）。
 *
 * @param {Array} fields 項目の一覧
 * @return {string[]} 「{name}」の形のタグ
 */
export function getFieldTokens( fields ) {
	const list = getInputFields( fields );
	const tokens = [];
	list.forEach( ( field ) => {
		const dataKey = getFieldDataKey( field );
		if ( dataKey ) {
			tokens.push( `{${ dataKey }}` );
		}
		const tag = String( field.mergeTag ?? '' );
		if ( tag && validateMergeTag( tag, list, field.id ) === '' ) {
			tokens.push( `{${ tag }}` );
		}
	} );
	return tokens;
}

/**
 * どの差し込みにも当たらないタグを拾う。
 *
 * @param {string}   text        件名・本文
 * @param {string[]} knownTokens 使える差し込み（「{name}」の形）
 * @return {string[]} 当たらないタグ（重複なし）
 */
export function findUnknownTags( text, knownTokens ) {
	const known = new Set( knownTokens );
	const unknown = [];
	for ( const match of String( text ?? '' ).matchAll( /\{([^{}\s]+)\}/gu ) ) {
		if ( ! known.has( match[ 0 ] ) && ! unknown.includes( match[ 0 ] ) ) {
			unknown.push( match[ 0 ] );
		}
	}
	return unknown;
}
