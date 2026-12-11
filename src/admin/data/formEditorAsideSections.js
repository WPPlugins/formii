/**
 * フォーム編集画面の右欄へ区画を差し込む汎用の口。
 *
 * section = {
 *   id: 一意の文字列（重複登録の防止）,
 *   order: 任意の数値（既定 10）。昇順、同じ値は登録順,
 *   render: ( { formId, formTitle, formStatus, isDirty, plan } ) => Element,
 * }
 * 区画の外枠は render が持つ。先行登録は window.formii._formEditorAsideQueue で受け取る。
 *
 * @package
 * @license https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since   1.5.0
 */

const sections = [];
let version = 0;
const listeners = new Set();

/**
 * 登録の変化を購読する（useSyncExternalStore 用）。
 *
 * @param {Function} listener 変化の通知
 * @return {Function} 購読の解除
 */
export const subscribeFormEditorAsideSections = ( listener ) => {
	listeners.add( listener );
	return () => listeners.delete( listener );
};

/**
 * 登録の版（useSyncExternalStore のスナップショット）。
 *
 * @return {number} 版
 */
export const getFormEditorAsideSectionsVersion = () => version;

/**
 * 区画を登録する。id・render が無いもの、同じ id の2回目は無視する。
 *
 * @param {Object} section 区画の定義
 */
export const registerFormEditorAsideSection = ( section ) => {
	if (
		! section ||
		typeof section.id !== 'string' ||
		section.id === '' ||
		typeof section.render !== 'function'
	) {
		return;
	}
	if ( sections.some( ( item ) => item.id === section.id ) ) {
		return;
	}
	sections.push( section );
	version += 1;
	listeners.forEach( ( listener ) => listener() );
};

/**
 * 登録済みの区画を返す。
 *
 * @return {Array<Object>} 区画の定義
 */
export const getFormEditorAsideSections = () =>
	[ ...sections ].sort( ( a, b ) => ( a.order ?? 10 ) - ( b.order ?? 10 ) );

// Formii Pro 向けのグローバルな口。Pro が先に読み込まれた場合はキューを取り込む。
if ( typeof window !== 'undefined' ) {
	window.formii = window.formii || {};
	const queued = Array.isArray( window.formii._formEditorAsideQueue )
		? window.formii._formEditorAsideQueue
		: [];
	window.formii.registerFormEditorAsideSection =
		registerFormEditorAsideSection;
	queued.forEach( registerFormEditorAsideSection );
	window.formii._formEditorAsideQueue = [];
}
