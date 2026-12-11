<?php
/**
 * REST APIクラス
 *
 * WordPress REST APIエンドポイントを登録・管理します。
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
 * REST APIクラス
 *
 * @since 1.0.0
 */
class Formii_REST_API {

	/**
	 * APIネームスペース
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    string
	 */
	private $namespace = 'formii/v1';

	/**
	 * コンストラクタ
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * すべてのルートを登録
	 *
	 * @since 1.0.0
	 */
	public function register_routes() {
		// Forms API
		$this->register_forms_routes();

		// Inquiries API
		$this->register_inquiries_routes();

		// 内部メモ管理は Formii Pro へ移設（formii_rest_controllers 経由で登録される）.

		// Settings API
		$this->register_settings_routes();

		// 他のフォームプラグインからの取り込み API
		$this->register_import_routes();

		// 郵便番号検索 API は Formii Pro（Personal+）へ移設した。
		// 無料版は住所オートフィルを持たない（外部 API を呼ばない）。

		// License API は Formii Pro へ移設（formii_rest_controllers 経由で登録される）.

		// Tutorial API（チュートリアル状態管理）
		$this->register_tutorial_routes();

		// カスタムステータス管理は Formii Pro へ移設（formii_rest_controllers 経由で登録される）.

		// 外部（Formii Pro 等）が提供する REST コントローラを登録する.
		$this->register_external_controllers();
	}

	/**
	 * `formii_rest_controllers` フィルタ経由で登録された外部コントローラのルートを登録する。
	 *
	 * Formii Pro などのアドオンが、独立した REST コントローラ（register_routes() を持つ
	 * オブジェクト）をこのフィルタへ追加することで、無料コアを改変せずにエンドポイントを
	 * 拡張できる。
	 *
	 * @since  1.3.0
	 * @access private
	 */
	private function register_external_controllers() {
		/**
		 * 外部 REST コントローラ配列をフィルタ可能にする。
		 *
		 * @since 1.3.0
		 * @param array $controllers register_routes() を持つコントローラオブジェクトの配列.
		 */
		$controllers = apply_filters( 'formii_rest_controllers', array() );

		if ( ! is_array( $controllers ) ) {
			return;
		}

		foreach ( $controllers as $controller ) {
			if ( is_object( $controller ) && method_exists( $controller, 'register_routes' ) ) {
				$controller->register_routes();
			}
		}
	}

	/**
	 * Forms APIルートを登録
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private function register_forms_routes() {
		// GET /formii/v1/forms - フォーム一覧取得
		// POST /formii/v1/forms - フォーム作成
		register_rest_route(
			$this->namespace,
			'/forms',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_forms' ),
					'permission_callback' => array( $this, 'check_inquiry_handle_permission' ),
					'args'                => $this->get_forms_query_params(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_form' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
					'args'                => $this->get_form_create_params(),
				),
			)
		);

		// GET /formii/v1/forms/{id} - フォーム詳細取得
		// PUT /formii/v1/forms/{id} - フォーム更新
		// DELETE /formii/v1/forms/{id} - フォーム削除
		register_rest_route(
			$this->namespace,
			'/forms/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_form' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
					'args'                => array(
						'id' => array(
							'validate_callback' => function ( $param ) {
								return is_numeric( $param );
							},
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_form' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
					'args'                => $this->get_form_update_params(),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_form' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);
	}

	/**
	 * Inquiries APIルートを登録
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private function register_inquiries_routes() {
		// GET /formii/v1/inquiries - 問い合わせ一覧取得
		// （POST での作成は AJAX ハンドラ formii_submit_form が担うため REST では提供しない）
		register_rest_route(
			$this->namespace,
			'/inquiries',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_inquiries' ),
					'permission_callback' => array( $this, 'check_inquiry_handle_permission' ),
					'args'                => $this->get_inquiries_query_params(),
				),
			)
		);

		// GET /formii/v1/inquiries/{id} - 問い合わせ詳細取得
		// PUT /formii/v1/inquiries/{id} - 問い合わせ更新
		// DELETE /formii/v1/inquiries/{id} - 問い合わせ削除
		register_rest_route(
			$this->namespace,
			'/inquiries/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_inquiry' ),
					'permission_callback' => array( $this, 'check_inquiry_handle_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_inquiry' ),
					'permission_callback' => array( $this, 'check_inquiry_handle_permission' ),
					'args'                => array(
						'status' => array(
							'type'        => 'string',
							'enum'        => Formii_Status_Manager::STATUSES,
							'description' => __( 'Read status (unread or read)', 'formii' ),
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_inquiry' ),
					'permission_callback' => array( $this, 'check_inquiry_delete_permission' ),
				),
			)
		);
	}

	/**
	 * Settings APIルートを登録
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private function register_settings_routes() {
		// GET /formii/v1/settings - 設定取得
		// PUT /formii/v1/settings - 設定更新
		register_rest_route(
			$this->namespace,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'check_admin_permission' ),
				),
			)
		);
	}

	/**
	 * 管理者権限をチェック（Nonce検証付き）
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return bool|WP_Error 権限があればtrue、なければWP_Error
	 */
	public function check_admin_permission( $request ) {
		// 管理者権限チェック
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Administrator permission is required', 'formii' ),
				array( 'status' => 403 )
			);
		}

		return $this->verify_rest_nonce( $request );
	}

	/**
	 * 問い合わせの閲覧・既読更新の権限をチェック（Nonce検証付き）
	 *
	 * @since  1.6.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return bool|WP_Error 権限があればtrue、なければWP_Error
	 */
	public function check_inquiry_handle_permission( $request ) {
		return $this->check_inquiry_capability( Formii_Permissions::CAP_HANDLE, $request );
	}

	/**
	 * 問い合わせの削除権限をチェック（Nonce検証付き）
	 *
	 * @since  1.6.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return bool|WP_Error 権限があればtrue、なければWP_Error
	 */
	public function check_inquiry_delete_permission( $request ) {
		return $this->check_inquiry_capability( Formii_Permissions::CAP_DELETE, $request );
	}

	/**
	 * 指定した問い合わせ用の権限を持つかと Nonce を検証する。
	 *
	 * @since  1.6.0
	 * @access private
	 * @param  string          $capability 必要な権限.
	 * @param  WP_REST_Request $request    リクエストオブジェクト.
	 * @return true|WP_Error
	 */
	private function check_inquiry_capability( $capability, $request ) {
		if ( ! current_user_can( $capability ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to manage inquiries', 'formii' ),
				array( 'status' => 403 )
			);
		}

		return $this->verify_rest_nonce( $request );
	}

	/**
	 * REST の Nonce を検証する。
	 *
	 * @since  1.6.0
	 * @access private
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return true|WP_Error
	 */
	private function verify_rest_nonce( $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error(
				'rest_cookie_invalid_nonce',
				__( 'Nonce verification failed', 'formii' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	// ========================================
	// コールバック関数（プレースホルダー）
	// ========================================

	/**
	 * フォーム一覧取得
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return WP_REST_Response
	 */
	public function get_forms( $request ) {
		global $wpdb;

		// データベースからフォーム一覧を取得
		$table_name = $wpdb->prefix . 'formii_forms';

		// wpdb::prepare()を使用してSQL Injection対策
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- テーブル名は動的に生成されるため
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, form_name, form_config, status, created_at, updated_at FROM {$table_name} WHERE deleted_at IS NULL ORDER BY created_at DESC, id DESC LIMIT %d",
				1000 // 最大1000件まで取得
			),
			ARRAY_A
		);

		// 問い合わせ担当者（管理者でない）には、絞り込み用に ID と名前だけを返す
		if ( ! current_user_can( 'manage_options' ) ) {
			$names = array();
			foreach ( $results as $row ) {
				$names[] = array(
					'id'   => (int) $row['id'],
					'name' => $row['form_name'],
				);
			}
			return new WP_REST_Response( $names, 200 );
		}

		// フロントエンド用にフィールド名を変換
		$forms = array();
		foreach ( $results as $row ) {
			// 受付状態（Formii Pro が期間・定員で管理しているときだけ managed が true）。
			$config       = json_decode( (string) $row['form_config'], true );
			$availability = Formii_Form_Availability::check(
				(int) $row['id'],
				is_array( $config ) ? $config : array(),
				Formii_Form_Availability::CONTEXT_ADMIN
			);

			$forms[] = array(
				'id'           => (int) $row['id'],
				'name'         => $row['form_name'],
				'status'       => $row['status'],
				'created_at'   => $row['created_at'],
				'updated_at'   => $row['updated_at'],
				'availability' => array(
					'open'    => $availability['open'],
					'reason'  => $availability['reason'],
					'managed' => $availability['managed'],
				),
			);
		}

		return new WP_REST_Response( $forms, 200 );
	}

	/**
	 * フォーム作成
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return WP_REST_Response
	 */
	public function create_form( $request ) {
		$name        = sanitize_text_field( $request->get_param( 'name' ) );
		$form_config = $request->get_param( 'form_config' );
		$status      = sanitize_text_field( $request->get_param( 'status' ) ?? 'draft' );

		// バリデーション
		if ( empty( $name ) ) {
			return new WP_REST_Response(
				array( 'message' => __( 'Form name is required', 'formii' ) ),
				400
			);
		}

		// 受付期間の終了が開始より前なら保存しない（保存時と同じ正規化をしてから比べる）。
		if ( ! Formii_Sanitizer::is_availability_range_valid( Formii_Sanitizer::sanitize_form_config( $form_config ) ) ) {
			return new WP_REST_Response(
				array(
					'message' => __( 'The end date and time must be on or after the start date and time.', 'formii' ),
					'code'    => 'invalid_availability_range',
				),
				400
			);
		}

		// フォーム設定内のフィールドタイプをプランでチェック
		if ( ! empty( $form_config['fields'] ) ) {
			foreach ( $form_config['fields'] as $field ) {
				$field_type = sanitize_text_field( $field['type'] ?? '' );
				if ( ! Formii_Plan_Limits::is_field_type_allowed( $field_type ) ) {
					return new WP_REST_Response(
						array(
							'message'  => sprintf(
								// translators: %s: フィールドタイプ名
								__( 'Field type "%s" is not available in your current plan. Please upgrade to use this field.', 'formii' ),
								esc_html( $field_type )
							),
							'code'     => 'field_type_not_allowed',
							'salesUrl' => formii_get_sales_url(),
						),
						403
					);
				}
			}
		}

		// form_configのデフォルト値
		// 既定の文言はフォームを見る訪問者向けに保存するため、サイトの言語で作る
		// （管理画面は `_locale=user` で要求するので、要求の言語は利用者の言語になっている）。
		if ( empty( $form_config ) ) {
			$switched    = switch_to_locale( get_locale() );
			$form_config = array(
				'fields'     => array(),
				'settings'   => array(
					'submitButtonText'    => __( 'Submit', 'formii' ),
					'confirmationMessage' => __( 'Please confirm your submission.', 'formii' ),
				),
				'thanksPage' => array(
					'type'        => 'message',
					'message'     => __( 'Thank you for your inquiry.', 'formii' ),
					'redirectUrl' => '',
				),
			);
			if ( $switched ) {
				restore_previous_locale();
			}
		}

		$form = $this->insert_form( $name, $form_config, $status );
		if ( null === $form ) {
			return new WP_REST_Response(
				array( 'message' => __( 'Failed to save form', 'formii' ) ),
				500
			);
		}

		$response = array(
			'id'          => (int) $form['id'],
			'name'        => $form['form_name'],
			'form_config' => json_decode( $form['form_config'], true ),
			'shortcode'   => $form['shortcode'],
			'status'      => $form['status'],
			'created_at'  => $form['created_at'],
			'updated_at'  => $form['updated_at'],
		);

		return new WP_REST_Response( $response, 201 );
	}

	/**
	 * フォームを1件作る（フォーム作成 API と取り込みで共通の手順）。
	 *
	 * 名前は既存と重ならないよう連番を付け、挿入後に id 入りのショートコードへ更新する。
	 * form_config はサニタイズ済みのものを渡すこと。
	 *
	 * @since  1.10.0
	 * @param  string $name        フォーム名.
	 * @param  array  $form_config サニタイズ済みのフォーム設定.
	 * @param  string $status      状態（draft / published）.
	 * @return array|null 作成したフォームの行。失敗したら null.
	 */
	private function insert_form( $name, $form_config, $status ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'formii_forms';

		// 同名フォームが既に存在する場合は連番を付与して一意にする
		// （「新規フォーム」等の既定名や、同じフォームの再取り込みで名前が重複するのを防ぐ）。
		$name = $this->generate_unique_form_name( $name, $table_name );

		// 新しいフォーム（標準・テンプレート・取り込み）の項目にも差し込み名を入れておく。
		$form_config = Formii_Merge_Tags::fill_missing( $form_config );

		// ショートコード生成（挿入後に id で更新する）。
		// shortcode は UNIQUE 制約があるため、確定前の一時値は必ず一意にする
		// （空文字にすると既存の空 shortcode 行と衝突し挿入が失敗するため）。
		$shortcode = 'formii_pending_' . uniqid( '', true );

		// DB保存
		$result = $wpdb->insert(
			$table_name,
			array(
				'form_name'   => $name,
				'form_config' => wp_json_encode( $form_config ),
				'shortcode'   => $shortcode,
				'status'      => $status,
				'created_at'  => current_time( 'mysql' ),
				'updated_at'  => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $result ) {
			return null;
		}

		$form_id = $wpdb->insert_id;

		// ショートコードを更新
		$shortcode = '[formii_form id="' . $form_id . '"]';
		$wpdb->update(
			$table_name,
			array( 'shortcode' => $shortcode ),
			array( 'id' => $form_id ),
			array( '%s' ),
			array( '%d' )
		);

		// 作成したフォームを返す
		$form = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table_name} WHERE id = %d", $form_id ),
			ARRAY_A
		);

		return is_array( $form ) ? $form : null;
	}

	/**
	 * 同名フォームが存在する場合、末尾に連番を付与して一意な名称を返す。
	 *
	 * 例: 「新規フォーム」が既に存在すれば「新規フォーム 2」、それも存在すれば
	 * 「新規フォーム 3」…を返す。ソフト削除済み（deleted_at）は対象外。
	 *
	 * @since  1.4.0
	 * @param  string $name       希望する名称.
	 * @param  string $table_name フォームテーブル名.
	 * @return string 一意な名称.
	 */
	private function generate_unique_form_name( $name, $table_name ) {
		global $wpdb;

		$name_exists = function ( $candidate ) use ( $wpdb, $table_name ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$count = $wpdb->get_var(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT COUNT(*) FROM {$table_name} WHERE form_name = %s AND deleted_at IS NULL",
					$candidate
				)
			);
			return (int) $count > 0;
		};

		if ( ! $name_exists( $name ) ) {
			return $name;
		}

		$suffix = 2;
		while ( $name_exists( $name . ' ' . $suffix ) ) {
			++$suffix;
		}

		return $name . ' ' . $suffix;
	}

	/**
	 * フォーム詳細取得
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return WP_REST_Response
	 */
	public function get_form( $request ) {
		global $wpdb;

		$id         = $request['id'];
		$table_name = $wpdb->prefix . 'formii_forms';

		// フォームの取得（ソフトデリート済みは除外）
		$form = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table_name} WHERE id = %d AND deleted_at IS NULL",
				$id
			),
			ARRAY_A
		);

		if ( ! $form ) {
			return new WP_REST_Response(
				array( 'message' => __( 'Form not found', 'formii' ) ),
				404
			);
		}

		// form_configをデコード
		if ( ! empty( $form['form_config'] ) ) {
			$form['form_config'] = json_decode( $form['form_config'], true );
		}

		// サンクスページ設定を取得
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-thanks-page-settings.php';
		$thanks_page_settings = Formii_Thanks_Page_Settings::get_settings( $id );

		// フォームデータにサンクスページ設定を追加
		$form['thanks_page'] = $thanks_page_settings;

		// レスポンス用のデータ整形
		$response = array(
			'id'          => (int) $form['id'],
			'name'        => $form['form_name'],
			'form_config' => $form['form_config'],
			'shortcode'   => $form['shortcode'],
			'status'      => $form['status'],
			'thanks_page' => $form['thanks_page'],
			'created_at'  => $form['created_at'],
			'updated_at'  => $form['updated_at'],
		);

		return new WP_REST_Response( $response, 200 );
	}

	/**
	 * フォーム更新
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return WP_REST_Response
	 */
	public function update_form( $request ) {
		global $wpdb;

		$id         = (int) $request['id'];
		$table_name = $wpdb->prefix . 'formii_forms';

		// 存在チェック（ソフトデリート済みは編集不可）
		$form = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table_name} WHERE id = %d AND deleted_at IS NULL", $id ),
			ARRAY_A
		);

		if ( ! $form ) {
			return new WP_REST_Response(
				array( 'message' => __( 'Form not found', 'formii' ) ),
				404
			);
		}

		// 更新データを構築
		$update_data   = array(
			'updated_at' => current_time( 'mysql' ),
		);
		$update_format = array( '%s' );

		// フォーム名
		$name = $request->get_param( 'name' );
		if ( null !== $name ) {
			$update_data['form_name'] = sanitize_text_field( $name );
			$update_format[]          = '%s';
		}

		// フォーム設定
		$form_config = $request->get_param( 'form_config' );
		if ( null !== $form_config ) {
			// 受付期間の終了が開始より前なら保存しない（保存時と同じ正規化をしてから比べる）。
			if ( ! Formii_Sanitizer::is_availability_range_valid( Formii_Sanitizer::sanitize_form_config( $form_config ) ) ) {
				return new WP_REST_Response(
					array(
						'message' => __( 'The end date and time must be on or after the start date and time.', 'formii' ),
						'code'    => 'invalid_availability_range',
					),
					400
				);
			}

			// フィールドタイプのプランチェック。
			// 保存済みの欄（同じ ID・同じ型）はプラン外・未登録の型でも拒否しない。
			// Pro 無効化後に file 等が残ったフォームを、残った欄が原因で保存できなく
			// なるのを防ぐ（未登録型は公開フォームの描画・送信検証から除外される）。
			// プランで判定するのは新しく追加された欄・型を変えた欄だけ。
			$existing_fields = array();
			$stored_config   = json_decode( (string) $form['form_config'], true );
			if ( is_array( $stored_config ) && ! empty( $stored_config['fields'] ) && is_array( $stored_config['fields'] ) ) {
				foreach ( $stored_config['fields'] as $stored_field ) {
					if ( is_array( $stored_field ) && isset( $stored_field['id'], $stored_field['type'] )
						&& is_scalar( $stored_field['id'] ) && is_scalar( $stored_field['type'] ) ) {
						$existing_fields[ (string) $stored_field['id'] ] = sanitize_text_field( (string) $stored_field['type'] );
					}
				}
			}
			if ( ! empty( $form_config['fields'] ) ) {
				foreach ( $form_config['fields'] as $field ) {
					$field_type = sanitize_text_field( $field['type'] ?? '' );
					$field_id   = isset( $field['id'] ) && is_scalar( $field['id'] ) ? (string) $field['id'] : '';
					if ( '' !== $field_id && isset( $existing_fields[ $field_id ] ) && $existing_fields[ $field_id ] === $field_type ) {
						continue;
					}
					if ( ! Formii_Plan_Limits::is_field_type_allowed( $field_type ) ) {
						return new WP_REST_Response(
							array(
								'message'  => sprintf(
									// translators: %s: フィールドタイプ名
									__( 'Field type "%s" is not available in your current plan. Please upgrade to use this field.', 'formii' ),
									esc_html( $field_type )
								),
								'code'     => 'field_type_not_allowed',
								'salesUrl' => formii_get_sales_url(),
							),
							403
						);
					}
				}
			}
			$update_data['form_config'] = wp_json_encode( $form_config );
			$update_format[]            = '%s';
		}

		// ステータス
		$status = $request->get_param( 'status' );
		if ( null !== $status ) {
			$update_data['status'] = sanitize_text_field( $status );
			$update_format[]       = '%s';
		}

		// DB更新
		$result = $wpdb->update(
			$table_name,
			$update_data,
			array( 'id' => $id ),
			$update_format,
			array( '%d' )
		);

		if ( false === $result ) {
			return new WP_REST_Response(
				array( 'message' => __( 'Failed to update form', 'formii' ) ),
				500
			);
		}

		// 公開フォームの描画・送信が持つフォーム行のキャッシュを捨てる。
		Formii_Cache::delete_form( $id );

		// サンクスページ設定を保存（もしあれば）
		$thanks_page = $request->get_param( 'thanks_page' );
		if ( null !== $thanks_page ) {
			require_once FORMII_PLUGIN_DIR . 'includes/class-formii-thanks-page-settings.php';
			Formii_Thanks_Page_Settings::save_settings( $id, $thanks_page );
		}

		// 更新したフォームを返す
		$updated_form = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table_name} WHERE id = %d AND deleted_at IS NULL", $id ),
			ARRAY_A
		);

		// サンクスページ設定を取得
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-thanks-page-settings.php';
		$thanks_page_settings = Formii_Thanks_Page_Settings::get_settings( $id );

		$response = array(
			'id'          => (int) $updated_form['id'],
			'name'        => $updated_form['form_name'],
			'form_config' => json_decode( $updated_form['form_config'], true ),
			'shortcode'   => $updated_form['shortcode'],
			'status'      => $updated_form['status'],
			'thanks_page' => $thanks_page_settings,
			'created_at'  => $updated_form['created_at'],
			'updated_at'  => $updated_form['updated_at'],
		);

		return new WP_REST_Response( $response, 200 );
	}

	/**
	 * フォーム削除
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return WP_REST_Response
	 */
	public function delete_form( $request ) {
		global $wpdb;

		$id         = $request['id'];
		$table_name = $wpdb->prefix . 'formii_forms';

		// フォームの存在確認（ソフトデリート済みは対象外）
		$form = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id FROM {$table_name} WHERE id = %d AND deleted_at IS NULL",
				$id
			)
		);

		if ( ! $form ) {
			return new WP_REST_Response(
				array( 'message' => __( 'Form not found', 'formii' ) ),
				404
			);
		}

		// ソフトデリート（レコードは残し deleted_at に現在時刻をセット）
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$result = $wpdb->update(
			$table_name,
			array( 'deleted_at' => current_time( 'mysql' ) ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);

		if ( false === $result ) {
			return new WP_REST_Response(
				array( 'message' => __( 'Deletion failed', 'formii' ) ),
				500
			);
		}

		// 削除したフォームを公開ページで出さない・受け付けないよう、キャッシュを捨てる。
		Formii_Cache::delete_form( $id );

		/**
		 * フォームのソフトデリート完了後に発火。
		 *
		 * Pro や将来のアドオンが、当該フォームに紐づく問い合わせ・メモ・
		 * 添付ファイル等の後処理を行えるよう契約として用意する。無料コアでは
		 * 既定で何もしない。
		 *
		 * @param int $id 削除されたフォームID.
		 */
		do_action( 'formii_after_soft_delete_form', $id );

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * 問い合わせ一覧取得
	 *
	 * 検索、フィルター、ページネーション対応。
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return WP_REST_Response
	 */
	public function get_inquiries( $request ) {
		global $wpdb;

		// ページネーションパラメータ取得.
		$page     = $request->get_param( 'page' ) ? absint( $request->get_param( 'page' ) ) : 1;
		$per_page = $request->get_param( 'per_page' ) ? absint( $request->get_param( 'per_page' ) ) : 20;

		// 最大100件に制限.
		$per_page = min( $per_page, 100 );

		// 検索・フィルターパラメータ取得.
		$search    = $request->get_param( 'search' );
		$status    = $request->get_param( 'status' );
		$form_id   = $request->get_param( 'form_id' );
		$date_from = $request->get_param( 'date_from' );
		$date_to   = $request->get_param( 'date_to' );

		// テーブル名.
		$inquiries_table = $wpdb->prefix . 'formii_inquiries';
		$forms_table     = $wpdb->prefix . 'formii_forms';

		// WHERE句の構築.
		$where_clauses = array();
		$params        = array();

		// 検索クエリ.
		if ( ! empty( $search ) ) {
			$search        = trim( $search );
			$escaped_query = '%' . $wpdb->esc_like( $search ) . '%';

			$where_clauses[] = '(i.sender_name LIKE %s OR i.sender_email LIKE %s)';
			$params[]        = $escaped_query;
			$params[]        = $escaped_query;
		}

		// 未読/既読フィルター（unread 以外はすべて既読とみなす）.
		if ( Formii_Status_Manager::UNREAD === $status ) {
			$where_clauses[] = 'i.status = %s';
			$params[]        = Formii_Status_Manager::UNREAD;
		} elseif ( Formii_Status_Manager::READ === $status ) {
			$where_clauses[] = 'i.status <> %s';
			$params[]        = Formii_Status_Manager::UNREAD;
		}

		// フォームIDフィルター.
		if ( ! empty( $form_id ) ) {
			$where_clauses[] = 'i.form_id = %d';
			$params[]        = absint( $form_id );
		}

		// 日付範囲フィルター（開始日）.
		if ( ! empty( $date_from ) ) {
			$d = DateTime::createFromFormat( 'Y-m-d', $date_from );
			if ( $d && $d->format( 'Y-m-d' ) === $date_from ) {
				// 索引 idx_created_at を使えるよう列は裸で比較し、境界は PHP 側で組み立てる.
				$where_clauses[] = 'i.created_at >= %s';
				$params[]        = $date_from . ' 00:00:00';
			}
		}

		// 日付範囲フィルター（終了日）.
		if ( ! empty( $date_to ) ) {
			$d = DateTime::createFromFormat( 'Y-m-d', $date_to );
			if ( $d && $d->format( 'Y-m-d' ) === $date_to ) {
				// 終了日の当日分を含めるため、翌日 00:00:00 未満の半開区間で比較する.
				$where_clauses[] = 'i.created_at < %s';
				$params[]        = ( new DateTimeImmutable( $date_to . ' 00:00:00' ) )->modify( '+1 day' )->format( 'Y-m-d H:i:s' );
			}
		}

		/**
		 * 一覧の絞り込み条件を拡張する（Formii Pro が対応ステータス・スターの条件を足す）。
		 * 件数クエリと本体クエリの両方に効く。
		 *
		 * @since 1.0.0
		 * @param array           $where   array( 'clauses' => SQL 断片の配列, 'params' => プレースホルダの値 ).
		 * @param WP_REST_Request $request リクエスト.
		 */
		$extended = apply_filters(
			'formii_inquiries_query_where',
			array(
				'clauses' => $where_clauses,
				'params'  => $params,
			),
			$request
		);
		if ( $this->is_valid_where_extension( $extended ) ) {
			$where_clauses = array_values( $extended['clauses'] );
			$params        = array_values( $extended['params'] );
		}

		// WHERE句の組み立て.
		$where_sql = '';
		if ( ! empty( $where_clauses ) ) {
			$where_sql = 'WHERE ' . implode( ' AND ', $where_clauses );
		}

		// 総件数を取得.
		$count_query = "SELECT COUNT(*) FROM {$inquiries_table} i {$where_sql}";
		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- クエリは動的に構築されるが、すべてのパラメータは $wpdb->prepare() で処理される.
			$count_sql = $wpdb->prepare( $count_query, ...$params );
		} else {
			$count_sql = $count_query;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $count_sql は $wpdb->prepare() 済み、またはパラメータなし時は内部定数テーブル名のみの静的クエリ。ユーザー入力を含まない。
		$total_items = (int) $wpdb->get_var( $count_sql );

		// ページネーションオブジェクトを作成.
		$pagination = new Formii_Pagination( $total_items, $page, $per_page );

		// OFFSET と LIMIT を計算.
		$offset = $pagination->get_offset();
		$limit  = $pagination->get_limit();

		// データ取得クエリ（差し込み口が自分の列を読めるよう i.* を取る）.
		$data_query = "SELECT
			i.*,
			f.form_name,
			(f.deleted_at IS NOT NULL) AS form_deleted
		FROM {$inquiries_table} i
		LEFT JOIN {$forms_table} f ON i.form_id = f.id
		{$where_sql}
		ORDER BY i.created_at DESC, i.id DESC
		LIMIT %d OFFSET %d";

		// パラメータにLIMITとOFFSETを追加.
		$data_params   = $params;
		$data_params[] = $limit;
		$data_params[] = $offset;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $data_query のテーブル名は内部定数（$wpdb->prefix 由来）、値は全て下記 $wpdb->prepare() でプレースホルダ処理。
		$data_sql = $wpdb->prepare( $data_query, ...$data_params );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $data_sql は上記 $wpdb->prepare() で処理済み。ユーザー入力を含まない。
		$results = $wpdb->get_results( $data_sql, ARRAY_A );

		// フロントエンド用にフィールド名を変換.
		$inquiries = array();
		foreach ( $results as $row ) {
			$item = array(
				'id'           => (int) $row['id'],
				'form_id'      => (int) $row['form_id'],
				'form_name'    => $row['form_name'],
				'form_deleted' => (bool) $row['form_deleted'],
				'name'         => $row['sender_name'],
				'email'        => $row['sender_email'],
				'status'       => Formii_Status_Manager::normalize( $row['status'] ),
				'created_at'   => $row['created_at'],
			);

			/**
			 * 一覧の1行を拡張する（Formii Pro が対応ステータス・スターを足す）。
			 *
			 * @since 1.0.0
			 * @param array           $item    返す行.
			 * @param array           $row     DB の行（i.* と form_name・form_deleted）.
			 * @param WP_REST_Request $request リクエスト.
			 */
			$filtered    = apply_filters( 'formii_rest_inquiry_list_item', $item, $row, $request );
			$inquiries[] = is_array( $filtered ) ? $filtered : $item;
		}

		// レスポンスにページネーション情報を含める.
		$response = new WP_REST_Response( $inquiries, 200 );

		// ページネーションヘッダーを追加.
		$response->header( 'X-WP-Total', $total_items );
		$response->header( 'X-WP-TotalPages', $pagination->get_total_pages() );

		return $response;
	}

	/**
	 * 一覧の WHERE 拡張（formii_inquiries_query_where の戻り値）が使える形かを判定する。
	 *
	 * 句は空でない文字列、値はスカラー、プレースホルダ（%s・%d・%f）の数と値の数が一致することを求める。
	 * 一致しなければ拡張を捨て、無料コアの条件だけで検索する（SQL の組み立て崩れを防ぐ）。
	 *
	 * @since  1.6.0
	 * @access private
	 * @param  mixed $where 拡張後の値.
	 * @return bool
	 */
	private function is_valid_where_extension( $where ) {
		if ( ! is_array( $where ) || ! isset( $where['clauses'], $where['params'] ) || ! is_array( $where['clauses'] ) || ! is_array( $where['params'] ) ) {
			return false;
		}
		foreach ( $where['clauses'] as $clause ) {
			if ( ! is_string( $clause ) || '' === trim( $clause ) ) {
				return false;
			}
		}
		foreach ( $where['params'] as $value ) {
			if ( ! is_scalar( $value ) ) {
				return false;
			}
		}
		$placeholders = preg_match_all( '/%[sdf]/', str_replace( '%%', '', implode( ' ', $where['clauses'] ) ) );
		return count( $where['params'] ) === $placeholders;
	}

	/**
	 * 問い合わせ詳細取得
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return WP_REST_Response
	 */
	public function get_inquiry( $request ) {
		global $wpdb;

		$id  = (int) $request['id'];
		$row = $this->fetch_inquiry_row( $id );

		if ( ! $row ) {
			return new WP_REST_Response(
				array( 'message' => __( 'Inquiry not found', 'formii' ) ),
				404
			);
		}

		// 未読の場合は既読に自動変更（全プラン共通・plan gate バイパス）
		if ( 'unread' === $row['status'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$wpdb->prefix . 'formii_inquiries',
				array( 'status' => 'read' ),
				array( 'id' => $id ),
				array( '%s' ),
				array( '%d' )
			);
			$row['status'] = 'read';
		}

		return new WP_REST_Response( $this->prepare_inquiry_for_response( $row, $request ), 200 );
	}

	/**
	 * 問い合わせ1件を、フォーム名・フォーム削除済みかと一緒に取る。
	 *
	 * @since  1.6.0
	 * @access private
	 * @param  int $id 問い合わせ ID.
	 * @return array|null DB の行（i.* と form_name・form_deleted）。無ければ null.
	 */
	private function fetch_inquiry_row( $id ) {
		global $wpdb;

		$inquiries_table = $wpdb->prefix . 'formii_inquiries';
		$forms_table     = $wpdb->prefix . 'formii_forms';

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					i.*,
					f.form_name,
					(f.deleted_at IS NOT NULL) AS form_deleted
				FROM {$inquiries_table} i
				LEFT JOIN {$forms_table} f ON i.form_id = f.id
				WHERE i.id = %d",
				$id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * 詳細・更新後の応答を組み立てる（どちらもここを通す）。
	 *
	 * @since 1.0.0
	 * @param array           $row     fetch_inquiry_row() の戻り値.
	 * @param WP_REST_Request $request リクエスト.
	 * @return array
	 */
	public function prepare_inquiry_for_response( array $row, $request ) {
		$id = (int) $row['id'];

		$response = array(
			'id'           => $id,
			'form_id'      => (int) $row['form_id'],
			'form_name'    => $row['form_name'],
			'form_deleted' => (bool) $row['form_deleted'],
			'sender_name'  => $row['sender_name'],
			'email'        => $row['sender_email'],
			'ip_address'   => $row['ip_address'],
			'user_agent'   => $row['user_agent'],
			'status'       => Formii_Status_Manager::normalize( $row['status'] ),
			'created_at'   => $row['created_at'],
			'data'         => json_decode( (string) $row['inquiry_data'], true ),
			/**
			 * 添付ファイル一覧。ファイル添付は有料機能のため、Formii Pro が
			 * 添付テーブルから取得・整形して返す（無料コアは空配列）。
			 *
			 * @since 1.3.0
			 * @param array $attachments 添付ファイル配列.
			 * @param int   $id          問い合わせ ID.
			 */
			'attachments'  => apply_filters( 'formii_inquiry_attachments', array(), $id ),
		);

		/**
		 * 詳細・更新後の応答を拡張する（Formii Pro が対応ステータス・スターを足す）。
		 *
		 * @since 1.0.0
		 * @param array           $response 応答.
		 * @param array           $row      DB の行（i.* と form_name・form_deleted）.
		 * @param WP_REST_Request $request  リクエスト.
		 */
		$filtered = apply_filters( 'formii_rest_inquiry_response', $response, $row, $request );

		return is_array( $filtered ) ? $filtered : $response;
	}

	/**
	 * 問い合わせ更新
	 *
	 * 未読/既読を更新します（対応ステータス・スターは Formii Pro の別ルート）。
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return WP_REST_Response
	 */
	public function update_inquiry( $request ) {
		global $wpdb;

		$id              = (int) $request['id'];
		$inquiries_table = $wpdb->prefix . 'formii_inquiries';

		// 問い合わせの存在確認.
		$inquiry = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id FROM {$inquiries_table} WHERE id = %d",
				$id
			)
		);

		if ( ! $inquiry ) {
			return new WP_REST_Response(
				array( 'message' => __( 'Inquiry not found', 'formii' ) ),
				404
			);
		}

		// 無料版が更新するのは未読/既読だけ.
		$status = $request->get_param( 'status' );
		if ( null === $status ) {
			return new WP_REST_Response(
				array( 'message' => __( 'No data to update', 'formii' ) ),
				400
			);
		}
		if ( ! Formii_Status_Manager::is_valid( $status ) ) {
			return new WP_REST_Response(
				array( 'message' => __( 'Invalid status', 'formii' ) ),
				400
			);
		}

		// DB更新.
		$result = $wpdb->update(
			$inquiries_table,
			array( 'status' => $status ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);

		if ( false === $result ) {
			return new WP_REST_Response(
				array( 'message' => __( 'Update failed', 'formii' ) ),
				500
			);
		}

		// 更新後のデータを詳細と同じ形で返す.
		$updated = $this->fetch_inquiry_row( $id );

		return new WP_REST_Response( $this->prepare_inquiry_for_response( $updated, $request ), 200 );
	}

	/**
	 * 問い合わせ削除
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return WP_REST_Response
	 */
	public function delete_inquiry( $request ) {
		global $wpdb;

		$id         = $request['id'];
		$table_name = $wpdb->prefix . 'formii_inquiries';

		// 問い合わせの存在確認
		$inquiry = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id FROM {$table_name} WHERE id = %d",
				$id
			)
		);

		if ( ! $inquiry ) {
			return new WP_REST_Response(
				array( 'message' => __( 'Inquiry not found', 'formii' ) ),
				404
			);
		}

		// 関連データ（添付ファイル行・実ファイル・メモ）ごと削除する.
		// formii_before_delete_inquiry は Formii_Inquiry_Deleter が発火する.
		$result = Formii_Inquiry_Deleter::delete( array( (int) $id ) );

		if ( ! $result['success'] ) {
			return new WP_REST_Response(
				array( 'message' => __( 'Deletion failed', 'formii' ) ),
				500
			);
		}

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * 設定取得
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return WP_REST_Response
	 */
	public function get_settings( $request ) {
		$settings = get_option( 'formii_settings', array() );

		// モックデータ（開発用：設定が空の場合はデフォルト値を返す）
		if ( empty( $settings ) ) {
			$settings = array(
				'sender_email'         => get_option( 'admin_email' ),
				'sender_name'          => get_option( 'blogname' ),
				'admin_email'          => get_option( 'admin_email' ),
				'enable_notifications' => true,
				'recaptcha_site_key'   => '',
				'recaptcha_secret_key' => '',
			);
		}

		return new WP_REST_Response( $settings, 200 );
	}

	/**
	 * 設定更新
	 *
	 * @since  1.0.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return WP_REST_Response
	 */
	public function update_settings( $request ) {
		$params = $request->get_json_params();

		if ( empty( $params ) ) {
			return new WP_REST_Response(
				array( 'message' => __( 'Settings data is empty', 'formii' ) ),
				400
			);
		}

		// 無料コアの基本設定のみをホワイトリスト・サニタイズする。
		$allowed_keys = array(
			'sender_email'                => 'sanitize_email',
			'sender_name'                 => 'sanitize_text_field',
			'admin_email'                 => 'sanitize_email',
			'enable_notifications'        => 'rest_sanitize_boolean',
			'email_show_branding'         => 'rest_sanitize_boolean',
			'store_sender_technical_info' => 'rest_sanitize_boolean',
		);

		// 不正な形式のメールアドレスは sanitize_email で空文字になり、黙って空欄で保存されてしまうため、
		// サニタイズ前に形式を検証して 400 で拒否する（空欄の指定は許可する）。
		foreach ( array( 'sender_email', 'admin_email' ) as $email_key ) {
			if ( ! isset( $params[ $email_key ] ) ) {
				continue;
			}
			$raw_email = trim( (string) $params[ $email_key ] );
			if ( '' !== $raw_email && ! is_email( $raw_email ) ) {
				return new WP_REST_Response(
					array(
						'message' => __( 'Please enter a valid email address', 'formii' ),
						'field'   => $email_key,
					),
					400
				);
			}
		}

		$sanitized = array();
		foreach ( $allowed_keys as $key => $sanitize_func ) {
			if ( isset( $params[ $key ] ) ) {
				$sanitized[ $key ] = call_user_func( $sanitize_func, $params[ $key ] );
			}
		}

		/**
		 * 追加設定のサニタイズを拡張へ委譲する。
		 * Formii Pro が spam_protection / recaptcha 等の有料設定をサニタイズして
		 * $sanitized へ追加する。無料コアはこれらの設定コードを持たない。
		 *
		 * @since 1.3.0
		 * @param array $sanitized サニタイズ済みの保存対象.
		 * @param array $params    受信した生パラメータ.
		 */
		$sanitized = apply_filters( 'formii_sanitize_settings', $sanitized, $params );

		if ( empty( $sanitized ) ) {
			return new WP_REST_Response(
				array( 'message' => __( 'No valid settings provided', 'formii' ) ),
				400
			);
		}

		// 既存の設定とマージして保存（未指定キーは既存値を維持）
		$existing = get_option( 'formii_settings', array() );
		$merged   = array_merge( $existing, $sanitized );

		// 設定を保存
		$updated = update_option( 'formii_settings', $merged );

		if ( $updated || get_option( 'formii_settings' ) === $merged ) {
			return new WP_REST_Response(
				array(
					'message'  => __( 'Settings saved', 'formii' ),
					'settings' => $merged,
				),
				200
			);
		}

		return new WP_REST_Response(
			array( 'message' => __( 'Failed to save settings', 'formii' ) ),
			500
		);
	}

	// ========================================
	// パラメータ定義（プレースホルダー）
	// ========================================

	/**
	 * フォーム一覧クエリパラメータ
	 *
	 * @since  1.0.0
	 * @access private
	 * @return array
	 */
	private function get_forms_query_params() {
		return array(
			'page'     => array(
				'default'           => 1,
				'sanitize_callback' => 'absint',
			),
			'per_page' => array(
				'default'           => 20,
				'sanitize_callback' => 'absint',
			),
			'orderby'  => array(
				'default'           => 'created_at',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'order'    => array(
				'default'           => 'desc',
				'sanitize_callback' => 'sanitize_text_field',
			),
		);
	}

	/**
	 * フォーム作成パラメータ
	 *
	 * @since  1.0.0
	 * @access private
	 * @return array
	 */
	private function get_form_create_params() {
		return array(
			'name'        => array(
				'required'          => true,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'form_config' => array(
				'required'          => false,
				'type'              => 'object',
				'default'           => array(),
				'sanitize_callback' => array( 'Formii_Sanitizer', 'sanitize_form_config' ),
			),
			'status'      => array(
				'required'          => false,
				'type'              => 'string',
				'default'           => 'draft',
				'sanitize_callback' => 'sanitize_text_field',
			),
		);
	}

	/**
	 * フォーム更新パラメータ
	 *
	 * @since  1.0.0
	 * @access private
	 * @return array
	 */
	private function get_form_update_params() {
		return array(
			'name'        => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'form_config' => array(
				'type'              => 'object',
				'sanitize_callback' => array( 'Formii_Sanitizer', 'sanitize_form_config' ),
			),
			'status'      => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
		);
	}

	/**
	 * 問い合わせ一覧クエリパラメータ
	 *
	 * 検索、フィルター、ページネーションパラメータを定義。
	 *
	 * @since  1.0.0
	 * @access private
	 * @return array
	 */
	private function get_inquiries_query_params() {
		$params = array(
			'page'      => array(
				'default'           => 1,
				'sanitize_callback' => 'absint',
				'description'       => __( 'Page number', 'formii' ),
			),
			'per_page'  => array(
				'default'           => 20,
				'sanitize_callback' => 'absint',
				'description'       => __( 'Items per page (max 100)', 'formii' ),
			),
			'search'    => array(
				'sanitize_callback' => 'sanitize_text_field',
				'description'       => __( 'Search query (sender name, email address)', 'formii' ),
			),
			'status'    => array(
				'sanitize_callback' => 'sanitize_text_field',
				'description'       => __( 'Read status filter (unread or read)', 'formii' ),
				'enum'              => Formii_Status_Manager::STATUSES,
			),
			'form_id'   => array(
				'sanitize_callback' => 'absint',
				'description'       => __( 'Form ID filter', 'formii' ),
			),
			'date_from' => array(
				'sanitize_callback' => 'sanitize_text_field',
				'description'       => __( 'Start date (YYYY-MM-DD format)', 'formii' ),
			),
			'date_to'   => array(
				'sanitize_callback' => 'sanitize_text_field',
				'description'       => __( 'End date (YYYY-MM-DD format)', 'formii' ),
			),
		);

		/**
		 * 一覧 API の引数定義を拡張する（Formii Pro が work_status・starred を足す）。
		 *
		 * @since 1.0.0
		 * @param array $params 引数定義.
		 */
		$filtered = apply_filters( 'formii_inquiries_query_params', $params );

		return is_array( $filtered ) ? $filtered : $params;
	}

	// ========================================
	// Tutorial API（T019）
	// ========================================

	/**
	 * チュートリアル用 REST ルートを登録
	 *
	 * @since  1.2.0
	 * @access private
	 */
	private function register_tutorial_routes() {
		require_once FORMII_PLUGIN_DIR . 'includes/class-formii-tutorial.php';

		// GET /formii/v1/tutorial/status
		register_rest_route(
			$this->namespace,
			'/tutorial/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_tutorial_status' ),
				'permission_callback' => array( $this, 'check_inquiry_handle_permission' ),
			)
		);

		// POST /formii/v1/tutorial/dismiss
		register_rest_route(
			$this->namespace,
			'/tutorial/dismiss',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'dismiss_tutorial' ),
				'permission_callback' => array( $this, 'check_inquiry_handle_permission' ),
			)
		);

		// POST /formii/v1/tutorial/reset
		register_rest_route(
			$this->namespace,
			'/tutorial/reset',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'reset_tutorial' ),
				'permission_callback' => array( $this, 'check_inquiry_handle_permission' ),
			)
		);
	}

	/**
	 * 取り込み API のルートを登録
	 *
	 * どれもフォームビルダーと同じ権限（manage_options と REST の nonce）で確かめる。
	 *
	 * @since  1.10.0
	 * @access private
	 */
	private function register_import_routes() {
		$target_args = array(
			'plugin'   => array(
				'required' => true,
				'type'     => 'string',
				'enum'     => array_keys( Formii_Importer::get_importers() ),
			),
			'post_ids' => array(
				'required' => true,
				'type'     => 'array',
				'items'    => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'minItems' => 1,
				'maxItems' => 100,
			),
		);

		// GET /formii/v1/import/sources - 取り込み元ごとのフォーム一覧
		register_rest_route(
			$this->namespace,
			'/import/sources',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_import_sources' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
			)
		);

		// POST /formii/v1/import/preview - 選んだフォームの変換結果（保存しない）
		register_rest_route(
			$this->namespace,
			'/import/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview_import' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
				'args'                => $target_args,
			)
		);

		// POST /formii/v1/import - 取り込みの実行（下書きのフォームを作る）
		register_rest_route(
			$this->namespace,
			'/import',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'run_import' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
				'args'                => $target_args,
			)
		);
	}

	/**
	 * 取り込み元ごとのフォーム一覧を返す
	 *
	 * 取り込み元のプラグインが無効でも、残っている投稿を一覧に出す。
	 * 同じ取り込み元・投稿IDから作った Formii のフォームがあれば imported に並べる。
	 *
	 * @since  1.10.0
	 * @return WP_REST_Response
	 */
	public function get_import_sources() {
		$imported_by_plugin = $this->find_imported_forms();

		$sources = array();
		foreach ( Formii_Importer::get_importers() as $slug => $importer ) {
			$imported = isset( $imported_by_plugin[ $slug ] ) ? $imported_by_plugin[ $slug ] : array();
			$forms    = array();
			foreach ( $importer->get_source_posts() as $post ) {
				$title   = trim( wp_strip_all_tags( $post->post_title ) );
				$forms[] = array(
					'postId'   => (int) $post->ID,
					'title'    => $title,
					'status'   => $post->post_status,
					'imported' => isset( $imported[ $post->ID ] ) ? $imported[ $post->ID ] : array(),
				);
			}
			$sources[] = array(
				'plugin'  => $slug,
				'label'   => $importer->get_label(),
				'active'  => $importer->is_plugin_active(),
				'version' => $importer->get_plugin_version(),
				'forms'   => $forms,
			);
		}

		return new WP_REST_Response( array( 'sources' => $sources ), 200 );
	}

	/**
	 * 選んだフォームの変換結果を返す（保存しない）
	 *
	 * @since  1.10.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return WP_REST_Response|WP_Error
	 */
	public function preview_import( $request ) {
		$targets = $this->resolve_import_targets( $request );
		if ( is_wp_error( $targets ) ) {
			return $targets;
		}

		$items = array();
		foreach ( $targets['posts'] as $post ) {
			$converted = $this->convert_import_post( $targets['importer'], $post );
			$items[]   = array(
				'postId'      => (int) $post->ID,
				'name'        => $this->import_form_name( $converted['name'] ),
				'form_config' => Formii_Sanitizer::sanitize_form_config( $converted['form_config'] ),
				'notices'     => $converted['notices'],
			);
		}

		return new WP_REST_Response( array( 'items' => $items ), 200 );
	}

	/**
	 * 選んだフォームを Formii の下書きとして作る
	 *
	 * 取り込み元のデータは読むだけで書き換えない。同じフォームをもう一度取り込んだときは、
	 * 上書きせず新しいフォームとして作る（名前には連番が付く）。
	 * 途中の1件の保存に失敗しても残りは続け、失敗した分は error を付けて返す
	 * （作れた分を巻き戻さずに全体を失敗にすると、再実行で作れた分が重複するため）。
	 *
	 * @since  1.10.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return WP_REST_Response|WP_Error
	 */
	public function run_import( $request ) {
		$targets = $this->resolve_import_targets( $request );
		if ( is_wp_error( $targets ) ) {
			return $targets;
		}

		$items = array();
		foreach ( $targets['posts'] as $post ) {
			$converted = $this->convert_import_post( $targets['importer'], $post );
			$form      = $this->insert_form(
				$this->import_form_name( $converted['name'] ),
				Formii_Sanitizer::sanitize_form_config( $converted['form_config'] ),
				'draft'
			);
			if ( null === $form ) {
				$items[] = array(
					'postId' => (int) $post->ID,
					'name'   => $this->import_form_name( $converted['name'] ),
					'error'  => __( 'Failed to save form', 'formii' ),
				);
				continue;
			}

			$items[] = array(
				'postId'    => (int) $post->ID,
				'formId'    => (int) $form['id'],
				'name'      => $form['form_name'],
				'shortcode' => $form['shortcode'],
				'editUrl'   => admin_url( 'admin.php?page=formii-form-builder&action=edit&form_id=' . (int) $form['id'] ),
				'notices'   => $converted['notices'],
			);
		}

		return new WP_REST_Response( array( 'items' => $items ), 201 );
	}

	/**
	 * 取り込み元のフォームを変換する
	 *
	 * 保存する設定（検証メッセージなど）はフォームを見る訪問者向けなので、サイトの言語で作る。
	 * 確認画面と結果画面に出す注意書きは管理画面を使う人向けなので、利用者の言語で作る。
	 * 変換は保存を伴わないため、利用者の言語がサイトの言語と違うときだけ、
	 * 利用者の言語でもう一度変換して注意書きを差し替える。
	 * 注意書きの件数と code は言語によらず同じになる前提で、2回目の変換は注意書きだけを使う。
	 * 切り替え先の言語パックが入っていないと switch_to_locale() は切り替えないため、
	 * その言語の訳は出ず、そのときの要求の言語のまま作る。
	 *
	 * @since  1.10.0
	 * @param  Formii_Importer $importer 取り込み元.
	 * @param  WP_Post         $post     取り込み元のフォームの投稿.
	 * @return array{name: string, form_config: array, notices: array}
	 */
	private function convert_import_post( Formii_Importer $importer, WP_Post $post ) {
		$switched  = switch_to_locale( get_locale() );
		$converted = $importer->convert( $post );
		if ( $switched ) {
			restore_previous_locale();
		}

		if ( get_user_locale() !== get_locale() ) {
			$switched             = switch_to_user_locale( get_current_user_id() );
			$converted['notices'] = $importer->convert( $post )['notices'];
			if ( $switched ) {
				restore_previous_locale();
			}
		}

		return $converted;
	}

	/**
	 * リクエストの取り込み元と投稿IDを確かめ、取り込むフォームの投稿を返す
	 *
	 * 投稿タイプが取り込み元と違う ID が1つでもあれば、何もせずに拒否する。
	 *
	 * @since  1.10.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return array{importer: Formii_Importer, posts: WP_Post[]}|WP_Error
	 */
	private function resolve_import_targets( $request ) {
		$importer = Formii_Importer::get_importer( (string) $request->get_param( 'plugin' ) );
		if ( null === $importer ) {
			return new WP_Error( 'unknown_import_plugin', __( 'Unknown import source.', 'formii' ), array( 'status' => 400 ) );
		}

		$posts = array();
		foreach ( array_unique( array_map( 'absint', (array) $request->get_param( 'post_ids' ) ) ) as $post_id ) {
			$post = $importer->get_source_post( $post_id );
			if ( null === $post ) {
				return new WP_Error( 'invalid_import_source', __( 'The selected form was not found in the source plugin.', 'formii' ), array( 'status' => 400 ) );
			}
			$posts[] = $post;
		}

		return array(
			'importer' => $importer,
			'posts'    => $posts,
		);
	}

	/**
	 * 取り込むフォームの名前（タグを除き、form_name 列の 255 文字に連番の分を残して収める）
	 *
	 * @since  1.10.0
	 * @param  string $name 変換結果のフォーム名.
	 * @return string
	 */
	private function import_form_name( $name ) {
		return mb_substr( sanitize_text_field( $name ), 0, 240 );
	}

	/**
	 * 取り込み元から作った Formii のフォームを、取り込み元・元の投稿IDごとに返す（削除済みを除く）
	 *
	 * @since  1.10.0
	 * @return array<string, array<int, array<int, array{id: int, name: string}>>>
	 */
	private function find_imported_forms() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'formii_forms';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 一覧を開いたときだけ読む独自テーブル.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- テーブル名は接頭辞から組み立てた固定値.
				"SELECT id, form_name, form_config FROM {$table_name} WHERE deleted_at IS NULL AND form_config LIKE %s ORDER BY id ASC",
				'%' . $wpdb->esc_like( '"importSource"' ) . '%'
			),
			ARRAY_A
		);

		$result = array();
		foreach ( (array) $rows as $row ) {
			$config = json_decode( (string) $row['form_config'], true );
			if ( ! isset( $config['importSource']['plugin'], $config['importSource']['postId'] ) ) {
				continue;
			}
			$result[ (string) $config['importSource']['plugin'] ][ (int) $config['importSource']['postId'] ][] = array(
				'id'   => (int) $row['id'],
				'name' => (string) $row['form_name'],
			);
		}
		return $result;
	}

	/**
	 * チュートリアル状態を取得
	 *
	 * @since  1.2.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_tutorial_status( WP_REST_Request $request ) {
		$page = sanitize_key( $request->get_param( 'page' ) );
		if ( false === Formii_Tutorial::get_meta_key( $page ) ) {
			return new WP_Error(
				'invalid_page',
				__( 'Invalid page parameter.', 'formii' ),
				array( 'status' => 400 )
			);
		}
		return new WP_REST_Response(
			array( 'dismissed' => Formii_Tutorial::is_dismissed( $page ) ),
			200
		);
	}

	/**
	 * チュートリアルを非表示（完了）にする
	 *
	 * @since  1.2.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return WP_REST_Response|WP_Error
	 */
	public function dismiss_tutorial( WP_REST_Request $request ) {
		$page = sanitize_key( $request->get_param( 'page' ) );
		if ( false === Formii_Tutorial::get_meta_key( $page ) ) {
			return new WP_Error(
				'invalid_page',
				__( 'Invalid page parameter.', 'formii' ),
				array( 'status' => 400 )
			);
		}
		Formii_Tutorial::dismiss( $page );
		return new WP_REST_Response(
			array( 'dismissed' => true ),
			200
		);
	}

	/**
	 * チュートリアルをリセット（再表示）する
	 *
	 * @since  1.2.0
	 * @param  WP_REST_Request $request リクエストオブジェクト.
	 * @return WP_REST_Response|WP_Error
	 */
	public function reset_tutorial( WP_REST_Request $request ) {
		$page = sanitize_key( $request->get_param( 'page' ) );
		if ( false === Formii_Tutorial::get_meta_key( $page ) ) {
			return new WP_Error(
				'invalid_page',
				__( 'Invalid page parameter.', 'formii' ),
				array( 'status' => 400 )
			);
		}
		Formii_Tutorial::reset( $page );
		return new WP_REST_Response(
			array( 'dismissed' => false ),
			200
		);
	}
}
