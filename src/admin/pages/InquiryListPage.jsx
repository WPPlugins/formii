/**
 * 問い合わせ一覧ページコンポーネント — Phase 15 リライト (T328/T329)
 *
 * 検索、フィルター、未読/既読の切り替えを含む。対応ステータス・スターなどは Formii Pro が差し込み口（data/inquiryListExtensions.js）から足す。
 *
 * B-6/B-7/B-9/B-12/B-19 の状態設計:
 *   - 「検索」ボタンは廃止し全フィルタを即時適用する（キーワード検索のみ 300ms
 *     デバウンス）。日付は逆転を検出できるよう、確定を 300ms デバウンスしてから
 *     評価し、逆転していれば fetch を発行せずエラーを表示する。
 *   - 初回読み込み中は PageHero・フィルタバーを残し、データ領域だけをスケルトン
 *     （行型5行）にする。再取得中はテーブルを残したまま aria-busy を立て、
 *     300ms を超えて未解決の場合のみ進捗バーを出す。
 *   - 一覧取得は restFetch() を使い、401/403 を「セッション切れ」、その他の
 *     失敗を「通信エラー」として出し分ける（再読み込み導線／再試行導線）。
 *   - 行操作（未読/既読の切り替え・削除）の失敗はダイアログではなくトースト
 *     で通知する。ステータス変更は楽観的更新＋失敗時ロールバック。
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import {
	useState,
	useEffect,
	useCallback,
	useMemo,
	useRef,
	useSyncExternalStore,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import ConfirmDialog from '../components/ConfirmDialog';
import InquiryDetailModal from '../components/InquiryDetailModal';
import Pagination from '../components/Pagination';
import { BulkActions } from '../components/InquiryList';
import SpotlightTour from '../components/SpotlightTour';
import { can } from '../data/capabilities';
import { restFetch } from '../utils/restFetch';
import {
	FormiiPageHero,
	FormiiInput,
	FormiiSelect,
	FormiiButton,
	FormiiEmptyState,
	FormiiSkeleton,
	normalizeReadStatus,
} from '../components/ui';
import {
	subscribeInquiryListExtensions,
	getInquiryListExtensionsVersion,
	layoutInquiryListColumns,
	getInquiryFilters,
	buildInquiryFilterParams,
	getInquiryFilterChips,
	getInquiryBulkActions,
	getTourSteps,
} from '../data/inquiryListExtensions';
import { fetchWithUserLocale } from '../utils/userLocale';

/** キーワード検索・日付確定のデバウンス時間（ms）。 */
const FILTER_DEBOUNCE_MS = 300;
/** 再取得の進捗バーを出すまでの猶予（ms）。 */
const PROGRESS_DELAY_MS = 300;
/** 行操作の失敗トーストが自動的に消えるまでの時間（ms）。 */
const ERROR_TOAST_DURATION_MS = 6000;

/** 未読/既読の絞り込みチップ用ラベル（フィルタ select の選択肢と同じ文言）。 */
const READ_STATUS_LABELS = {
	unread: __( 'Unread', 'formii' ),
	read: __( 'Read', 'formii' ),
};

/** 無料コアの一覧 API 引数。差し込みの絞り込みでは上書きさせない。 */
const CORE_QUERY_KEYS = [
	'page',
	'per_page',
	'search',
	'status',
	'form_id',
	'date_from',
	'date_to',
];

/** URL から受け付ける未読/既読の絞り込み値。 */
const URL_STATUS_VALUES = [ 'unread', 'read' ];

/**
 * URL のクエリから絞り込みの初期値を読む。
 *
 * ダッシュボードウィジェットなどから絞り込み済みの一覧を開くために使う。
 * 未読/既読は決まった値だけを受け付ける。差し込みの絞り込みの値は検証せず、
 * 無料コアの予約キー以外をすべて渡す。登録されていないキーは一覧 API の引数に
 * 使われない。不正な値はサーバー側で判定され、一覧は0件になる。
 *
 * @param {string} search `window.location.search` の文字列
 * @return {{status: string, extension: Object<string, string>}} 初期値
 */
const readInitialFilters = ( search ) => {
	const params = new URLSearchParams( search );
	const status = params.get( 'status' ) ?? '';
	const extension = {};
	params.forEach( ( value, key ) => {
		if ( ! CORE_QUERY_KEYS.includes( key ) && '' !== value ) {
			extension[ key ] = value;
		}
	} );
	return {
		status: URL_STATUS_VALUES.includes( status ) ? status : '',
		extension,
	};
};

/**
 * ツアー中に問い合わせが0件の場合に一時表示するダミーデータ。
 * 人名・メールアドレスも翻訳対象にし、サイトの言語に合った例を出す。
 */
const DUMMY_INQUIRIES = [
	{
		id: '__dummy_1',
		form_name: __( 'Contact Form', 'formii' ),
		/* translators: Sample sender name shown in the guided tour. */
		name: __( 'John Smith', 'formii' ),
		/* translators: Sample email address shown in the guided tour. */
		email: __( 'john@example.com', 'formii' ),
		status: 'unread',
		created_at: '2026-07-01 09:00:00',
	},
	{
		id: '__dummy_2',
		form_name: __( 'Contact Form', 'formii' ),
		/* translators: Sample sender name shown in the guided tour. */
		name: __( 'Jane Doe', 'formii' ),
		/* translators: Sample email address shown in the guided tour. */
		email: __( 'jane@example.com', 'formii' ),
		status: 'read',
		created_at: '2026-07-02 14:30:00',
	},
	{
		id: '__dummy_3',
		form_name: __( 'Contact Form', 'formii' ),
		/* translators: Sample sender name shown in the guided tour. */
		name: __( 'Michael Brown', 'formii' ),
		/* translators: Sample email address shown in the guided tour. */
		email: __( 'michael@example.com', 'formii' ),
		status: 'read',
		created_at: '2026-07-03 11:00:00',
	},
];

/**
 * 日時を `YYYY-MM-DD HH:mm:ss` から `YYYY/MM/DD HH:mm` に整形する（秒は表示しない）。
 * タイムゾーン解釈のブレを避けるため Date を経由せず文字列から直接切り出す。
 *
 * @param {string} value サーバーから受け取った日時文字列
 * @return {string} 整形済み日時。値が無ければ「-」
 */
const formatDateTime = ( value ) => {
	if ( ! value ) {
		return '-';
	}
	const match = String( value ).match(
		/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/
	);
	if ( ! match ) {
		return value;
	}
	const [ , y, mo, d, h, mi ] = match;
	return `${ y }/${ mo }/${ d } ${ h }:${ mi }`;
};

/**
 * 開始日が終了日より後（逆転）かどうかを判定する。
 * 片方のみの入力・境界値（等しい）は逆転扱いにしない。
 *
 * @param {string} from 開始日
 * @param {string} to   終了日
 * @return {boolean} 逆転していれば true
 */
const isDateRangeInvalid = ( from, to ) => {
	if ( ! from || ! to ) {
		return false;
	}
	const fromDate = new Date( from );
	const toDate = new Date( to );
	if ( isNaN( fromDate ) || isNaN( toDate ) ) {
		return false;
	}
	return fromDate > toDate;
};

const InquiryListPage = () => {
	// 差し込み口の登録（Formii Pro の列・絞り込み等）が後から増えても描き直す。
	const extensionsVersion = useSyncExternalStore(
		subscribeInquiryListExtensions,
		getInquiryListExtensionsVersion
	);
	// 一括操作（削除・書き出し・一括変更）は Formii Pro が差し込む。1件以上あるときだけ
	// 選択チェックボックス列と一括操作バーを出す。
	const canUseBulk = getInquiryBulkActions().length > 0;

	/** スポットライトツアーの手順。Formii Pro の手順は「操作」の前に入る。 */
	const inquiriesTourSteps = useMemo(
		() => [
			{
				target: '.formii-filter-bar',
				title: __( 'Search & Filter', 'formii' ),
				description: __(
					'Use keyword search or filter by status and date range to narrow down inquiries.',
					'formii'
				),
			},
			{
				target: '#formii-form-filter',
				title: __( 'Form Filter', 'formii' ),
				description: __(
					'Filter inquiries by form. Select a specific form to view only its submissions.',
					'formii'
				),
			},
			{
				target: '.formii-table',
				title: __( 'Inquiry List', 'formii' ),
				description: __(
					'View all received inquiries in a list. Click the Details button to open an inquiry.',
					'formii'
				),
			},
			...getTourSteps( 'inquiries' ),
			{
				target: '.formii-table__col-actions',
				title: __( 'Actions', 'formii' ),
				// 削除権限のない担当者には、削除ボタンを案内しない.
				description: can( 'canDeleteInquiries' )
					? __(
							'Use the Details button to open an inquiry, or the Delete button to remove it.',
							'formii'
						)
					: __(
							'Use the Details button to open an inquiry.',
							'formii'
						),
			},
			{
				target: null,
				title: __( 'All set!', 'formii' ),
				description: __(
					'You have reviewed the basic features of the inquiry list. You can reopen this tour anytime from the Help button.',
					'formii'
				),
			},
		],
		// 版が変わったとき（差し込みの手順が増えたとき）だけ作り直す.
		// eslint-disable-next-line react-hooks/exhaustive-deps
		[ extensionsVersion ]
	);
	const [ tutorialOpen, setTutorialOpen ] = useState( false );
	const [ isTourActive, setIsTourActive ] = useState( false );
	const [ inquiries, setInquiries ] = useState( [] );
	// 初回読み込み中（PageHero・フィルタバーは残し、データ領域だけスケルトンにする）。
	const [ loading, setLoading ] = useState( true );
	// 初回読み込み後の再取得中（テーブルは残したまま aria-busy を立てる）。
	const [ refetching, setRefetching ] = useState( false );
	// 再取得が 300ms を超えて未解決のときだけ進捗バーを見せる。
	const [ progressVisible, setProgressVisible ] = useState( false );
	// 直近の取得失敗種別（'network' | 'session' | null）。
	const [ errorKind, setErrorKind ] = useState( null );
	const [ deleting, setDeleting ] = useState( null );
	const [ deleteConfirm, setDeleteConfirm ] = useState( null );
	const [ selectedInquiryId, setSelectedInquiryId ] = useState( null );

	// 初回の取得が完了した（成功・失敗を問わず）かどうか。フィルタ操作の
	// 有効/無効切り替えや、以降の取得を「初回」扱いしないための判定に使う。
	const hasLoadedRef = useRef( false );
	const progressTimerRef = useRef( null );

	// 成功通知（一括更新・削除など）。alert() ではなくプラグイン統一の
	// .formii-notice バナーで表示し、一定時間で自動的に消す。
	const [ notice, setNotice ] = useState( null );
	const noticeTimerRef = useRef( null );
	const showNotice = useCallback( ( message ) => {
		setNotice( message );
		if ( noticeTimerRef.current ) {
			clearTimeout( noticeTimerRef.current );
		}
		noticeTimerRef.current = setTimeout( () => setNotice( null ), 4000 );
	}, [] );

	// 行操作（未読/既読の切り替え・差し込み部品・削除）の失敗トースト。ホバー・フォーカス中は
	// 自動消去タイマーを止め、離れると残り時間から再開する。
	const [ errorToast, setErrorToast ] = useState( null );
	const errorToastTimeoutRef = useRef( null );
	const errorToastRemainingRef = useRef( ERROR_TOAST_DURATION_MS );
	const errorToastStartRef = useRef( 0 );

	const startErrorToastTimer = useCallback( ( ms ) => {
		clearTimeout( errorToastTimeoutRef.current );
		errorToastRemainingRef.current = ms;
		errorToastStartRef.current = Date.now();
		errorToastTimeoutRef.current = setTimeout( () => {
			setErrorToast( null );
		}, ms );
	}, [] );

	const showErrorToast = useCallback(
		( message ) => {
			setErrorToast( message );
			startErrorToastTimer( ERROR_TOAST_DURATION_MS );
		},
		[ startErrorToastTimer ]
	);

	const pauseErrorToastTimer = useCallback( () => {
		if ( ! errorToastTimeoutRef.current ) {
			return;
		}
		clearTimeout( errorToastTimeoutRef.current );
		errorToastTimeoutRef.current = null;
		const elapsed = Date.now() - errorToastStartRef.current;
		errorToastRemainingRef.current = Math.max(
			0,
			errorToastRemainingRef.current - elapsed
		);
	}, [] );

	const resumeErrorToastTimer = useCallback( () => {
		if ( errorToastTimeoutRef.current ) {
			return;
		}
		if ( errorToastRemainingRef.current <= 0 ) {
			setErrorToast( null );
			return;
		}
		errorToastStartRef.current = Date.now();
		errorToastTimeoutRef.current = setTimeout( () => {
			setErrorToast( null );
		}, errorToastRemainingRef.current );
	}, [] );

	const dismissErrorToast = useCallback( () => {
		clearTimeout( errorToastTimeoutRef.current );
		errorToastTimeoutRef.current = null;
		setErrorToast( null );
	}, [] );

	useEffect(
		() => () => {
			if ( noticeTimerRef.current ) {
				clearTimeout( noticeTimerRef.current );
			}
			if ( errorToastTimeoutRef.current ) {
				clearTimeout( errorToastTimeoutRef.current );
			}
			if ( progressTimerRef.current ) {
				clearTimeout( progressTimerRef.current );
			}
		},
		[]
	);

	const [ currentPage, setCurrentPage ] = useState( 1 );
	const [ totalPages, setTotalPages ] = useState( 0 );
	const [ totalItems, setTotalItems ] = useState( 0 );
	const [ perPage ] = useState( 20 );

	const [ searchQuery, setSearchQuery ] = useState( '' );
	const [ searchInput, setSearchInput ] = useState( '' );
	// URL の絞り込み条件（初回の描画で一度だけ読む）。
	const [ initialFilters ] = useState( () =>
		readInitialFilters( window.location.search )
	);
	const [ statusFilter, setStatusFilter ] = useState( initialFilters.status );
	// 差し込み口の絞り込み欄の値（key => 値）。
	const [ extensionFilters, setExtensionFilters ] = useState(
		initialFilters.extension
	);
	// 日付入力の即時表示用（入力のたびに更新）。
	const [ dateFrom, setDateFrom ] = useState( '' );
	const [ dateTo, setDateTo ] = useState( '' );
	// 実際に fetch へ適用される確定値（逆転していない場合のみデバウンス後に反映）。
	const [ appliedDateFrom, setAppliedDateFrom ] = useState( '' );
	const [ appliedDateTo, setAppliedDateTo ] = useState( '' );
	const [ dateError, setDateError ] = useState( '' );

	const [ forms, setForms ] = useState( [] );
	const [ formFilter, setFormFilter ] = useState( '' );

	const [ selectedIds, setSelectedIds ] = useState( [] );

	// キーワード検索のみ 300ms デバウンスする（他のフィルタは即時適用）。
	useEffect( () => {
		const timer = setTimeout( () => {
			setSearchQuery( searchInput );
		}, FILTER_DEBOUNCE_MS );
		return () => clearTimeout( timer );
	}, [ searchInput ] );

	// 日付は確定（デバウンス後）してから逆転を判定する。逆転していれば
	// エラーを表示するだけで fetch 対象の appliedDateFrom/To は更新しない。
	useEffect( () => {
		const timer = setTimeout( () => {
			if ( isDateRangeInvalid( dateFrom, dateTo ) ) {
				setDateError(
					__( 'Set the start date before the end date.', 'formii' )
				);
				return;
			}
			setDateError( '' );
			setAppliedDateFrom( dateFrom );
			setAppliedDateTo( dateTo );
		}, FILTER_DEBOUNCE_MS );
		return () => clearTimeout( timer );
	}, [ dateFrom, dateTo ] );

	useEffect( () => {
		const fetchForms = async () => {
			try {
				const response = await fetchWithUserLocale(
					`${ window.formiiAdmin.restUrl }forms`,
					{
						headers: { 'X-WP-Nonce': window.formiiAdmin.nonce },
					}
				);
				if ( response.ok ) {
					setForms( await response.json() );
				}
			} catch ( e ) {
				// フォーム一覧は絞り込みセレクトの選択肢にしか使わないため、
				// 取得に失敗しても画面は成立する。利用者に出す価値のある情報が
				// 無いので通知はせず、原因追跡のために開発者向けログだけ残す。
				// eslint-disable-next-line no-console -- 上記のとおり意図的な開発者向けログ。
				console.error( 'Failed to fetch the form list:', e );
			}
		};
		fetchForms();
	}, [] );

	const fetchInquiries = useCallback(
		// silent=true のときはローディング表示（テーブルのアンマウント）を行わない。
		// 一括操作後の再取得でテーブルが一瞬消えるとページが縮み、ブラウザが
		// スクロール位置をトップにクランプしてしまうため、その場に留める。
		async ( page = 1, { silent = false } = {} ) => {
			const isFirstLoad = ! hasLoadedRef.current;

			if ( ! silent ) {
				if ( isFirstLoad ) {
					setLoading( true );
				} else {
					setRefetching( true );
					progressTimerRef.current = setTimeout( () => {
						setProgressVisible( true );
					}, PROGRESS_DELAY_MS );
				}
			}

			try {
				// 差し込みの絞り込みを先に入れ、無料コアの引数は後から入れる（予約キーは差し込みから捨てる）。
				const params = {
					...buildInquiryFilterParams(
						extensionFilters,
						CORE_QUERY_KEYS
					),
					page,
					per_page: perPage,
				};
				if ( searchQuery ) {
					params.search = searchQuery;
				}
				if ( statusFilter ) {
					params.status = statusFilter;
				}
				if ( formFilter ) {
					params.form_id = formFilter;
				}
				if ( appliedDateFrom ) {
					params.date_from = appliedDateFrom;
				}
				if ( appliedDateTo ) {
					params.date_to = appliedDateTo;
				}

				const {
					data,
					total,
					totalPages: pages,
				} = await restFetch( 'inquiries', { params } );

				setInquiries( data );
				setTotalItems( total );
				setTotalPages( pages );
				setCurrentPage( page );
				setErrorKind( null );
			} catch ( err ) {
				setErrorKind( err.kind === 'session' ? 'session' : 'network' );
			} finally {
				hasLoadedRef.current = true;
				if ( ! silent ) {
					if ( isFirstLoad ) {
						setLoading( false );
					} else {
						clearTimeout( progressTimerRef.current );
						setRefetching( false );
						setProgressVisible( false );
					}
				}
			}
		},
		[
			perPage,
			searchQuery,
			statusFilter,
			formFilter,
			extensionFilters,
			appliedDateFrom,
			appliedDateTo,
		]
	);

	useEffect( () => {
		fetchInquiries( 1 );
	}, [ fetchInquiries ] );

	const displayedInquiries =
		isTourActive && inquiries.length === 0 ? DUMMY_INQUIRIES : inquiries;

	const extensionParams = buildInquiryFilterParams(
		extensionFilters,
		CORE_QUERY_KEYS
	);

	const isFiltered = Boolean(
		searchQuery ||
		statusFilter ||
		formFilter ||
		Object.keys( extensionParams ).length > 0 ||
		appliedDateFrom ||
		appliedDateTo
	);

	const handleResetFilters = () => {
		setSearchInput( '' );
		setSearchQuery( '' );
		setStatusFilter( '' );
		setFormFilter( '' );
		setExtensionFilters( {} );
		setDateFrom( '' );
		setDateTo( '' );
		setAppliedDateFrom( '' );
		setAppliedDateTo( '' );
		setDateError( '' );
	};

	const handleDateFromChange = ( e ) => {
		const value = e.target.value;
		setDateFrom( value );
	};

	const handleDateToChange = ( e ) => {
		const value = e.target.value;
		setDateTo( value );
	};

	const handlePageChange = ( page ) => fetchInquiries( page );

	// 一覧の1行へ部分的な変更を反映する（詳細モーダル・Pro の差し込み部品の楽観的更新に使う）。
	const updateInquiry = useCallback( ( inquiryId, patch ) => {
		setInquiries( ( prev ) =>
			prev.map( ( inq ) =>
				inq.id === inquiryId ? { ...inq, ...patch } : inq
			)
		);
	}, [] );

	const handleDeleteClick = ( id, name ) => {
		if ( String( id ).startsWith( '__dummy_' ) ) {
			return;
		}
		setDeleteConfirm( { id, name } );
	};

	const handleDeleteConfirm = async () => {
		if ( ! deleteConfirm ) {
			return;
		}
		const { id: inquiryId } = deleteConfirm;
		try {
			setDeleting( inquiryId );
			setDeleteConfirm( null );
			const response = await fetchWithUserLocale(
				`${ window.formiiAdmin.restUrl }inquiries/${ inquiryId }`,
				{
					method: 'DELETE',
					headers: { 'X-WP-Nonce': window.formiiAdmin.nonce },
				}
			);
			if ( ! response.ok ) {
				throw new Error( 'Failed to delete' );
			}
			fetchInquiries( currentPage, { silent: true } );
		} catch {
			showErrorToast(
				__( 'Could not delete the inquiry. Try again.', 'formii' )
			);
		} finally {
			setDeleting( null );
		}
	};

	const handleDeleteCancel = () => setDeleteConfirm( null );

	const handleSelectAll = ( e ) => {
		setSelectedIds(
			e.target.checked ? inquiries.map( ( inq ) => inq.id ) : []
		);
	};

	const handleSelectOne = ( id ) => {
		setSelectedIds( ( prev ) =>
			prev.includes( id )
				? prev.filter( ( x ) => x !== id )
				: [ ...prev, id ]
		);
	};

	// 一括操作（Pro の CSV 書き出し等）へ渡す、今かかっている絞り込み条件。
	const queryParams = {
		...buildInquiryFilterParams( extensionFilters, CORE_QUERY_KEYS ),
	};
	if ( searchQuery ) {
		queryParams.search = searchQuery;
	}
	if ( statusFilter ) {
		queryParams.status = statusFilter;
	}
	if ( formFilter ) {
		queryParams.form_id = formFilter;
	}
	if ( appliedDateFrom ) {
		queryParams.date_from = appliedDateFrom;
	}
	if ( appliedDateTo ) {
		queryParams.date_to = appliedDateTo;
	}

	const handleDetailClick = ( id ) => setSelectedInquiryId( id );
	const handleDetailClose = () => setSelectedInquiryId( null );

	const allChecked =
		selectedIds.length === inquiries.length && inquiries.length > 0;

	// 件数表示（フィルタバーとテーブルの間）。
	const rangeStart = totalItems === 0 ? 0 : ( currentPage - 1 ) * perPage + 1;
	const rangeEnd = Math.min( currentPage * perPage, totalItems );
	const countText = isFiltered
		? sprintf(
				/* translators: %d = number of matching inquiries */
				__( '%d results', 'formii' ),
				totalItems
			)
		: sprintf(
				/* translators: 1: first item number, 2: last item number, 3: total item count */
				__( 'Showing %1$d–%2$d of %3$d', 'formii' ),
				rangeStart,
				rangeEnd,
				totalItems
			);

	const countChips = [];
	if ( statusFilter ) {
		countChips.push( READ_STATUS_LABELS[ statusFilter ] || statusFilter );
	}
	if ( formFilter ) {
		const matchedForm = forms.find(
			( f ) => String( f.id ) === String( formFilter )
		);
		if ( matchedForm ) {
			countChips.push( matchedForm.name );
		}
	}
	countChips.push(
		...getInquiryFilterChips( extensionFilters, window.formiiAdmin || {} )
	);
	if ( appliedDateFrom || appliedDateTo ) {
		countChips.push(
			`${ appliedDateFrom || '…' } – ${ appliedDateTo || '…' }`
		);
	}
	if ( searchQuery ) {
		countChips.push(
			sprintf(
				/* translators: %s = search keyword */
				__( '“%s”', 'formii' ),
				searchQuery
			)
		);
	}

	const errorMessage =
		errorKind === 'session'
			? __(
					'Your session has expired. Reload the page to continue.',
					'formii'
				)
			: __(
					'Could not load inquiries. Check your connection and try again.',
					'formii'
				);

	// 差し込み部品へ渡す共通の props（部品がグローバル変数を直接読まずに済むようにする）。
	const extensionProps = {
		request: restFetch,
		plan: window.formiiAdmin?.plan || {},
		config: window.formiiAdmin || {},
		ui: { ConfirmDialog },
		refresh: () => fetchInquiries( currentPage, { silent: true } ),
		showNotice,
		showError: showErrorToast,
	};

	// 組み込み列と差し込み列の並び。チェック列は一括操作が使えるときだけ。
	const columnLayout = layoutInquiryListColumns().filter(
		( entry ) =>
			entry.column !== null || entry.key !== 'select' || canUseBulk
	);

	/**
	 * 見出しのセルを描く。
	 *
	 * @param {Object} entry layoutInquiryListColumns() の要素
	 * @return {Element} th
	 */
	const renderHeaderCell = ( entry ) => {
		if ( entry.column ) {
			return (
				<th
					key={ entry.key }
					className={ `formii-table__col-${ entry.key }` }
				>
					{ entry.column.header }
				</th>
			);
		}
		switch ( entry.key ) {
			case 'select':
				return (
					<th key="select" className="formii-table__col-check">
						<input
							type="checkbox"
							checked={ allChecked }
							onChange={ handleSelectAll }
							aria-label={ __( 'Select All', 'formii' ) }
						/>
					</th>
				);
			case 'id':
				return (
					<th key="id" className="formii-table__col-id">
						{ __( 'ID', 'formii' ) }
					</th>
				);
			case 'form':
				return (
					<th key="form" className="formii-table__col-form">
						{ __( 'Form', 'formii' ) }
					</th>
				);
			case 'name':
				return (
					<th key="name" className="formii-table__col-name">
						{ __( 'Name', 'formii' ) }
					</th>
				);
			case 'email':
				return (
					<th key="email" className="formii-table__col-email">
						{ __( 'Email', 'formii' ) }
					</th>
				);
			case 'date':
				return <th key="date">{ __( 'Date', 'formii' ) }</th>;
			default:
				return (
					<th key="actions" className="formii-table__col-actions">
						{ __( 'Actions', 'formii' ) }
					</th>
				);
		}
	};

	/**
	 * 本文のセルを描く。
	 *
	 * @param {Object} entry   layoutInquiryListColumns() の要素
	 * @param {Object} inquiry 行の問い合わせ
	 * @return {Element} td
	 */
	const renderBodyCell = ( entry, inquiry ) => {
		const isDummy = String( inquiry.id ).startsWith( '__dummy_' );
		if ( entry.column ) {
			const { Cell } = entry.column;
			return (
				<td
					key={ entry.key }
					className={ `formii-table__col-${ entry.key }` }
				>
					<Cell
						{ ...extensionProps }
						inquiry={ inquiry }
						updateInquiry={ updateInquiry }
						isDummy={ isDummy }
					/>
				</td>
			);
		}
		switch ( entry.key ) {
			case 'select':
				return (
					<td key="select" className="formii-table__col-check">
						<input
							type="checkbox"
							checked={ selectedIds.includes( inquiry.id ) }
							onChange={ () => handleSelectOne( inquiry.id ) }
							aria-label={ `${ __(
								'Select inquiry',
								'formii'
							) } ${ inquiry.id }` }
						/>
					</td>
				);
			case 'id':
				return (
					<td key="id" className="formii-table__cell-mono">
						{ inquiry.id }
					</td>
				);
			case 'form':
				return (
					<td key="form" className="formii-table__col-form">
						{ inquiry.form_name || '-' }
						{ inquiry.form_deleted && (
							<span className="formii-badge formii-badge--deleted">
								{ __( '(Deleted)', 'formii' ) }
							</span>
						) }
					</td>
				);
			case 'name':
				return (
					<td key="name" className="formii-table__col-name">
						{ inquiry.name || '-' }
					</td>
				);
			case 'email':
				return (
					<td key="email" className="formii-table__col-email">
						{ inquiry.email || '-' }
					</td>
				);
			case 'date':
				return (
					<td key="date" className="formii-table__cell-date">
						{ formatDateTime( inquiry.created_at ) }
					</td>
				);
			default:
				return (
					<td key="actions">
						<div className="formii-table__actions">
							<FormiiButton
								variant="primary"
								icon="fa-solid fa-eye"
								onClick={ () =>
									handleDetailClick( inquiry.id )
								}
							>
								{ __( 'Details', 'formii' ) }
							</FormiiButton>
							{ can( 'canDeleteInquiries' ) && (
								<FormiiButton
									variant="ghost-danger"
									icon={
										deleting === inquiry.id
											? 'fa-solid fa-spinner fa-spin'
											: 'fa-solid fa-trash'
									}
									onClick={ () =>
										handleDeleteClick(
											inquiry.id,
											inquiry.name
										)
									}
									disabled={ deleting === inquiry.id }
								>
									{ deleting === inquiry.id
										? __( 'Deleting…', 'formii' )
										: __( 'Delete', 'formii' ) }
								</FormiiButton>
							) }
						</div>
					</td>
				);
		}
	};

	const createFormHref = `${
		window.formiiAdmin?.adminUrl || ''
	}admin.php?page=formii-form-builder`;

	// 空状態は「絞り込み0件」「まだ0件」の2種。ネストした三項演算子を避けるため
	// JSX の外で先に確定させる。
	const emptyStateNode = isFiltered ? (
		<FormiiEmptyState
			icon="fa-solid fa-filter-circle-xmark"
			title={ __( 'No inquiries match your filters', 'formii' ) }
			description={ __(
				'Try changing or clearing the filters.',
				'formii'
			) }
			action={
				<FormiiButton
					type="button"
					variant="secondary"
					onClick={ handleResetFilters }
				>
					{ __( 'Clear filters', 'formii' ) }
				</FormiiButton>
			}
		/>
	) : (
		<FormiiEmptyState
			icon="fa-solid fa-inbox"
			title={ __( 'No inquiries yet', 'formii' ) }
			description={ __(
				'Inquiries submitted through your contact forms will appear here.',
				'formii'
			) }
			action={
				can( 'canManageForms' ) ? (
					<a
						className="formii-btn formii-btn--primary"
						href={ createFormHref }
					>
						{ __( 'Create a form', 'formii' ) }
					</a>
				) : undefined
			}
		/>
	);

	return (
		<div className="formii-admin">
			{ /* スポットライトツアー — 初回訪問時に自動表示、ヘルプボタンで再表示 */ }
			<SpotlightTour
				steps={ inquiriesTourSteps }
				page="inquiries"
				forceShow={ tutorialOpen }
				onShow={ () => setIsTourActive( true ) }
				onClose={ () => {
					setIsTourActive( false );
					setTutorialOpen( false );
				} }
			/>
			<FormiiPageHero
				breadcrumbs={ [
					{
						icon: 'fa-solid fa-puzzle-piece',
						label: __( 'Formii', 'formii' ),
					},
					{ label: __( 'Inquiries', 'formii' ) },
				] }
				title={ __( 'Inquiry List', 'formii' ) }
				description={ __(
					'Manage and respond to contact form submissions.',
					'formii'
				) }
				actions={ [
					{
						icon: 'fa-solid fa-circle-question',
						label: __( 'Help', 'formii' ),
						variant: 'secondary',
						onClick: () => {
							// 成否によらずツアーは開く。リセットに失敗しても
							// 案内が見られなくなる方が困るため。
							restFetch( 'tutorial/reset', {
								method: 'POST',
								params: { page: 'inquiries' },
							} ).finally( () => setTutorialOpen( true ) );
						},
					},
					{
						icon: 'fa-solid fa-rotate',
						label: __( 'Refresh', 'formii' ),
						variant: 'secondary',
						onClick: () => fetchInquiries( currentPage ),
					},
				] }
			/>

			{ /* 直近の取得失敗（初回・再取得を問わない）。データが残っていれば
			     画面を丸ごと差し替えず、テーブルはそのまま下に表示され続ける。 */ }
			{ errorKind && (
				<div
					className="formii-notice formii-notice--error"
					role="alert"
				>
					<i
						className="fa-solid fa-circle-exclamation"
						aria-hidden="true"
					/>
					<span>{ errorMessage }</span>
					{ errorKind === 'session' ? (
						<button
							type="button"
							className="formii-btn formii-btn--secondary"
							onClick={ () => window.location.reload() }
						>
							{ __( 'Reload', 'formii' ) }
						</button>
					) : (
						<button
							type="button"
							className="formii-btn formii-btn--secondary"
							onClick={ () => fetchInquiries( currentPage ) }
						>
							{ __( 'Retry', 'formii' ) }
						</button>
					) }
				</div>
			) }

			{ /* 一括操作などの成功通知。画面下部に固定表示するトーストにして、
			     スクロール位置を変えずに操作した位置の近くで結果が分かるようにする。
			     自動消去＋手動で閉じられる。 */ }
			{ notice && (
				<div
					className="formii-toast formii-toast--success"
					role="status"
				>
					<i
						className="fa-solid fa-circle-check formii-toast__icon"
						aria-hidden="true"
					/>
					<span className="formii-toast__message">{ notice }</span>
					<button
						type="button"
						className="formii-toast__dismiss"
						onClick={ () => setNotice( null ) }
						aria-label={ __( 'Dismiss', 'formii' ) }
					>
						<i className="fa-solid fa-xmark" aria-hidden="true" />
					</button>
				</div>
			) }

			{ /* 行操作（未読/既読の切り替え・差し込み部品・削除）の失敗トースト。 */ }
			{ errorToast && (
				<div
					className="formii-toast formii-toast--error"
					role="alert"
					onMouseEnter={ pauseErrorToastTimer }
					onMouseLeave={ resumeErrorToastTimer }
					onFocus={ pauseErrorToastTimer }
					onBlur={ resumeErrorToastTimer }
				>
					<i
						className="fa-solid fa-circle-exclamation formii-toast__icon"
						aria-hidden="true"
					/>
					<span className="formii-toast__message">
						{ errorToast }
					</span>
					<button
						type="button"
						className="formii-toast__dismiss"
						onClick={ dismissErrorToast }
						aria-label={ __( 'Dismiss', 'formii' ) }
					>
						<i className="fa-solid fa-xmark" aria-hidden="true" />
					</button>
				</div>
			) }

			{ /* 検索・フィルターバー（全フィルタ即時適用。キーワードのみデバウンス） */ }
			<div className="formii-filter-bar">
				<div className="formii-filter-bar__fields">
					<div className="formii-filter-bar__field">
						<label
							className="formii-filter-bar__label"
							htmlFor="formii-form-filter"
						>
							{ __( 'Form', 'formii' ) }
						</label>
						<FormiiSelect
							id="formii-form-filter"
							value={ formFilter }
							onChange={ ( e ) =>
								setFormFilter( e.target.value )
							}
						>
							<option value="">{ __( 'All', 'formii' ) }</option>
							{ forms.map( ( form ) => (
								<option key={ form.id } value={ form.id }>
									{ form.name }
								</option>
							) ) }
						</FormiiSelect>
					</div>

					<div className="formii-filter-bar__field">
						<label
							className="formii-filter-bar__label"
							htmlFor="formii-search"
						>
							{ __( 'Search', 'formii' ) }
						</label>
						<FormiiInput
							id="formii-search"
							type="text"
							value={ searchInput }
							onChange={ ( e ) =>
								setSearchInput( e.target.value )
							}
							placeholder={ __( 'Name or Email', 'formii' ) }
							style={ { width: '300px', maxWidth: '100%' } }
							disabled={ loading }
						/>
					</div>

					<div className="formii-filter-bar__field">
						<label
							className="formii-filter-bar__label"
							htmlFor="formii-status-filter"
						>
							{ __( 'Read Status', 'formii' ) }
						</label>
						<FormiiSelect
							id="formii-status-filter"
							value={ statusFilter }
							onChange={ ( e ) =>
								setStatusFilter( e.target.value )
							}
						>
							<option value="">{ __( 'All', 'formii' ) }</option>
							<option value="unread">
								{ __( 'Unread', 'formii' ) }
							</option>
							<option value="read">
								{ __( 'Read', 'formii' ) }
							</option>
						</FormiiSelect>
					</div>

					{ /* Formii Pro などが差し込む絞り込み欄（ラベルと入力は部品が描く） */ }
					{ getInquiryFilters().map( ( filter ) => (
						<div
							key={ filter.key }
							className="formii-filter-bar__field"
						>
							<filter.Component
								value={ extensionFilters[ filter.key ] ?? '' }
								onChange={ ( value ) =>
									setExtensionFilters( ( prev ) => ( {
										...prev,
										[ filter.key ]: value,
									} ) )
								}
								plan={ extensionProps.plan }
								config={ extensionProps.config }
							/>
						</div>
					) ) }

					<div className="formii-filter-bar__field">
						<label
							className="formii-filter-bar__label"
							htmlFor="formii-date-from"
						>
							{ __( 'Start Date', 'formii' ) }
						</label>
						<FormiiInput
							id="formii-date-from"
							type="date"
							value={ dateFrom }
							onChange={ handleDateFromChange }
							className={ dateError ? 'formii-input--error' : '' }
							aria-invalid={ dateError ? 'true' : undefined }
						/>
					</div>

					<div className="formii-filter-bar__field">
						<label
							className="formii-filter-bar__label"
							htmlFor="formii-date-to"
						>
							{ __( 'End Date', 'formii' ) }
						</label>
						<FormiiInput
							id="formii-date-to"
							type="date"
							value={ dateTo }
							onChange={ handleDateToChange }
							className={ dateError ? 'formii-input--error' : '' }
							aria-invalid={ dateError ? 'true' : undefined }
						/>
					</div>

					<div className="formii-filter-bar__actions">
						<FormiiButton
							type="button"
							variant="ghost"
							icon="fa-solid fa-xmark"
							onClick={ handleResetFilters }
						>
							{ __( 'Reset', 'formii' ) }
						</FormiiButton>
					</div>
				</div>

				{ dateError && (
					<p className="formii-filter-bar__error">
						<i
							className="fa-solid fa-triangle-exclamation"
							aria-hidden="true"
						/>
						{ dateError }
					</p>
				) }
			</div>

			{ /* データ領域: 初回はスケルトン、以降はエラーバナー・空状態・テーブル */ }
			{ loading ? (
				<FormiiSkeleton
					variant="row"
					label={ __( 'Loading inquiries', 'formii' ) }
				/>
			) : (
				! ( errorKind && displayedInquiries.length === 0 ) && (
					<>
						{ totalItems > 0 && (
							<div className="formii-count-bar">
								<span className="formii-count-bar__text">
									{ countText }
								</span>
								{ countChips.length > 0 && (
									<div className="formii-count-bar__chips">
										{ countChips.map( ( chip, index ) => (
											<span
												key={ index }
												className="formii-count-bar__chip"
											>
												{ chip }
											</span>
										) ) }
									</div>
								) }
							</div>
						) }

						{ displayedInquiries.length === 0 ? (
							emptyStateNode
						) : (
							<>
								<div
									className="formii-table-wrap"
									tabIndex={ 0 }
									role="region"
									aria-label={ __(
										'Inquiry list',
										'formii'
									) }
									aria-busy={
										refetching ? 'true' : undefined
									}
								>
									{ progressVisible && (
										<div className="formii-table__progress is-visible" />
									) }
									<table className="formii-table">
										<thead>
											<tr>
												{ columnLayout.map(
													renderHeaderCell
												) }
											</tr>
										</thead>
										<tbody>
											{ displayedInquiries.map(
												( inquiry ) => (
													<tr
														key={ inquiry.id }
														className={
															normalizeReadStatus(
																inquiry.status
															) === 'unread'
																? 'formii-table__row--unread'
																: ''
														}
													>
														{ columnLayout.map(
															( entry ) =>
																renderBodyCell(
																	entry,
																	inquiry
																)
														) }
													</tr>
												)
											) }
										</tbody>
									</table>
								</div>

								<Pagination
									currentPage={ currentPage }
									totalPages={ totalPages }
									totalItems={ totalItems }
									perPage={ perPage }
									onPageChange={ handlePageChange }
								/>
							</>
						) }
					</>
				)
			) }

			<InquiryDetailModal
				isOpen={ selectedInquiryId !== null }
				inquiryId={ selectedInquiryId }
				onClose={ handleDetailClose }
				onInquiryChange={ updateInquiry }
				extensionProps={ extensionProps }
				onDelete={ ( inq ) => {
					handleDetailClose();
					handleDeleteClick( inq.id, inq.name );
				} }
			/>

			<ConfirmDialog
				isOpen={ deleteConfirm !== null }
				title={ __( 'Delete inquiry', 'formii' ) }
				message={
					deleteConfirm
						? sprintf(
								/* translators: %s: 送信者名 */
								__(
									'Delete the inquiry from "%s"? This cannot be undone.',
									'formii'
								),
								deleteConfirm.name
							)
						: ''
				}
				onConfirm={ handleDeleteConfirm }
				onCancel={ handleDeleteCancel }
				confirmText={ __( 'Delete', 'formii' ) }
				confirmStyle="danger"
			/>

			{ /* 一括操作バー（Formii Pro が一括操作を差し込んだときだけ）— 選択時に下部から slide-in */ }
			{ canUseBulk && (
				<BulkActions
					selectedIds={ selectedIds }
					queryParams={ queryParams }
					onClearSelection={ () => setSelectedIds( [] ) }
					extensionProps={ extensionProps }
				/>
			) }
		</div>
	);
};

export default InquiryListPage;
