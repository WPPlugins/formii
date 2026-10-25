/**
 * FormiiPageHero / FormiiBreadcrumbs — Phase 15 ページヘッダーコンポーネント
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import React from 'react';
import { __ } from '@wordpress/i18n';
import FormiiButton from './Button';

/**
 * @param {{ items: Array<{ icon?: string, label: string }> }} props
 */
export function FormiiBreadcrumbs( { items = [] } ) {
	return (
		<nav
			className="formii-breadcrumbs"
			aria-label={ __( 'Breadcrumb', 'formii' ) }
		>
			{ items.map( ( item, i ) => (
				<React.Fragment key={ i }>
					{ i > 0 && (
						<i
							className="fa-solid fa-chevron-right"
							aria-hidden="true"
						/>
					) }
					{ item.icon && (
						<i className={ item.icon } aria-hidden="true" />
					) }
					<span
						className={
							i === items.length - 1
								? 'formii-breadcrumbs__item--current'
								: ''
						}
					>
						{ item.label }
					</span>
				</React.Fragment>
			) ) }
		</nav>
	);
}

/**
 * @param {Object}                props
 * @param {Array}                 props.breadcrumbs
 * @param {string}                props.title
 * @param {string}                [props.description]
 * @param {string}                [props.subtitle]
 * @param {React.ReactNode|Array} [props.actions]     JSX要素または配列オブジェクトを受け付ける
 */
export default function FormiiPageHero( {
	breadcrumbs,
	title,
	description,
	subtitle,
	actions,
} ) {
	const renderActions = () => {
		if ( ! actions ) {
			return null;
		}
		if ( Array.isArray( actions ) ) {
			if ( actions.length === 0 ) {
				return null;
			}
			return actions.map( ( action, i ) => (
				<FormiiButton
					key={ i }
					variant={ action.variant ?? 'secondary' }
					icon={ action.icon }
					onClick={ action.onClick }
				>
					{ action.label }
				</FormiiButton>
			) );
		}
		return actions;
	};

	const renderedActions = renderActions();

	return (
		<div className="formii-page-hero">
			{ breadcrumbs && <FormiiBreadcrumbs items={ breadcrumbs } /> }
			<div className="formii-page-hero__head">
				<div>
					<h1 className="formii-page-hero__title">{ title }</h1>
					{ subtitle && (
						<p className="formii-page-hero__subtitle">
							{ subtitle }
						</p>
					) }
					{ description && (
						<p className="formii-page-hero__description">
							{ description }
						</p>
					) }
				</div>
				{ renderedActions && (
					<div className="formii-page-hero__actions">
						{ renderedActions }
					</div>
				) }
			</div>
		</div>
	);
}
