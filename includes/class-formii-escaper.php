<?php
/**
 * Escaperクラス
 *
 * 出力エスケープ処理を提供します。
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
 * Escaperクラス
 *
 * @since 1.0.0
 */
class Formii_Escaper {

	/**
	 * HTML出力をエスケープ
	 *
	 * @since  1.0.0
	 * @param  string $text エスケープする文字列.
	 * @return string エスケープされた文字列
	 */
	public static function esc_html( $text ) {
		return esc_html( $text );
	}

	/**
	 * 属性値をエスケープ
	 *
	 * @since  1.0.0
	 * @param  string $text エスケープする文字列.
	 * @return string エスケープされた文字列
	 */
	public static function esc_attr( $text ) {
		return esc_attr( $text );
	}

	/**
	 * URLをエスケープ
	 *
	 * @since  1.0.0
	 * @param  string $url エスケープするURL.
	 * @return string エスケープされたURL
	 */
	public static function esc_url( $url ) {
		return esc_url( $url );
	}

	/**
	 * JavaScriptをエスケープ
	 *
	 * @since  1.0.0
	 * @param  string $text エスケープする文字列.
	 * @return string エスケープされた文字列
	 */
	public static function esc_js( $text ) {
		return esc_js( $text );
	}

	/**
	 * テキストエリア出力をエスケープ
	 *
	 * @since  1.0.0
	 * @param  string $text エスケープする文字列.
	 * @return string エスケープされた文字列
	 */
	public static function esc_textarea( $text ) {
		return esc_textarea( $text );
	}

	/**
	 * JSONデータをエスケープ
	 *
	 * @since  1.0.0
	 * @param  mixed $data   エンコードするデータ.
	 * @param  int   $options JSONエンコードオプション.
	 * @return string JSONエンコードされた文字列
	 */
	public static function wp_json_encode( $data, $options = 0 ) {
		return wp_json_encode( $data, $options );
	}

	/**
	 * LIKEクエリをエスケープ
	 *
	 * @since  1.0.0
	 * @param  string $text エスケープする文字列.
	 * @return string エスケープされた文字列
	 */
	public static function esc_like( $text ) {
		global $wpdb;
		return $wpdb->esc_like( $text );
	}

	/**
	 * HTMLタグを許可してエスケープ
	 *
	 * @since  1.0.0
	 * @param  string $text          エスケープする文字列.
	 * @param  array  $allowed_tags  許可するタグの配列.
	 * @return string エスケープされた文字列
	 */
	public static function wp_kses( $text, $allowed_tags = array() ) {
		if ( empty( $allowed_tags ) ) {
			// デフォルト許可タグ
			$allowed_tags = array(
				'a'      => array(
					'href'  => array(),
					'title' => array(),
				),
				'br'     => array(),
				'em'     => array(),
				'strong' => array(),
				'p'      => array(),
			);
		}

		return wp_kses( $text, $allowed_tags );
	}

	/**
	 * 投稿コンテンツ用のHTMLタグを許可してエスケープ
	 *
	 * @since  1.0.0
	 * @param  string $text エスケープする文字列.
	 * @return string エスケープされた文字列
	 */
	public static function wp_kses_post( $text ) {
		return wp_kses_post( $text );
	}
}
