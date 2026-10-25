/**
 * 設定タブレジストリ（拡張点）
 *
 * 設定ページのタブを一元管理する。無料コアは「基本設定」タブのみを持ち、
 * Formii Pro が `window.formii.registerSettingsTab()` で reCAPTCHA / スパム対策 /
 * カスタムステータス管理などのタブを注入する（案b）。
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.3.0
 */

const tabs = [];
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
 * 現在の version を返す（useSyncExternalStore のスナップショット）。
 *
 * @return {number} version
 */
export const getVersion = () => version;

/**
 * 設定タブを登録する（Formii Pro 用の拡張ポイント）。
 *
 * @param {Object}   tab           タブ定義
 * @param {string}   tab.key       一意キー
 * @param {string}   tab.label     表示ラベル
 * @param {string}   [tab.icon]    Font Awesome クラス
 * @param {Function} tab.Component React コンポーネント（自己完結。REST 読み書きを含む）
 */
export const registerSettingsTab = ( tab ) => {
	if ( ! tab || ! tab.key || typeof tab.Component !== 'function' ) {
		return;
	}
	if ( tabs.some( ( t ) => t.key === tab.key ) ) {
		return;
	}
	tabs.push( tab );
	version += 1;
	listeners.forEach( ( listener ) => listener() );
};

/**
 * 登録済みの設定タブ一覧を返す。
 *
 * @return {Array<Object>} タブ定義配列
 */
export const getSettingsTabs = () => [ ...tabs ];

// ── Formii Pro 向けグローバルブリッジ（案b・順序非依存キュー対応） ──
if ( typeof window !== 'undefined' ) {
	window.formii = window.formii || {};
	const queued = Array.isArray( window.formii._settingsTabQueue )
		? window.formii._settingsTabQueue
		: [];
	window.formii.registerSettingsTab = registerSettingsTab;
	queued.forEach( registerSettingsTab );
	window.formii._settingsTabQueue = [];
}
