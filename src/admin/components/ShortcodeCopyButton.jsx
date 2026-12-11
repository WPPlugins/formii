/**
 * ShortcodeCopyButton — ショートコードをクリップボードへコピーするボタン
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import { useState, useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { FormiiButton } from './ui';

/** 「コピーしました」を表示しておく時間（ミリ秒）。 */
const COPIED_DURATION = 2000;

/**
 * テキストをクリップボードへ書き込む。
 *
 * http の管理画面では Clipboard API が使えないため、隠したテキストエリアを選択してコピーする方法に切り替える。
 *
 * @param {string} text コピーする文字列
 * @return {Promise<boolean>} コピーできたら true
 */
export const copyText = async ( text ) => {
	if ( window.navigator?.clipboard?.writeText ) {
		try {
			await window.navigator.clipboard.writeText( text );
			return true;
		} catch {
			// 権限がないときは下の方法で試す。
		}
	}
	const textarea = document.createElement( 'textarea' );
	textarea.value = text;
	textarea.setAttribute( 'readonly', '' );
	textarea.style.position = 'fixed';
	textarea.style.opacity = '0';
	document.body.appendChild( textarea );
	textarea.select();
	let copied = false;
	try {
		copied = document.execCommand( 'copy' );
	} catch {
		copied = false;
	}
	document.body.removeChild( textarea );
	return copied;
};

/**
 * @param {Object} props      プロパティ
 * @param {string} props.text コピーするショートコード
 * @return {Element} ボタン
 */
const ShortcodeCopyButton = ( { text } ) => {
	const [ copied, setCopied ] = useState( false );
	const timerRef = useRef( null );

	useEffect( () => () => clearTimeout( timerRef.current ), [] );

	const handleClick = async () => {
		if ( ! ( await copyText( text ) ) ) {
			return;
		}
		setCopied( true );
		clearTimeout( timerRef.current );
		timerRef.current = setTimeout(
			() => setCopied( false ),
			COPIED_DURATION
		);
	};

	return (
		<>
			<FormiiButton
				variant="secondary"
				className="formii-shortcode-copy"
				icon={ copied ? 'fa-solid fa-check' : 'fa-regular fa-copy' }
				onClick={ handleClick }
			>
				{ copied ? __( 'Copied', 'formii' ) : __( 'Copy', 'formii' ) }
			</FormiiButton>
			<span className="screen-reader-text" role="status">
				{ copied ? __( 'Shortcode copied.', 'formii' ) : '' }
			</span>
		</>
	);
};

export default ShortcodeCopyButton;
