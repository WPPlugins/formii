/**
 * FormiiSkeleton — 読み込み状態の共通スケルトン（B-12）
 *
 * 一覧（行型）・フォーム編集（カード型）など、読み込み中でも画面の骨組み
 * （PageHero・ナビ等）は残したまま、データ領域だけを差し替えるために使う。
 * 行の高さは実データの行と一致させ（CSS 側で 49px 固定）、差し替え時に
 * レイアウトが跳ねないようにする。光沢のループアニメーションは持たせない。
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import React from 'react';
import { __ } from '@wordpress/i18n';

const ROW_VARIANT = 'row';
const CARD_VARIANT = 'card';

const WRAPPER_CLASS = {
	[ ROW_VARIANT ]: 'formii-table-skeleton',
	[ CARD_VARIANT ]: 'formii-card-skeleton',
};

const ITEM_CLASS = {
	[ ROW_VARIANT ]: 'formii-table-skeleton__row',
	[ CARD_VARIANT ]: 'formii-card-skeleton__card',
};

const DEFAULT_COUNT = {
	[ ROW_VARIANT ]: 5,
	[ CARD_VARIANT ]: 3,
};

/**
 * @param {Object}       props
 * @param {'row'|'card'} [props.variant='row'] スケルトンの種類（未知の値は行型にフォールバック）
 * @param {number}       [props.count]         描画する行/カード数（既定: 行=5、カード=3）
 * @param {string}       [props.label]         読み上げテキスト（screen-reader-text）
 */
export default function FormiiSkeleton( {
	variant = ROW_VARIANT,
	count,
	label,
} ) {
	const resolvedVariant =
		variant === CARD_VARIANT ? CARD_VARIANT : ROW_VARIANT;
	const resolvedCount =
		typeof count === 'number'
			? Math.max( 0, count )
			: DEFAULT_COUNT[ resolvedVariant ];
	const items = Array.from( { length: resolvedCount } );

	return (
		<div
			className={ WRAPPER_CLASS[ resolvedVariant ] }
			role="status"
			aria-busy="true"
		>
			<span className="screen-reader-text">
				{ label ?? __( 'Loading…', 'formii' ) }
			</span>
			{ items.map( ( _, index ) => (
				<div
					key={ index }
					className={ ITEM_CLASS[ resolvedVariant ] }
				/>
			) ) }
		</div>
	);
}
