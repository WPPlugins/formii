/**
 * フォーム設定（「設定」タブ）へ設定欄を差し込む口
 *
 * Formii Pro が `window.formii.registerFormSettingsPanel()` で設定欄（例: 受付期間・定員）を
 * 登録する。既存の registerFieldType・registerFieldEditorPanel と同じく、Pro が先に
 * 読み込まれても `window.formii._formSettingsPanelQueue` に積んだ分を読み込み時に取り込む。
 *
 * panel = {
 *   id:       一意の文字列（重複登録の防止）,
 *   title:    見出し,
 *   render:   ( { formConfig, onChange, plan, formId } ) => Element,
 *             onChange( patch ) は form_config の最上位キーへマージされる,
 *             formId は編集中のフォーム ID（新規作成中は undefined）,
 *   validate: 任意。( formConfig, plan ) => string[]。文言を返すと保存を止める,
 *   renderBadge: 任意。( { plan } ) => Element|null。見出しの右に出す小さな印
 *             （例: プランが足りないときの鍵とプラン名）,
 * }
 *
 * @package
 * @license https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since   1.5.0
 */

const panels = [];
let version = 0;
const listeners = new Set();

/**
 * 登録の変化を購読する（useSyncExternalStore 用）。
 *
 * @param {Function} listener 変化の通知
 * @return {Function} 購読の解除
 */
export const subscribeFormSettingsPanels = ( listener ) => {
	listeners.add( listener );
	return () => listeners.delete( listener );
};

/**
 * 登録の版（useSyncExternalStore のスナップショット）。
 *
 * @return {number} 版
 */
export const getFormSettingsPanelsVersion = () => version;

/**
 * 設定欄を登録する。id・render が無いもの、同じ id の2回目は無視する。
 *
 * @param {Object} panel 設定欄の定義
 */
export const registerFormSettingsPanel = ( panel ) => {
	if (
		! panel ||
		typeof panel.id !== 'string' ||
		panel.id === '' ||
		typeof panel.render !== 'function'
	) {
		return;
	}
	if ( panels.some( ( item ) => item.id === panel.id ) ) {
		return;
	}
	panels.push( panel );
	version += 1;
	listeners.forEach( ( listener ) => listener() );
};

/**
 * 登録済みの設定欄を返す。
 *
 * @return {Array<Object>} 設定欄の定義
 */
export const getFormSettingsPanels = () => [ ...panels ];

/**
 * 各設定欄の validate を呼び、保存を止める文言をまとめる。例外を投げた欄は無視する。
 *
 * @param {Object} formConfig 保存しようとしているフォーム設定
 * @param {Object} plan       現在のプラン（window.formiiAdmin.plan）
 * @return {string[]} 文言（空なら保存してよい）
 */
export const validateFormSettingsPanels = ( formConfig, plan ) =>
	panels.reduce( ( errors, panel ) => {
		if ( typeof panel.validate !== 'function' ) {
			return errors;
		}
		let result;
		try {
			result = panel.validate( formConfig, plan );
		} catch {
			return errors;
		}
		if ( ! Array.isArray( result ) ) {
			return errors;
		}
		return errors.concat(
			result.filter(
				( message ) => typeof message === 'string' && message !== ''
			)
		);
	}, [] );

// Formii Pro 向けのグローバルな口。Pro が先に読み込まれた場合はキューを取り込む。
if ( typeof window !== 'undefined' ) {
	window.formii = window.formii || {};
	const queued = Array.isArray( window.formii._formSettingsPanelQueue )
		? window.formii._formSettingsPanelQueue
		: [];
	window.formii.registerFormSettingsPanel = registerFormSettingsPanel;
	queued.forEach( registerFormSettingsPanel );
	window.formii._formSettingsPanelQueue = [];
}
