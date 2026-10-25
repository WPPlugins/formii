/**
 * FormiiInput / FormiiTextarea / FormiiSelect / FormiiToggle / FormiiRangeSlider
 * Phase 15 フォームコントロール群
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import React, { useId } from 'react';

/**
 * テキスト入力
 * @param {Object} root0
 * @param {string} root0.className
 */
export function FormiiInput( { className = '', ...props } ) {
	return (
		<input
			className={ `formii-input ${ className }`.trim() }
			{ ...props }
		/>
	);
}

/**
 * テキストエリア
 * @param {Object} root0
 * @param {string} root0.className
 */
export function FormiiTextarea( { className = '', ...props } ) {
	return (
		<textarea
			className={ `formii-textarea ${ className }`.trim() }
			{ ...props }
		/>
	);
}

/**
 * セレクトボックス
 * @param {Object}                                       root0
 * @param {Array<string|{value: string, label: string}>} root0.options
 * @param {string}                                       root0.className
 * @param {React.ReactNode}                              root0.children
 */
export function FormiiSelect( {
	options = [],
	className = '',
	children,
	...props
} ) {
	return (
		<select
			className={ `formii-select ${ className }`.trim() }
			{ ...props }
		>
			{ children ??
				options.map( ( opt ) => (
					<option key={ opt.value ?? opt } value={ opt.value ?? opt }>
						{ opt.label ?? opt }
					</option>
				) ) }
		</select>
	);
}

/**
 * トグルスイッチ
 *
 * @param {{ checked: boolean, onChange: Function, label?: string, id?: string }} props
 */
export function FormiiToggle( {
	checked,
	onChange,
	label,
	id: propId,
	disabled,
	...rest
} ) {
	const autoId = useId();
	const id = propId ?? autoId;

	return (
		<label className="formii-toggle" htmlFor={ id }>
			<input
				id={ id }
				type="checkbox"
				role="switch"
				aria-checked={ checked }
				checked={ checked }
				onChange={ ( e ) => onChange( e.target.checked ) }
				disabled={ disabled }
				className="formii-toggle__input"
				{ ...rest }
			/>
			<span className="formii-toggle__track" aria-hidden="true" />
			{ label && <span className="formii-toggle__label">{ label }</span> }
		</label>
	);
}

/**
 * レンジスライダー
 *
 * @param {{ value: number, onChange: Function, min?: number, max?: number, step?: number, formatValue?: Function }} props
 */
export function FormiiRangeSlider( {
	value,
	onChange,
	min = 0,
	max = 1,
	step = 0.1,
	formatValue,
	...rest
} ) {
	const display = formatValue ? formatValue( value ) : String( value );
	return (
		<div className="formii-range-slider">
			<input
				type="range"
				className="formii-range-slider__track"
				value={ value }
				min={ min }
				max={ max }
				step={ step }
				onChange={ ( e ) => onChange( parseFloat( e.target.value ) ) }
				{ ...rest }
			/>
			<span className="formii-range-slider__value" aria-live="polite">
				{ display }
			</span>
		</div>
	);
}
