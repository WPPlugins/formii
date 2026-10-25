<?php
/**
 * チュートリアル状態管理クラス（T018）
 *
 * ページ別の dismissed 状態をユーザーメタで管理します。
 *
 * @package    Formii
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @subpackage Formii/includes
 * @since      1.2.0
 */

// Direct access prevention.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * チュートリアル状態管理クラス
 *
 * @since 1.2.0
 */
class Formii_Tutorial {

	/** 有効なページ識別子。 */
	const ALLOWED_PAGES = array( 'inquiries', 'builder' );

	/**
	 * ページ別のユーザーメタキーを返す
	 *
	 * @since  1.3.0
	 * @param  string $page ページ識別子 ('inquiries' または 'builder').
	 * @return string|false 有効なページなら meta key、無効なら false.
	 */
	public static function get_meta_key( $page ) {
		if ( ! in_array( $page, self::ALLOWED_PAGES, true ) ) {
			return false;
		}
		return 'formii_tutorial_dismissed_' . $page;
	}

	/**
	 * チュートリアルが非表示（完了済み）か否かを返す
	 *
	 * @since  1.2.0
	 * @param  string   $page    ページ識別子.
	 * @param  int|null $user_id 省略時は現在のログインユーザー.
	 * @return bool true = 非表示（完了済み）.
	 */
	public static function is_dismissed( $page, $user_id = null ) {
		$meta_key = self::get_meta_key( $page );
		if ( false === $meta_key ) {
			return false;
		}
		$uid = $user_id ?? get_current_user_id();
		return (bool) get_user_meta( $uid, $meta_key, true );
	}

	/**
	 * チュートリアルを非表示（完了済み）にする
	 *
	 * @since  1.2.0
	 * @param  string   $page    ページ識別子.
	 * @param  int|null $user_id 省略時は現在のログインユーザー.
	 * @return bool 保存成功ならtrue、無効なページならfalse.
	 */
	public static function dismiss( $page, $user_id = null ) {
		$meta_key = self::get_meta_key( $page );
		if ( false === $meta_key ) {
			return false;
		}
		$uid = $user_id ?? get_current_user_id();
		return (bool) update_user_meta( $uid, $meta_key, true );
	}

	/**
	 * チュートリアルをリセットして再表示可能にする
	 *
	 * @since  1.2.0
	 * @param  string   $page    ページ識別子.
	 * @param  int|null $user_id 省略時は現在のログインユーザー.
	 * @return bool 保存成功ならtrue、無効なページならfalse.
	 */
	public static function reset( $page, $user_id = null ) {
		$meta_key = self::get_meta_key( $page );
		if ( false === $meta_key ) {
			return false;
		}
		$uid = $user_id ?? get_current_user_id();
		return (bool) update_user_meta( $uid, $meta_key, false );
	}
}
