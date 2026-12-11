/**
 * 問い合わせ一覧・詳細へ部品を差し込む口
 *
 * Formii Pro が対応ステータス・スターなどの列・絞り込み・詳細項目・一括操作・ツアー手順を
 * `window.formii.registerInquiry*()` / `registerTourStep()` で登録する。registerFormSettingsPanel と同じく、
 * Pro が先に読み込まれても `window.formii._xxxQueue` に積んだ分を読み込み時に取り込む。
 *
 * 部品へ渡す props（グローバル変数を直接読まずに済むよう、無料コアが渡す）:
 *   列の Cell・詳細の Component: { inquiry, updateInquiry( id, patch ), refresh(), request, plan, config, ui, showNotice, showError, isDummy }
 *   絞り込みの Component: { value, onChange( value ), plan, config }
 *   一括操作の Component: { selectedIds, queryParams, disabled, clearSelection(), request, plan, config, ui, refresh(), showNotice, showError }
 *   request は restFetch（restUrl と nonce を付ける）、config は window.formiiAdmin、
 *   ui は { ConfirmDialog }（無料コアの確認ダイアログ）、queryParams は一覧に今かかっている絞り込み。
 *   一括操作が1件以上登録されたときだけ、無料コアは選択チェックボックス列と一括操作バーを出す。
 *   updateInquiry は画面の表示だけを変える（楽観的更新）。保存の通信と失敗時の戻しは部品が行う。
 *
 * @package
 * @license https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since   1.6.0
 */

const columns = [];
const filters = [];
const detailFields = [];
const bulkActions = [];
const tourSteps = [];
let version = 0;
const listeners = new Set();

/** 一覧の組み込み列（左から順）。差し込み列の after に指定できる。 */
export const BUILTIN_COLUMN_KEYS = [
	'select',
	'id',
	'form',
	'name',
	'email',
	'date',
	'actions',
];

const notify = () => {
	version += 1;
	listeners.forEach( ( listener ) => listener() );
};

const isKey = ( value ) => typeof value === 'string' && value !== '';

const isEmptyValue = ( value ) =>
	value === undefined || value === null || value === '';

/**
 * 同じ key が無ければ追加して知らせる。
 *
 * @param {Array}  list 登録先
 * @param {Object} item 登録するもの
 */
const addUnique = ( list, item ) => {
	if ( list.some( ( entry ) => entry.key === item.key ) ) {
		return;
	}
	list.push( item );
	notify();
};

/**
 * 登録の変化を購読する（useSyncExternalStore 用）。
 *
 * @param {Function} listener 変化の通知
 * @return {Function} 購読の解除
 */
export const subscribeInquiryListExtensions = ( listener ) => {
	listeners.add( listener );
	return () => listeners.delete( listener );
};

/**
 * 登録の版（useSyncExternalStore のスナップショット）。
 *
 * @return {number} 版
 */
export const getInquiryListExtensionsVersion = () => version;

/**
 * 一覧に列を追加する。
 *
 * @param {Object}   column         列の定義
 * @param {string}   column.key     一意の文字列（th・td の class は formii-table__col-{key}）
 * @param {string}   column.header  見出し
 * @param {Function} column.Cell    セルの部品
 * @param {string}   [column.after] この組み込み列の後ろに置く（既定 date）
 */
export const registerInquiryListColumn = ( column ) => {
	if (
		! column ||
		! isKey( column.key ) ||
		typeof column.header !== 'string' ||
		typeof column.Cell !== 'function'
	) {
		return;
	}
	addUnique( columns, column );
};

/**
 * 登録済みの列。
 *
 * @return {Array<Object>} 列の定義
 */
export const getInquiryListColumns = () => [ ...columns ];

/**
 * 組み込み列と差し込み列を並べる。
 *
 * @param {string[]} builtinKeys 組み込み列（左から順）
 * @return {Array<{key: string, column: Object|null}>} 並び。column が null なら組み込み列
 */
export const layoutInquiryListColumns = (
	builtinKeys = BUILTIN_COLUMN_KEYS
) => {
	const layout = builtinKeys.map( ( key ) => ( { key, column: null } ) );
	columns.forEach( ( column ) => {
		const anchor =
			builtinKeys.includes( column.after ) && column.after !== 'actions'
				? column.after
				: 'date';
		let index = layout.findIndex(
			( entry ) => entry.column === null && entry.key === anchor
		);
		if ( index < 0 ) {
			index = layout.length - 2;
		}
		// 同じ組み込み列の後ろに既に置いた差し込み列の、さらに後ろへ置く（登録順を保つ）。
		while (
			index + 1 < layout.length &&
			layout[ index + 1 ].column !== null
		) {
			index += 1;
		}
		layout.splice( index + 1, 0, { key: column.key, column } );
	} );
	return layout;
};

/**
 * 絞り込み欄を追加する。
 *
 * @param {Object}   filter             絞り込みの定義
 * @param {string}   filter.key         一意の文字列（値の保存キー）
 * @param {Function} filter.Component   欄の部品（ラベルと入力を自分で描く）
 * @param {Function} filter.toParams    ( value ) => 一覧 API の引数
 * @param {Function} [filter.chipLabel] ( value, config ) => 絞り込み中チップの文言
 */
export const registerInquiryFilter = ( filter ) => {
	if (
		! filter ||
		! isKey( filter.key ) ||
		typeof filter.Component !== 'function' ||
		typeof filter.toParams !== 'function'
	) {
		return;
	}
	addUnique( filters, filter );
};

/**
 * 登録済みの絞り込み。
 *
 * @return {Array<Object>} 絞り込みの定義
 */
export const getInquiryFilters = () => [ ...filters ];

/**
 * 絞り込みの値から一覧 API の引数を作る。
 *
 * @param {Object}   values       key => 値
 * @param {string[]} reservedKeys 無料コアの引数（page・status など）。差し込みでは上書きさせない
 * @return {Object} 引数
 */
export const buildInquiryFilterParams = ( values = {}, reservedKeys = [] ) =>
	filters.reduce( ( params, filter ) => {
		const value = values[ filter.key ];
		if ( isEmptyValue( value ) ) {
			return params;
		}
		let extra;
		try {
			extra = filter.toParams( value );
		} catch {
			return params;
		}
		if ( ! extra || typeof extra !== 'object' || Array.isArray( extra ) ) {
			return params;
		}
		const next = { ...params };
		Object.keys( extra ).forEach( ( key ) => {
			if (
				! reservedKeys.includes( key ) &&
				! isEmptyValue( extra[ key ] )
			) {
				next[ key ] = extra[ key ];
			}
		} );
		return next;
	}, {} );

/**
 * 絞り込み中チップの文言を作る。
 *
 * @param {Object} values key => 値
 * @param {Object} config window.formiiAdmin
 * @return {string[]} 文言
 */
export const getInquiryFilterChips = ( values = {}, config = {} ) =>
	filters.reduce( ( chips, filter ) => {
		const value = values[ filter.key ];
		if ( isEmptyValue( value ) || typeof filter.chipLabel !== 'function' ) {
			return chips;
		}
		let label;
		try {
			label = filter.chipLabel( value, config );
		} catch {
			return chips;
		}
		return typeof label === 'string' && label !== ''
			? [ ...chips, label ]
			: chips;
	}, [] );

/**
 * 詳細画面に項目を追加する。
 *
 * @param {Object}   field             項目の定義
 * @param {string}   field.key         一意の文字列
 * @param {string}   field.label       見出し
 * @param {Function} field.Component   値の部品
 * @param {number}   [field.order]     並び順（昇順。既定 100）
 * @param {string}   [field.placement] 'meta'（上部のメタ欄。既定）か 'section'（本文のセクション）
 * @param {string}   [field.icon]      セクションの見出しアイコン（Font Awesome の class）
 */
export const registerInquiryDetailField = ( field ) => {
	if (
		! field ||
		! isKey( field.key ) ||
		typeof field.label !== 'string' ||
		typeof field.Component !== 'function'
	) {
		return;
	}
	addUnique( detailFields, {
		...field,
		order: Number.isFinite( field.order ) ? field.order : 100,
		placement: field.placement === 'section' ? 'section' : 'meta',
	} );
};

/**
 * 登録済みの詳細項目（order の昇順）。
 *
 * @param {string} [placement] 'meta' か 'section'。省くと全件
 * @return {Array<Object>} 項目の定義
 */
export const getInquiryDetailFields = ( placement ) =>
	detailFields
		.filter( ( field ) => ! placement || field.placement === placement )
		.sort( ( a, b ) => a.order - b.order );

/**
 * 一括操作を追加する。
 *
 * @param {Object}   action           一括操作の定義
 * @param {string}   action.key       一意の文字列
 * @param {string}   action.label     読み上げ用の名前
 * @param {Function} action.Component 操作の部品
 */
export const registerInquiryBulkAction = ( action ) => {
	if (
		! action ||
		! isKey( action.key ) ||
		typeof action.label !== 'string' ||
		typeof action.Component !== 'function'
	) {
		return;
	}
	addUnique( bulkActions, action );
};

/**
 * 登録済みの一括操作。
 *
 * @return {Array<Object>} 一括操作の定義
 */
export const getInquiryBulkActions = () => [ ...bulkActions ];

/**
 * 使い方ツアーに手順を追加する（無料コアの「操作」手順の前に入る）。
 *
 * @param {string} page 画面（例: inquiries）
 * @param {Object} step { target, title, description }
 */
export const registerTourStep = ( page, step ) => {
	if (
		! isKey( page ) ||
		! step ||
		typeof step.title !== 'string' ||
		typeof step.description !== 'string'
	) {
		return;
	}
	if (
		tourSteps.some(
			( entry ) => entry.page === page && entry.step.title === step.title
		)
	) {
		return;
	}
	tourSteps.push( { page, step } );
	notify();
};

/**
 * 画面ごとのツアー手順。
 *
 * @param {string} page 画面
 * @return {Array<Object>} 手順
 */
export const getTourSteps = ( page ) =>
	tourSteps
		.filter( ( entry ) => entry.page === page )
		.map( ( entry ) => entry.step );

// Formii Pro 向けのグローバルな口。Pro が先に読み込まれた場合は待ち行列を取り込む。
if ( typeof window !== 'undefined' ) {
	window.formii = window.formii || {};
	const take = ( name ) => {
		const queued = Array.isArray( window.formii[ name ] )
			? window.formii[ name ]
			: [];
		window.formii[ name ] = [];
		return queued;
	};
	const columnQueue = take( '_inquiryListColumnQueue' );
	const filterQueue = take( '_inquiryFilterQueue' );
	const detailQueue = take( '_inquiryDetailFieldQueue' );
	const bulkQueue = take( '_inquiryBulkActionQueue' );
	const tourQueue = take( '_tourStepQueue' );

	window.formii.registerInquiryListColumn = registerInquiryListColumn;
	window.formii.registerInquiryFilter = registerInquiryFilter;
	window.formii.registerInquiryDetailField = registerInquiryDetailField;
	window.formii.registerInquiryBulkAction = registerInquiryBulkAction;
	window.formii.registerTourStep = registerTourStep;

	columnQueue.forEach( registerInquiryListColumn );
	filterQueue.forEach( registerInquiryFilter );
	detailQueue.forEach( registerInquiryDetailField );
	bulkQueue.forEach( registerInquiryBulkAction );
	tourQueue.forEach(
		( item ) => item && registerTourStep( item.page, item.step )
	);
}
