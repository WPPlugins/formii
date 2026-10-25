<?php
/**
 * プラグイン非アクティベーション処理クラス
 *
 * プラグイン無効化時に実行される処理を定義します。
 *
 * @package    Formii
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @subpackage Formii/includes
 * @since      1.0.0
 */

// このファイルへの直接アクセスを防ぐ
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * プラグイン非アクティベーション処理クラス
 *
 * @since 1.0.0
 */
class Formii_Deactivator {

	/**
	 * プラグイン無効化時の処理
	 *
	 * - 一時データのクリーンアップ
	 * - Rewrite rulesのフラッシュ
	 * - スケジュールされたイベントのクリア
	 *
	 * 注意: データベーステーブルや設定は削除しません。
	 * 完全な削除はuninstall.phpで処理します。
	 *
	 * @since 1.0.0
	 */
	public static function deactivate() {
		// Transientデータのクリーンアップ
		self::cleanup_transients();

		// スケジュールされたイベントのクリア
		self::clear_scheduled_events();

		// Rewrite rulesのフラッシュ
		flush_rewrite_rules();

		// プラグイン無効化時刻を記録
		update_option( 'formii_deactivated_at', current_time( 'mysql' ) );
	}

	/**
	 * Transientデータのクリーンアップ
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private static function cleanup_transients() {
		global $wpdb;

		// formii_プレフィックスのTransientを削除
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options}
				WHERE option_name LIKE %s
				OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_formii_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_formii_' ) . '%'
			)
		);
	}

	/**
	 * スケジュールされたイベントのクリア
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private static function clear_scheduled_events() {
		// 保存期間自動削除cronイベントをクリア
		$timestamp = wp_next_scheduled( 'formii_daily_cleanup' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'formii_daily_cleanup' );
		}
	}
}
