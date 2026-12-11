/**
 * userLocale — 管理画面の REST 呼び出しを利用者の言語で受け取るための補助
 *
 * WordPress は `_locale=user` が付き、かつ JSON の要求（Accept か Content-Type が
 * application/json）のときだけ、REST の中の __() を利用者の言語（プロフィールの「言語」）で訳す
 * （determine_locale()・wp_is_json_request()）。@wordpress/api-fetch と同じ2点をここで付ける。
 *
 * 訳文を保存するエンドポイント（新規フォームの既定値・返信の引用見出しなど）は、
 * サーバー側で保存する文だけをサイトの言語に切り替えている。
 *
 * Formii Pro にも同じ内容の formii-pro/src/admin/utils/userLocale.js がある。直すときは両方を直す。
 *
 * @package
 */

/**
 * URL に `_locale=user` を付ける（すでに `_locale` があればそのまま返す）。
 *
 * @param {string} url REST の URL
 * @return {string} `_locale=user` を付けた URL
 */
export function withUserLocale( url ) {
	if ( /[?&]_locale=/.test( url ) ) {
		return url;
	}
	// プレーンパーマリンク（?rest_route=）やクエリ付きの URL では & で連結する。
	const sep = url.includes( '?' ) ? '&' : '?';
	return `${ url }${ sep }_locale=user`;
}

/**
 * `_locale=user` と `Accept: application/json` を付けて fetch() する。
 *
 * @param {string} url    REST の URL
 * @param {Object} [init] fetch() の第2引数（headers は素のオブジェクトで渡す）
 * @return {Promise<Response>} fetch() の結果
 */
export function fetchWithUserLocale( url, init = {} ) {
	const headers = { Accept: 'application/json', ...( init.headers || {} ) };
	return fetch( withUserLocale( url ), { ...init, headers } );
}
