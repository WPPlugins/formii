/**
 * FormiiButton — Phase 15 共通ボタンコンポーネント
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import React from 'react';

/**
 * @param {Object}                                                props
 * @param {'primary'|'secondary'|'ghost'|'danger'|'ghost-danger'} [props.variant='secondary']
 * @param {string}                                                [props.icon]                FontAwesome クラス（例: 'fa-solid fa-plus'）
 * @param {boolean}                                               [props.disabled]
 * @param {string}                                                [props.className]
 * @param {React.ReactNode}                                       props.children
 */
export default function FormiiButton( {
	variant = 'secondary',
	icon,
	disabled,
	className = '',
	children,
	...rest
} ) {
	return (
		<button
			className={ `formii-btn formii-btn--${ variant } ${ className }`.trim() }
			disabled={ disabled }
			{ ...rest }
		>
			{ icon && <i className={ icon } aria-hidden="true" /> }
			{ children }
		</button>
	);
}
