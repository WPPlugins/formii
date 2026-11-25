<?php
/**
 * Shortcodeクラス
 *
 * [formii_form] ショートコードを管理します。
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
 * Shortcodeクラス
 *
 * @since 1.0.0
 */
class Formii_Shortcode {

	/**
	 * コンストラクタ
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_shortcode( 'formii_form', array( $this, 'render_form' ) );
		add_shortcode( 'formii_notice', array( $this, 'render_notice' ) );
	}

	/**
	 * サンクスページに、送信時のお知らせを出す（[formii_notice]）
	 *
	 * 自動返信を上限のために送らなかった送信は、遷移先 URL に formii_notice=auto_reply_limited が付く。
	 * 値は決まった文言を選ぶためだけに使い、URL の文字列そのものは出力しない。
	 *
	 * @since  1.6.0
	 * @return string HTML。お知らせが無ければ空文字.
	 */
	public function render_notice() {
		// 表示の切り替えだけで状態を変更しないため Nonce は不要。
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code = isset( $_GET['formii_notice'] ) ? sanitize_key( wp_unslash( $_GET['formii_notice'] ) ) : '';
		if ( 'auto_reply_limited' !== $code || ! class_exists( 'Formii_Email_Notification' ) ) {
			return '';
		}

		$this->enqueue_public_style();
		return '<div class="formii-thanks-notice" role="status">' . esc_html( Formii_Email_Notification::get_auto_reply_limited_notice_text() ) . '</div>';
	}

	/**
	 * フォームショートコードをレンダリング
	 *
	 * @since  1.0.0
	 * @param  array $atts ショートコード属性.
	 * @return string レンダリングされたフォームHTML
	 */
	public function render_form( $atts ) {
		// 属性をパース
		$atts = shortcode_atts(
			array(
				'id' => 0,
			),
			$atts,
			'formii_form'
		);

		// フォームIDをサニタイズ
		$form_id = absint( $atts['id'] );

		// フォームIDが無効な場合
		if ( $form_id <= 0 ) {
			return $this->render_error( __( 'Form ID is not specified.', 'formii' ) );
		}

		// フォームデータを取得
		$form = $this->get_form_data( $form_id );

		// フォームが存在しない場合
		if ( ! $form ) {
			return $this->render_error( __( 'The specified form was not found.', 'formii' ) );
		}

		// フォームが公開されていない場合
		$draft_notice = '';
		if ( isset( $form->status ) && $form->status !== 'published' ) {
			// 管理者のみ下書きフォームを表示
			if ( ! current_user_can( 'manage_options' ) ) {
				return $this->render_error( __( 'This form is not currently published.', 'formii' ) );
			}
			// 管理者には見えるため、公開し忘れに気づけるよう注意を添える。
			$draft_notice = $this->render_draft_notice( $form_id );
		}

		// フォーム設定をパース
		$form_config = $this->parse_form_config( $form->form_config );

		// 受付期間・定員（判定は Formii Pro が formii_form_availability で行う）。
		// 受付不可ならフォームの代わりに文言を出す。
		$availability = Formii_Form_Availability::check(
			$form_id,
			is_array( $form_config ) ? $form_config : array(),
			Formii_Form_Availability::CONTEXT_RENDER
		);
		if ( ! $availability['open'] ) {
			$this->enqueue_public_style();
			// JS 無効時の送信結果は、ここで読み出して消す。
			$result = Formii_Form_Handler::consume_submission_result( $form_id );
			// 最後の1枠が埋まった送信のリダイレクト先は、すでに受付終了になっている。
			// 送信は成功しているため、締め切りの文言ではなく完了メッセージを見せる。
			if ( is_array( $result ) && isset( $result['type'] ) && 'success' === $result['type'] ) {
				return $draft_notice . $this->render_success_html(
					$form_id,
					isset( $result['message'] ) ? (string) $result['message'] : '',
					isset( $result['notice'] ) ? (string) $result['notice'] : ''
				);
			}
			$not_sent = is_array( $result ) && isset( $result['code'] ) && 'form_closed' === $result['code'];
			return $draft_notice . Formii_Form_Availability::render_closed_html( $form_id, $availability, $not_sent );
		}

		// フォームをレンダリング
		return $draft_notice . $this->render_form_html( $form_id, $form->form_name, $form_config );
	}

	/**
	 * 下書きのフォームを管理者が見たときの注意を組み立てる
	 *
	 * 訪問者には出さない（呼び出し側で manage_options を確認済み）。
	 * 編集画面の「公開ステータス」で公開に切り替えられるため、そこへのリンクを添える。
	 *
	 * @since  1.7.0
	 * @access private
	 * @param  int $form_id フォームID.
	 * @return string 注意のHTML
	 */
	private function render_draft_notice( $form_id ) {
		$this->enqueue_public_style();

		$edit_url = add_query_arg(
			array(
				'page'    => 'formii-form-builder',
				'action'  => 'edit',
				'form_id' => absint( $form_id ),
			),
			admin_url( 'admin.php' )
		);

		return '<div class="formii-draft-notice" role="note">'
			. '<p class="formii-draft-notice__text">'
			. esc_html__( 'This form is a draft, so visitors cannot see it.', 'formii' )
			. ' <a href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Publish it in the form editor', 'formii' ) . '</a>'
			. '</p>'
			. '<p class="formii-draft-notice__meta">' . esc_html__( 'Only administrators can see this notice.', 'formii' ) . '</p>'
			. '</div>';
	}

	/**
	 * フォームデータを取得
	 *
	 * @since  1.0.0
	 * @access private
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
	 * フォーム設定をパース
	 *
	 * @since  1.0.0
	 * @access private
	 * @param  string $form_config_json JSON形式のフォーム設定.
	 * @return array パースされたフォーム設定
	 */
	private function parse_form_config( $form_config_json ) {
		$config = json_decode( $form_config_json, true );

		if ( json_last_error() !== JSON_ERROR_NONE ) {
			return array(
				'fields'   => array(),
				'settings' => array(),
			);
		}

		return $config;
	}

	/**
	 * フォームHTMLをレンダリング
	 *
	 * @since  1.0.0
	 * @access private
	 * @param  int    $form_id    フォームID.
	 * @param  string $form_name  フォーム名.
	 * @param  array  $form_config フォーム設定.
	 * @return string レンダリングされたHTML
	 */
	private function render_form_html( $form_id, $form_name, $form_config ) {
		// 出力バッファリング開始
		ob_start();

		// サンクスページ設定を取得
		$thanks_page_settings = Formii_Thanks_Page_Settings::get_settings( $form_id );

		// CSS/JSを読み込み（サンクスページ設定も渡す）
		$this->enqueue_form_assets( $form_id, $thanks_page_settings );

		// テンプレート変数を設定
		$fields   = isset( $form_config['fields'] ) ? $form_config['fields'] : array();
		$settings = isset( $form_config['settings'] ) ? $form_config['settings'] : array();

		// デフォルト設定。
		// 送信ボタン文言はビルダーが submitLabel で保存する（旧キー submitButtonText も後方互換で許容）。
		if ( isset( $settings['submitLabel'] ) && '' !== $settings['submitLabel'] ) {
			$submit_button_text = $settings['submitLabel'];
		} elseif ( isset( $settings['submitButtonText'] ) && '' !== $settings['submitButtonText'] ) {
			$submit_button_text = $settings['submitButtonText'];
		} else {
			$submit_button_text = __( 'Submit', 'formii' );
		}
		// 確認画面メッセージ（確認画面の説明として form-confirmation.php で使用）。
		$confirmation_message = isset( $settings['confirmationMessage'] ) && '' !== $settings['confirmationMessage']
			? $settings['confirmationMessage']
			: '';
		// 確認画面の有効・無効。キーがない既存フォームは、管理画面の表示に合わせて有効として扱う。
		$formii_confirmation_enabled = ! isset( $settings['enableConfirmation'] ) || wp_validate_boolean( $settings['enableConfirmation'] );

		// JS 無効時の通常 POST の送信結果（リダイレクト先で一度だけ表示する）
		$formii_result = Formii_Form_Handler::consume_submission_result( $form_id );

		// テンプレートファイルを読み込み
		if ( file_exists( FORMII_PLUGIN_DIR . 'public/partials/form-display.php' ) ) {
			include FORMII_PLUGIN_DIR . 'public/partials/form-display.php';
		} else {
			// フォールバック: 基本的なHTMLを生成
			$this->render_fallback_form( $form_id, $form_name, $fields, $submit_button_text );
		}

		// 出力バッファの内容を取得
		return ob_get_clean();
	}

	/**
	 * フォールバック用の基本的なフォームをレンダリング
	 *
	 * @since  1.0.0
	 * @access private
	 * @param  int    $form_id            フォームID.
	 * @param  string $form_name          フォーム名.
	 * @param  array  $fields             フィールド配列.
	 * @param  string $submit_button_text 送信ボタンテキスト.
	 */
	private function render_fallback_form( $form_id, $form_name, $fields, $submit_button_text ) {
		?>
		<div class="formii-form-container" id="formii-form-<?php echo esc_attr( $form_id ); ?>">
			<form class="formii-form" method="post" action="" data-form-id="<?php echo esc_attr( $form_id ); ?>">
				<?php
				// Nonceフィールド
				Formii_Nonce::field( 'submit_form_' . $form_id );

				// フォームID
				?>
				<input type="hidden" name="formii_form_id" value="<?php echo esc_attr( $form_id ); ?>">

				<?php if ( ! empty( $fields ) ) : ?>
					<?php foreach ( $fields as $field ) : ?>
						<?php $this->render_field_fallback( $field ); ?>
					<?php endforeach; ?>
				<?php else : ?>
					<p><?php esc_html_e( 'No form fields have been configured.', 'formii' ); ?></p>
				<?php endif; ?>

				<div class="formii-form-submit-wrapper">
					<button type="submit" class="formii-form-submit">
						<?php echo esc_html( $submit_button_text ); ?>
					</button>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * フォールバック用のフィールドをレンダリング
	 *
	 * @since  1.0.0
	 * @access private
	 * @param  array $field フィールド設定.
	 */
	private function render_field_fallback( $field ) {
		$field_id    = isset( $field['id'] ) ? sanitize_key( $field['id'] ) : '';
		$field_type  = isset( $field['type'] ) ? sanitize_text_field( $field['type'] ) : 'text';
		$field_label = isset( $field['label'] ) ? sanitize_text_field( $field['label'] ) : '';
		$field_name  = isset( $field['name'] ) ? sanitize_key( $field['name'] ) : $field_id;
		$is_required = isset( $field['required'] ) && $field['required'];
		$placeholder = isset( $field['placeholder'] ) ? sanitize_text_field( $field['placeholder'] ) : '';

		// 未登録の型（Pro 無効化後に残った file など）は描画しない（form-display.php と同じ判定）。
		if ( ! Formii_Plan_Limits::is_field_type_registered( $field_type ) ) {
			return;
		}

		?>
		<div class="formii-form-field" data-field-id="<?php echo esc_attr( $field_id ); ?>">
			<label class="formii-form-label" for="<?php echo esc_attr( $field_id ); ?>">
				<?php echo esc_html( $field_label ); ?>
				<?php if ( $is_required ) : ?>
					<span class="required" aria-label="<?php esc_attr_e( 'Required', 'formii' ); ?>">*</span>
				<?php endif; ?>
			</label>

			<?php if ( $field_type === 'textarea' ) : ?>
				<textarea
					id="<?php echo esc_attr( $field_id ); ?>"
					name="<?php echo esc_attr( $field_name ); ?>"
					class="formii-form-textarea"
					placeholder="<?php echo esc_attr( $placeholder ); ?>"
					<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
					rows="5"
				></textarea>
			<?php elseif ( $field_type === 'select' ) : ?>
				<select
					id="<?php echo esc_attr( $field_id ); ?>"
					name="<?php echo esc_attr( $field_name ); ?>"
					class="formii-form-select"
					<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
				>
					<option value=""><?php esc_html_e( 'Please select', 'formii' ); ?></option>
					<?php
					if ( isset( $field['options'] ) && is_array( $field['options'] ) ) {
						foreach ( $field['options'] as $option ) {
							$option_value = isset( $option['value'] ) ? sanitize_text_field( $option['value'] ) : '';
							$option_label = isset( $option['label'] ) ? sanitize_text_field( $option['label'] ) : $option_value;
							echo '<option value="' . esc_attr( $option_value ) . '">' . esc_html( $option_label ) . '</option>';
						}
					}
					?>
				</select>
			<?php else : ?>
				<input
					type="<?php echo esc_attr( $field_type ); ?>"
					id="<?php echo esc_attr( $field_id ); ?>"
					name="<?php echo esc_attr( $field_name ); ?>"
					class="formii-form-input"
					placeholder="<?php echo esc_attr( $placeholder ); ?>"
					<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
				>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * JS 無効時の送信完了パネルだけを描画する（受付終了後に完了メッセージを見せるため）
	 *
	 * form-display.php が送信成功時に出すパネルと同じマークアップ。
	 *
	 * @since  1.5.0
	 * @access private
	 * @param  int    $form_id フォーム ID.
	 * @param  string $message 完了メッセージ.
	 * @param  string $notice  自動返信を止めたときのお知らせ（無ければ空文字）.
	 * @return string HTML.
	 */
	private function render_success_html( $form_id, $message, $notice = '' ) {
		if ( '' === $message ) {
			$message = __( 'Your inquiry has been received.', 'formii' );
		}
		return sprintf(
			'<div class="formii-form-container" id="formii-form-%1$d" data-form-id="%1$d"><div class="formii-form-success" role="alert" aria-live="polite"><p>%2$s</p>%3$s</div></div>',
			(int) $form_id,
			esc_html( $message ),
			'' !== $notice ? '<div class="formii-form-notice">' . esc_html( $notice ) . '</div>' : ''
		);
	}

	/**
	 * 公開フォームの CSS を読み込む（締め切りの文言だけを出すときにも使う）
	 *
	 * @since  1.5.0
	 * @access private
	 */
	private function enqueue_public_style() {
		if ( wp_style_is( 'formii-public', 'enqueued' ) ) {
			return;
		}
		$css_path = FORMII_PLUGIN_DIR . 'public/css/formii-public.css';
		$css_ver  = file_exists( $css_path ) ? (string) filemtime( $css_path ) : FORMII_VERSION;
		wp_enqueue_style(
			'formii-public',
			FORMII_PLUGIN_URL . 'public/css/formii-public.css',
			array(),
			$css_ver
		);
	}

	/**
	 * フォーム用のアセット（CSS/JS）を読み込み
	 *
	 * @since  1.0.0
	 * @access private
	 * @param  int   $form_id              フォームID
	 * @param  array $thanks_page_settings サンクスページ設定
	 */
	private function enqueue_form_assets( $form_id = 0, $thanks_page_settings = array() ) {
		// CSS
		$this->enqueue_public_style();

		// reCAPTCHA（Google への外部通信）は Formii Pro が読み込む。無料コアは外部通信を行わない。

		// JS
		if ( ! wp_script_is( 'formii-public', 'enqueued' ) ) {
			$dependencies = array( 'jquery' );

			// アセット更新時に確実に再取得させるため filemtime をバージョンに用いる。
			$js_path = FORMII_PLUGIN_DIR . 'public/js/formii-public.js';
			$js_ver  = file_exists( $js_path ) ? (string) filemtime( $js_path ) : FORMII_VERSION;
			wp_enqueue_script(
				'formii-public',
				FORMII_PLUGIN_URL . 'public/js/formii-public.js',
				$dependencies,
				$js_ver,
				true
			);

			// REST API情報とサンクスページ設定をローカライズ
			$localize_data = array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'restUrl' => rest_url( 'formii/v1/' ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					// エラーモーダルのタイトル（送信時バリデーションエラー等）。
					'errorTitle'         => __( 'Error', 'formii' ),
					// 通信失敗・応答が読めないときのエラーモーダル本文。
					'genericError'       => __( 'An error occurred. Please try again.', 'formii' ),
					// 入力確認付きメールのクライアント側一致ヒント（サーバでも検証）。
					'emailMismatch'      => __( 'Email addresses do not match.', 'formii' ),
					/* translators: date format for the birthdate confirmation — %y = year, %m = month, %d = day. */
					'birthdateFormat'    => __( '%y-%m-%d', 'formii' ),
					// クライアント側フィールド検証メッセージ（%d はプレースホルダ）。
					'required'           => __( 'This field is required', 'formii' ),
					'invalidEmail'       => __( 'Invalid email address format.', 'formii' ),
					'invalidUrl'         => __( 'Invalid URL format.', 'formii' ),
					'invalidTel'         => __( 'Invalid phone number format.', 'formii' ),
					'invalidNumber'      => __( 'Please enter a number.', 'formii' ),
					'invalidFormat'      => __( 'Invalid input format', 'formii' ),
					'invalidKatakana'    => __( 'Please enter in full-width katakana.', 'formii' ),
					'invalidHiragana'    => __( 'Please enter in full-width hiragana.', 'formii' ),
					// 生年月日を一部だけ選んだとき（任意欄でも不完全な日付は送らせない）。
					'incompleteDate'     => __( 'Please select the year, month, and day.', 'formii' ),
					// 確認画面の同意チェック表示（メール・問い合わせ詳細と同じ文言）。
					'agreed'             => __( 'Agreed', 'formii' ),
					// 数値・日付の範囲と、確認入力の一致（Formii Pro の高度フィールドが出力する属性を検証する）。
					/* translators: %s: 最小値 */
					'numberMin'          => __( 'Please enter a number greater than or equal to %s', 'formii' ),
					/* translators: %s: 最大値 */
					'numberMax'          => __( 'Please enter a number less than or equal to %s', 'formii' ),
					/* translators: %s: 選べる最初の日付 */
					'dateMin'            => __( 'Please enter a date on or after %s', 'formii' ),
					/* translators: %s: 選べる最後の日付 */
					'dateMax'            => __( 'Please enter a date on or before %s', 'formii' ),
					'confirmMismatch'    => __( 'The values do not match. Please re-enter.', 'formii' ),
					/* translators: %d: 最小文字数 */
					'minLength'          => __( 'Please enter at least %d characters', 'formii' ),
					/* translators: %d: 最大文字数 */
					'maxLength'          => __( 'Please enter no more than %d characters', 'formii' ),
					/* translators: %d: 最大ファイルサイズ（MB） */
					'fileTooLarge'       => __( 'File size must be less than %dMB.', 'formii' ),
					'fileTypeNotAllowed' => __( 'This file type is not allowed.', 'formii' ),
					// 受付期間外・定員到達でフォームを文言に差し替えるとき（Formii Pro の受付期間・定員）。
					'formClosed'         => Formii_Form_Availability::fallback_message(),
					'notSent'            => __( 'Your entry has not been sent.', 'formii' ),
				),
			);

			wp_localize_script(
				'formii-public',
				'formiiPublic',
				$localize_data
			);
		}

		// サンクスページ設定はフォームごとに異なるため、スクリプトのエンキュー
		// 判定（初回のみ true）の外で毎回注入する。これにより同一ページに複数の
		// フォームを設置しても、各フォームの設定が formiiPublic.thanksPageSettings
		// にマージされ、2つ目以降のリダイレクト/メッセージ設定が失われない。
		if ( $form_id > 0 && ! empty( $thanks_page_settings ) ) {
			$per_form = array(
				$form_id => array(
					'type'    => isset( $thanks_page_settings['type'] ) ? $thanks_page_settings['type'] : 'message',
					'url'     => isset( $thanks_page_settings['url'] ) ? esc_url( $thanks_page_settings['url'] ) : '',
					'message' => isset( $thanks_page_settings['message'] ) ? wp_kses_post( $thanks_page_settings['message'] ) : '',
				),
			);
			wp_add_inline_script(
				'formii-public',
				'window.formiiPublic = window.formiiPublic || {};'
				. 'window.formiiPublic.thanksPageSettings = Object.assign('
				. 'window.formiiPublic.thanksPageSettings || {}, '
				. wp_json_encode( $per_form ) . ');',
				'before'
			);
		}
	}

	/**
	 * エラーメッセージをレンダリング
	 *
	 * @since  1.0.0
	 * @access private
	 * @param  string $message エラーメッセージ.
	 * @return string レンダリングされたエラーHTML
	 */
	private function render_error( $message ) {
		// 管理者のみエラーを表示
		if ( ! current_user_can( 'manage_options' ) ) {
			return '';
		}

		return sprintf(
			'<div class="formii-form-error" role="alert" style="padding: 15px; background: #fee; border: 1px solid #c33; border-radius: 4px; color: #c33;">
				<strong>%s</strong> %s
			</div>',
			esc_html__( 'Formii Error:', 'formii' ),
			esc_html( $message )
		);
	}
}
