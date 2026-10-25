/**
 * SpotlightTour — スポットライト型プロダクトツアー
 *
 * ターゲット要素をハイライトしながらステップを順番に案内します。
 * createPortal で document.body に直接マウントし、
 * WordPress 管理画面の overflow:hidden の影響を受けません。
 *
 * @package
 */

import {
	useState,
	useEffect,
	useCallback,
	useRef,
	createPortal,
} from '@wordpress/element';
import { restFetch } from '../../utils/restFetch';
import SpotlightOverlay from './SpotlightOverlay';
import TourPopover from './TourPopover';
import './index.css';

/**
 * ターゲット要素の bounding rect を rAF でリアルタイム追従するカスタムフック
 *
 * @param {string|null} selector CSS セレクター（null の場合はセンターフォールバック）
 * @param {boolean}     active   true のときのみ rAF を動かす
 * @return {{ rect: Object|null }} ターゲット要素の bounding rect
 */
const useSpotlight = ( selector, active ) => {
	const [ rect, setRect ] = useState( null );
	const rafRef = useRef( null );

	useEffect( () => {
		if ( ! active ) {
			setRect( null );
			return;
		}
		if ( ! selector ) {
			setRect( null );
			return;
		}

		let prevRect = null;

		const tick = () => {
			const el = document.querySelector( selector );
			if ( el ) {
				const r = el.getBoundingClientRect();
				if (
					! prevRect ||
					prevRect.top !== r.top ||
					prevRect.left !== r.left ||
					prevRect.width !== r.width ||
					prevRect.height !== r.height
				) {
					prevRect = r;
					setRect( {
						top: r.top,
						left: r.left,
						width: r.width,
						height: r.height,
					} );
				}
			} else if ( prevRect !== null ) {
				prevRect = null;
				setRect( null );
			}
			rafRef.current = requestAnimationFrame( tick );
		};

		rafRef.current = requestAnimationFrame( tick );
		return () => {
			if ( rafRef.current ) {
				cancelAnimationFrame( rafRef.current );
			}
		};
	}, [ selector, active ] );

	return { rect };
};

/**
 * SpotlightTour コンポーネント
 *
 * @param {Object}   props
 * @param {Array}    props.steps       ステップ定義配列 { target: string|null, title, description, link? }
 * @param {string}   props.page        ページ識別子（'inquiries' または 'builder'）
 * @param {boolean}  [props.forceShow] true のとき status API をスキップして即表示
 * @param {Function} [props.onClose]   ツアー終了コールバック
 * @param {Function} [props.onShow]    ツアーが非表示→表示に遷移したタイミングで呼ばれるコールバック
 */
const SpotlightTour = ( {
	steps,
	page,
	forceShow = false,
	onClose,
	onShow,
} ) => {
	const [ visible, setVisible ] = useState( false );
	const [ currentIndex, setCurrentIndex ] = useState( 0 );
	const popoverRef = useRef( null );
	const prevVisibleRef = useRef( false );
	// forceShow が true→false に戻っても status API を再チェックしないためのガード
	const didAutoCheckRef = useRef( false );

	const currentTarget = steps[ currentIndex ]?.target ?? null;
	const { rect } = useSpotlight( currentTarget, visible );

	const total = steps.length;

	/** visible が false→true に遷移したタイミングで onShow を呼ぶ */
	useEffect( () => {
		if ( visible && ! prevVisibleRef.current ) {
			onShow?.();
		}
		prevVisibleRef.current = visible;
	}, [ visible, onShow ] );

	// 閉じた記録はユーザー単位で扱う（同じブラウザを別ユーザーが使っても混ざらないよう、キーにユーザー ID を含める）
	const userId = window.formiiAdmin?.currentUserId ?? 0;
	const lsKey = `formii_tour_dismissed_${ userId }_${ page }`;

	/** ツアー終了処理 */
	const handleClose = useCallback( () => {
		try {
			localStorage.setItem( lsKey, 'true' );
		} catch {}
		// 失敗しても画面の操作は妨げない（localStorage 側に記録済みのため）。
		restFetch( 'tutorial/dismiss', {
			method: 'POST',
			params: { page },
		} ).catch( () => {} );
		setVisible( false );
		if ( onClose ) {
			onClose();
		}
	}, [ page, lsKey, onClose ] );

	/** 起動時: forceShow でなければ status API を確認（初回マウント時のみ） */
	useEffect( () => {
		if ( forceShow ) {
			try {
				localStorage.removeItem( lsKey );
			} catch {}
			setVisible( true );
			setCurrentIndex( 0 );
			return;
		}
		// forceShow が true→false に戻った際の再チェックを防ぐ
		if ( didAutoCheckRef.current ) {
			return;
		}
		didAutoCheckRef.current = true;

		// localStorage に dismissed 記録があれば REST API を叩かずにスキップ
		try {
			if ( localStorage.getItem( lsKey ) === 'true' ) {
				return;
			}
		} catch {}

		restFetch( 'tutorial/status', { params: { page } } )
			.then( ( { data } ) => {
				if ( ! data.dismissed ) {
					setVisible( true );
				} else {
					// user_meta が dismissed なら localStorage にも記録
					try {
						localStorage.setItem( lsKey, 'true' );
					} catch {}
				}
			} )
			.catch( () => {} );
	}, [ forceShow, page, lsKey ] );

	/** ステップ変更時: ターゲットへスクロール後に位置を再計算 */
	useEffect( () => {
		if ( ! visible ) {
			return;
		}
		const selector = steps[ currentIndex ]?.target;
		if ( ! selector ) {
			return;
		}
		const el = document.querySelector( selector );
		if ( ! el ) {
			return;
		}
		// JS で明示した smooth は reduce でもブラウザが止めないため、ここで分岐する
		const reduced =
			typeof window.matchMedia === 'function' &&
			window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		el.scrollIntoView( {
			behavior: reduced ? 'auto' : 'smooth',
			block: 'center',
		} );
	}, [ currentIndex, visible, steps ] );

	/** フォーカストラップ + Esc でツアー終了 */
	useEffect( () => {
		if ( ! visible ) {
			return;
		}
		const popoverEl = popoverRef.current;
		if ( ! popoverEl ) {
			return;
		}
		// 閉じたときに戻すため、開く前にフォーカスがあった要素（「ヘルプ」ボタン等）を記録する。
		const prev = popoverEl.ownerDocument.activeElement;
		popoverEl.focus();

		const handleKeyDown = ( e ) => {
			if ( e.key === 'Escape' ) {
				handleClose();
				return;
			}
			if ( e.key !== 'Tab' ) {
				return;
			}

			const focusable = popoverEl.querySelectorAll(
				'button, a[href], input, [tabindex]:not([tabindex="-1"])'
			);
			if ( focusable.length === 0 ) {
				return;
			}
			const first = focusable[ 0 ];
			const last = focusable[ focusable.length - 1 ];
			// グローバルの document ではなく、ポップオーバーが属する文書から取る。
			// iframe（ブロックエディタ等）に埋め込まれた場合、グローバル側は
			// 別文書を指しフォーカストラップが効かなくなる。
			const active = popoverEl.ownerDocument.activeElement;

			// 他の部品（編集サイドバーの自動フォーカス等）がフォーカスを奪ってダイアログの
			// 外にある場合も、Tab でダイアログの中へ戻す（aria-modal のトラップを保つ）。
			if ( ! popoverEl.contains( active ) ) {
				e.preventDefault();
				( e.shiftKey ? last : first ).focus();
				return;
			}

			if ( e.shiftKey ) {
				if ( active === first ) {
					e.preventDefault();
					last.focus();
				}
			} else if ( active === last ) {
				e.preventDefault();
				first.focus();
			}
		};

		document.addEventListener( 'keydown', handleKeyDown );
		return () => {
			document.removeEventListener( 'keydown', handleKeyDown );
			// 閉じたらフォーカスを元の要素へ戻す（body や DOM から外れた要素は飛ばす）。
			if (
				prev &&
				prev !== popoverEl.ownerDocument.body &&
				prev.isConnected &&
				typeof prev.focus === 'function'
			) {
				prev.focus();
			}
		};
	}, [ visible, handleClose ] );

	const handlePrev = () => setCurrentIndex( ( i ) => Math.max( 0, i - 1 ) );

	const handleNext = () => {
		if ( currentIndex >= total - 1 ) {
			handleClose();
		} else {
			setCurrentIndex( ( i ) => i + 1 );
		}
	};

	if ( ! visible ) {
		return null;
	}

	const step = steps[ currentIndex ];

	return createPortal(
		<>
			<SpotlightOverlay rect={ rect } onClose={ handleClose } />
			<TourPopover
				ref={ popoverRef }
				rect={ rect }
				step={ step }
				currentIndex={ currentIndex }
				total={ total }
				isFirst={ currentIndex === 0 }
				isLast={ currentIndex === total - 1 }
				onPrev={ handlePrev }
				onNext={ handleNext }
				onClose={ handleClose }
			/>
		</>,
		document.body
	);
};

export default SpotlightTour;
