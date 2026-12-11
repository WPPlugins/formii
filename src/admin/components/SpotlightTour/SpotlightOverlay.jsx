/**
 * SpotlightOverlay — 4枚の固定divでターゲット要素周囲を暗幕にする
 *
 * @param {Object}      props
 * @param {Object|null} props.rect    { top, left, width, height } または null
 * @param {Function}    props.onClose オーバーレイクリックで呼ばれるコールバック
 */
import { __ } from '@wordpress/i18n';

const SpotlightOverlay = ( { rect, onClose } ) => {
	if ( ! rect ) {
		return null;
	}

	const { top, left, width, height } = rect;
	const padding = 6;

	const t = top - padding;
	const l = left - padding;
	const w = width + padding * 2;
	const h = height + padding * 2;

	// 暗幕ボタンはテキストを持たないため、支援技術向けの名前を付ける
	const closeLabel = __( 'Close tour', 'formii' );

	return (
		<>
			{ /* 上 */ }
			<button
				type="button"
				className="formii-spotlight-overlay-top"
				style={ {
					top: 0,
					left: 0,
					right: 0,
					height: Math.max( 0, t ),
				} }
				aria-label={ closeLabel }
				onClick={ onClose }
			/>
			{ /* 下 */ }
			<button
				type="button"
				className="formii-spotlight-overlay-bottom"
				style={ { top: t + h, left: 0, right: 0, bottom: 0 } }
				aria-label={ closeLabel }
				onClick={ onClose }
			/>
			{ /* 左 */ }
			<button
				type="button"
				className="formii-spotlight-overlay-left"
				style={ {
					top: t,
					left: 0,
					width: Math.max( 0, l ),
					height: h,
				} }
				aria-label={ closeLabel }
				onClick={ onClose }
			/>
			{ /* 右 */ }
			<button
				type="button"
				className="formii-spotlight-overlay-right"
				style={ { top: t, left: l + w, right: 0, height: h } }
				aria-label={ closeLabel }
				onClick={ onClose }
			/>
			{ /* ハイライト枠 */ }
			<div
				className="formii-spotlight-highlight"
				style={ { top: t, left: l, width: w, height: h } }
			/>
		</>
	);
};

export default SpotlightOverlay;
