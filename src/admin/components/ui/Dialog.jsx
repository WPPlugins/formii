/**
 * FormiiDialog — Phase 15 共通ダイアログコンポーネント
 *
 * ConfirmDialog を含む全ダイアログ呼び出し元が土台にする共通実装。
 * フォーカストラップ・Esc クローズ・開く前の要素へのフォーカス復帰・
 * 開閉モーション（M-6: opacity + transform のみ。prefers-reduced-motion の
 * 分岐は CSS 側の @media (prefers-reduced-motion: reduce) で行う）を持つ。
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import React, { useEffect, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';

// 一意な ID をモジュールスコープの連番カウンタで発行する。
// React 標準の ID 自動生成フックは WordPress 6.6 同梱 React が未対応、
// 乱数生成は再レンダーや同時表示のたびに値が変わり不安定なため、どちらも使わない。
let dialogIdSeq = 0;
function nextDialogInstanceId() {
	dialogIdSeq += 1;
	return dialogIdSeq;
}

const FOCUSABLE_SELECTOR =
	'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])';

const raf =
	typeof window !== 'undefined' && window.requestAnimationFrame
		? window.requestAnimationFrame.bind( window )
		: ( cb ) => setTimeout( cb, 0 );
const cancelRaf =
	typeof window !== 'undefined' && window.cancelAnimationFrame
		? window.cancelAnimationFrame.bind( window )
		: clearTimeout;

/**
 * @param {Object}          props
 * @param {boolean}         props.open
 * @param {Function}        props.onClose
 * @param {string}          props.title
 * @param {React.ReactNode} [props.description]     本文冒頭の説明文（aria-describedby と連動する）
 * @param {boolean}         [props.large]
 * @param {React.ReactNode} props.children
 * @param {React.ReactNode} [props.footer]
 * @param {Object}          [props.initialFocusRef] 開いた直後にフォーカスする要素の ref（省略時はダイアログ本体）
 */
export default function FormiiDialog( {
	open,
	onClose,
	title,
	description,
	large,
	children,
	footer,
	initialFocusRef,
} ) {
	const dialogRef = useRef( null );
	const [ instanceId ] = useState( nextDialogInstanceId );
	const titleId = `formii-dialog-title-${ instanceId }`;
	const descId = `formii-dialog-desc-${ instanceId }`;

	// 呼び出し元は isOpen/open の切り替えでダイアログを即座に閉じる前提のため
	// アンマウントは同期的に行う（遅延アンマウントはしない）。
	// visible は「開いた」クラスを付けるかどうかで、マウント直後の1フレーム後に
	// true にすることで opacity/transform の入場トランジションだけを起こす.
	const [ visible, setVisible ] = useState( false );

	useEffect( () => {
		if ( ! open ) {
			setVisible( false );
			return undefined;
		}
		const id = raf( () => setVisible( true ) );
		return () => cancelRaf( id );
	}, [ open ] );

	// 初期フォーカス＋閉じたときに開く前の要素へ戻す.
	useEffect( () => {
		if ( ! open ) {
			return undefined;
		}
		const prev = dialogRef.current?.ownerDocument?.activeElement ?? null;
		( initialFocusRef?.current ?? dialogRef.current )?.focus();
		return () => prev?.focus();
	}, [ open, initialFocusRef ] );

	// Escape で閉じる.
	useEffect( () => {
		if ( ! open ) {
			return undefined;
		}
		const handler = ( e ) => {
			if ( e.key === 'Escape' ) {
				onClose();
			}
		};
		document.addEventListener( 'keydown', handler );
		return () => document.removeEventListener( 'keydown', handler );
	}, [ open, onClose ] );

	// フォーカストラップ（Tab / Shift+Tab をダイアログ内で循環させる）.
	useEffect( () => {
		if ( ! open || ! dialogRef.current ) {
			return undefined;
		}
		const dialog = dialogRef.current;

		const handleTabKey = ( e ) => {
			if ( e.key !== 'Tab' ) {
				return;
			}
			const focusables = dialog.querySelectorAll( FOCUSABLE_SELECTOR );
			if ( focusables.length === 0 ) {
				return;
			}
			const first = focusables[ 0 ];
			const last = focusables[ focusables.length - 1 ];
			const active = dialog.ownerDocument.activeElement;

			if ( e.shiftKey ) {
				if ( active === first ) {
					e.preventDefault();
					last.focus();
				}
			} else if ( active === last ) {
				e.preventDefault();
				first.focus();
			}
		};

		dialog.addEventListener( 'keydown', handleTabKey );
		return () => dialog.removeEventListener( 'keydown', handleTabKey );
	}, [ open ] );

	if ( ! open ) {
		return null;
	}

	const overlayClassName = `formii-dialog-overlay${
		visible ? ' is-open' : ''
	}`;
	const dialogClassName = [
		'formii-dialog',
		large ? 'formii-dialog--large' : '',
		visible ? 'is-open' : '',
	]
		.filter( Boolean )
		.join( ' ' );

	return (
		/*
		 * オーバーレイ自身が role="dialog" を持つ構造（ui-components.test.js が
		 * この形を要求している）。背景クリックで閉じるのはマウス利用者向けの
		 * 補助操作にすぎず、キーボードからは Escape と閉じるボタンで同じことが
		 * できるため、キーボードハンドラの重複は付けない。
		 */
		/* eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-noninteractive-element-interactions -- 上記のとおりキーボード経路は Escape と閉じるボタンで担保済み。 */
		<div
			className={ overlayClassName }
			onClick={ ( e ) => {
				if ( e.target === e.currentTarget ) {
					onClose();
				}
			} }
			role="dialog"
			aria-modal="true"
			aria-labelledby={ titleId }
			aria-describedby={ description ? descId : undefined }
		>
			<div
				ref={ dialogRef }
				className={ dialogClassName }
				tabIndex={ -1 }
			>
				<div className="formii-dialog__header">
					<h2 id={ titleId }>{ title }</h2>
					<button
						type="button"
						className="formii-dialog__close"
						onClick={ onClose }
						aria-label={
							formiiAdmin?.i18n?.close ?? __( 'Close', 'formii' )
						}
					>
						<i className="fa-solid fa-xmark" aria-hidden="true" />
					</button>
				</div>
				<div className="formii-dialog__body">
					{ description && <p id={ descId }>{ description }</p> }
					{ children }
				</div>
				{ footer && (
					<div className="formii-dialog__footer">{ footer }</div>
				) }
			</div>
		</div>
	);
}
