<?php
/**
 * サンクスページ設定管理クラス
 *
 * フォームのサンクスページ設定（リダイレクトまたはメッセージ表示）を管理します。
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
 * サンクスページ設定管理クラス
 *
 * @since 1.0.0
 */
class Formii_Thanks_Page_Settings {

	/**
	 * デフォルトのサンクスページタイプ
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    string
	 */
	const DEFAULT_TYPE = 'message';

	/**
	 * デフォルトのサンクスページメッセージ
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    string
	 */
	const DEFAULT_MESSAGE = 'Thank you for your inquiry.';

	/**
	 * ロケールに応じたデフォルトメッセージを返す。
	 *
	 * const は __() で翻訳できないため、実際に表示・保存フォールバックに用いる
	 * 既定文言はこのメソッド経由で翻訳可能な形で取得する。
	 *
	 * @since  1.5.0
	 * @return string 翻訳済みの既定メッセージ.
	 */
	public static function get_default_message() {
		return __( 'Thank you for your inquiry.', 'formii' );
	}

	/**
	 * メッセージの最大文字数
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    int
	 */
	const MAX_MESSAGE_LENGTH = 1000;

	/**
	 * デフォルトのサンクスページタイプを取得
	 *
	 * @since  1.0.0
	 * @return string デフォルトタイプ（'message'）
	 */
	public static function get_default_thanks_page_type() {
		return self::DEFAULT_TYPE;
	}

	/**
	 * サンクスページタイプのバリデーション
	 *
	 * @since  1.0.0
	 * @param  mixed $type 検証するタイプ
	 * @return array バリデーション結果 ['valid' => bool, 'value' => string, 'error' => string]
	 */
	public static function validate_thanks_page_type( $type ) {
		$valid_types = array( 'message', 'redirect' );

		// 文字列以外は即座に無効
		if ( ! is_string( $type ) ) {
			return array(
				'valid' => false,
				'value' => self::DEFAULT_TYPE,
				'error' => sprintf(
					/* translators: %s: 有効なタイプのリスト */
					__( 'Invalid thanks page type. Valid values: %s', 'formii' ),
					implode( ', ', $valid_types )
				),
			);
		}

		// タイプが有効かチェック
		if ( in_array( $type, $valid_types, true ) ) {
			return array(
				'valid' => true,
				'value' => $type,
				'error' => '',
			);
		}

		// 無効な場合はデフォルト値を返す
		return array(
			'valid' => false,
			'value' => self::DEFAULT_TYPE,
			'error' => sprintf(
				/* translators: %s: 有効なタイプのリスト */
				__( 'Invalid thanks page type. Valid values: %s', 'formii' ),
				implode( ', ', $valid_types )
			),
		);
	}

	/**
	 * URLのバリデーション
	 *
	 * サンクスページのリダイレクト先URLをバリデーションします。
	 * esc_url_raw()でサニタイズし、javascript:やdata:などの危険なプロトコルを拒否します。
	 * 空文字列は許可されます（type='message'の場合に使用）。
	 *
	 * @since  1.0.0
	 * @param  string $url 検証するURL文字列
	 * @return array バリデーション結果
	 *               成功時: ['valid' => true, 'value' => string（サニタイズ済みURL）, 'error' => '']
	 *               失敗時: ['valid' => false, 'value' => '', 'error' => string（エラーメッセージ）]
	 *
	 * @example
	 * // 正常なURLの検証
	 * $result = Formii_Thanks_Page_Settings::validate_thanks_page_url( 'https://example.com/thanks' );
	 * if ( $result['valid'] ) {
	 *     echo "Safe URL: " . $result['value'];
	 * }
	 *
	 * @example
	 * // 危険なプロトコルの検証（失敗）
	 * $result = Formii_Thanks_Page_Settings::validate_thanks_page_url( 'javascript:alert(1)' );
	 * if ( ! $result['valid'] ) {
	 *     echo "Error: " . $result['error'];
	 * }
	 */
	public static function validate_thanks_page_url( $url ) {
		// 空文字列は許可（message typeの場合）
		if ( empty( $url ) || '' === $url ) {
			return array(
				'valid' => true,
				'value' => '',
				'error' => '',
			);
		}

		// 危険なプロトコルをチェック（esc_url_raw 前に実施）
		$dangerous_protocols = array( 'javascript', 'data', 'file', 'vbscript' );
		$protocol            = wp_parse_url( $url, PHP_URL_SCHEME );

		if ( $protocol && in_array( strtolower( $protocol ), $dangerous_protocols, true ) ) {
			return array(
				'valid' => false,
				'value' => '',
				'error' => __( 'URL protocol not allowed for security reasons.', 'formii' ),
			);
		}

		// http:// / https:// のスキームを持つURLのみ許可
		if ( ! $protocol || ! in_array( strtolower( $protocol ), array( 'http', 'https' ), true ) ) {
			return array(
				'valid' => false,
				'value' => '',
				'error' => __( 'URL must start with http:// or https://.', 'formii' ),
			);
		}

		// URLをサニタイズ
		$sanitized_url = esc_url_raw( $url );

		// サニタイズ後に空文字列になった場合は無効
		if ( empty( $sanitized_url ) ) {
			return array(
				'valid' => false,
				'value' => '',
				'error' => __( 'Invalid URL format.', 'formii' ),
			);
		}

		return array(
			'valid' => true,
			'value' => $sanitized_url,
			'error' => '',
		);
	}

	/**
	 * メッセージのサニタイゼーション
	 *
	 * サンクスページのメッセージをサニタイズします。
	 * wp_kses_post()で安全なHTMLタグのみ許可し、最大文字数制限を適用します。
	 * 空文字列の場合はデフォルトメッセージを返します。
	 *
	 * @since  1.0.0
	 * @param  string $message サニタイズするメッセージ文字列
	 * @return string サニタイズされたメッセージ
	 *                最大文字数: MAX_MESSAGE_LENGTH (5000文字)
	 *                許可HTMLタグ: wp_kses_post()が許可するタグ（<p>, <br>, <strong>, <em>など）
	 *
	 * @example
	 * // 通常のメッセージをサニタイズ
	 * $safe = Formii_Thanks_Page_Settings::sanitize_thanks_page_message(
	 *     'お問い合わせ<strong>ありがとうございます</strong>。'
	 * );
	 * echo $safe; // 出力: お問い合わせ<strong>ありがとうございます</strong>。
	 *
	 * @example
	 * // 危険なスクリプトタグは削除される
	 * $safe = Formii_Thanks_Page_Settings::sanitize_thanks_page_message(
	 *     'メッセージ<script>alert(1)</script>'
	 * );
	 * echo $safe; // 出力: メッセージ（scriptタグは削除）
	 */
	public static function sanitize_thanks_page_message( $message ) {
		// 空の場合はデフォルトメッセージを返す（ロケールに応じた翻訳済み文言）
		if ( empty( $message ) || '' === trim( $message ) ) {
			return self::get_default_message();
		}

		// 安全なHTMLタグのみ許可（wp_kses_post）
		$sanitized = wp_kses_post( $message );

		// 最大文字数制限
		if ( mb_strlen( $sanitized ) > self::MAX_MESSAGE_LENGTH ) {
			$sanitized = mb_substr( $sanitized, 0, self::MAX_MESSAGE_LENGTH );
		}

		return $sanitized;
	}

	/**
	 * サンクスページ設定を保存
	 *
	 * フォームのform_config JSONにサンクスページ設定を保存します。
	 * type、url、messageをバリデーション/サニタイゼーション後、データベースに保存します。
	 * トランザクションセーフではないため、失敗時は部分的に保存される可能性があります。
	 *
	 * @since  1.0.0
	 * @param  int   $form_id  フォームID（正の整数）
	 * @param  array $settings 設定配列
	 *                         必須キー: 'type' (string) - 'message'または'redirect'
	 *                         任意キー: 'url' (string) - リダイレクト先URL
	 *                                   'message' (string) - 完了メッセージ
	 * @return array 保存結果
	 *               成功時: ['success' => true, 'error' => '']
	 *               失敗時: ['success' => false, 'error' => string（エラーメッセージ）]
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @example
	 * // メッセージ表示型の設定を保存
	 * $result = Formii_Thanks_Page_Settings::save_settings( 1, array(
	 *     'type'    => 'message',
	 *     'url'     => '',
	 *     'message' => 'お問い合わせありがとうございました。'
	 * ));
	 * if ( $result['success'] ) {
	 *     echo '保存成功';
	 * }
	 *
	 * @example
	 * // リダイレクト型の設定を保存
	 * $result = Formii_Thanks_Page_Settings::save_settings( 1, array(
	 *     'type' => 'redirect',
	 *     'url'  => 'https://example.com/thanks'
	 * ));
	 */
	public static function save_settings( $form_id, $settings ) {
		global $wpdb;

		// フォームIDの検証
		$form_id = absint( $form_id );

		if ( $form_id <= 0 ) {
			return array(
				'success' => false,
				'error'   => __( 'Invalid form ID.', 'formii' ),
			);
		}

		// フォームが存在するか確認（カスタムテーブル）
		$table_name = $wpdb->prefix . 'formii_forms';
		$form       = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, form_config FROM {$table_name} WHERE id = %d",
				$form_id
			),
			ARRAY_A
		);

		if ( ! $form ) {
			return array(
				'success' => false,
				'error'   => __( 'The specified form was not found.', 'formii' ),
			);
		}

		// タイプのバリデーション
		$type_validation = self::validate_thanks_page_type( isset( $settings['type'] ) ? $settings['type'] : '' );

		if ( ! $type_validation['valid'] ) {
			return array(
				'success' => false,
				'error'   => $type_validation['error'],
			);
		}

		$type = $type_validation['value'];

		// URLのバリデーション
		$url_validation = self::validate_thanks_page_url( isset( $settings['url'] ) ? $settings['url'] : '' );

		if ( ! $url_validation['valid'] ) {
			return array(
				'success' => false,
				'error'   => $url_validation['error'],
			);
		}

		$url = $url_validation['value'];

		// メッセージのサニタイゼーション
		$message = self::sanitize_thanks_page_message( isset( $settings['message'] ) ? $settings['message'] : '' );

		// 既存のform_configを取得してデコード
		$form_config = ! empty( $form['form_config'] ) ? json_decode( $form['form_config'], true ) : array();

		if ( ! is_array( $form_config ) ) {
			$form_config = array();
		}

		// サンクスページ設定を追加/更新
		$form_config['thanks_page'] = array(
			'type'    => $type,
			'url'     => $url,
			'message' => $message,
		);

		// JSONエンコードして保存
		$updated = $wpdb->update(
			$table_name,
			array(
				'form_config' => wp_json_encode( $form_config ),
			),
			array( 'id' => $form_id ),
			array( '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return array(
				'success' => false,
				'error'   => __( 'Failed to update database.', 'formii' ),
			);
		}

		// form_config を書き換えたので、公開フォームが持つフォーム行のキャッシュを捨てる。
		Formii_Cache::delete_form( $form_id );

		return array(
			'success' => true,
			'error'   => '',
		);
	}

	/**
	 * サンクスページ設定を取得
	 *
	 * データベースのformii_formsテーブルからform_configを読み込み、
	 * サンクスページ設定（type、url、message）を返します。
	 * 設定が存在しない場合はデフォルト値を適用します。
	 *
	 * @since  1.0.0
	 * @param  int $form_id フォームID（正の整数）
	 * @return array|false 設定配列またはfalse
	 *                     成功時: ['type' => string, 'url' => string, 'message' => string]
	 *                     失敗時: false（フォームIDが無効またはフォームが存在しない）
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @example
	 * // フォームID=1のサンクスページ設定を取得
	 * $settings = Formii_Thanks_Page_Settings::get_settings( 1 );
	 * if ( $settings ) {
	 *     echo "Type: " . $settings['type'];
	 *     echo "URL: " . $settings['url'];
	 *     echo "Message: " . $settings['message'];
	 * }
	 */
	public static function get_settings( $form_id ) {
		global $wpdb;

		// フォームIDの検証
		$form_id = absint( $form_id );

		if ( $form_id <= 0 ) {
			return false;
		}

		// フォームが存在するか確認（カスタムテーブル）
		$table_name = $wpdb->prefix . 'formii_forms';
		$form       = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, form_config FROM {$table_name} WHERE id = %d",
				$form_id
			),
			ARRAY_A
		);

		if ( ! $form ) {
			return false;
		}

		// form_configをデコード
		$form_config = ! empty( $form['form_config'] ) ? json_decode( $form['form_config'], true ) : array();

		if ( ! is_array( $form_config ) ) {
			$form_config = array();
		}

		// サンクスページ設定を取得
		$thanks_page = isset( $form_config['thanks_page'] ) && is_array( $form_config['thanks_page'] )
			? $form_config['thanks_page']
			: array();

		// デフォルト値の適用
		$type    = isset( $thanks_page['type'] ) ? $thanks_page['type'] : self::DEFAULT_TYPE;
		$url     = isset( $thanks_page['url'] ) ? $thanks_page['url'] : '';
		$message = isset( $thanks_page['message'] ) ? $thanks_page['message'] : self::get_default_message();

		return array(
			'type'    => $type,
			'url'     => $url,
			'message' => $message,
		);
	}
}
