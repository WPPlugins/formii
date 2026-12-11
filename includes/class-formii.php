<?php
/**
 * メインプラグインクラス
 *
 * プラグインのコア機能を管理し、すべてのフックとフィルターを登録します。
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
 * メインプラグインクラス
 *
 * @since 1.0.0
 */
class Formii {

	/**
	 * プラグインの一意識別子
	 *
	 * @since  1.0.0
	 * @access protected
	 * @var    string
	 */
	protected $plugin_name;

	/**
	 * プラグインのバージョン
	 *
	 * @since  1.0.0
	 * @access protected
	 * @var    string
	 */
	protected $version;

	/**
	 * コンストラクタ
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->version     = defined( 'FORMII_VERSION' ) ? FORMII_VERSION : '1.0.0';
		$this->plugin_name = 'formii';

		$this->load_dependencies();
		$this->define_admin_hooks();
		$this->define_public_hooks();
	}

	/**
	 * 必要なクラスファイルをロード
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private function load_dependencies() {
		// プラン制限クラス（最初にロード：他クラスが依存）.
		// 注: プラン matrix は無料コアに残すが、ライセンスが無ければ常に free を返す。
		// ライセンス検証（Formii_License_Verifier）は Formii Pro へ移設（有料の概念のため）。
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-plan-limits.php';

		// 受付可否（受付期間・定員）の受け口。判定は Formii Pro が formii_form_availability で行う.
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-form-availability.php';

		// 静的データ（都道府県リスト等）
		require_once FORMII_PLUGIN_DIR . 'includes/data/prefectures.php';

		// データベースクラス
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-database.php';

		// 問い合わせ削除処理（1件削除・一括削除・保存期間削除が共通で通る）.
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-inquiry-deleter.php';

		// REST APIクラス
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-rest-api.php';

		// ショートコードクラス
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-shortcode.php';

		// フォームハンドラークラス
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-form-handler.php';

		// サンクスページ設定クラス
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-thanks-page-settings.php';

		// メール通知クラス
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-email-notification.php';

		// 項目の差し込み名を補う処理
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-merge-tags.php';

		// WordPress 標準のプライバシー機能（個人データのエクスポート等）との連携
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-privacy.php';

		// ユーティリティクラス
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-sanitizer.php';
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-validator.php';
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-escaper.php';
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-nonce.php';
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-permissions.php';

		// 他のフォームプラグイン（MW WP Form・Contact Form 7）からの取り込み.
		require_once FORMII_PLUGIN_DIR . 'includes/importers/class-formii-importer.php';
		require_once FORMII_PLUGIN_DIR . 'includes/importers/class-formii-importer-mw-wp-form.php';
		require_once FORMII_PLUGIN_DIR . 'includes/importers/class-formii-importer-contact-form-7.php';

		// パフォーマンスクラス
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-transient.php';
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-pagination.php';
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-cache.php';

		// 未読/既読の判定（対応ステータスは Formii Pro が持つ）.
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-status-manager.php';

		// 一括操作・CSV エクスポータ・内部メモは Formii Pro へ移設（無料コアには含めない）.

		// i18n対応

		// チュートリアル状態管理（従来は REST ハンドラ内で遅延 require されていたが、
		// 常時ロードして直接利用・テスト可能にする）
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-tutorial.php';

		// 管理画面クラス
		require_once FORMII_PLUGIN_DIR . 'admin/class-formii-admin.php';

		// フロントエンドクラス
		require_once FORMII_PLUGIN_DIR . 'public/class-formii-public.php';
	}

	/**
	 * 管理画面のフックを登録
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private function define_admin_hooks() {
		$plugin_admin = new Formii_Admin( $this->get_plugin_name(), $this->get_version() );

		add_action( 'admin_enqueue_scripts', array( $plugin_admin, 'enqueue_styles' ) );
		add_action( 'admin_enqueue_scripts', array( $plugin_admin, 'enqueue_scripts' ) );
		add_action( 'admin_menu', array( $plugin_admin, 'add_admin_menu' ) );

		// 有効化後の入口（プラグイン一覧のリンクと、フォームが 0 件の間の案内）.
		add_filter( 'plugin_action_links_' . FORMII_PLUGIN_BASENAME, array( $plugin_admin, 'add_plugin_action_links' ) );
		add_action( 'admin_notices', array( $plugin_admin, 'maybe_render_onboarding_notice' ) );
		add_action( 'admin_post_' . Formii_Admin::ONBOARDING_DISMISS_ACTION, array( $plugin_admin, 'handle_dismiss_onboarding_notice' ) );

		// Formii の画面の下端に、レビューをお願いする一文を出す.
		add_filter( 'admin_footer_text', array( $plugin_admin, 'filter_admin_footer_text' ) );
	}

	/**
	 * フロントエンドのフックを登録
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private function define_public_hooks() {
		$plugin_public = new Formii_Public( $this->get_plugin_name(), $this->get_version() );

		add_action( 'wp_enqueue_scripts', array( $plugin_public, 'enqueue_styles' ) );
		add_action( 'wp_enqueue_scripts', array( $plugin_public, 'enqueue_scripts' ) );
	}

	/**
	 * プラグインを実行
	 *
	 * @since 1.0.0
	 */
	public function run() {
		// データベースバージョンチェック
		add_action( 'plugins_loaded', array( $this, 'check_database_version' ) );

		// 保存期間クリーンアップCronの補填登録（既存インストール向け）。
		add_action( 'init', array( $this, 'maybe_schedule_cleanup_cron' ) );

		// 管理者へ問い合わせ用の専用権限を付与（DB へは書き込まない）.
		add_filter( 'user_has_cap', array( 'Formii_Permissions', 'grant_admin_caps' ) );

		// REST API初期化
		$this->init_rest_api();

		// ショートコード初期化
		$this->init_shortcode();

		// フォームハンドラー初期化
		$this->init_form_handler();

		// メール通知初期化
		$this->init_email_notification();

		// プライバシー連携初期化
		Formii_Privacy::register();

		// アドオン（Formii Pro 等）向け初期化フック.
		// core より後に読み込まれるアドオンが接続できるよう plugins_loaded で発火する.
		add_action( 'plugins_loaded', array( $this, 'fire_loaded_action' ), 20 );
	}

	/**
	 * `formii_loaded` アクションを発火する。
	 *
	 * Formii Pro などのアドオンは、このアクションで自身の初期化
	 * （フィルタ/アクションの登録）を行う。
	 *
	 * @since 1.3.0
	 */
	public function fire_loaded_action() {
		/**
		 * 無料コアの読み込み完了を通知する。
		 *
		 * @since 1.3.0
		 * @param Formii $plugin メインプラグインインスタンス.
		 */
		do_action( 'formii_loaded', $this );
	}

	/**
	 * REST APIを初期化
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private function init_rest_api() {
		new Formii_REST_API();
	}

	/**
	 * ショートコードを初期化
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private function init_shortcode() {
		new Formii_Shortcode();
	}

	/**
	 * フォームハンドラーを初期化
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private function init_form_handler() {
		new Formii_Form_Handler();
	}

	/**
	 * メール通知を初期化
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private function init_email_notification() {
		Formii_Email_Notification::init();
	}

	/**
	 * データベースバージョンをチェックし、必要に応じて更新
	 *
	 * @since 1.0.0
	 */
	public function check_database_version() {
		$installed_version = get_option( 'formii_db_version', '0' );

		if ( version_compare( $installed_version, FORMII_DB_VERSION, '<' ) ) {
			Formii_Database::create_tables();
			update_option( 'formii_db_version', FORMII_DB_VERSION );
		}

		// 既存フォームの項目に差し込み名を一度だけ入れる（DB バージョンとは別のオプションで管理する。
		// 再有効化では DB バージョンだけが更新され、移行が飛ばされるため）。
		Formii_Merge_Tags::maybe_backfill_existing_forms();
	}

	/**
	 * 保存期間クリーンアップCronが未登録なら登録する（既存インストール向け補填）。
	 *
	 * @since 1.1.0
	 */
	public function maybe_schedule_cleanup_cron() {
		// 処理するコールバックは Pro 側にしかないため、接続されていないときは予約しない。
		if ( has_action( 'formii_daily_cleanup' ) && ! wp_next_scheduled( 'formii_daily_cleanup' ) ) {
			wp_schedule_event( time(), 'daily', 'formii_daily_cleanup' );
		}
	}

	/**
	 * プラグイン名を取得
	 *
	 * @since  1.0.0
	 * @return string プラグイン名
	 */
	public function get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * プラグインバージョンを取得
	 *
	 * @since  1.0.0
	 * @return string バージョン番号
	 */
	public function get_version() {
		return $this->version;
	}
}
