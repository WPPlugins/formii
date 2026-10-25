<?php
/**
 * フロントエンドクラス
 *
 * フロントエンドの機能を管理します。
 *
 * @package    Formii
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @subpackage Formii/public
 * @since      1.0.0
 */

// このファイルへの直接アクセスを防ぐ
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * フロントエンドクラス
 *
 * @since 1.0.0
 */
class Formii_Public {

	/**
	 * プラグインID
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    string
	 */
	private $plugin_name;

	/**
	 * プラグインバージョン
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    string
	 */
	private $version;

	/**
	 * コンストラクタ
	 *
	 * @since 1.0.0
	 * @param string $plugin_name プラグイン名.
	 * @param string $version     バージョン番号.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	/**
	 * フロントエンドCSSを読み込み
	 *
	 * @since 1.0.0
	 */
	public function enqueue_styles() {
		// フロントCSS（formii-public.css）のエンキューは、ショートコード
		// （Formii_Shortcode::enqueue_form_assets）が一元的に担当する。
		// ここでサイト全体に固定バージョンで重複エンキューすると、
		// (1) 同一 CSS が二重読み込みされ、(2) 固定 ?ver によりファイル更新後も
		// ブラウザキャッシュが陳腐化して新スタイルが反映されない不具合が起きる。
		// ショートコード側は filemtime をバージョンに用い、フォーム描画ページ
		// でのみ条件付きで読み込むため、重複もキャッシュ陳腐化も発生しない。
	}

	/**
	 * フロントエンドJavaScriptを読み込み
	 *
	 * @since 1.0.0
	 */
	public function enqueue_scripts() {
		// 郵便番号自動入力は Formii Pro（Small Business+）へ移設。無料版は読み込まない。

		// 電話番号フォーマットスクリプト
		// アセット更新時に確実に再取得させるため filemtime をバージョンに用いる。
		// $this->version（FORMII_VERSION 固定）だとファイル更新後も ?ver が変わらず、
		// ブラウザが旧 JS をキャッシュし続けて修正が反映されない不具合が起きるため。
		$phone_js_path = FORMII_PLUGIN_DIR . 'public/js/phone-format.js';
		$phone_js_ver  = file_exists( $phone_js_path ) ? (string) filemtime( $phone_js_path ) : $this->version;
		wp_enqueue_script(
			$this->plugin_name . '-phone-format',
			FORMII_PLUGIN_URL . 'public/js/phone-format.js',
			array(),
			$phone_js_ver,
			true
		);

		// reCAPTCHA スクリプトのエンキューは Formii Pro が担当（無料コアはスパム対策を持たない）.

		// メインスクリプト（formii-public.js）と formiiPublic の localize は
		// ショートコード（Formii_Shortcode::enqueue_form_assets）が一元的に担当する。
		// ここで重複エンキューすると formiiPublic が i18n 無しで上書きされ、
		// フロントの検証メッセージが英語のままになる不具合が発生するため行わない。
	}
}
