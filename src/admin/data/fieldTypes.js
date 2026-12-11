/**
 * フィールド型レジストリ（単一の真実源）
 *
 * 無料コアのフィールド型定義を一元管理する。従来は FieldPalette / FieldItem /
 * FormPreview / FieldEditorSidebar に定義が重複していたが、本モジュールへ集約する。
 * Formii Pro は `window.formii.registerFieldType()` を通じて高度フィールド型を
 * 注入する（拡張戦略・案b。契約: specs/002-wporg-submission/contracts/extension-hooks.md）。
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.1.0
 */

import { __ } from '@wordpress/i18n';

/**
 * コアフィールド型定義。
 *
 * 各エントリ:
 * - type        {string}  一意のフィールド型スラッグ
 * - label       {string}  表示ラベル
 * - icon        {string}  Font Awesome クラス
 * - color       {string}  カラーキー（CSS モディファイア用）
 * - description {string}  パレットの説明文
 * - group       {'standard'|'japanese'|'advanced'} パレット表示グループ
 * - isCore      {boolean} 無料コア同梱なら true。false は将来 Formii Pro へ移設（WB-03）
 * - palette     {boolean} フィールドパレットに追加ボタンを表示するなら true
 * - badge       {string}  （任意）フィールドカードに表示するバッジ
 */
const coreFieldTypes = [
	// ── 汎用フィールド ──
	{
		type: 'text',
		label: __( 'Text', 'formii' ),
		icon: 'fa-solid fa-font',
		color: 'indigo',
		description: __( 'Single-line text input', 'formii' ),
		group: 'general',
		isCore: true,
		palette: true,
	},
	{
		type: 'email',
		label: __( 'Email', 'formii' ),
		icon: 'fa-solid fa-envelope',
		color: 'violet',
		description: __( 'Email address input', 'formii' ),
		group: 'general',
		isCore: true,
		palette: true,
	},
	{
		type: 'textarea',
		label: __( 'Textarea', 'formii' ),
		icon: 'fa-solid fa-align-left',
		color: 'blue',
		description: __( 'Multi-line text input', 'formii' ),
		group: 'general',
		isCore: true,
		palette: true,
	},
	{
		type: 'checkbox',
		label: __( 'Checkbox', 'formii' ),
		icon: 'fa-solid fa-square-check',
		color: 'teal',
		description: __( 'Multiple selection', 'formii' ),
		group: 'general',
		isCore: true,
		palette: true,
	},
	{
		type: 'radio',
		label: __( 'Radio Button', 'formii' ),
		icon: 'fa-solid fa-circle-dot',
		color: 'teal',
		description: __( 'Single selection', 'formii' ),
		group: 'general',
		isCore: true,
		palette: true,
	},
	{
		type: 'select',
		label: __( 'Select', 'formii' ),
		icon: 'fa-solid fa-list',
		color: 'sky',
		description: __( 'Dropdown selection', 'formii' ),
		group: 'general',
		isCore: true,
		palette: true,
	},
	// ── 特定用途フィールド ──
	{
		type: 'birthdate',
		label: __( 'Date of Birth', 'formii' ),
		icon: 'fa-solid fa-cake-candles',
		color: 'violet',
		description: __( 'Year / month / day dropdowns', 'formii' ),
		group: 'specific',
		isCore: true,
		palette: true,
	},
	{
		type: 'gender',
		label: __( 'Gender', 'formii' ),
		icon: 'fa-solid fa-venus-mars',
		color: 'violet',
		description: __(
			'Single selection with preset gender options',
			'formii'
		),
		group: 'specific',
		isCore: true,
		palette: true,
	},
	{
		type: 'email_confirm',
		label: __( 'Email (with confirmation)', 'formii' ),
		icon: 'fa-solid fa-envelope-circle-check',
		color: 'violet',
		description: __(
			'Email input with a re-entry confirmation field',
			'formii'
		),
		group: 'specific',
		isCore: true,
		palette: true,
	},
	{
		type: 'consent',
		label: __( 'Consent', 'formii' ),
		icon: 'fa-solid fa-shield-halved',
		color: 'teal',
		description: __(
			'Consent checkbox for terms, policies, etc.',
			'formii'
		),
		group: 'specific',
		isCore: true,
		palette: true,
	},

	// ── 日本固有フィールド ──
	{
		type: 'name',
		label: __( 'Full Name (Last / First)', 'formii' ),
		icon: 'fa-solid fa-user',
		color: 'rose',
		description: __( 'Last name / first name subfields', 'formii' ),
		group: 'japanese',
		isCore: true,
		palette: true,
	},
	{
		type: 'furigana',
		label: __( 'Name Furigana (Last / First)', 'formii' ),
		icon: 'fa-solid fa-signature',
		color: 'rose',
		description: __( 'Katakana reading of the name', 'formii' ),
		group: 'japanese',
		isCore: true,
		palette: true,
	},
	{
		type: 'address',
		label: __( 'Address', 'formii' ),
		icon: 'fa-solid fa-map-location-dot',
		color: 'rose',
		description: __( 'Prefecture / city subfields', 'formii' ),
		group: 'japanese',
		isCore: true,
		palette: true,
	},
	{
		type: 'phone',
		label: __( 'Phone Number', 'formii' ),
		icon: 'fa-solid fa-phone',
		color: 'green',
		description: __( 'Auto-inserts hyphens', 'formii' ),
		group: 'japanese',
		isCore: true,
		palette: true,
		badge: __( 'Auto-hyphen', 'formii' ),
	},
	{
		// 郵便番号は住所フィールドのサブ入力として扱われるためパレットには出さない。
		// フィールドカード表示用にレジストリには登録する。
		type: 'postal_code',
		label: __( 'Postal Code', 'formii' ),
		icon: 'fa-solid fa-location-dot',
		color: 'sky',
		description: __( 'Postal code input', 'formii' ),
		group: 'japanese',
		isCore: true,
		palette: false,
	},

	// ── 高度なフィールド（advanced グループ）は Formii Pro が
	//    `window.formii.registerFieldType()` 経由で注入する（案b・WB-03）。
	//    無料コアには一切含めない（WP.org クリーン分離）。
];

/**
 * Formii Pro（advanced）フィールドの表示用メタ。
 *
 * 無料コアではこれらの型を作成/編集できないが、Pro で作成したフォームを無料版で
 * 開いたとき「Formii Pro が必要なフィールド」だと分かるよう、ラベルとアイコンだけ
 * を保持する（機能コードは一切含めず、表示メタのみ。クリーン分離は維持）。
 */
const PRO_FIELD_META = {
	file: {
		label: __( 'File Upload', 'formii' ),
		icon: 'fa-solid fa-paperclip',
	},
	date: { label: __( 'Date', 'formii' ), icon: 'fa-solid fa-calendar-day' },
	time: { label: __( 'Time', 'formii' ), icon: 'fa-solid fa-clock' },
	datetime: {
		label: __( 'Date & Time', 'formii' ),
		icon: 'fa-solid fa-calendar-check',
	},
	number: { label: __( 'Number', 'formii' ), icon: 'fa-solid fa-hashtag' },
	rating: { label: __( 'Rating', 'formii' ), icon: 'fa-solid fa-star' },
	confirmation: {
		label: __( 'Confirmation', 'formii' ),
		icon: 'fa-solid fa-check-double',
	},
	section: { label: __( 'Section', 'formii' ), icon: 'fa-solid fa-heading' },
	hidden: { label: __( 'Hidden', 'formii' ), icon: 'fa-solid fa-eye-slash' },
};

/** パレットのグループ表示順（汎用 → 特定用途 → 日本固有 → 高度[Pro]） */
export const FIELD_GROUP_ORDER = [
	'general',
	'specific',
	'japanese',
	'advanced',
];

/**
 * 内部レジストリ。コア定義で初期化し、Pro が registerFieldType() で追加する。
 * @type {Array<Object>}
 */
const registry = [ ...coreFieldTypes ];

// ── observable ストア（案b: Pro が React マウント後に登録しても反映させる） ──
// 登録のたびに version を進めて購読者へ通知する。React 側は useSyncExternalStore で
// この version を購読し、Pro の遅延登録をパレット等へ反映する。
let version = 0;
const listeners = new Set();

/**
 * レジストリ変更を購読する（useSyncExternalStore 用）。
 *
 * @param {Function} listener 変更通知コールバック
 * @return {Function} 購読解除関数
 */
export const subscribe = ( listener ) => {
	listeners.add( listener );
	return () => listeners.delete( listener );
};

/**
 * 現在のレジストリ version を返す（useSyncExternalStore のスナップショット）。
 * 整数のため参照が安定し、値比較で再レンダーを判定できる。
 *
 * @return {number} version
 */
export const getRegistryVersion = () => version;

/**
 * フィールド型を登録する（Formii Pro 用の拡張ポイント / 案b）。
 * 既存の type と重複する場合は上書きせずスキップする。
 *
 * @param {Object} definition フィールド型定義
 */
export const registerFieldType = ( definition ) => {
	if ( ! definition || ! definition.type ) {
		return;
	}
	if ( registry.some( ( item ) => item.type === definition.type ) ) {
		return;
	}
	registry.push( {
		group: 'advanced',
		isCore: false,
		palette: true,
		...definition,
	} );
	version += 1;
	listeners.forEach( ( listener ) => listener() );
};

/**
 * 全フィールド型（コア + 登録済み）を返す。
 *
 * @return {Array<Object>} フィールド型定義配列
 */
export const getFieldTypes = () => [ ...registry ];

/**
 * 指定した型のメタ情報を返す。未知の型はフォールバックを返す。
 *
 * @param {string} type フィールド型スラッグ
 * @return {Object} メタ情報
 */
export const getFieldTypeInfo = ( type ) => {
	const found = registry.find( ( item ) => item.type === type );
	if ( found ) {
		return found;
	}

	// レジストリ未登録 = 現在のプラン（無料）では扱えない型。Pro 型なら専用の
	// ラベル/アイコンと isProOnly を返し、UI 側で「Formii Pro が必要」と明示する。
	const proMeta = PRO_FIELD_META[ type ];
	if ( proMeta ) {
		return {
			type,
			label: proMeta.label,
			icon: proMeta.icon,
			color: 'neutral',
			isProOnly: true,
		};
	}

	// 真に不明な型（データ破損等）のフォールバック。
	return {
		type,
		label: type,
		icon: 'fa-solid fa-question',
		color: 'neutral',
		isUnknown: true,
	};
};

/**
 * パレット表示用にグループ分けした型一覧を返す。
 *
 * @return {Object} { standard: [...], japanese: [...], advanced: [...] }
 */
export const getPaletteGroups = () => {
	const groups = {};
	FIELD_GROUP_ORDER.forEach( ( group ) => {
		groups[ group ] = [];
	} );
	registry.forEach( ( item ) => {
		if ( item.palette === false ) {
			return;
		}
		if ( ! groups[ item.group ] ) {
			groups[ item.group ] = [];
		}
		groups[ item.group ].push( item );
	} );
	return groups;
};

// ── フィールド編集サイドバーの追加パネル（案b: Pro が条件分岐等を注入） ──
const editorPanels = [];

/**
 * フィールド編集サイドバーへ追加パネルを登録する（Formii Pro 用の拡張ポイント）。
 * 各パネルは全フィールド共通で、編集中フィールドの追加設定（例: 条件分岐）を提供する。
 *
 * @param {Object}   panel             パネル定義
 * @param {string}   panel.key         一意キー（重複登録防止）
 * @param {Function} panel.Component   React コンポーネント（props: field/onChange/fields）
 * @param {string}   [panel.placement] 表示位置。'field'（既定）は型固有の設定の直後、
 *                                     'end' はバリデーションルールより後ろのサイドバー末尾に出す
 *                                     （例: 他フィールドの回答に依存する条件分岐）
 */
export const registerFieldEditorPanel = ( panel ) => {
	if ( ! panel || ! panel.key || typeof panel.Component !== 'function' ) {
		return;
	}
	if ( editorPanels.some( ( p ) => p.key === panel.key ) ) {
		return;
	}
	editorPanels.push( panel );
	version += 1;
	listeners.forEach( ( listener ) => listener() );
};

/**
 * 登録済みのフィールド編集パネル一覧を返す。
 *
 * @return {Array<Object>} パネル定義配列
 */
export const getFieldEditorPanels = () => [ ...editorPanels ];

// ── Formii Pro 向けグローバルブリッジ（案b） ──
// Pro の JS は `window.formii.registerFieldType()` / `registerFieldEditorPanel()` を
// 呼んで高度機能を注入する。Pro が本モジュールより先に読み込まれた場合に備えキューを吸収する。
if ( typeof window !== 'undefined' ) {
	window.formii = window.formii || {};

	const queuedTypes = Array.isArray( window.formii._fieldTypeQueue )
		? window.formii._fieldTypeQueue
		: [];
	window.formii.registerFieldType = registerFieldType;
	queuedTypes.forEach( registerFieldType );
	window.formii._fieldTypeQueue = [];

	const queuedPanels = Array.isArray( window.formii._fieldEditorPanelQueue )
		? window.formii._fieldEditorPanelQueue
		: [];
	window.formii.registerFieldEditorPanel = registerFieldEditorPanel;
	queuedPanels.forEach( registerFieldEditorPanel );
	window.formii._fieldEditorPanelQueue = [];
}
