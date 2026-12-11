<?php
/**
 * 管理画面クラス
 *
 * 管理画面の機能とメニューを管理します。
 *
 * @package    Formii
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @subpackage Formii/admin
 * @since      1.0.0
 */

// このファイルへの直接アクセスを防ぐ
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 管理画面クラス
 *
 * @since 1.0.0
 */
class Formii_Admin {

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

		// AJAXアクションフック登録
		add_action( 'wp_ajax_formii_save_thanks_page_settings', array( $this, 'ajax_save_thanks_page_settings' ) );

		// スタイルシートのエンキュー
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
	}

	/**
	 * 管理画面CSSを読み込み
	 *
	 * @since 1.0.0
	 * @param string $hook 現在の管理画面ページ.
	 */
	public function enqueue_styles( $hook ) {
		// プラグインの管理画面ページでのみCSSを読み込み
		if ( strpos( $hook, 'formii' ) === false ) {
			return;
		}

		// 基本的な管理画面CSS（filemtime でキャッシュバスト）
		// フォントは日本語システムフォント＋等幅フォールバックを使用するため
		// 外部 Google Fonts は読み込まない（WordPress.org ガイドライン・GDPR 準拠）。
		wp_enqueue_style(
			$this->plugin_name,
			FORMII_PLUGIN_URL . 'admin/css/formii-admin.css',
			array(),
			filemtime( FORMII_PLUGIN_DIR . 'admin/css/formii-admin.css' ),
			'all'
		);

		// Font Awesome Free 7.1.0（ローカル同梱・外部CDN不使用）
		wp_enqueue_style(
			'fontawesome',
			FORMII_PLUGIN_URL . 'admin/fontawesome/css/all.min.css',
			array(),
			'7.1.0',
			'all'
		);

		// Font Awesome のフォントを読み込めなかったとき、私用領域の文字が四角（豆腐）で
		// 描かれないよう、html 要素に formii-fa-unavailable を付けてアイコンを隠す
		// （formii-admin.css 側で ::before を content:none にする）。
		// font-display:block は読み込み中だけ文字を隠す指定で、失敗後は代替フォントで
		// 描かれるため、この判定が必要になる。スタイルシートの読み込み完了後に判定する。
		wp_register_script( 'formii-fa-fallback', false, array(), FORMII_VERSION, false );
		wp_enqueue_script( 'formii-fa-fallback' );
		wp_add_inline_script(
			'formii-fa-fallback',
			'(function(){'
			. 'var fonts=document.fonts;'
			. 'if(!fonts||typeof fonts.load!=="function"||typeof Promise==="undefined"){return;}'
			. 'var family=\'"Font Awesome 7 Free"\';'
			. 'var mark=function(){document.documentElement.classList.add("formii-fa-unavailable");};'
			. 'var run=function(){'
			. 'Promise.all([fonts.load("900 1em "+family),fonts.load("400 1em "+family)]).then(function(results){'
			. 'if(!results[0].length||!results[1].length||!fonts.check("900 1em "+family)||!fonts.check("400 1em "+family)){mark();}'
			. '},mark);'
			. '};'
			. 'if(document.readyState==="complete"){run();}else{window.addEventListener("load",run);}'
			. '})();'
		);

		// ページごとにビルド済みCSSを読み込み
		$page_css_map = array(
			'formii-inquiries'    => 'admin/inquiry-list',
			'formii-form-builder' => 'admin/form-builder-style',
			'formii-settings'     => 'admin/settings',
		);

		foreach ( $page_css_map as $page_slug => $css_handle ) {
			if ( strpos( $hook, $page_slug ) !== false ) {
				$style_path = FORMII_PLUGIN_DIR . 'build/' . $css_handle . '.css';
				$style_url  = FORMII_PLUGIN_URL . 'build/' . $css_handle . '.css';

				if ( file_exists( $style_path ) ) {
					wp_enqueue_style(
						'formii-' . str_replace( '/', '-', $css_handle ),
						$style_url,
						array(),
						filemtime( $style_path )
					);
				}
				break;
			}
		}

		// SpotlightTour CSS（webpack 抽出）はフォームビルダーページにのみ追加エンキュー
		if ( strpos( $hook, 'formii-form-builder' ) !== false ) {
			$fb_css_path = FORMII_PLUGIN_DIR . 'build/admin/form-builder.css';
			$fb_css_url  = FORMII_PLUGIN_URL . 'build/admin/form-builder.css';
			if ( file_exists( $fb_css_path ) ) {
				wp_enqueue_style(
					'formii-admin-form-builder',
					$fb_css_url,
					array(),
					filemtime( $fb_css_path )
				);
			}
		}
	}

	/**
	 * 管理画面JavaScriptを読み込み
	 *
	 * @since 1.0.0
	 * @param string $hook 現在の管理画面ページ.
	 */
	public function enqueue_scripts( $hook ) {
		// プラグインの管理画面ページでのみJSを読み込み
		if ( strpos( $hook, 'formii' ) === false ) {
			return;
		}

		// ページごとに適切なReactアプリを読み込み
		// hook名は日本語メニューの場合URLエンコードされるため、部分一致で判定
		$script_handle = null;
		if ( strpos( $hook, 'formii-inquiries' ) !== false && strpos( $hook, 'form-builder' ) === false && strpos( $hook, 'settings' ) === false ) {
			$script_handle = 'admin/inquiry-list';
		} elseif ( strpos( $hook, 'formii-form-builder' ) !== false ) {
			$script_handle = 'admin/form-builder';
		} elseif ( strpos( $hook, 'formii-settings' ) !== false ) {
			$script_handle = 'admin/settings';
		}

		if ( $script_handle ) {
			$script_path = FORMII_PLUGIN_DIR . 'build/' . $script_handle . '.js';
			$script_url  = FORMII_PLUGIN_URL . 'build/' . $script_handle . '.js';

			if ( file_exists( $script_path ) ) {
				// 依存とバージョンはビルドが出力する .asset.php を正とする。
				// ハードコードすると、ビルドツールが要求する依存（例: JSX 自動変換が
				// 参照する react-jsx-runtime）を取りこぼし、バンドルの初期化で
				// TypeError となって画面が真っ白になる。Formii Pro も同じ方式。
				$asset_file = FORMII_PLUGIN_DIR . 'build/' . $script_handle . '.asset.php';
				$asset      = file_exists( $asset_file )
					? require $asset_file
					: array(
						'dependencies' => array( 'react', 'react-jsx-runtime', 'wp-element', 'wp-i18n' ),
						'version'      => filemtime( $script_path ),
					);

				wp_enqueue_script(
					'formii-' . str_replace( '/', '-', $script_handle ),
					$script_url,
					$asset['dependencies'],
					$asset['version'],
					true
				);

				// JS翻訳ファイルをロード
				wp_set_script_translations(
					'formii-' . str_replace( '/', '-', $script_handle ),
					'formii',
					FORMII_PLUGIN_DIR . 'languages'
				);

				wp_localize_script(
					'formii-' . str_replace( '/', '-', $script_handle ),
					'formiiAdmin',
					$this->get_admin_localize_data( basename( $script_handle ) )
				);
			}
		}
	}

	/**
	 * 管理画面の React へ渡すデータ（window.formiiAdmin）を組み立てる。
	 *
	 * @since  1.6.0
	 * @param  string $page 画面（inquiry-list・form-builder・settings）.
	 * @return array
	 */
	public function get_admin_localize_data( $page ) {
		$base = array(
			'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
			'adminUrl'          => admin_url(),
			'restUrl'           => rest_url( 'formii/v1/' ),
			'nonce'             => wp_create_nonce( 'wp_rest' ),
			'ajaxNonce'         => wp_create_nonce( 'formii_save_thanks_page_settings' ),
			'pluginUrl'         => FORMII_PLUGIN_URL,
			'salesUrl'          => formii_get_sales_url(),
			// ユーザー情報（ツアーの既読キーに使う）.
			'currentUserId'     => get_current_user_id(),
			// プラン情報.
			'plan'              => array(
				'current'           => Formii_Plan_Limits::get_current_plan(),
				'currentLabel'      => Formii_Plan_Limits::get_plan_label(),
				'allowedFieldTypes' => Formii_Plan_Limits::get_allowed_field_types(),
				'features'          => Formii_Plan_Limits::get_features_for_frontend(),
			),
			// 操作の可否（画面のボタン出し分けに使う。実際の認可は REST 側で行う）.
			'capabilities'      => array(
				'canDeleteInquiries' => current_user_can( Formii_Permissions::CAP_DELETE ),
				'canExportInquiries' => current_user_can( Formii_Permissions::CAP_EXPORT ),
				'canManageForms'     => current_user_can( 'manage_options' ),
			),
		);
		// 標準の問い合わせフォームの項目と同意文の決定、同意確認の案内に使うため、フォームビルダーにだけ渡す.
		if ( 'form-builder' === $page ) {
			$base['siteLocale']       = get_locale();
			$base['privacyPolicyUrl'] = get_privacy_policy_url();
			// 設定を変更できない人（マルチサイトのサイト管理者など）には、設定画面への導線を出さない.
			$base['privacySettingsUrl'] = current_user_can( 'manage_privacy_options' ) ? admin_url( 'options-privacy.php' ) : '';
		}

		/**
		 * 管理画面へ渡すデータを拡張する（Formii Pro がカスタムステータス等を足す）。
		 * 戻り値は既定値へ上書きで重ねるため、必須の値は消えない。
		 *
		 * @since 1.0.0
		 * @param array  $data 渡すデータ.
		 * @param string $page 画面（inquiry-list・form-builder・settings）.
		 */
		$filtered = apply_filters( 'formii_admin_localize_data', $base, $page );

		return is_array( $filtered ) ? array_merge( $base, $filtered ) : $base;
	}

	/**
	 * 最初のフォーム作成の案内を閉じたかを記録するユーザーメタのキー
	 *
	 * @since 1.7.0
	 * @var   string
	 */
	const ONBOARDING_DISMISSED_META = 'formii_onboarding_notice_dismissed';

	/**
	 * 案内を閉じる admin-post のアクション名（Nonce のアクション名も兼ねる）
	 *
	 * @since 1.7.0
	 * @var   string
	 */
	const ONBOARDING_DISMISS_ACTION = 'formii_dismiss_onboarding_notice';

	/**
	 * プラグイン一覧の Formii の行に「フォームを作成」のリンクを足す
	 *
	 * @since  1.7.0
	 * @param  array $links 既存のリンク（「無効化」など）.
	 * @return array
	 */
	public function add_plugin_action_links( $links ) {
		if ( ! current_user_can( 'manage_options' ) || ! is_array( $links ) ) {
			return $links;
		}

		$create_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=formii-form-builder' ) ),
			esc_html__( 'Create Form', 'formii' )
		);

		array_unshift( $links, $create_link );
		return $links;
	}

	/**
	 * フォームが 0 件の間、管理画面に最初のフォーム作成の案内を出す
	 *
	 * 一度閉じたユーザーには二度と出さない。Formii の自前画面には作成の導線が
	 * あるため、そこでは出さない。
	 *
	 * @since 1.7.0
	 */
	public function maybe_render_onboarding_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), self::ONBOARDING_DISMISSED_META, true ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false !== strpos( (string) $screen->id, 'formii' ) ) {
			return;
		}

		if ( $this->count_forms() > 0 ) {
			return;
		}

		$create_url  = admin_url( 'admin.php?page=formii-form-builder' );
		$dismiss_url = wp_nonce_url(
			add_query_arg( 'action', self::ONBOARDING_DISMISS_ACTION, admin_url( 'admin-post.php' ) ),
			self::ONBOARDING_DISMISS_ACTION
		);
		?>
		<div class="notice notice-info formii-onboarding-notice">
			<p>
				<strong><?php esc_html_e( 'Formii is ready.', 'formii' ); ?></strong>
				<?php esc_html_e( 'Create your first form, then paste its shortcode into a page.', 'formii' ); ?>
			</p>
			<p>
				<a href="<?php echo esc_url( $create_url ); ?>" class="button button-primary"><?php esc_html_e( 'Create Form', 'formii' ); ?></a>
				<a href="<?php echo esc_url( $dismiss_url ); ?>" class="button-link" style="margin-left: 12px;"><?php esc_html_e( 'Dismiss', 'formii' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * 最初のフォーム作成の案内を閉じる（admin-post.php のハンドラー）
	 *
	 * @since 1.7.0
	 */
	public function handle_dismiss_onboarding_notice() {
		check_admin_referer( self::ONBOARDING_DISMISS_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'formii' ), 403 );
		}

		update_user_meta( get_current_user_id(), self::ONBOARDING_DISMISSED_META, 1 );

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * WordPress.org のレビュー投稿画面の URL
	 *
	 * @since 1.12.0
	 * @var   string
	 */
	const REVIEW_URL = 'https://wordpress.org/support/plugin/formii/reviews/#new-post';

	/**
	 * Formii の画面でだけ、管理画面の下端の文字をレビューのお願いに差し替える
	 *
	 * Formii のメニューに属する画面（スラッグが formii- で始まる画面。アドオンが
	 * 足す画面を含む）だけが対象。ほかの画面では受け取った文字をそのまま返す。
	 *
	 * @since  1.12.0
	 * @param  string $text 既定の下端の文字.
	 * @return string
	 */
	public function filter_admin_footer_text( $text ) {
		if ( ! $this->is_formii_screen() ) {
			return $text;
		}

		$link_open = sprintf(
			'<a href="%s" target="_blank" rel="noopener noreferrer">',
			esc_url( self::REVIEW_URL )
		);

		return wp_kses(
			sprintf(
				/* translators: 1: opening link tag, 2: closing link tag. */
				esc_html__( 'If you like Formii, please %1$sleave a review on WordPress.org%2$s.', 'formii' ),
				$link_open,
				'</a>'
			),
			array(
				'a' => array(
					'href'   => true,
					'target' => true,
					'rel'    => true,
				),
			)
		);
	}

	/**
	 * 今の画面が Formii のメニューに属する画面かを返す
	 *
	 * 画面 ID は、トップレベルなら toplevel_page_formii-inquiries、サブメニューなら
	 * 「親メニュー名_page_スラッグ」になる。親メニュー名は翻訳で変わるため、
	 * 「page_formii-」を含むかで判定する。
	 *
	 * @since  1.12.0
	 * @access private
	 * @return bool
	 */
	private function is_formii_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}

		return false !== strpos( (string) $screen->id, 'page_formii-' );
	}

	/**
	 * 削除されていないフォームの件数を返す
	 *
	 * @since  1.7.0
	 * @access private
	 * @return int
	 */
	private function count_forms() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'formii_forms';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- テーブル名は接頭辞と固定値のみ。管理画面で1回だけ数える。
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_name} WHERE deleted_at IS NULL" );
	}

	/**
	 * 管理画面メニューを追加
	 *
	 * @since 1.0.0
	 */
	public function add_admin_menu() {
		// メインメニュー
		add_menu_page(
			__( 'Formii', 'formii' ),
			__( 'Inquiry Management', 'formii' ),
			Formii_Permissions::CAP_HANDLE,
			'formii-inquiries',
			array( $this, 'display_inquiries_page' ),
			'dashicons-email',
			26
		);

		// 問い合わせ一覧（メインメニューと同じ）
		add_submenu_page(
			'formii-inquiries',
			__( 'Inquiry List', 'formii' ),
			__( 'Inquiry List', 'formii' ),
			Formii_Permissions::CAP_HANDLE,
			'formii-inquiries',
			array( $this, 'display_inquiries_page' )
		);

		// フォームビルダー
		add_submenu_page(
			'formii-inquiries',
			__( 'Form Builder', 'formii' ),
			__( 'Form Builder', 'formii' ),
			'manage_options',
			'formii-form-builder',
			array( $this, 'display_form_builder_page' )
		);

		// 設定
		add_submenu_page(
			'formii-inquiries',
			__( 'Settings', 'formii' ),
			__( 'Settings', 'formii' ),
			'manage_options',
			'formii-settings',
			array( $this, 'display_settings_page' )
		);

		// Formii Pro ページ（無料単体は案内ページ、Pro 有効時はライセンス管理へ差し替え）。
		// メニュー名も Pro が差し替えられるよう拡張点を用意する（Pro 有効時は
		// 「ライセンス・プラン」等になる。無料単体は「Formii Pro」のまま）。
		$pro_menu_label = apply_filters(
			'formii_pro_menu_label',
			__( 'Formii Pro', 'formii' )
		);
		add_submenu_page(
			'formii-inquiries',
			$pro_menu_label,
			$pro_menu_label,
			'manage_options',
			'formii-pro',
			array( $this, 'display_pro_page' )
		);
	}

	/**
	 * Formii Pro 案内ページを表示
	 *
	 * @since 1.3.0
	 */
	public function display_pro_page() {
		/**
		 * Formii Pro 有効時にライセンス管理ページへ差し替えるための拡張点。
		 *
		 * Pro プラグインがこのアクションにフックしている場合は、そちらに
		 * 描画（現在プラン・機能比較表・ライセンスキー認証）を委譲する。
		 * フックが無い（無料単体）場合は従来の静的案内ページを表示する。
		 *
		 * @since 1.4.0
		 */
		if ( has_action( 'formii_render_pro_page' ) ) {
			do_action( 'formii_render_pro_page' );
			return;
		}

		include_once FORMII_PLUGIN_DIR . 'admin/partials/pro-page-display.php';
	}

	/**
	 * 問い合わせ一覧ページを表示
	 *
	 * @since 1.0.0
	 */
	public function display_inquiries_page() {
		include_once FORMII_PLUGIN_DIR . 'admin/partials/inquiry-list-display.php';
	}

	/**
	 * フォームビルダーページを表示
	 *
	 * @since 1.0.0
	 */
	public function display_form_builder_page() {
		include_once FORMII_PLUGIN_DIR . 'admin/partials/form-builder-display.php';
	}

	/**
	 * 設定ページを表示
	 *
	 * @since 1.0.0
	 */
	public function display_settings_page() {
		include_once FORMII_PLUGIN_DIR . 'admin/partials/settings-display.php';
	}

	/**
	 * サンクスページ設定を保存するAJAXハンドラー
	 *
	 * @since 1.0.0
	 */
	public function ajax_save_thanks_page_settings() {
		// Nonce検証
		check_admin_referer( 'formii_save_thanks_page_settings', '_wpnonce' );

		// 権限チェック
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission.', 'formii' ),
				),
				403
			);
			return;
		}

		// 入力データ取得
		$form_id             = isset( $_POST['form_id'] ) ? intval( $_POST['form_id'] ) : 0;
		$thanks_page_type    = isset( $_POST['thanks_page_type'] ) ? sanitize_text_field( wp_unslash( $_POST['thanks_page_type'] ) ) : 'message';
		$thanks_page_url     = isset( $_POST['thanks_page_url'] ) ? esc_url_raw( wp_unslash( $_POST['thanks_page_url'] ) ) : '';
		$thanks_page_message = isset( $_POST['thanks_page_message'] ) ? wp_kses_post( wp_unslash( $_POST['thanks_page_message'] ) ) : '';

		// バリデーション
		if ( $form_id <= 0 ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid form ID.', 'formii' ),
				),
				400
			);
			return;
		}

		if ( ! in_array( $thanks_page_type, array( 'message', 'redirect' ), true ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid thanks page type.', 'formii' ),
				),
				400
			);
			return;
		}

		// Formii_Thanks_Page_Settingsクラスを使用して保存
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-thanks-page-settings.php';

		$settings = array(
			'type'    => $thanks_page_type,
			'url'     => $thanks_page_url,
			'message' => $thanks_page_message,
		);

		$saved = Formii_Thanks_Page_Settings::save_settings( $form_id, $settings );

		if ( $saved ) {
			wp_send_json_success(
				array(
					'message' => __( 'Settings saved.', 'formii' ),
				)
			);
		} else {
			wp_send_json_error(
				array(
					'message' => __( 'Failed to save settings.', 'formii' ),
				),
				500
			);
		}
	}
}
