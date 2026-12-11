/**
 * restFetch — 管理画面 REST API 呼び出しの共通ラッパー（B-19 通信エラー処理）
 *
 * fetch() をラップし、次の3点を一元化する。
 *   - restUrl の前置＋X-WP-Nonce ヘッダーの付与
 *   - プレーンパーマリンク（?rest_route=）の restUrl では `&` で連結する
 *   - 401 / 403 を「セッション切れ」種別、それ以外の失敗を「通信エラー」種別として
 *     区別できるようにする（呼び出し側で err.kind を見て表示を出し分ける）
 *   - `_locale=user` と `Accept: application/json` を付け、サーバーが返す文を利用者の言語にする
 *
 * @package
 */

import { withUserLocale } from './userLocale';

/**
 * REST API を呼び出す。
 *
 * @param {string} path             エンドポイントパス（例: 'inquiries', 'inquiries/12'）
 * @param {Object} [options]        オプション
 * @param {Object} [options.params] クエリパラメータ
 * @param {string} [options.method] HTTP メソッド（既定: GET）
 * @param {*}      [options.body]   JSON として送信するボディ
 * @return {Promise<{data: *, total: number, totalPages: number}>} 応答本体と総件数・総ページ数
 */
export async function restFetch( path, options = {} ) {
	const { params, method, body } = options;

	const restUrl = window.formiiAdmin?.restUrl || '';
	// プレーンパーマリンク時は restUrl が ?rest_route= 形式のため & で連結する。
	const sep = restUrl.includes( '?' ) ? '&' : '?';

	let url = `${ restUrl }${ path }`;
	if ( params ) {
		const query = new URLSearchParams();
		Object.keys( params ).forEach( ( key ) => {
			const value = params[ key ];
			if ( value === undefined || value === null ) {
				return;
			}
			query.append( key, value );
		} );
		const queryString = query.toString();
		if ( queryString ) {
			url += `${ sep }${ queryString }`;
		}
	}

	// サーバーが返す文（エラー文・知らせ）を利用者の言語にそろえる（userLocale.js）。
	url = withUserLocale( url );

	const headers = {
		Accept: 'application/json',
		'X-WP-Nonce': window.formiiAdmin?.nonce || '',
	};
	const init = { headers };
	if ( method ) {
		init.method = method;
	}
	if ( body !== undefined ) {
		headers[ 'Content-Type' ] = 'application/json';
		init.body = JSON.stringify( body );
	}

	let response;
	try {
		response = await fetch( url, init );
	} catch ( cause ) {
		const err = new Error( 'Network error' );
		err.kind = 'network';
		err.cause = cause;
		throw err;
	}

	if ( ! response.ok ) {
		const err = new Error(
			`Request failed with status ${ response.status }`
		);
		err.status = response.status;
		err.kind =
			response.status === 401 || response.status === 403
				? 'session'
				: 'network';
		throw err;
	}

	const data = await response.json();
	const total = parseInt( response.headers.get( 'X-WP-Total' ) || '0', 10 );
	const totalPages = parseInt(
		response.headers.get( 'X-WP-TotalPages' ) || '0',
		10
	);

	return { data, total, totalPages };
}
