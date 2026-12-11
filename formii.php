<?php
/**
 * Plugin Name:       Formii
 * Plugin URI:        https://formii.net/
 * Description:       A contact form plugin with a drag-and-drop form builder, a confirmation screen, and built-in inquiry management. Includes optional fields for Japanese forms, such as furigana and a 47-prefecture address field.
 * Version:           1.12.0
 * Requires at least: 6.6
 * Requires PHP:      8.0
 * Author:            SPIRALEDGE Inc.,
 * Author URI:        https://spiraledge.jp
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       formii
 * Domain Path:       /languages
 *
 * @package   Formii
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since     1.0.0
 */

// このファイルへの直接アクセスを防ぐ
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * プラグインのバージョン定数
 *
 * @since 1.0.0
 */
define( 'FORMII_VERSION', '1.12.0' );

/**
 * プラグインのルートディレクトリパス
 *
 * @since 1.0.0
 */
define( 'FORMII_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * プラグインのルートディレクトリURL
 *
 * @since 1.0.0
 */
define( 'FORMII_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * プラグインのベース名
 *
 * @since 1.0.0
 */
define( 'FORMII_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * データベースバージョン定数
 *
 * @since 1.0.0
 */
define( 'FORMII_DB_VERSION', '1.1.0' );

/**
 * Pro の購入・アップグレード案内リンクの飛び先を返す
 *
 * 表示言語が日本語なら日本語の料金ページ、それ以外は英語の料金ページを返す。
 * wp-config.php などで FORMII_SALES_URL を定義したときは、言語にかかわらずその値を使う
 * （空文字を定義すると、案内ボタンを出さない）。
 *
 * @since  1.9.0
 * @param  string|null $locale 判定に使うロケール。省略時は determine_locale() の値.
 * @return string
 */
function formii_get_sales_url( $locale = null ) {
	if ( null === $locale ) {
		$locale = determine_locale();
	}
	$locale = (string) $locale;

	if ( defined( 'FORMII_SALES_URL' ) ) {
		$url = (string) FORMII_SALES_URL;
	} elseif ( 0 === strpos( $locale, 'ja' ) ) {
		$url = 'https://formii.net/pricing';
	} else {
		$url = 'https://formii.net/en/pricing';
	}

	/**
	 * Pro の購入・アップグレード案内リンクの飛び先を差し替える
	 *
	 * @since 1.9.0
	 * @param string $url    飛び先の URL.
	 * @param string $locale 判定に使ったロケール.
	 */
	return (string) apply_filters( 'formii_sales_url', $url, $locale );
}

/**
 * プラグインのアクティベーション処理
 *
 * @since 1.0.0
 */
function formii_activate() {
	require_once FORMII_PLUGIN_DIR . 'includes/class-formii-activator.php';
	Formii_Activator::activate();
}

/**
 * プラグインの非アクティベーション処理
 *
 * @since 1.0.0
 */
function formii_deactivate() {
	require_once FORMII_PLUGIN_DIR . 'includes/class-formii-deactivator.php';
	Formii_Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'formii_activate' );
register_deactivation_hook( __FILE__, 'formii_deactivate' );

/**
 * メインプラグインクラスのロード
 *
 * @since 1.0.0
 */
require FORMII_PLUGIN_DIR . 'includes/class-formii.php';

/**
 * プラグインの実行開始
 *
 * @since 1.0.0
 */
function formii_run() {
	$plugin = new Formii();
	$plugin->run();
}
formii_run();
