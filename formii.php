<?php
/**
 * Plugin Name:       Formii
 * Plugin URI:        https://formii.net/
 * Description:       A contact form plugin with a drag-and-drop form builder, a confirmation screen, and built-in inquiry management. Includes optional fields for Japanese forms, such as furigana and a 47-prefecture address field.
 * Version:           1.5.0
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
define( 'FORMII_VERSION', '1.5.0' );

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
 * セールスサイトURL（アップグレード案内リンク）
 *
 * @since 1.1.0
 */
if ( ! defined( 'FORMII_SALES_URL' ) ) {
	define( 'FORMII_SALES_URL', 'https://formii.net/' );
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
