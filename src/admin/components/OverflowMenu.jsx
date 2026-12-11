/**
 * OverflowMenu — 狭い画面で見出しのボタンをしまう「…」メニュー
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import { useState, useEffect, useRef } from '@wordpress/element';
import { FormiiButton } from './ui';

/**
 * 項目の onClick は引数なしで呼ぶ。
 *
 * @param {Object}        props             プロパティ
 * @param {string}        props.id          メニューの id
 * @param {string}        props.label       ボタンとメニューの読み上げ名
 * @param {string}        [props.className] 外枠に足すクラス
 * @param {Array<Object>} props.items       項目（key・icon・label・onClick）
 * @return {Element} メニュー
 */
const OverflowMenu = ( { id, label, className = '', items } ) => {
	const [ open, setOpen ] = useState( false );
	const rootRef = useRef( null );
	const menuRef = useRef( null );
	const openedByKeyboardRef = useRef( false );

	const focusToggle = () =>
		rootRef.current?.querySelector( 'button' )?.focus();

	useEffect( () => {
		if ( ! open ) {
			return;
		}
		const handleMouseDown = ( event ) => {
			if (
				rootRef.current &&
				! rootRef.current.contains( event.target )
			) {
				setOpen( false );
			}
		};
		const handleKeyDown = ( event ) => {
			if ( event.key === 'Escape' ) {
				setOpen( false );
				focusToggle();
			}
		};
		document.addEventListener( 'mousedown', handleMouseDown );
		document.addEventListener( 'keydown', handleKeyDown );
		return () => {
			document.removeEventListener( 'mousedown', handleMouseDown );
			document.removeEventListener( 'keydown', handleKeyDown );
		};
	}, [ open ] );

	useEffect( () => {
		if ( ! open ) {
			return;
		}
		// 「新規フォーム」のメニューと同じく、キーボードで開いたときだけ先頭の項目にフォーカスする。
		if ( openedByKeyboardRef.current ) {
			menuRef.current?.querySelector( '[role="menuitem"]' )?.focus();
		} else {
			menuRef.current?.focus();
		}
	}, [ open ] );

	const handleMenuKeyDown = ( event ) => {
		if ( event.key === 'Tab' ) {
			setOpen( false );
			return;
		}
		const menuItems = Array.from(
			menuRef.current.querySelectorAll( '[role="menuitem"]' )
		);
		const index = menuItems.indexOf(
			menuRef.current.ownerDocument.activeElement
		);
		let nextIndex;
		switch ( event.key ) {
			case 'ArrowDown':
				nextIndex = ( index + 1 ) % menuItems.length;
				break;
			case 'ArrowUp':
				nextIndex =
					index === -1
						? menuItems.length - 1
						: ( index - 1 + menuItems.length ) % menuItems.length;
				break;
			case 'Home':
				nextIndex = 0;
				break;
			case 'End':
				nextIndex = menuItems.length - 1;
				break;
			default:
				return;
		}
		event.preventDefault();
		menuItems[ nextIndex ]?.focus();
	};

	return (
		<div
			className={ `formii-overflow-menu ${ className }`.trim() }
			ref={ rootRef }
		>
			<FormiiButton
				variant="secondary"
				className="formii-overflow-menu__toggle"
				icon="fa-solid fa-ellipsis"
				onClick={ ( event ) => {
					openedByKeyboardRef.current = event.detail === 0;
					setOpen( ( value ) => ! value );
				} }
				onKeyDown={ ( event ) => {
					if ( event.key === 'ArrowDown' ) {
						event.preventDefault();
						openedByKeyboardRef.current = true;
						setOpen( true );
					}
				} }
				aria-label={ label }
				aria-haspopup="menu"
				aria-expanded={ open }
				aria-controls={ id }
			/>
			{ /* 閉じている間は CSS の visibility: hidden によりフォーカスも当たらない。 */ }
			<div
				id={ id }
				className={ `formii-new-form-menu formii-overflow-menu__menu${
					open ? ' is-open' : ''
				}` }
				role="menu"
				tabIndex={ -1 }
				aria-label={ label }
				aria-hidden={ ! open }
				onKeyDown={ handleMenuKeyDown }
				ref={ menuRef }
			>
				{ items.map( ( item ) => (
					<button
						key={ item.key }
						type="button"
						role="menuitem"
						tabIndex={ -1 }
						className="formii-new-form-menu__item"
						onClick={ () => {
							setOpen( false );
							focusToggle();
							item.onClick();
						} }
					>
						<i className={ item.icon } aria-hidden="true" />
						<span className="formii-new-form-menu__label">
							{ item.label }
						</span>
					</button>
				) ) }
			</div>
		</div>
	);
};

export default OverflowMenu;
