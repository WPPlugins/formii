/**
 * 新規フォームのメニューへ用途別テンプレートを追加する口。
 *
 * template = {
 *   id: 一意の文字列,
 *   label: メニュー名かつ作成するフォーム名,
 *   description: 説明,
 *   icon: Font Awesome クラス,
 *   buildFields: ( context ) => Field[],
 * }
 *
 * @package
 * @license https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since   1.6.0
 */

const templates = [];
let version = 0;
const listeners = new Set();

/**
 * 登録の変化を購読する（useSyncExternalStore 用）。
 *
 * @param {Function} listener 変化の通知
 * @return {Function} 購読の解除
 */
export const subscribeFormTemplates = ( listener ) => {
	listeners.add( listener );
	return () => listeners.delete( listener );
};

/**
 * 登録の版（useSyncExternalStore のスナップショット）。
 *
 * @return {number} 版
 */
export const getFormTemplatesVersion = () => version;

/**
 * テンプレートを登録する。id・label・buildFields が無いもの、同じ id の2回目は無視する。
 *
 * @param {Object} template テンプレートの定義
 */
export const registerFormTemplate = ( template ) => {
	if (
		! template ||
		typeof template.id !== 'string' ||
		template.id === '' ||
		typeof template.label !== 'string' ||
		template.label === '' ||
		typeof template.buildFields !== 'function'
	) {
		return;
	}
	if ( templates.some( ( item ) => item.id === template.id ) ) {
		return;
	}
	templates.push( template );
	version += 1;
	listeners.forEach( ( listener ) => listener() );
};

/**
 * 登録済みのテンプレートを返す。
 *
 * @return {Array<Object>} テンプレートの定義
 */
export const getFormTemplates = () => [ ...templates ];

// Formii Pro 向けのグローバルな口。Pro が先に読み込まれた場合はキューを取り込む。
if ( typeof window !== 'undefined' ) {
	window.formii = window.formii || {};
	const queued = Array.isArray( window.formii._formTemplateQueue )
		? window.formii._formTemplateQueue
		: [];
	window.formii.registerFormTemplate = registerFormTemplate;
	queued.forEach( registerFormTemplate );
	window.formii._formTemplateQueue = [];
}
