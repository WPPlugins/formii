<?php
/**
 * Form Handlerクラス
 *
 * フロントエンドからのフォーム送信を処理します。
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
 * Form Handlerクラス
 *
 * @since 1.0.0
 */
class Formii_Form_Handler {

	/**
	 * 重複送信を判定する秒数。
	 *
	 * @var int
	 */
	const DUPLICATE_WINDOW_SECONDS = 10;

	/**
	 * メール欄のないフォームの重複判定に使う transient のキーを返す。
	 * IP と User-Agent をそのまま残さないよう、wp_hash() でハッシュ化する。
	 *
	 * @param int    $form_id      フォーム ID.
	 * @param string $inquiry_json 送信内容の JSON.
	 * @param string $client_ip    送信元 IP アドレス.
	 * @param string $user_agent   User-Agent.
	 * @return string transient のキー.
	 */
	public static function duplicate_guard_key( $form_id, $inquiry_json, $client_ip, $user_agent ) {
		return 'formii_dup_' . substr( wp_hash( (int) $form_id . '|' . $inquiry_json . '|' . $client_ip . '|' . $user_agent ), 0, 32 );
	}

	/**
	 * 送信者の IP アドレスと User-Agent を保存するかを返す（既定は保存しない）。
	 *
	 * @return bool 保存する場合は true.
	 */
	public static function should_store_technical_info() {
		$settings = get_option( 'formii_settings', array() );
		return is_array( $settings ) && ! empty( $settings['store_sender_technical_info'] ) && false !== rest_sanitize_boolean( $settings['store_sender_technical_info'] );
	}

	/**
	 * 処理済みリクエストを追跡するための配列
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    array
	 */
	private static $processed_requests = array();

	/**
	 * コンストラクタ
	 *
	 * @since 1.0.0
	 */
	public function __construct( $register_hooks = true ) {
		// フック登録は通常のインスタンス化時のみ行う。
		// ヘッドレスアドオン等が送信パイプラインだけを再利用する目的で生成する場合は
		// $register_hooks = false とし、AJAX/POST ハンドラの二重登録を避ける。
		if ( $register_hooks ) {
			// AJAX送信用のアクション（ログイン済みとログインなしで別メソッド）
			add_action( 'wp_ajax_formii_submit_form', array( $this, 'handle_ajax_submission_logged_in' ) );
			add_action( 'wp_ajax_nopriv_formii_submit_form', array( $this, 'handle_ajax_submission_guest' ) );

			// 通常のPOST送信用
			add_action( 'template_redirect', array( $this, 'handle_post_submission' ) );
		}
	}

	/**
	 * AJAX送信を処理（ログイン済みユーザー用）
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_submission_logged_in() {
		$this->handle_ajax_submission();
	}

	/**
	 * AJAX送信を処理（ゲストユーザー用）
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_submission_guest() {
		$this->handle_ajax_submission();
	}

	/**
	 * AJAX送信を処理
	 *
	 * @since 1.0.0
	 * @access private
	 */
	private function handle_ajax_submission() {
		// 静的変数で処理フラグを管理
		static $is_processing = false;

		if ( $is_processing ) {
			// 既に処理中の場合は何もしない
			wp_die();
		}

		$is_processing = true;

		// フォームIDを取得
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$form_id = isset( $_POST['formii_form_id'] ) ? absint( $_POST['formii_form_id'] ) : 0;

		// Nonceを検証
		if ( ! Formii_Nonce::verify_form_submission( 'submit_form_' . $form_id ) ) {
			$this->log_debug( 'Nonce verification failed for action: submit_form_' . $form_id );
			wp_send_json_error(
				array(
					'message' => __( 'Security check failed.', 'formii' ),
				),
				403
			);
		}

		// フォーム送信を処理
		$result = $this->process_submission();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( self::build_error_payload( $result ), 400 );
		}

		wp_send_json_success(
			array(
				'message' => __( 'Your inquiry has been received.', 'formii' ),
				'data'    => $result,
			)
		);
	}

	/**
	 * 通常のPOST送信を処理
	 *
	 * @since 1.0.0
	 */
	public function handle_post_submission() {
		// POSTリクエストでない場合は処理しない
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}

		// フォームIDがない場合は処理しない
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['formii_form_id'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$form_id = absint( $_POST['formii_form_id'] );

		// Nonceを検証
		if ( ! Formii_Nonce::verify_form_submission( 'submit_form_' . $form_id ) ) {
			wp_die(
				esc_html__( 'Security check failed.', 'formii' ),
				esc_html__( 'Error', 'formii' ),
				array( 'response' => 403 )
			);
		}

		// フォーム送信を処理
		$result = $this->process_submission();

		if ( is_wp_error( $result ) ) {
			// エラー内容と入力値を一回限りの transient に保存し、トークン付きでリダイレクト
			// code は描画側が「締め切りで断られた」ことを知るために使う。
			$code   = (string) $result->get_error_code();
			$errors = $result->get_error_data();
			$token  = $this->store_submission_result(
				$form_id,
				array(
					'type'    => 'error',
					'code'    => $code,
					'message' => $result->get_error_message(),
					'errors'  => 'form_closed' !== $code && is_array( $errors ) ? $errors : array(),
					'values'  => $this->collect_submitted_values(),
				)
			);
			$this->redirect_back( $token );
		}

		// JS 経路と同じく、サンクスページ設定の完了メッセージ（未設定なら既定文言）を表示する
		$thanks  = Formii_Thanks_Page_Settings::get_settings( $form_id );
		$message = ! empty( $thanks['message'] ) ? $thanks['message'] : __( 'Your inquiry has been received.', 'formii' );
		$token   = $this->store_submission_result(
			$form_id,
			array(
				'type'    => 'success',
				'message' => $message,
				'notice'  => isset( $result['auto_reply_notice'] ) ? (string) $result['auto_reply_notice'] : '',
			)
		);
		$this->redirect_back( $token );
	}

	/**
	 * JS 無効時の通常 POST の送信結果を、リダイレクト先で一度だけ読み出す
	 *
	 * リダイレクト先 URL の formii_result トークンに対応する結果を返し、同時に削除する。
	 * セッションは使わない（WordPress.org の方針とキャッシュとの相性のため）。
	 *
	 * @since  1.0.0
	 * @param  int $form_id 表示中のフォーム ID.
	 * @return array|null 送信結果（type・message・errors・values）。無ければ null.
	 */
	public static function consume_submission_result( $form_id ) {
		// 表示のみに使う一回限りのトークンで、状態を変更しないため Nonce は不要。
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['formii_result'] ) ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token = sanitize_key( wp_unslash( $_GET['formii_result'] ) );
		if ( '' === $token ) {
			return null;
		}

		$result = get_transient( 'formii_result_' . $token );
		if ( ! is_array( $result ) || (int) $result['form_id'] !== (int) $form_id ) {
			return null;
		}

		delete_transient( 'formii_result_' . $token );
		return $result;
	}

	/**
	 * 送信エラーを AJAX の応答本文（wp_send_json_error の data）に変える
	 *
	 * form_closed（受付期間外・定員到達・混雑）は理由（reason）を返し、公開 JS が
	 * フォームを文言に差し替えるか（busy は差し替えない）を決められるようにする。
	 *
	 * @since  1.5.0
	 * @param  WP_Error $error 送信エラー.
	 * @return array{code: string, message: string, reason?: string, errors?: mixed}
	 */
	public static function build_error_payload( WP_Error $error ) {
		$code    = (string) $error->get_error_code();
		$data    = $error->get_error_data();
		$payload = array(
			'code'    => $code,
			'message' => $error->get_error_message(),
		);

		if ( 'form_closed' === $code ) {
			$payload['reason'] = is_array( $data ) && isset( $data['reason'] ) && is_string( $data['reason'] ) ? $data['reason'] : '';
			return $payload;
		}

		$payload['errors'] = $data;
		return $payload;
	}

	/**
	 * REST／プログラム経由の送信を、AJAX と同一パイプラインで処理する（委譲エントリ）。
	 *
	 * ヘッドレスアドオン等が、既存の検証・スパム対策・重複チェック・保存・通知処理を
	 * そのまま再利用するための公開メソッド。$_POST を一時的に差し替えて
	 * process_submission() を実行し、結果を配列／WP_Error で返す（echo/wp_die しない）。
	 * Nonce 検証は行わない（呼び出し側が別手段でリクエストを認可する前提）。
	 *
	 * @since 1.4.0
	 * @param int        $form_id フォーム ID.
	 * @param array      $input   フィールド値のマップ（複合型は配列、reCAPTCHA は recaptcha_token キー）.
	 * @param array|null $files   $_FILES 相当のファイルマップ（フィールド名キー）。添付を伴う送信時のみ指定。
	 * @return array|WP_Error 送信結果、またはエラー.
	 */
	public function submit_from_data( $form_id, array $input, $files = null ) {
		// 呼び出し側（ヘッドレスアドオン等）が別手段でリクエストを認可済みのため Nonce 検証は行わない。
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$saved_post  = isset( $_POST ) ? $_POST : array();
		$saved_files = isset( $_FILES ) ? $_FILES : array();

		// WordPress は $_POST をスラッシュ付きで保持し、処理側で wp_unslash する契約のため、
		// 生の入力値を wp_slash してから差し替える（wp_unslash で元値に戻る）。
		$slashed                   = wp_slash( $input );
		$slashed['formii_form_id'] = absint( $form_id );
		$_POST                     = $slashed;

		// 添付ファイル（$_FILES 相当）を差し替える。Pro のファイル処理が field 名キーで参照する。
		if ( is_array( $files ) ) {
			$_FILES = $files;
		}

		try {
			return $this->process_submission();
		} finally {
			$_POST  = $saved_post;
			$_FILES = $saved_files;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * フォーム送信を処理
	 *
	 * @since  1.0.0
	 * @return array|WP_Error 送信結果またはエラー
	 */
	private function process_submission() {
		global $wpdb;

		// フォームIDを取得
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$form_id = isset( $_POST['formii_form_id'] ) ? absint( $_POST['formii_form_id'] ) : 0;

		if ( $form_id <= 0 ) {
			return new WP_Error(
				'invalid_form_id',
				__( 'Invalid form ID.', 'formii' )
			);
		}

		// フォームデータを取得
		$form = $this->get_form_data( $form_id );

		if ( ! $form ) {
			return new WP_Error(
				'form_not_found',
				__( 'The specified form was not found.', 'formii' )
			);
		}

		// フォームが公開されているか確認
		if ( isset( $form->status ) && $form->status !== 'published' ) {
			return new WP_Error(
				'form_not_published',
				__( 'This form is not currently published.', 'formii' )
			);
		}

		// フォーム設定をパース
		$form_config = json_decode( $form->form_config, true );

		if ( json_last_error() !== JSON_ERROR_NONE ) {
			return new WP_Error(
				'invalid_form_config',
				__( 'Invalid form configuration.', 'formii' )
			);
		}

		// 受付期間・定員の判定（判定は Formii Pro が formii_form_availability で行う）。
		// 入力の検証より前に断り、保存もメール送信もしない。ページキャッシュで古い
		// フォームが配られても、送信はここで毎回判定する。
		$availability = Formii_Form_Availability::check(
			$form_id,
			is_array( $form_config ) ? $form_config : array(),
			Formii_Form_Availability::CONTEXT_SUBMIT
		);
		if ( ! $availability['open'] ) {
			return new WP_Error(
				'form_closed',
				Formii_Form_Availability::message_for( $availability ),
				array( 'reason' => $availability['reason'] )
			);
		}

		$fields = isset( $form_config['fields'] ) && is_array( $form_config['fields'] ) ? $form_config['fields'] : array();

		// 未登録の型（Pro 無効化後に残った file・date・rating など）は公開フォームに
		// 描画されないため、必須・形式の検証と保存の対象からも外す。
		$registered_types = apply_filters( 'formii_register_field_types', array() );
		$registered_types = is_array( $registered_types ) ? $registered_types : array();
		$fields           = array_values(
			array_filter(
				$fields,
				function ( $field ) use ( $registered_types ) {
					$type = isset( $field['type'] ) ? sanitize_text_field( $field['type'] ) : 'text';
					return Formii_Plan_Limits::is_field_type_registered( $type, $registered_types );
				}
			)
		);

		// 送信データを取得してバリデーション
		$validation_result = $this->validate_submission_data( $fields );

		if ( is_wp_error( $validation_result ) ) {
			return $validation_result;
		}

		$submission_data = $validation_result['data'];
		$sender_name     = $validation_result['sender_name'];
		$sender_email    = $validation_result['sender_email'];

		// スパム保護の検証（reCAPTCHA、ハニーポット、レート制限）
		$spam_check_result = $this->validate_spam_protection();

		if ( is_wp_error( $spam_check_result ) ) {
			return $spam_check_result;
		}

		// データベースに保存
		$table_name = $wpdb->prefix . 'formii_inquiries';

		// 重複送信チェック（過去10秒以内の同一フォームへの送信）。
		// メールがある場合は同一メールアドレスを DB で照合する。
		// 基準時刻は created_at と同じサイトタイムゾーンで算出する。
		// メールが空の場合は、送信内容・IP・User-Agent のハッシュを
		// transient に10秒だけ保持する。判定のために IP を DB に残さない。
		// IP が取れないときは判定しない。
		$recent_time     = ( new DateTimeImmutable( '-' . self::DUPLICATE_WINDOW_SECONDS . ' seconds', wp_timezone() ) )->format( 'Y-m-d H:i:s' );
		$inquiry_json    = wp_json_encode( $submission_data, JSON_UNESCAPED_UNICODE );
		$client_ip       = $this->get_client_ip();
		$user_agent      = $this->get_user_agent();
		$duplicate_count = 0;
		$duplicate_key   = '';
		if ( '' !== $sender_email ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$duplicate_count = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table_name}
					WHERE form_id = %d
					AND sender_email = %s
					AND created_at >= %s",
					$form_id,
					$sender_email,
					$recent_time
				)
			);
		} elseif ( '' !== $client_ip ) {
			$duplicate_key = self::duplicate_guard_key( $form_id, $inquiry_json, $client_ip, $user_agent );
			if ( false !== get_transient( $duplicate_key ) ) {
				$duplicate_count = 1;
			}
		}

		if ( $duplicate_count > 0 ) {
			$this->log_debug( 'Duplicate submission detected: form_id=' . $form_id );
			return new WP_Error(
				'duplicate_submission',
				__( 'Duplicate submission detected. Please try again later.', 'formii' )
			);
		}

		$store_technical = self::should_store_technical_info();

		// sender_name 列は VARCHAR(255)。最初のテキスト項目が長文だと挿入が失敗するため、
		// 一覧表示用の列だけ切り詰める（全文は inquiry_data に残る）。
		$sender_name = mb_substr( (string) $sender_name, 0, 255, 'UTF-8' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$inserted = $wpdb->insert(
			$table_name,
			array(
				'form_id'            => $form_id,
				'form_name_snapshot' => $form->form_name,
				'inquiry_data'       => $inquiry_json,
				'sender_name'        => $sender_name,
				'sender_email'       => $sender_email,
				'ip_address'         => $store_technical ? $client_ip : null,
				'user_agent'         => $store_technical ? $user_agent : null,
				'status'             => 'unread',
				'created_at'         => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			// DB のエラー文は列名などの内部情報を含むため、送信者には返さずログにだけ残す。
			$this->log_debug( 'Inquiry insert failed: ' . $wpdb->last_error );
			return new WP_Error(
				'database_error',
				__( 'Failed to save to database.', 'formii' )
			);
		}

		$inquiry_id = $wpdb->insert_id;
		if ( '' === $sender_email && '' !== $client_ip ) {
			set_transient( $duplicate_key, 1, self::DUPLICATE_WINDOW_SECONDS );
		}

		/**
		 * 問い合わせ挿入後の後処理アクション。
		 * Formii Pro がファイルアップロード（$_FILES）の保存処理をここで行う
		 * （無料コアはアップロード処理コードを持たない）。
		 *
		 * @since 1.3.0
		 * @param int   $inquiry_id 問い合わせ ID.
		 * @param array $fields     フィールド設定.
		 */
		do_action( 'formii_after_inquiry_insert', $inquiry_id, $fields );

		// フックを実行（メール通知など）。
		// リスナー（Formii_Email_Notification 等）は $submission_data を
		// { sender_name, sender_email, inquiry_data } のラッパー構造で受け取る契約
		// （tests/php/unit/test-formii-email-notification.php 参照）。
		// $submission_data 自体はフィールドマップなので inquiry_data に入れて渡す。
		do_action(
			'formii_inquiry_submitted',
			$inquiry_id,
			$form_id,
			array(
				'sender_name'  => $sender_name,
				'sender_email' => $sender_email,
				'inquiry_data' => $submission_data,
			)
		);

		// サンクスページ設定を取得
		$thanks_page_settings = Formii_Thanks_Page_Settings::get_settings( $form_id );

		// レスポンスデータを構築
		$response = array(
			'inquiry_id'        => $inquiry_id,
			'form_id'           => $form_id,
			'thanks_page'       => array(
				'type'    => isset( $thanks_page_settings['type'] ) ? $thanks_page_settings['type'] : 'message',
				'url'     => isset( $thanks_page_settings['url'] ) ? $thanks_page_settings['url'] : '',
				// 完了メッセージ（HTML 可。保存時に sanitize 済みだが出力時も kses で保護）。
				'message' => isset( $thanks_page_settings['message'] ) ? wp_kses_post( $thanks_page_settings['message'] ) : '',
			),
			// 自動返信を上限のために送らなかったときだけ、完了画面に出す文言が入る。
			'auto_reply_notice' => class_exists( 'Formii_Email_Notification' ) ? Formii_Email_Notification::get_auto_reply_limited_notice() : '',
		);

		return $response;
	}

	/**
	 * 送信データをバリデーション
	 *
	 * @since  1.0.0
	 * @param  array $fields フィールド設定.
	 * @return array|WP_Error バリデーション結果またはエラー
	 */
	private function validate_submission_data( $fields ) {
		$submission_data   = array();
		$validation_errors = array();
		$sender_name       = '';
		$name_field_sender = '';
		$sender_email      = '';

		foreach ( $fields as $field ) {
			$field_id    = isset( $field['id'] ) ? sanitize_key( $field['id'] ) : '';
			$field_name  = isset( $field['name'] ) ? sanitize_key( $field['name'] ) : $field_id;
			$field_label = isset( $field['label'] ) ? sanitize_text_field( $field['label'] ) : '';
			$field_type  = isset( $field['type'] ) ? sanitize_text_field( $field['type'] ) : 'text';
			$is_required = isset( $field['required'] ) && $field['required'];

			/**
			 * 条件分岐で非表示のフィールドは検証・保存をスキップする。
			 * Formii Pro が送信値に対して条件を評価し、非表示なら true を返す。
			 * 無料コアは条件分岐の評価コードを持たない（既定 false）。
			 *
			 * @since 1.3.0
			 * @param bool  $hidden 非表示なら true.
			 * @param array $field  フィールド定義.
			 */
			if ( apply_filters( 'formii_field_hidden_by_condition', false, $field ) ) {
				continue;
			}

			// 高度型（file 等）の $_FILES 依存のフィールド別送信処理を Pro へ委譲。
			// 戻り値が配列なら処理済み（error/data キー、または空配列=スキップ）。
			// null は未処理（無料コアが継続処理）。
			$field_result = apply_filters(
				'formii_process_field_submission',
				null,
				$field,
				array(
					'field_id'    => $field_id,
					'field_name'  => $field_name,
					'field_label' => $field_label,
					'is_required' => $is_required,
				)
			);
			if ( is_array( $field_result ) ) {
				if ( ! empty( $field_result['error'] ) ) {
					$validation_errors[ $field_id ] = $field_result['error'];
				} elseif ( ! empty( $field_result['data'] ) ) {
					$submission_data[ $field_name ] = $field_result['data'];
				}
				continue;
			}

			// 管理画面で上限を決めていない項目にも既定の上限をかけ、巨大な入力の保存とメール送信を防ぐ。
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- 文字数を数えるだけで、値は使わない。
			$raw_input     = isset( $_POST[ $field_name ] ) ? wp_unslash( $_POST[ $field_name ] ) : '';
			$default_limit = self::default_max_length( $field );
			if ( $default_limit > 0 && self::longest_string_length( $raw_input ) > $default_limit ) {
				$validation_errors[ $field_id ] = sprintf(
					/* translators: %d: 最大文字数 */
					__( 'Please enter no more than %d characters', 'formii' ),
					$default_limit
				);
				continue;
			}

			// 住所フィールド（複合型）の特別処理
			if ( $field_type === 'address' ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$raw_address = isset( $_POST[ $field_name ] ) && is_array( $_POST[ $field_name ] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
					? map_deep( wp_unslash( $_POST[ $field_name ] ), 'sanitize_text_field' ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
					: array();

				// 必須チェック。フロント（form-display.php）では郵便番号・都道府県・
				// 市区町村・町名・番地を required にしているため、サーバ側も同じ範囲を
				// 必須とし、クライアント／サーバの検証基準を一致させる（直接 POST で
				// 空にした改ざんも弾く）。建物名・部屋番号は戸建てには存在しないため
				// 必須にしない。
				if ( $is_required ) {
					$missing_part = false;
					foreach ( array( 'postal_code', 'prefecture', 'city', 'town' ) as $required_part ) {
						$part_val = isset( $raw_address[ $required_part ] ) && is_string( $raw_address[ $required_part ] )
							? $raw_address[ $required_part ]
							: '';
						if ( self::is_blank( $part_val ) ) {
							$missing_part = true;
							break;
						}
					}
					if ( $missing_part ) {
						$validation_errors[ $field_id ] = sprintf(
							/* translators: %s: フィールド名 */
							__( '%s is required.', 'formii' ),
							$field_label
						);
						continue;
					}
				}

				// 各サブフィールドをサニタイズして保存
				$sanitized_address = array();
				foreach ( array( 'postal_code', 'prefecture', 'city', 'town', 'building' ) as $part ) {
					$sanitized_address[ $part ] = isset( $raw_address[ $part ] )
						? sanitize_text_field( $raw_address[ $part ] )
						: '';
				}

				// 都道府県・郵便番号の検証。必須かどうかに関係なく、値が入っているときだけ
				// 確かめる（任意項目の住所が空なら通す）。都道府県はセレクトの47件
				// （formii_get_prefectures_ja()）にある値だけを受け付ける。
				if ( '' !== $sanitized_address['prefecture']
					&& ! in_array( $sanitized_address['prefecture'], formii_get_prefectures_ja(), true ) ) {
					$validation_errors[ $field_id ] = sprintf(
						/* translators: %s: フィールド名 */
						__( '%s contains an invalid selection.', 'formii' ),
						$field_label
					);
					continue;
				}
				if ( '' !== $sanitized_address['postal_code']
					&& ! Formii_Validator::is_valid_postal_code( $sanitized_address['postal_code'] ) ) {
					$validation_errors[ $field_id ] = __( 'Please enter a valid postal code (e.g. 123-4567)', 'formii' );
					continue;
				}

				$submission_data[ $field_name ] = array(
					'label' => $field_label,
					'value' => $sanitized_address,
					'type'  => $field_type,
				);
				continue;
			}

			// 姓・名 / フリガナ（複合型）の特別処理。[last]/[first] を結合して保存する。
			if ( 'name' === $field_type || 'furigana' === $field_type ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$raw_name   = isset( $_POST[ $field_name ] ) && is_array( $_POST[ $field_name ] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
					? map_deep( wp_unslash( $_POST[ $field_name ] ), 'sanitize_text_field' ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
					: array();
				$last_name  = isset( $raw_name['last'] ) ? sanitize_text_field( $raw_name['last'] ) : '';
				$first_name = isset( $raw_name['first'] ) ? sanitize_text_field( $raw_name['first'] ) : '';

				// 必須は姓・名の両方を要求。
				if ( $is_required && ( self::is_blank( $last_name ) || self::is_blank( $first_name ) ) ) {
					$validation_errors[ $field_id ] = sprintf(
						/* translators: %s: フィールド名 */
						__( '%s is required.', 'formii' ),
						$field_label
					);
					continue;
				}

				// フリガナは指定された文字種へ変換してから検証・保存する。
				$kana_type = 'furigana' === $field_type ? Formii_Validator::resolve_kana_type( $field ) : 'any';
				if ( 'any' !== $kana_type ) {
					$last_name  = Formii_Validator::normalize_kana( $last_name, $kana_type );
					$first_name = Formii_Validator::normalize_kana( $first_name, $kana_type );
					foreach ( array( $last_name, $first_name ) as $kana_part ) {
						$is_valid_kana = 'hiragana' === $kana_type
							? Formii_Validator::is_hiragana( $kana_part )
							: Formii_Validator::is_katakana( $kana_part );
						if ( ! $is_valid_kana ) {
							$validation_errors[ $field_id ] = sprintf(
								'hiragana' === $kana_type
									/* translators: %s: フィールド名 */
									? __( 'Please enter %s in full-width hiragana.', 'formii' )
									/* translators: %s: フィールド名 */
									: __( 'Please enter %s in full-width katakana.', 'formii' ),
								$field_label
							);
							continue 2;
						}
					}
				}

				$full_name = trim( $last_name . ' ' . $first_name );

				// 送信者名の自動抽出: 姓名（name）フィールドは、自動返信メールの
				// {name} プレースホルダーなどに使う送信者名として、text フィールドより
				// 優先する。最初に入力されたものを採用する（フリガナは対象外）。
				if ( 'name' === $field_type && empty( $name_field_sender ) && ! self::is_blank( $full_name ) ) {
					$name_field_sender = $full_name;
				}

				$submission_data[ $field_name ] = array(
					'label' => $field_label,
					'value' => $full_name,
					'type'  => $field_type,
				);
				continue;
			}

			// 生年月日（複合型）の特別処理。年/月/日を実在日付として検証し結合保存する。
			if ( 'birthdate' === $field_type ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$raw_bd   = isset( $_POST[ $field_name ] ) && is_array( $_POST[ $field_name ] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
					? map_deep( wp_unslash( $_POST[ $field_name ] ), 'sanitize_text_field' ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
					: array();
				$bd_year  = isset( $raw_bd['year'] ) ? intval( $raw_bd['year'] ) : 0;
				$bd_month = isset( $raw_bd['month'] ) ? intval( $raw_bd['month'] ) : 0;
				$bd_day   = isset( $raw_bd['day'] ) ? intval( $raw_bd['day'] ) : 0;
				$bd_empty = ( 0 === $bd_year && 0 === $bd_month && 0 === $bd_day );

				if ( $is_required && $bd_empty ) {
					$validation_errors[ $field_id ] = sprintf(
						/* translators: %s: フィールド名 */
						__( '%s is required.', 'formii' ),
						$field_label
					);
					continue;
				}

				if ( ! $bd_empty ) {
					// 一部欠け・実在しない日付（2月30日等）はサーバでも弾く（多層防御）。
					if ( ! checkdate( $bd_month, $bd_day, $bd_year ) ) {
						$validation_errors[ $field_id ] = sprintf(
							/* translators: %s: フィールド名 */
							__( 'Please enter a valid date for %s.', 'formii' ),
							$field_label
						);
						continue;
					}
					$submission_data[ $field_name ] = array(
						'label' => $field_label,
						// 書式は翻訳対象にせず ISO 風のゼロ埋め（YYYY-MM-DD）で固定する。
						// 翻訳者がプレースホルダを崩して保存データが破損するのを防ぎ、
						// メール/一覧/詳細で想定される %04d-%02d-%02d 形式に揃える。
						'value' => sprintf(
							'%04d-%02d-%02d',
							$bd_year,
							$bd_month,
							$bd_day
						),
						'type'  => $field_type,
					);
				}
				continue;
			}

			// チェックボックス（複数選択）の特別処理。name="{field}[]" で配列送信され、
			// 選択された値を表示ラベルへ変換してカンマ区切りで結合保存する。
			// options を持たない単一チェックボックス（同意用途）は後段の汎用処理に委ねる。
			if ( 'checkbox' === $field_type
				&& isset( $field['options'] ) && is_array( $field['options'] ) && ! empty( $field['options'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$raw_checked = isset( $_POST[ $field_name ] ) && is_array( $_POST[ $field_name ] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
					? map_deep( wp_unslash( $_POST[ $field_name ] ), 'sanitize_text_field' ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
					: array();

				// 必須チェック（1つ以上の選択を要求）。
				if ( $is_required && empty( $raw_checked ) ) {
					$validation_errors[ $field_id ] = sprintf(
						/* translators: %s: フィールド名 */
						__( '%s is required.', 'formii' ),
						$field_label
					);
					continue;
				}

				// 送信された value を表示ラベルへ変換。未知の値は無視する（改ざん対策）。
				$value_to_label = array();
				foreach ( $field['options'] as $option ) {
					$opt_value                    = isset( $option['value'] ) ? (string) $option['value'] : '';
					$value_to_label[ $opt_value ] = isset( $option['label'] ) ? (string) $option['label'] : $opt_value;
				}

				$selected_labels = array();
				foreach ( $raw_checked as $checked_value ) {
					$checked_value = sanitize_text_field( $checked_value );
					if ( isset( $value_to_label[ $checked_value ] ) ) {
						$selected_labels[] = sanitize_text_field( $value_to_label[ $checked_value ] );
					}
				}

				// 送信はあったが選択肢と一致する値が1つもない場合（改ざん）は、
				// 空で保存せずに弾く（必須なら未選択、任意なら不正な値として扱う）。
				if ( ! empty( $raw_checked ) && empty( $selected_labels ) ) {
					$validation_errors[ $field_id ] = $is_required
						? sprintf(
							/* translators: %s: フィールド名 */
							__( '%s is required.', 'formii' ),
							$field_label
						)
						: sprintf(
							/* translators: %s: フィールド名 */
							__( '%s format is invalid.', 'formii' ),
							$field_label
						);
					continue;
				}

				$submission_data[ $field_name ] = array(
					'label' => $field_label,
					'value' => implode( ', ', $selected_labels ),
					'type'  => $field_type,
				);
				continue;
			}

			// POST データから値を取得
			// サニタイズは型ごとに validate_field_value() で行う（email は sanitize_email、url は esc_url_raw、
			// textarea は改行を残す sanitize_textarea_field）。ここで一律に sanitize_text_field をかけると、
			// 改行や URL の %xx が失われる。
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$field_value = isset( $_POST[ $field_name ] ) ? wp_unslash( $_POST[ $field_name ] ) : '';

			// 必須チェック
			// 空判定に empty() を使うと文字列 "0" が空とみなされ、正当な入力が
			// 弾かれてしまう。配列（複合フィールドは前段で処理済みだが防御的に）は
			// 要素の有無、それ以外はトリム後の空文字で判定する。
			$is_empty_value = is_array( $field_value )
				? 0 === count( $field_value )
				: self::is_blank( $field_value );
			if ( $is_required && $is_empty_value ) {
				$validation_errors[ $field_id ] = sprintf(
					/* translators: %s: フィールド名 */
					__( '%s is required.', 'formii' ),
					$field_label
				);
				continue;
			}

			// 拡張（Formii Pro の高度フィールドなど）が型ごとに定義する検証規則を適用する。
			// 任意項目の空欄を保存する処理より前に判定し、確認入力のように「対象は入力済み
			// なのに空欄」も規則側で弾けるようにする（空欄を許す規則は各規則が空をスキップする）。
			if ( ! is_array( $field_value ) ) {
				/**
				 * 送信時に適用する検証規則を、フィールド定義から組み立てる。
				 *
				 * 規則は Formii_Validator::validate() の形式（規則名 => パラメータ）。
				 * 無料コアに無い規則名は formii_validate_field_rule フィルタで拡張が判定する。
				 *
				 * @since 1.0.0
				 * @param array $rules 検証規則（既定は空。無料コアは追加の規則を持たない）.
				 * @param array $field フィールド定義.
				 */
				$extension_rules = apply_filters( 'formii_field_validation_rules', array(), $field );
				if ( is_array( $extension_rules ) && ! empty( $extension_rules ) ) {
					$extension_errors = Formii_Validator::validate( sanitize_text_field( (string) $field_value ), $extension_rules );
					if ( ! empty( $extension_errors ) ) {
						$validation_errors[ $field_id ] = $extension_errors[0];
						continue;
					}
				}
			}

			// 任意項目が空欄の場合は、フォーマット/型の検証をスキップして空値で保存する。
			// （必須＋空欄は上で処理済みのため、ここに来る空欄は任意項目。空の email や
			// number をフォーマット検証すると誤って弾かれ 400 になるのを防ぐ。）
			if ( ! is_array( $field_value ) && self::is_blank( $field_value ) ) {
				$submission_data[ $field_name ] = array(
					'label' => $field_label,
					'value' => '',
					'type'  => $field_type,
				);
				continue;
			}

			// 入力確認付きメール: 確認欄（name="{field}_confirm"）との一致を検証。
			if ( 'email_confirm' === $field_type ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$confirm_value = isset( $_POST[ $field_name . '_confirm' ] )
					? sanitize_text_field( wp_unslash( $_POST[ $field_name . '_confirm' ] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
					: '';
				if ( trim( (string) $field_value ) !== $confirm_value ) {
					$validation_errors[ $field_id ] = sprintf(
						/* translators: %s: フィールド名 */
						__( '%s does not match the confirmation input.', 'formii' ),
						$field_label
					);
					continue;
				}
			}

			// 同意チェック: 必須の場合は同意を示す値 "1" だけを受け付ける。
			// ブラウザは未チェック時に値を送らないため、"0" などが届くのは直接送信による
			// 改ざんであり、同意していないものとして必須エラーにする。
			if ( 'consent' === $field_type && $is_required && '1' !== trim( (string) $field_value ) ) {
				$validation_errors[ $field_id ] = sprintf(
					/* translators: %s: フィールド名 */
					__( '%s is required.', 'formii' ),
					$field_label
				);
				continue;
			}

			// フィールドタイプに応じたバリデーション
			$validated_value = $this->validate_field_value( $field_value, $field_type, $field_label );

			if ( is_wp_error( $validated_value ) ) {
				$validation_errors[ $field_id ] = $validated_value->get_error_message();
				continue;
			}

			// 管理画面で設定した検証規則（文字数・パターン）をサーバ側でも適用する。
			$rule_error = $this->validate_field_rules( $validated_value, $field );
			if ( '' !== $rule_error ) {
				$validation_errors[ $field_id ] = $rule_error;
				continue;
			}

			// 送信者名とメールアドレスを特定
			if ( $field_type === 'text' && empty( $sender_name ) ) {
				$sender_name = $validated_value;
			}

			if ( in_array( $field_type, array( 'email', 'email_confirm' ), true ) && empty( $sender_email ) ) {
				$sender_email = $validated_value;
			}

			// select / radio / gender は option の value を表示ラベルへ変換して保存する
			// （checkbox と同様）。確認画面・メール・管理画面で表示名が一致するようにし、
			// 「age50」のような内部値がそのまま出力されるのを防ぐ。
			$display_value = $validated_value;
			if ( in_array( $field_type, array( 'select', 'radio', 'gender' ), true )
				&& isset( $field['options'] ) && is_array( $field['options'] ) ) {
				$option_matched = false;
				foreach ( $field['options'] as $option ) {
					$opt_value = isset( $option['value'] ) ? (string) $option['value'] : '';
					if ( $opt_value === (string) $validated_value ) {
						$display_value  = isset( $option['label'] ) ? (string) $option['label'] : $validated_value;
						$option_matched = true;
						break;
					}
				}
				// options に存在しない値は改ざんの可能性が高い。未選択（空文字）は
				// 前段の空判定で処理済みのため、ここに到達する非空の未知値は
				// 不正な選択として弾き、checkbox と同等の改ざん耐性を持たせる。
				if ( ! $option_matched && '' !== (string) $validated_value ) {
					$validation_errors[ $field_id ] = sprintf(
						/* translators: %s: フィールド名 */
						__( '%s contains an invalid selection.', 'formii' ),
						$field_label
					);
					continue;
				}
			}

			// 日時（datetime-local）は「2026-10-15T15:00」の形で届く。検証は済んでいるため、
			// 確認画面・メール・問い合わせ詳細で読みやすいよう「T」を空白にして保存する。
			if ( 'datetime' === $field_type ) {
				$display_value = str_replace( 'T', ' ', (string) $display_value );
			}

			// 送信データに追加
			$submission_data[ $field_name ] = array(
				'label' => $field_label,
				'value' => $display_value,
				'type'  => $field_type,
			);
		}

		// バリデーションエラーがある場合
		if ( ! empty( $validation_errors ) ) {
			return new WP_Error(
				'validation_failed',
				__( 'There are errors in the input.', 'formii' ),
				$validation_errors
			);
		}

		if ( ! empty( $name_field_sender ) ) {
			$sender_name = $name_field_sender;
		}

		return array(
			'data'         => $submission_data,
			'sender_name'  => ! empty( $sender_name ) ? $sender_name : __( 'Anonymous', 'formii' ),
			'sender_email' => ! empty( $sender_email ) ? $sender_email : '',
		);
	}

	/**
	 * フィールド値をバリデーション
	 *
	 * @since  1.0.0
	 * @param  mixed  $value       フィールド値.
	 * @param  string $type        フィールドタイプ.
	 * @param  string $field_label フィールドラベル.
	 * @return string|WP_Error バリデーション済みの値またはエラー
	 */
	private function validate_field_value( $value, $type, $field_label ) {
		switch ( $type ) {
			case 'email_confirm': // 入力確認付きメールもメールとして検証。
			case 'email':
				$sanitized = sanitize_email( $value );
				if ( ! is_email( $sanitized ) ) {
					return new WP_Error(
						'invalid_email',
						sprintf(
							/* translators: %s: フィールド名 */
							__( '%s format is invalid.', 'formii' ),
							$field_label
						)
					);
				}
				return $sanitized;

			case 'url':
				$sanitized = esc_url_raw( $value );
				if ( ! filter_var( $sanitized, FILTER_VALIDATE_URL ) ) {
					return new WP_Error(
						'invalid_url',
						sprintf(
							/* translators: %s: フィールド名 */
							__( '%s format is invalid.', 'formii' ),
							$field_label
						)
					);
				}
				return $sanitized;

			case 'phone':
				// 無料コアの電話番号フィールド。数字とハイフンのみ許可し、
				// 日本の電話番号形式をサーバ側でも検証する（JS 無効化や直接 POST
				// でのでたらめな値の保存を防ぐ）。空は前段で処理済み。
				// 数字を含まない値（abc など）は除去後に空になるが、空欄は前段で処理済みのため形式エラーとする。
				$phone_sanitized = preg_replace( '/[^0-9\-]/', '', (string) $value );
				if ( '' === $phone_sanitized || ! Formii_Validator::is_valid_phone( $phone_sanitized ) ) {
					return new WP_Error(
						'invalid_phone',
						sprintf(
							/* translators: %s: フィールド名 */
							__( 'Please enter a valid phone number for %s.', 'formii' ),
							$field_label
						)
					);
				}
				return sanitize_text_field( $phone_sanitized );

			case 'tel':
				// 電話番号は数字とハイフンのみ許可。除去後に数字が残らない値は形式エラーとする。
				$sanitized = preg_replace( '/[^0-9\-]/', '', (string) $value );
				if ( ! preg_match( '/[0-9]/', $sanitized ) ) {
					return new WP_Error(
						'invalid_phone',
						sprintf(
							/* translators: %s: フィールド名 */
							__( 'Please enter a valid phone number for %s.', 'formii' ),
							$field_label
						)
					);
				}
				return sanitize_text_field( $sanitized );

			case 'number':
				if ( ! is_numeric( $value ) ) {
					return new WP_Error(
						'invalid_number',
						sprintf(
							/* translators: %s: フィールド名 */
							__( 'Please enter a number for %s.', 'formii' ),
							$field_label
						)
					);
				}
				return sanitize_text_field( $value );

			case 'textarea':
				return sanitize_textarea_field( $value );

			case 'select':
			case 'radio':
			case 'gender': // 性別はラジオと同一の単一値扱い。
			case 'checkbox':
				return sanitize_text_field( $value );

			case 'text':
			default:
				return sanitize_text_field( $value );
		}
	}

	/**
	 * textarea の既定の最大文字数。
	 */
	const DEFAULT_MAX_LENGTH_TEXTAREA = 10000;

	/**
	 * textarea 以外の既定の最大文字数（複合型は入力欄ごと）。
	 */
	const DEFAULT_MAX_LENGTH = 1000;

	/**
	 * メールアドレスの最大文字数（RFC 5321 のパスの上限 256 から <> を除いた値）。
	 */
	const MAX_LENGTH_EMAIL = 254;

	/**
	 * 管理画面で上限を決めていない項目に使う既定の最大文字数を返す。
	 *
	 * 管理者が validation.maxLength を数値で設定した項目は、その値を validate_field_rules で
	 * 判定するため、ここでは 0（既定の上限なし）を返す。メールアドレスだけは常に 254 字を返す。
	 *
	 * @param  array $field フィールド定義.
	 * @return int 既定の最大文字数（0 は判定しない）.
	 */
	private static function default_max_length( array $field ) {
		$type = isset( $field['type'] ) ? $field['type'] : 'text';

		// メールアドレスは RFC 5321 の上限（254字）を常にかける。sender_email 列（VARCHAR(255)）への
		// 保存の失敗も防ぐ。管理者がこれより短い上限を決めていれば validate_field_rules で判定する。
		if ( in_array( $type, array( 'email', 'email_confirm' ), true ) ) {
			return self::MAX_LENGTH_EMAIL;
		}

		$validation = ( isset( $field['validation'] ) && is_array( $field['validation'] ) ) ? $field['validation'] : array();
		if ( isset( $validation['maxLength'] ) && is_numeric( $validation['maxLength'] ) && (int) $validation['maxLength'] > 0 ) {
			return 0;
		}
		return 'textarea' === $type ? self::DEFAULT_MAX_LENGTH_TEXTAREA : self::DEFAULT_MAX_LENGTH;
	}

	/**
	 * 送信値（配列は入れ子もたどる）の中で、いちばん長い文字列の文字数を返す。
	 *
	 * @param  mixed $value 送信値.
	 * @return int 文字数.
	 */
	private static function longest_string_length( $value ) {
		if ( is_array( $value ) ) {
			$max = 0;
			foreach ( $value as $item ) {
				$max = max( $max, self::longest_string_length( $item ) );
			}
			return $max;
		}
		return is_scalar( $value ) ? mb_strlen( (string) $value, 'UTF-8' ) : 0;
	}

	/**
	 * 管理画面で設定した検証規則（validation.minLength / maxLength / pattern）を適用する。
	 *
	 * フロント（form-display.php）が minlength / maxlength / pattern 属性を出力し、
	 * 公開JS（formii-public.js の validateField）が検証する型を対象に、同じ基準で判定する。
	 * JS を通らない直接送信で、管理画面の設定が素通りするのを防ぐ。
	 *
	 * - 文字数: 属性と同じく最小・最大文字数で判定する。
	 * - パターン: HTML の pattern 属性と同じく全体一致（^(?:…)$）で判定し、
	 *   不一致時のみ管理画面で設定したエラー文言を使う（公開JSと同じ）。
	 *   textarea はフロントで pattern 属性を出さないため対象外。
	 *
	 * @since  1.7.0
	 * @param  string $value 型別の検証・サニタイズを済ませた値.
	 * @param  array  $field フィールド定義.
	 * @return string エラー文言（問題がなければ空文字）.
	 */
	private function validate_field_rules( $value, array $field ) {
		$type = isset( $field['type'] ) ? $field['type'] : 'text';

		// 検証属性を出力しない型（選択式・複合型・電話番号の固定形式など）は対象外。
		$types_without_rules = array( 'select', 'radio', 'gender', 'checkbox', 'phone', 'consent', 'birthdate', 'name', 'furigana', 'address' );
		if ( in_array( $type, $types_without_rules, true ) ) {
			return '';
		}

		// 空欄（任意項目）は前段で保存済みのため、ここでは値がある場合だけ判定する。
		if ( ! is_string( $value ) || '' === $value ) {
			return '';
		}

		$validation = ( isset( $field['validation'] ) && is_array( $field['validation'] ) ) ? $field['validation'] : array();

		$length_rules = array();
		if ( isset( $validation['minLength'] ) && is_numeric( $validation['minLength'] ) ) {
			$length_rules['min_length'] = (int) $validation['minLength'];
		}
		if ( isset( $validation['maxLength'] ) && is_numeric( $validation['maxLength'] ) ) {
			$length_rules['max_length'] = (int) $validation['maxLength'];
		}
		$length_errors = Formii_Validator::validate( $value, $length_rules );
		if ( ! empty( $length_errors ) ) {
			return $length_errors[0];
		}

		$pattern = isset( $validation['pattern'] ) && is_string( $validation['pattern'] ) ? $validation['pattern'] : '';
		if ( '' === $pattern || 'textarea' === $type ) {
			return '';
		}

		// 管理画面の入力はスラッシュなしの JavaScript 正規表現。区切り文字には、テキスト入力に
		// 現れない制御文字を使い、パターン中の「/」をエスケープせずに済むようにする。
		$regex = "\x01^(?:" . $pattern . ")$\x01u";

		// PCRE として解釈できないパターン（JS 固有の構文や入力ミス）は、送信を止めずに検証を省く。
		// 公開JS側でも同じパターンを評価するため、保存時の入力ミスで全送信が失敗するのを避ける。
		$matched = @preg_match( $regex, $value ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- 不正なパターンの警告は検証スキップで扱う.
		if ( 0 !== $matched ) {
			return '';
		}

		if ( isset( $validation['message'] ) && '' !== trim( (string) $validation['message'] ) ) {
			return sanitize_text_field( $validation['message'] );
		}
		return __( 'Invalid input format', 'formii' );
	}

	/**
	 * スパム保護の検証
	 *
	 * reCAPTCHA、ハニーポット、レート制限をチェックします。
	 *
	 * @since  1.0.0
	 * @return true|WP_Error 成功した場合true、失敗した場合WP_Error
	 */
	private function validate_spam_protection() {
		// Nonce は呼び出し元で検証済み。フィルタへ渡す前にサニタイズする。
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$post_data = map_deep( wp_unslash( $_POST ), 'sanitize_text_field' );
		$client_ip = $this->get_client_ip();

		/**
		 * スパム対策の判定結果をフィルタ可能にする。
		 *
		 * 無料コアはスパム対策機能を持たないため既定で true（通過）を返す。
		 * Formii Pro が honeypot / rate-limit / reCAPTCHA を実行し、スパム検出時は
		 * WP_Error を返す。
		 *
		 * @since 1.3.0
		 * @param true|WP_Error $result    判定結果（true = 通過）.
		 * @param array         $post_data 送信データ（$_POST を wp_unslash・sanitize_text_field 済み）.
		 * @param string        $client_ip クライアント IP.
		 */
		return apply_filters( 'formii_spam_protection_result', true, $post_data, $client_ip );
	}

	/**
	 * 前後の空白（全角空白 U+3000 を含む）を除いて空文字になるかを判定する
	 *
	 * trim() は全角空白を取り除かないため、全角空白だけの入力も空欄として扱う。
	 *
	 * @since  1.0.0
	 * @param  mixed $value 判定する値.
	 * @return bool 空欄なら true
	 */
	private static function is_blank( $value ) {
		return '' === preg_replace( '/^[\s\x{3000}]+|[\s\x{3000}]+$/u', '', (string) $value );
	}

	/**
	 * フォームデータを取得
	 *
	 * @since  1.0.0
	 * @param  int $form_id フォームID.
	 * @return object|false フォームデータ（存在しない場合はfalse）
	 */
	private function get_form_data( $form_id ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'formii_forms';

		// キャッシュをチェック
		$cache_key = 'form_' . $form_id;
		$form      = wp_cache_get( $cache_key, 'formii' );

		if ( $form === false ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$form = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$table_name} WHERE id = %d AND deleted_at IS NULL",
					$form_id
				)
			);

			if ( $form ) {
				wp_cache_set( $cache_key, $form, 'formii', HOUR_IN_SECONDS );
			}
		}

		return $form;
	}

	/**
	 * クライアントIPアドレスを取得
	 *
	 * セキュリティ上の理由から、デフォルトではREMOTE_ADDRのみを信頼します。
	 * プロキシ経由の場合は、信頼できるプロキシからのX-Forwarded-Forヘッダーのみを使用することを推奨します。
	 *
	 * @since  1.0.0
	 * @return string IPアドレス
	 */
	private function get_client_ip() {
		$ip_address = '';

		// REMOTE_ADDRのみを信頼（偽装不可能）
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip_address = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		/**
		 * IPアドレス取得をフィルタリング
		 *
		 * プロキシ経由の環境で信頼できるプロキシを使用している場合は、
		 * このフィルターを使用してX-Forwarded-Forヘッダーから取得できます。
		 *
		 * @param string $ip_address 検出されたIPアドレス
		 */
		return apply_filters( 'formii_form_handler_client_ip', $ip_address );
	}

	/**
	 * User-Agentを取得
	 *
	 * @since  1.0.0
	 * @return string User-Agent
	 */
	private function get_user_agent() {
		if ( ! empty( $_SERVER['HTTP_USER_AGENT'] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );
		}

		return '';
	}

	/**
	 * 送信結果を一回限りの transient に保存し、受け渡し用のトークンを返す
	 *
	 * @since  1.0.0
	 * @param  int   $form_id フォーム ID.
	 * @param  array $result  送信結果（type・message・errors・values）.
	 * @return string トークン.
	 */
	private function store_submission_result( $form_id, array $result ) {
		$token             = strtolower( wp_generate_password( 20, false ) );
		$result['form_id'] = (int) $form_id;
		set_transient( 'formii_result_' . $token, $result, 10 * MINUTE_IN_SECONDS );
		return $token;
	}

	/**
	 * エラー時にフォームへ戻す入力値を集める
	 *
	 * 内部用の hidden 値（Nonce・フォーム ID など）は除き、サニタイズして返す。
	 *
	 * @since  1.0.0
	 * @return array フィールド名 => 入力値.
	 */
	private function collect_submitted_values() {
		$excluded = array( '_wpnonce', '_wp_http_referer', 'formii_form_id', 'action' );
		$values   = array();
		// Nonce は handle_post_submission() で検証済み。
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		foreach ( wp_unslash( $_POST ) as $key => $value ) {
			$key = sanitize_key( $key );
			if ( '' === $key || in_array( $key, $excluded, true ) ) {
				continue;
			}
			$values[ $key ] = is_array( $value )
				? map_deep( $value, 'sanitize_textarea_field' )
				: sanitize_textarea_field( (string) $value );
		}
		return $values;
	}

	/**
	 * 元のページにリダイレクト
	 *
	 * @since 1.0.0
	 * @param string $token 送信結果のトークン（空なら付けない）.
	 */
	private function redirect_back( $token = '' ) {
		// 戻り先の候補: _wp_http_referer → Referer ヘッダー → 現在のリクエスト URI → home_url()。
		// フォームは action="" で自ページへ POST するため、wp_get_referer() は
		// 同一ページ判定で false になり使えない。生の値を使い、wp_validate_redirect で検証する。
		// sanitize_text_field は %XX を除去して日本語スラッグを壊すため通さない。
		$candidate = wp_get_raw_referer();
		if ( empty( $candidate ) && ! empty( $_SERVER['REQUEST_URI'] ) ) {
			// wp_validate_redirect（wp_sanitize_redirect）で検証するため、ここでは生の値を使う。
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$candidate = wp_unslash( $_SERVER['REQUEST_URI'] );
		}
		$location = $candidate
			? wp_validate_redirect( (string) $candidate, home_url() )
			: home_url();

		$location = remove_query_arg( 'formii_result', $location );
		if ( '' !== $token ) {
			$location = add_query_arg( 'formii_result', $token, $location );
		}

		wp_safe_redirect( $location );
		exit;
	}

	/**
	 * WP_DEBUG 有効時のみデバッグログを出力する.
	 *
	 * 本番環境で個人情報（メールアドレス・IPアドレス等）がログに残らないよう、
	 * デバッグモード時のみ error_log() を呼び出す。
	 *
	 * @since 1.0.0
	 * @param string $message ログメッセージ.
	 * @return void
	 */
	private function log_debug( $message ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( $message );
		}
	}
}
