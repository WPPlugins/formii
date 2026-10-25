<?php
/**
 * Nonceクラス
 *
 * CSRF対策のためのNonce処理を提供します。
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
 * Nonceクラス
 *
 * @since 1.0.0
 */
class Formii_Nonce {

	/**
	 * Nonceアクションのプレフィックス
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    string
	 */
	private static $prefix = 'formii_';

	/**
	 * Nonceフィールドを生成
	 *
	 * @since  1.0.0
	 * @param  string $action Nonceアクション名.
	 * @param  string $name   フィールド名（デフォルト: _wpnonce）.
	 * @param  bool   $referer リファラーフィールドも生成するか.
	 * @param  bool   $echo    出力するか（falseの場合は文字列を返す）.
	 * @return string|void
	 */
	public static function field( $action, $name = '_wpnonce', $referer = true, $echo = true ) {
		$action = self::$prefix . $action;

		// wp_nonce_field() は id="{$name}" を固定で付けるため、1ページに複数フォームを
		// 置くと id が重複する。id を付けずに自前で出力する（name と値は同じ）。
		$nonce_field = '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '" />';

		if ( $referer ) {
			// wp_referer_field() は id を出力しない。
			$nonce_field .= wp_referer_field( false );
		}

		if ( $echo ) {
			// 上でエスケープ済みの hidden input のみで構成される。
			echo $nonce_field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 各属性値は esc_attr() 済み、referer は WordPress 本体の出力。
		}

		return $nonce_field;
	}

	/**
	 * Nonce値を生成
	 *
	 * @since  1.0.0
	 * @param  string $action Nonceアクション名.
	 * @return string Nonce値
	 */
	public static function create( $action ) {
		$action = self::$prefix . $action;
		return wp_create_nonce( $action );
	}

	/**
	 * Nonceを検証
	 *
	 * @since  1.0.0
	 * @param  string $nonce  検証するNonce値.
	 * @param  string $action Nonceアクション名.
	 * @return bool|int 検証結果（1 = 12時間以内、2 = 24時間以内、false = 失敗）
	 */
	public static function verify( $nonce, $action ) {
		$action = self::$prefix . $action;
		return wp_verify_nonce( $nonce, $action );
	}

	/**
	 * Nonceフィールドを検証（admin_referer）
	 *
	 * @since  1.0.0
	 * @param  string $action Nonceアクション名.
	 * @param  string $name   フィールド名（デフォルト: _wpnonce）.
	 * @return bool|int 検証結果
	 */
	public static function check_admin_referer( $action, $name = '_wpnonce' ) {
		$action = self::$prefix . $action;
		return check_admin_referer( $action, $name );
	}

	/**
	 * AJAXリクエストのNonceを検証
	 *
	 * @since  1.0.0
	 * @param  string $action Nonceアクション名.
	 * @param  string $name   クエリパラメータ名（デフォルト: _wpnonce）.
	 * @param  bool   $die    失敗時にdieするか.
	 * @return bool|int 検証結果
	 */
	public static function check_ajax_referer( $action, $name = '_wpnonce', $die = true ) {
		$action = self::$prefix . $action;
		return check_ajax_referer( $action, $name, $die );
	}

	/**
	 * REST APIリクエストのNonceを検証
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return bool 検証結果
	 */
	public static function verify_rest_nonce( $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );

		if ( ! $nonce ) {
			return false;
		}

		return wp_verify_nonce( $nonce, 'wp_rest' ) !== false;
	}

	/**
	 * Nonce URL を生成
	 *
	 * @since  1.0.0
	 * @param  string $url    ベースURL.
	 * @param  string $action Nonceアクション名.
	 * @param  string $name   パラメータ名（デフォルト: _wpnonce）.
	 * @return string Nonce付きURL
	 */
	public static function url( $url, $action, $name = '_wpnonce' ) {
		$action = self::$prefix . $action;
		return wp_nonce_url( $url, $action, $name );
	}

	/**
	 * フォーム送信のNonceをチェック（POSTリクエスト用）
	 *
	 * @since  1.0.0
	 * @param  string $action Nonceアクション名.
	 * @param  string $name   フィールド名（デフォルト: _wpnonce）.
	 * @return bool 検証結果
	 */
	public static function verify_form_submission( $action, $name = '_wpnonce' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- ここが nonce の検証処理そのもの。
		if ( ! isset( $_POST[ $name ] ) || ! is_string( $_POST[ $name ] ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- ここが nonce の検証処理そのもの。
		$nonce = sanitize_text_field( wp_unslash( $_POST[ $name ] ) );

		return self::verify( $nonce, $action ) !== false;
	}

	/**
	 * 管理画面アクションのNonceをチェック
	 *
	 * @since  1.0.0
	 * @param  string $action Nonceアクション名.
	 * @return bool 検証結果
	 */
	public static function verify_admin_action( $action ) {
		$action = self::$prefix . $action;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- ここが nonce の検証処理そのもの。
		if ( ! isset( $_REQUEST['_wpnonce'] ) || ! is_string( $_REQUEST['_wpnonce'] ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- ここが nonce の検証処理そのもの。
		$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) );

		return wp_verify_nonce( $nonce, $action ) !== false;
	}
}
