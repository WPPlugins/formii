/**
 * FormiiEmptyState — Phase 15 空状態コンポーネント
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import React from 'react';

/**
 * @param {Object}          props
 * @param {string}          props.icon          FontAwesome クラス
 * @param {string}          props.title
 * @param {string}          [props.description]
 * @param {React.ReactNode} [props.action]      CTAボタン等
 */
export default function FormiiEmptyState( {
	icon,
	title,
	description,
	action,
} ) {
	return (
		<div className="formii-empty-state">
			{ icon && (
				<div className="formii-empty-state__icon" aria-hidden="true">
					<i className={ icon } />
				</div>
			) }
			<h3 className="formii-empty-state__title">{ title }</h3>
			{ description && (
				<p className="formii-empty-state__description">
					{ description }
				</p>
			) }
			{ action }
		</div>
	);
}
