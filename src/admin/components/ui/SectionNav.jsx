/**
 * FormiiSectionNav / FormiiTwoColumnLayout — Phase 15 左ナビ・2カラムレイアウト
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import React from 'react';
import { __ } from '@wordpress/i18n';

/**
 * @param {Object}                                                            props
 * @param {Array<{ icon?: string, label: string, id: string, num?: string }>} props.items
 * @param {string}                                                            props.activeId
 * @param {Function}                                                          props.onSelect
 */
export function FormiiSectionNav( { items = [], activeId, onSelect } ) {
	return (
		<nav
			className="formii-section-nav"
			aria-label={ __( 'Settings navigation', 'formii' ) }
		>
			<ul className="formii-section-nav__list">
				{ items.map( ( item ) => (
					<li key={ item.id }>
						<button
							className={ `formii-section-nav__item${
								item.id === activeId
									? ' formii-section-nav__item--active'
									: ''
							}` }
							onClick={ () => onSelect( item.id ) }
							aria-current={
								item.id === activeId ? 'true' : undefined
							}
						>
							{ item.icon && (
								<i className={ item.icon } aria-hidden="true" />
							) }
							{ item.label }
							{ item.num && (
								<span className="formii-section-nav__num">
									{ item.num }
								</span>
							) }
						</button>
					</li>
				) ) }
			</ul>
		</nav>
	);
}

/**
 * 左ナビ + メインコンテンツの2カラムレイアウト
 *
 * @param {{ nav: React.ReactNode, children: React.ReactNode }} props
 */
export function FormiiTwoColumnLayout( { nav, children } ) {
	return (
		<div className="formii-two-col-layout">
			{ nav }
			{ /* WP コアの #wpbody が role="main" を持つため、main ランドマークを重ねない */ }
			<div className="formii-two-col-layout__content">{ children }</div>
		</div>
	);
}
