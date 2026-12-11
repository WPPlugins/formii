/**
 * 標準お問い合わせフォームのフィールドを生成
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import { __ } from '@wordpress/i18n';
import { createField } from './createField';

// jam など、ja で始まる別言語は日本語として扱わない。
export const isJapaneseSite = ( locale ) =>
	locale === 'ja' || String( locale || '' ).startsWith( 'ja_' );

export const createConsentField = ( privacyPolicyUrl = '' ) =>
	createField( 'consent', {
		label: __( 'Privacy Policy', 'formii' ),
		required: true,
		// URL がないときは既定の同意文を使う。
		...( privacyPolicyUrl
			? {
					consentText: __( 'I agree to the {link}', 'formii' ),
					privacyUrl: privacyPolicyUrl,
				}
			: {} ),
	} );

export const buildStandardContactFields = ( {
	siteLocale = '',
	privacyPolicyUrl = '',
} = {} ) => [
	createField( 'name', { required: true } ),
	...( isJapaneseSite( siteLocale ) ? [ createField( 'furigana' ) ] : [] ),
	createField( 'email', { required: true } ),
	createField( 'textarea', { required: true } ),
	createConsentField( privacyPolicyUrl ),
];

// 同意確認の項目に、ポリシーへのリンクが足りないかを判定する。
// 同意文を独自に書き換え {link} を含まないものは、見直し済みとして扱う。
export const isConsentMissingPolicyLink = ( field ) =>
	field?.type === 'consent' &&
	! String( field.privacyUrl || '' ).trim() &&
	( ! String( field.consentText || '' ).trim() ||
		String( field.consentText ).includes( '{link}' ) );
