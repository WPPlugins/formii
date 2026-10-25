<?php
/**
 * Cache Strategyクラス
 *
 * キャッシュ戦略を管理します。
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
 * Cache Strategyクラス
 *
 * @since 1.0.0
 */
class Formii_Cache {

	/**
	 * キャッシュグループ名
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    string
	 */
	private static $cache_group = 'formii';

	/**
	 * フォーム定義キャッシュを取得
	 *
	 * @since  1.0.0
	 * @param  int $form_id フォームID.
	 * @return array|false キャッシュデータ（存在しない場合はfalse）
	 */
	public static function get_form( $form_id ) {
		$key = 'form_' . absint( $form_id );
		return wp_cache_get( $key, self::$cache_group );
	}

	/**
	 * フォーム定義キャッシュを設定
	 *
	 * @since  1.0.0
	 * @param  int   $form_id   フォームID.
	 * @param  array $form_data フォームデータ.
	 * @return bool 成功した場合true
	 */
	public static function set_form( $form_id, $form_data ) {
		$key = 'form_' . absint( $form_id );
		return wp_cache_set( $key, $form_data, self::$cache_group );
	}

	/**
	 * フォーム定義キャッシュを削除
	 *
	 * @since  1.0.0
	 * @param  int $form_id フォームID.
	 * @return bool 成功した場合true
	 */
	public static function delete_form( $form_id ) {
		$key = 'form_' . absint( $form_id );
		return wp_cache_delete( $key, self::$cache_group );
	}

	/**
	 * 問い合わせキャッシュを取得
	 *
	 * @since  1.0.0
	 * @param  int $inquiry_id 問い合わせID.
	 * @return array|false キャッシュデータ（存在しない場合はfalse）
	 */
	public static function get_inquiry( $inquiry_id ) {
		$key = 'inquiry_' . absint( $inquiry_id );
		return wp_cache_get( $key, self::$cache_group );
	}

	/**
	 * 問い合わせキャッシュを設定
	 *
	 * @since  1.0.0
	 * @param  int   $inquiry_id   問い合わせID.
	 * @param  array $inquiry_data 問い合わせデータ.
	 * @return bool 成功した場合true
	 */
	public static function set_inquiry( $inquiry_id, $inquiry_data ) {
		$key = 'inquiry_' . absint( $inquiry_id );
		return wp_cache_set( $key, $inquiry_data, self::$cache_group );
	}

	/**
	 * 問い合わせキャッシュを削除
	 *
	 * @since  1.0.0
	 * @param  int $inquiry_id 問い合わせID.
	 * @return bool 成功した場合true
	 */
	public static function delete_inquiry( $inquiry_id ) {
		$key = 'inquiry_' . absint( $inquiry_id );
		return wp_cache_delete( $key, self::$cache_group );
	}

	/**
	 * 設定キャッシュを取得
	 *
	 * @since  1.0.0
	 * @return array|false キャッシュデータ（存在しない場合はfalse）
	 */
	public static function get_settings() {
		return wp_cache_get( 'settings', self::$cache_group );
	}

	/**
	 * 設定キャッシュを設定
	 *
	 * @since  1.0.0
	 * @param  array $settings 設定データ.
	 * @return bool 成功した場合true
	 */
	public static function set_settings( $settings ) {
		return wp_cache_set( 'settings', $settings, self::$cache_group );
	}

	/**
	 * 設定キャッシュを削除
	 *
	 * @since  1.0.0
	 * @return bool 成功した場合true
	 */
	public static function delete_settings() {
		return wp_cache_delete( 'settings', self::$cache_group );
	}

	/**
	 * フォーム一覧キャッシュを取得
	 *
	 * @since  1.0.0
	 * @param  string $cache_key キャッシュキー（クエリパラメータのハッシュ等）.
	 * @return array|false キャッシュデータ（存在しない場合はfalse）
	 */
	public static function get_forms_list( $cache_key ) {
		$key = 'forms_list_' . $cache_key;
		return wp_cache_get( $key, self::$cache_group );
	}

	/**
	 * フォーム一覧キャッシュを設定
	 *
	 * @since  1.0.0
	 * @param  string $cache_key  キャッシュキー.
	 * @param  array  $forms_data フォーム一覧データ.
	 * @return bool 成功した場合true
	 */
	public static function set_forms_list( $cache_key, $forms_data ) {
		$key = 'forms_list_' . $cache_key;
		return wp_cache_set( $key, $forms_data, self::$cache_group );
	}

	/**
	 * 問い合わせ一覧キャッシュを取得
	 *
	 * @since  1.0.0
	 * @param  string $cache_key キャッシュキー（クエリパラメータのハッシュ等）.
	 * @return array|false キャッシュデータ（存在しない場合はfalse）
	 */
	public static function get_inquiries_list( $cache_key ) {
		$key = 'inquiries_list_' . $cache_key;
		return wp_cache_get( $key, self::$cache_group );
	}

	/**
	 * 問い合わせ一覧キャッシュを設定
	 *
	 * @since  1.0.0
	 * @param  string $cache_key     キャッシュキー.
	 * @param  array  $inquiries_data 問い合わせ一覧データ.
	 * @return bool 成功した場合true
	 */
	public static function set_inquiries_list( $cache_key, $inquiries_data ) {
		$key = 'inquiries_list_' . $cache_key;
		return wp_cache_set( $key, $inquiries_data, self::$cache_group );
	}

	/**
	 * キャッシュキーを生成
	 *
	 * @since  1.0.0
	 * @param  array $params パラメータ配列.
	 * @return string キャッシュキー
	 */
	public static function generate_cache_key( $params ) {
		ksort( $params );
		return md5( wp_json_encode( $params ) );
	}

	/**
	 * フォーム関連のキャッシュをすべて削除
	 *
	 * @since  1.0.0
	 * @return bool 成功した場合true
	 */
	public static function flush_forms() {
		// 個別キャッシュは削除できないため、グループ全体をフラッシュ
		return wp_cache_flush();
	}

	/**
	 * 問い合わせ関連のキャッシュをすべて削除
	 *
	 * @since  1.0.0
	 * @return bool 成功した場合true
	 */
	public static function flush_inquiries() {
		// 個別キャッシュは削除できないため、グループ全体をフラッシュ
		return wp_cache_flush();
	}

	/**
	 * すべてのキャッシュを削除
	 *
	 * @since  1.0.0
	 * @return bool 成功した場合true
	 */
	public static function flush_all() {
		return wp_cache_flush();
	}
}
