<?php
/**
 * Transient Managerクラス
 *
 * WordPress Transient APIのラッパーを提供します。
 *
 * @package    Formii
 * @subpackage Formii/includes
 * @since      1.0.0
 */

// このファイルへの直接アクセスを防ぐ
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Transient Managerクラス
 *
 * @since 1.0.0
 */
class Formii_Transient {

	/**
	 * Transientキーのプレフィックス
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    string
	 */
	private static $prefix = 'formii_';

	/**
	 * Transientを取得
	 *
	 * @since  1.0.0
	 * @param  string $key キー名.
	 * @return mixed Transient値（存在しない場合はfalse）
	 */
	public static function get( $key ) {
		$full_key = self::$prefix . $key;
		return get_transient( $full_key );
	}

	/**
	 * Transientを設定
	 *
	 * @since  1.0.0
	 * @param  string $key        キー名.
	 * @param  mixed  $value      保存する値.
	 * @param  int    $expiration 有効期限（秒）.
	 * @return bool 成功した場合true
	 */
	public static function set( $key, $value, $expiration = 3600 ) {
		$full_key = self::$prefix . $key;
		return set_transient( $full_key, $value, $expiration );
	}

	/**
	 * Transientを削除
	 *
	 * @since  1.0.0
	 * @param  string $key キー名.
	 * @return bool 成功した場合true
	 */
	public static function delete( $key ) {
		$full_key = self::$prefix . $key;
		return delete_transient( $full_key );
	}

	/**
	 * 郵便番号キャッシュを取得
	 *
	 * @since  1.0.0
	 * @param  string $postal_code 郵便番号.
	 * @return array|false キャッシュデータ（存在しない場合はfalse）
	 */
	public static function get_postal_code_cache( $postal_code ) {
		$key = 'zipcode_' . sanitize_text_field( $postal_code );
		return self::get( $key );
	}

	/**
	 * 郵便番号キャッシュを設定
	 *
	 * @since  1.0.0
	 * @param  string $postal_code 郵便番号.
	 * @param  array  $data        住所データ.
	 * @param  int    $expiration  有効期限（デフォルト: 24時間）.
	 * @return bool 成功した場合true
	 */
	public static function set_postal_code_cache( $postal_code, $data, $expiration = DAY_IN_SECONDS ) {
		$key = 'zipcode_' . sanitize_text_field( $postal_code );
		return self::set( $key, $data, $expiration );
	}

	/**
	 * ライセンスキャッシュを取得
	 *
	 * @since  1.0.0
	 * @param  string $license_key ライセンスキー.
	 * @return array|false キャッシュデータ（存在しない場合はfalse）
	 */
	public static function get_license_cache( $license_key ) {
		$key = 'license_' . md5( $license_key );
		return self::get( $key );
	}

	/**
	 * ライセンスキャッシュを設定
	 *
	 * @since  1.0.0
	 * @param  string $license_key ライセンスキー.
	 * @param  array  $data        ライセンスデータ.
	 * @param  int    $expiration  有効期限（デフォルト: 1時間）.
	 * @return bool 成功した場合true
	 */
	public static function set_license_cache( $license_key, $data, $expiration = HOUR_IN_SECONDS ) {
		$key = 'license_' . md5( $license_key );
		return self::set( $key, $data, $expiration );
	}

	/**
	 * レート制限キャッシュを取得
	 *
	 * @since  1.0.0
	 * @param  string $ip IPアドレス.
	 * @return int リクエスト数（存在しない場合は0）
	 */
	public static function get_rate_limit( $ip ) {
		$key   = 'rate_limit_' . md5( $ip );
		$count = self::get( $key );
		return $count !== false ? (int) $count : 0;
	}

	/**
	 * レート制限キャッシュを増加
	 *
	 * @since  1.0.0
	 * @param  string $ip         IPアドレス.
	 * @param  int    $expiration 有効期限（デフォルト: 1分）.
	 * @return bool 成功した場合true
	 */
	public static function increment_rate_limit( $ip, $expiration = MINUTE_IN_SECONDS ) {
		$key   = 'rate_limit_' . md5( $ip );
		$count = self::get_rate_limit( $ip );
		++$count;
		return self::set( $key, $count, $expiration );
	}

	/**
	 * レート制限をクリア
	 *
	 * @since  1.0.0
	 * @param  string $ip IPアドレス.
	 * @return bool 成功した場合true
	 */
	public static function clear_rate_limit( $ip ) {
		$key = 'rate_limit_' . md5( $ip );
		return self::delete( $key );
	}

	/**
	 * すべてのプラグインTransientを削除
	 *
	 * @since  1.0.0
	 * @return int 削除されたTransient数
	 */
	public static function clear_all() {
		global $wpdb;

		// formii_プレフィックスのTransientを削除
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options}
				WHERE option_name LIKE %s
				OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . self::$prefix ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . self::$prefix ) . '%'
			)
		);

		return $deleted;
	}

	/**
	 * 期限切れTransientをクリーンアップ
	 *
	 * @since  1.0.0
	 * @return int 削除されたTransient数
	 */
	public static function cleanup_expired() {
		global $wpdb;

		$current_time = time();

		// 期限切れのTransientを削除
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE a, b FROM {$wpdb->options} a, {$wpdb->options} b
				WHERE a.option_name LIKE %s
				AND a.option_name NOT LIKE %s
				AND b.option_name = CONCAT('_transient_timeout_', SUBSTRING(a.option_name, 12))
				AND b.option_value < %d",
				$wpdb->esc_like( '_transient_' . self::$prefix ) . '%',
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				$current_time
			)
		);

		return $deleted;
	}
}
