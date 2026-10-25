<?php
/**
 * プラグインアクティベーション処理クラス
 *
 * プラグイン有効化時に実行される処理を定義します。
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
 * プラグインアクティベーション処理クラス
 *
 * @since 1.0.0
 */
class Formii_Activator {

	/**
	 * プラグイン有効化時の処理
	 *
	 * - データベーステーブルの作成
	 * - デフォルト設定の保存
	 * - データベースバージョンの保存
	 *
	 * @since 1.0.0
	 */
	public static function activate() {
		// データベースクラスのロード
		require_once plugin_dir_path( __FILE__ ) . 'class-formii-database.php';

		// 旧オプションキーから移行
		self::migrate_options_from_wpcd();

		// データベーステーブルの作成
		Formii_Database::create_tables();

		// データベースバージョンの保存
		update_option( 'formii_db_version', FORMII_DB_VERSION );

		// デフォルト設定の保存
		self::set_default_settings();

		// プラグイン有効化時刻を記録
		update_option( 'formii_activated_at', current_time( 'mysql' ) );

		// 保存期間クリーンアップ用の日次Cronを登録（未登録時のみ）。
		// 処理するコールバックは Pro 側にしかないため、接続されていないときは予約しない。
		if ( has_action( 'formii_daily_cleanup' ) && ! wp_next_scheduled( 'formii_daily_cleanup' ) ) {
			wp_schedule_event( time(), 'daily', 'formii_daily_cleanup' );
		}

		// Rewrite rulesのフラッシュ（必要に応じて）
		flush_rewrite_rules();
	}

	/**
	 * 旧 wpcd_* オプションキーから formii_* へ移行
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private static function migrate_options_from_wpcd() {
		$mapping = array(
			'wpcd_settings'       => 'formii_settings',
			'wpcd_license_data'   => 'formii_license_data',
			'wpcd_db_version'     => 'formii_db_version',
			'wpcd_activated_at'   => 'formii_activated_at',
			'wpcd_deactivated_at' => 'formii_deactivated_at',
		);
		foreach ( $mapping as $old_key => $new_key ) {
			$value = get_option( $old_key );
			if ( false !== $value && false === get_option( $new_key ) ) {
				add_option( $new_key, $value );
				delete_option( $old_key );
			}
		}
	}

	/**
	 * デフォルト設定を保存
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private static function set_default_settings() {
		$default_settings = array(
			'recaptcha_site_key'      => '',
			'recaptcha_secret_key'    => '',
			'recaptcha_threshold'     => 0.5,
			'notification_email'      => get_option( 'admin_email' ),
			'rate_limit_enabled'      => true,
			'rate_limit_max_requests' => 3,
			'rate_limit_time_window'  => 60, // 秒
		);

		// 既存設定がない場合のみデフォルト値を保存
		if ( ! get_option( 'formii_settings' ) ) {
			add_option( 'formii_settings', $default_settings );
		}
	}
}
