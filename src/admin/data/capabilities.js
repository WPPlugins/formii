/**
 * 画面ごとの権限判定
 *
 * PHP 側が window.formiiAdmin.capabilities に渡した真偽値を読む。
 * capabilities が無い（古いデータ）ときは true を返し、従来どおり表示する。
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.6.0
 */

/**
 * 指定した権限を持つかを返す。
 *
 * @param {'canDeleteInquiries'|'canExportInquiries'|'canManageForms'} key 権限キー
 * @return {boolean} 権限があるか（データが無いときは true）
 */
export const can = ( key ) => {
	if ( typeof window === 'undefined' ) {
		return true;
	}
	const capabilities = window.formiiAdmin?.capabilities;
	if ( ! capabilities || typeof capabilities[ key ] === 'undefined' ) {
		return true;
	}
	return Boolean( capabilities[ key ] );
};

// ── Formii Pro 向けグローバルブリッジ（registerSettingsTab と同じ置き方） ──
if ( typeof window !== 'undefined' ) {
	window.formii = window.formii || {};
	window.formii.can = can;
}
