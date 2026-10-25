/**
 * TourPopover — スポットライトツアーのポップオーバー
 *
 * rect がある場合はターゲット要素の上下に配置し、
 * null の場合は画面中央に表示するセンターフォールバック。
 *
 * @param {Object}      props
 * @param {Object|null} props.rect         { top, left, width, height } または null
 * @param {Object}      props.step         { title, description, link? }
 * @param {number}      props.currentIndex 現在のステップインデックス（0始まり）
 * @param {number}      props.total        総ステップ数
 * @param {boolean}     props.isFirst      最初のステップか
 * @param {boolean}     props.isLast       最後のステップか
 * @param {Function}    props.onPrev       「前へ」ハンドラ
 * @param {Function}    props.onNext       「次へ」ハンドラ
 * @param {Function}    props.onClose      スキップ・完了ハンドラ
 */

import {
	useRef,
	useLayoutEffect,
	useState,
	forwardRef,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import FormiiButton from '../ui/Button';
import TourStep from './TourStep';

const POPOVER_HEIGHT_ESTIMATE = 220;
const MARGIN = 12;

const TourPopover = forwardRef(
	(
		{
			rect,
			step,
			currentIndex,
			total,
			isFirst,
			isLast,
			onPrev,
			onNext,
			onClose,
		},
		forwardedRef
	) => {
		const innerRef = useRef( null );

		// forwardedRef と innerRef はどちらも ref オブジェクトで参照が安定して
		// いるが、?? を毎レンダー評価すると依存配列の同一性を説明できない。
		// 一度だけ確定させ、位置計算の effect の依存に含められるようにする。
		const [ ref ] = useState( () => forwardedRef ?? innerRef );
		const [ style, setStyle ] = useState( {} );
		const [ placement, setPlacement ] = useState( 'bottom' );

		useLayoutEffect( () => {
			if ( ! rect ) {
				return;
			}

			const popoverEl = ref.current;
			const popoverH = popoverEl
				? popoverEl.getBoundingClientRect().height
				: POPOVER_HEIGHT_ESTIMATE;

			const padding = 6;
			const targetTop = rect.top - padding;
			const targetBottom = rect.top + rect.height + padding;
			const targetLeft = rect.left - padding;
			const targetWidth = rect.width + padding * 2;

			const spaceBelow = window.innerHeight - targetBottom;
			const placeAbove =
				spaceBelow < popoverH + MARGIN && targetTop > popoverH + MARGIN;

			const popoverTop = placeAbove
				? targetTop - popoverH - MARGIN
				: targetBottom + MARGIN;

			/* 水平位置: ターゲット中央揃え、画面端でクリップ */
			const popoverWidth = popoverEl ? popoverEl.offsetWidth : 320;
			const idealLeft = targetLeft + targetWidth / 2 - popoverWidth / 2;
			const clampedLeft = Math.max(
				8,
				Math.min( idealLeft, window.innerWidth - popoverWidth - 8 )
			);

			const clampedTop = Math.max(
				8,
				Math.min( popoverTop, window.innerHeight - popoverH - 8 )
			);
			setPlacement( placeAbove ? 'top' : 'bottom' );
			setStyle( { top: clampedTop, left: clampedLeft } );
		}, [ rect, currentIndex, ref ] );

		const progressPct = Math.round(
			( ( currentIndex + 1 ) / total ) * 100
		);
		const isCenter = ! rect;

		return (
			<div
				ref={ ref }
				className={ [
					'formii-tour-popover',
					isCenter
						? 'formii-tour-popover--center'
						: `formii-tour-popover--${ placement }`,
				].join( ' ' ) }
				role="dialog"
				aria-modal="true"
				aria-labelledby="formii-tour-title"
				tabIndex={ -1 }
				style={ isCenter ? {} : style }
			>
				{ /* ヘッダー */ }
				<div className="formii-tour-popover__header">
					<span className="formii-tour-popover__step-count">
						{ currentIndex + 1 } / { total }
					</span>
					<button
						className="formii-tour-popover__skip"
						aria-label={ __( 'Skip tour', 'formii' ) }
						onClick={ onClose }
					>
						<i className="fa-solid fa-xmark" aria-hidden="true" />
					</button>
				</div>

				{ /* 進捗バー */ }
				<div className="formii-tour-popover__progress">
					<div
						className="formii-tour-popover__progress-fill"
						style={ { width: `${ progressPct }%` } }
						role="progressbar"
						aria-label={ __( 'Tour progress', 'formii' ) }
						aria-valuenow={ currentIndex + 1 }
						aria-valuemin={ 1 }
						aria-valuemax={ total }
					/>
				</div>

				{ /* ステップコンテンツ（スクロール可能） */ }
				<div className="formii-tour-popover__body">
					<div
						id="formii-tour-title"
						aria-live="polite"
						aria-atomic="true"
					>
						<TourStep
							title={ step.title }
							description={ step.description }
							link={ step.link }
						/>
					</div>
				</div>

				{ /* ナビゲーション */ }
				<div className="formii-tour-popover__footer">
					{ ! isFirst && (
						<FormiiButton variant="secondary" onClick={ onPrev }>
							{ __( 'Previous', 'formii' ) }
						</FormiiButton>
					) }
					<FormiiButton variant="primary" onClick={ onNext }>
						{ isLast
							? __( 'Done', 'formii' )
							: __( 'Next', 'formii' ) }
					</FormiiButton>
				</div>
			</div>
		);
	}
);

TourPopover.displayName = 'TourPopover';

export default TourPopover;
