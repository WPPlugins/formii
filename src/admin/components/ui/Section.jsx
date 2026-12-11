/**
 * FormiiSection / FormiiRow — Phase 15 セクションカード・フィールド行コンポーネント
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import React from 'react';

/**
 * @param {Object}                     props
 * @param {string}                     props.icon                    FontAwesome クラス（例: 'fa-solid fa-envelope'）
 * @param {'default'|'neutral'|'teal'} [props.chipVariant='default']
 * @param {string}                     props.title
 * @param {string}                     [props.caption]
 * @param {string}                     [props.status]
 * @param {React.ReactNode}            props.children
 */
export function FormiiSection( {
	icon,
	chipVariant = 'default',
	title,
	caption,
	status,
	children,
} ) {
	const chipClass =
		chipVariant === 'default'
			? 'formii-section__icon-chip'
			: `formii-section__icon-chip formii-section__icon-chip--${ chipVariant }`;

	return (
		<section className="formii-section">
			<div className="formii-section__header">
				{ icon && (
					<div className={ chipClass } aria-hidden="true">
						<i className={ icon } />
					</div>
				) }
				<div className="formii-section__title-group">
					<h2 className="formii-section__title">{ title }</h2>
					{ caption && (
						<p className="formii-section__caption">{ caption }</p>
					) }
				</div>
				{ status && (
					<span className="formii-section__status">{ status }</span>
				) }
			</div>
			<div className="formii-section__body">{ children }</div>
		</section>
	);
}

/**
 * @param {Object}          props
 * @param {string}          props.label
 * @param {string}          [props.help]
 * @param {React.ReactNode} props.children
 * @param {string}          [props.className]
 */
export function FormiiRow( { label, help, children, className } ) {
	return (
		<div
			className={ [ 'formii-row', className ]
				.filter( Boolean )
				.join( ' ' ) }
		>
			<div className="formii-row__label-group">
				<span className="formii-row__label">{ label }</span>
				{ help && <span className="formii-row__help">{ help }</span> }
			</div>
			<div className="formii-row__control">{ children }</div>
		</div>
	);
}
