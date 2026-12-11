<?php
/**
 * メール通知クラス
 *
 * お問い合わせ送信時のメール通知を処理します。
 * - 管理者への通知メール
 * - 送信者への自動返信メール（フォームごとに設定可能）
 *
 * @package    Formii
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @subpackage Formii/includes
 * @since      1.0.0
 */

// 直接アクセス禁止
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * メール通知クラス
 *
 * @since 1.0.0
 */
class Formii_Email_Notification {

	/**
	 * 現在送信中メールのプレーンテキスト代替本文（multipart/alternative 用）。
	 *
	 * wp_mail 直前にセットし、phpmailer_init フックで PHPMailer の AltBody へ渡す。
	 * 送信後は空文字へリセットする。
	 *
	 * @since 1.5.0
	 * @var string
	 */
	private static $current_plain_text = '';

	/**
	 * 直前の送信で、自動返信を上限のために送らなかったか
	 *
	 * 送信処理（Formii_Form_Handler）が完了画面にその旨を出すために読む。
	 *
	 * @var bool
	 */
	private static $auto_reply_limited = false;

	/**
	 * インスタンスを初期化
	 *
	 * @since 1.0.0
	 */
	public static function init() {
		// お問い合わせ送信時のフックを登録
		add_action( 'formii_inquiry_submitted', array( __CLASS__, 'handle_inquiry_submitted' ), 10, 3 );

		// HTML メールにプレーンテキスト代替を付与（multipart/alternative 化）。
		// テキスト専用クライアントでの可読性と、迷惑メール判定の回避（到達率向上）を狙う。
		add_action( 'phpmailer_init', array( __CLASS__, 'maybe_set_plain_text_alt' ) );
	}

	/**
	 * 送信中メールにプレーンテキスト代替本文（AltBody）を設定する。
	 *
	 * PHPMailer は Body が HTML かつ AltBody が非空のとき自動的に
	 * multipart/alternative として送信するため、HTML 非対応の受信環境でも
	 * テキスト版が正しく表示される。
	 *
	 * @since 1.5.0
	 * @param PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer インスタンス.
	 * @return void
	 */
	public static function maybe_set_plain_text_alt( $phpmailer ) {
		if ( '' !== self::$current_plain_text ) {
			// AltBody は PHPMailer 由来のプロパティ名のため snake_case 規約の対象外。
			$phpmailer->AltBody = self::$current_plain_text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}
	}

	/**
	 * お問い合わせ送信時のハンドラー
	 *
	 * @since 1.0.0
	 * @param int   $inquiry_id      問い合わせID
	 * @param int   $form_id         フォームID
	 * @param array $submission_data 送信データ
	 */
	public static function handle_inquiry_submitted( $inquiry_id, $form_id, $submission_data ) {
		self::$auto_reply_limited = false;

		// フォーム設定を取得
		$form_config = self::get_form_config( $form_id );

		// 管理者通知メールを送信（全体設定の「通知」が OFF の場合は送らない）。
		if ( self::is_admin_notification_enabled() ) {
			self::send_admin_notification( $inquiry_id, $form_id, $submission_data, $form_config );
		}

		// 自動返信メールを送信（フォーム設定で有効な場合）。
		// 自動返信は無料コアの標準機能のためプランゲートは行わない（WB-05）。
		if ( self::is_auto_reply_enabled( $form_config ) ) {
			self::send_auto_reply( $inquiry_id, $form_id, $submission_data, $form_config );
		}
	}

	/**
	 * 全体設定で管理者通知が有効かを判定する
	 *
	 * キーが無い場合（新規インストール・旧バージョンからの更新）は有効として扱い、
	 * 設定画面（SettingsPage.jsx）の既定値の解釈と揃える。
	 *
	 * @since 1.0.0
	 * @return bool 管理者通知を送る場合は true。
	 */
	private static function is_admin_notification_enabled(): bool {
		$settings = get_option( 'formii_settings', array() );

		if ( ! is_array( $settings ) || ! isset( $settings['enable_notifications'] ) ) {
			return true;
		}

		return false !== rest_sanitize_boolean( $settings['enable_notifications'] );
	}

	/**
	 * 自動返信メールに「Powered by Formii」を表示するかを判定する
	 *
	 * 表示は利用者が設定画面で選んだ場合だけ（WordPress.org ガイドライン 10）。
	 * 保存値が無いサイト（新規インストール・旧バージョンからの更新）は表示しない。
	 *
	 * @since 1.0.0
	 * @return bool 表示する場合は true。
	 */
	private static function is_branding_enabled(): bool {
		$settings = get_option( 'formii_settings', array() );
		$enabled  = is_array( $settings )
			&& ! empty( $settings['email_show_branding'] )
			&& false !== rest_sanitize_boolean( $settings['email_show_branding'] );

		/**
		 * 自動返信メールのブランディングフッター（Powered by Formii）を表示するか。
		 *
		 * 初期値は設定 email_show_branding（保存値が無ければ false）。
		 *
		 * @since 1.0.0
		 * @param bool $enabled 表示するなら true.
		 */
		return (bool) apply_filters( 'formii_email_show_branding', $enabled );
	}

	/**
	 * フォーム設定を取得
	 *
	 * @since 1.0.0
	 * @param int $form_id フォームID
	 * @return array フォーム設定
	 */
	public static function get_form_config( $form_id ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'formii_forms';
		$form       = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT form_config, form_name FROM {$table_name} WHERE id = %d",
				$form_id
			),
			ARRAY_A
		);

		if ( ! $form ) {
			return array();
		}

		$config              = json_decode( $form['form_config'], true );
		$config['form_name'] = $form['form_name'];

		return $config ? $config : array();
	}

	/**
	 * 自動返信が有効かどうかを確認
	 *
	 * フォーム設定のフラット構造（settings.enableAutoReply）と
	 * ネスト構造（emailNotification.autoReply.enabled）の両方をサポート
	 *
	 * @since 1.0.0
	 * @param array $form_config フォーム設定
	 * @return bool 自動返信が有効な場合はtrue
	 */
	public static function is_auto_reply_enabled( $form_config ) {
		// フラット構造（settings.enableAutoReply）を優先
		if ( isset( $form_config['settings']['enableAutoReply'] ) ) {
			return (bool) $form_config['settings']['enableAutoReply'];
		}

		// ネスト構造（emailNotification.autoReply.enabled）をフォールバック
		return isset( $form_config['emailNotification']['autoReply']['enabled'] )
			&& true === $form_config['emailNotification']['autoReply']['enabled'];
	}

	/**
	 * 管理者通知メールを送信
	 *
	 * @since 1.0.0
	 * @param int   $inquiry_id      問い合わせID
	 * @param int   $form_id         フォームID
	 * @param array $submission_data 送信データ
	 * @param array $form_config     フォーム設定
	 * @return bool 送信成功時はtrue
	 */
	public static function send_admin_notification( $inquiry_id, $form_id, $submission_data, $form_config ) {
		// 送信先メールアドレスを取得
		$admin_email = self::get_admin_email( $form_config );

		if ( empty( $admin_email ) ) {
			return false;
		}

		// 件名を取得
		$form_name = isset( $form_config['form_name'] ) ? $form_config['form_name'] : __( 'Contact', 'formii' );
		$subject   = self::get_admin_subject( $form_config, $form_name, $submission_data, $inquiry_id );

		// 送信者情報（Reply-To に入れるため改行を取り除く）
		$sender_name  = isset( $submission_data['sender_name'] ) ? Formii_Sanitizer::strip_line_breaks( $submission_data['sender_name'] ) : '';
		$sender_email = isset( $submission_data['sender_email'] ) ? Formii_Sanitizer::strip_line_breaks( $submission_data['sender_email'] ) : '';

		// メール本文を構築（HTML とプレーンテキスト代替の両方）
		$body = self::build_admin_email_body( $inquiry_id, $form_id, $form_name, $submission_data );
		$text = self::build_admin_email_text( $inquiry_id, $form_id, $form_name, $submission_data );

		// メールヘッダー
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
		);

		// 送信者のメールアドレスがある場合はReply-Toを設定
		if ( ! empty( $sender_email ) ) {
			// wp_mail はカンマで宛先を区切り、<> で表示名とアドレスを分けるため、名前に含まれる
			// これらの記号で Reply-To に別の宛先を足せないよう取り除く。
			$sender_name = trim( preg_replace( '/\s+/u', ' ', str_replace( array( ',', ';', '<', '>', '"' ), ' ', $sender_name ) ) );
			$reply_to    = '' !== $sender_name ? "{$sender_name} <{$sender_email}>" : $sender_email;
			$headers[]   = "Reply-To: {$reply_to}";
		}

		// フォームごとの CC・BCC（検証を通ったアドレスだけを付ける。空なら付けない）。
		$cc = self::get_admin_copy_recipients( $form_config, 'adminCc' );
		if ( '' !== $cc ) {
			$headers[] = "Cc: {$cc}";
		}
		$bcc = self::get_admin_copy_recipients( $form_config, 'adminBcc' );
		if ( '' !== $bcc ) {
			$headers[] = "Bcc: {$bcc}";
		}

		// フィルターフックで件名とメッセージをカスタマイズ可能に
		$subject = apply_filters( 'formii_admin_notification_subject', $subject, $inquiry_id, $form_id );
		$body    = apply_filters( 'formii_admin_notification_body', $body, $inquiry_id, $form_id, $submission_data );
		$headers = apply_filters( 'formii_admin_notification_headers', $headers, $inquiry_id, $form_id );

		// 宛先・件名はヘッダーに入るため、フィルター後に改行を取り除く（#106）。
		if ( is_string( $admin_email ) ) {
			$admin_email = Formii_Sanitizer::strip_line_breaks( $admin_email );
		}
		$subject = Formii_Sanitizer::strip_line_breaks( $subject );

		// プレーンテキスト代替も同じフィルターで拡張可能にする。
		$text = apply_filters( 'formii_admin_notification_text', $text, $inquiry_id, $form_id, $submission_data );

		// メール送信（phpmailer_init で AltBody を差し込むためテキストを一時保持）
		self::$current_plain_text = $text;
		$result                   = wp_mail( $admin_email, $subject, $body, $headers );
		self::$current_plain_text = '';

		// ログ記録（デバッグ用）
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			if ( $result ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- WP_DEBUG 有効時のみのデバッグログ.
				error_log( sprintf( '[Formii] Admin notification sent for inquiry #%d to %s', $inquiry_id, $admin_email ) );
			} else {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- WP_DEBUG 有効時のみのデバッグログ.
				error_log( sprintf( '[Formii] Failed to send admin notification for inquiry #%d', $inquiry_id ) );
			}
		}

		return $result;
	}

	/**
	 * 管理者メールアドレスを取得
	 *
	 * フォーム設定のフラット構造（settings.adminEmail）と
	 * ネスト構造（emailNotification.adminEmail.to）の両方をサポート
	 *
	 * @since 1.0.0
	 * @param array $form_config フォーム設定
	 * @return string メールアドレス
	 */
	private static function get_admin_email( $form_config ) {
		// フラット構造（settings.adminEmail）を優先
		if ( ! empty( $form_config['settings']['adminEmail'] ) ) {
			return $form_config['settings']['adminEmail'];
		}

		// ネスト構造（emailNotification.adminEmail.to）をフォールバック
		if ( ! empty( $form_config['emailNotification']['adminEmail']['to'] ) ) {
			return $form_config['emailNotification']['adminEmail']['to'];
		}

		// プラグイン設定から取得
		$settings = get_option( 'formii_settings', array() );
		if ( ! empty( $settings['admin_email'] ) ) {
			return $settings['admin_email'];
		}

		// WordPress管理者メールアドレスをフォールバック
		return get_option( 'admin_email' );
	}

	/**
	 * 管理者通知の CC または BCC の宛先を取得
	 *
	 * settings.adminCc / settings.adminBcc（カンマ区切り）から、改行を除いたうえで
	 * is_email() を通るアドレスだけを残して「, 」でつなぐ。1つも残らなければ空文字。
	 * 値はヘッダーに入るため、改行や不正な文字を含むアドレスはここで落とす（#106 と同じ方針）。
	 *
	 * @since 1.10.0
	 * @param array  $form_config フォーム設定.
	 * @param string $key         adminCc または adminBcc.
	 * @return string ヘッダーに入れる宛先。無ければ空文字.
	 */
	private static function get_admin_copy_recipients( $form_config, $key ) {
		$raw = isset( $form_config['settings'][ $key ] ) && is_string( $form_config['settings'][ $key ] )
			? $form_config['settings'][ $key ]
			: '';

		return implode( ', ', Formii_Sanitizer::sanitize_email_list( $raw ) );
	}

	/**
	 * フォームの項目から、差し込みに使うキーの一覧を返す
	 *
	 * 送信データ（inquiry_data）のキーと同じ規則にする（Formii_Form_Handler: name があれば
	 * sanitize_key( name )、無ければ sanitize_key( id )）。
	 *
	 * @since 1.10.0
	 * @param array $form_config フォーム設定.
	 * @return string[] 差し込みのキー.
	 */
	private static function get_field_placeholder_keys( $form_config ) {
		$keys = array();
		if ( empty( $form_config['fields'] ) || ! is_array( $form_config['fields'] ) ) {
			return $keys;
		}
		foreach ( $form_config['fields'] as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$id  = isset( $field['id'] ) ? sanitize_key( (string) $field['id'] ) : '';
			$key = isset( $field['name'] ) ? sanitize_key( (string) $field['name'] ) : $id;
			if ( '' !== $key ) {
				$keys[] = $key;
			}
		}
		return $keys;
	}

	/**
	 * 管理者通知の件名を取得
	 *
	 * 件名は settings.adminSubject（フォームの設定画面で入力）を使う。このキーが無いフォーム
	 * （設定画面で保存する前の古いフォーム）だけ、旧来の emailNotification.adminEmail.subject を使う。
	 * 差し込みは自動返信の本文と同じ apply_auto_reply_placeholders() で置き換える
	 * （{項目ID}・{name}・{email}・{form_name} など）。空で送られて送信データに無い項目の差し込みは
	 * 空文字にする。差し込んだ値の改行は半角スペースにする（ヘッダーに改行を入れないため）。
	 *
	 * @since 1.0.0
	 * @param array  $form_config     フォーム設定
	 * @param string $form_name       フォーム名
	 * @param array  $submission_data 送信データ
	 * @param int    $inquiry_id      問い合わせID
	 * @return string 件名
	 */
	private static function get_admin_subject( $form_config, $form_name, $submission_data = array(), $inquiry_id = 0 ) {
		$custom_subject = '';
		if ( isset( $form_config['settings'] ) && is_array( $form_config['settings'] ) && array_key_exists( 'adminSubject', $form_config['settings'] ) ) {
			$custom_subject = is_string( $form_config['settings']['adminSubject'] ) ? trim( $form_config['settings']['adminSubject'] ) : '';
		} elseif ( ! empty( $form_config['emailNotification']['adminEmail']['subject'] ) ) {
			$custom_subject = (string) $form_config['emailNotification']['adminEmail']['subject'];
		}

		if ( '' !== $custom_subject ) {
			$subject = self::apply_auto_reply_placeholders(
				$custom_subject,
				is_array( $submission_data ) ? $submission_data : array(),
				$form_name,
				get_bloginfo( 'name' ),
				$inquiry_id,
				$form_config
			);

			// 送信データに入らなかった項目（任意で空の項目、条件分岐で隠れた項目など）の差し込みを消す。
			$leftovers = array();
			foreach ( self::get_field_placeholder_keys( $form_config ) as $key ) {
				$leftovers[ '{' . $key . '}' ] = '';
			}
			if ( ! empty( $leftovers ) ) {
				$subject = strtr( $subject, $leftovers );
			}

			$subject = (string) preg_replace( '/[\r\n]+/', ' ', $subject );
		} else {
			// デフォルト件名
			/* translators: %s: フォーム名 */
			$subject = sprintf( __( '[%s] New inquiry received', 'formii' ), $form_name );
		}

		// 件名の冒頭にサイト名を付与し、メール一覧でどのサイト由来か識別しやすくする。
		// 既にサイト名で始まっている場合は二重付与しない。
		$site_name = get_bloginfo( 'name' );
		if ( '' !== $site_name && 0 !== strpos( $subject, '[' . $site_name . ']' ) ) {
			$subject = sprintf( '[%s] %s', $site_name, $subject );
		}

		return $subject;
	}

	/**
	 * 管理者通知メール本文を構築
	 *
	 * @since 1.0.0
	 * @param int    $inquiry_id      問い合わせID
	 * @param int    $form_id         フォームID
	 * @param string $form_name       フォーム名
	 * @param array  $submission_data 送信データ
	 * @return string メール本文（HTML）
	 */
	private static function build_admin_email_body( $inquiry_id, $form_id, $form_name, $submission_data ) {
		global $wpdb;

		$site_name    = get_bloginfo( 'name' );
		$sender_name  = isset( $submission_data['sender_name'] ) ? esc_html( $submission_data['sender_name'] ) : '';
		$sender_email = isset( $submission_data['sender_email'] ) ? esc_html( $submission_data['sender_email'] ) : '';
		$inquiry_data = isset( $submission_data['inquiry_data'] ) ? $submission_data['inquiry_data'] : array();

		$raw_sender_name     = isset( $submission_data['sender_name'] ) ? $submission_data['sender_name'] : '';
		$sender_name_display = self::resolve_sender_name_display( $inquiry_data, $raw_sender_name );

		/**
		 * 添付ファイル情報。ファイル添付は有料機能のため Formii Pro が
		 * `[ [ 'file_name' => ..., 'file_size' => ... ], ... ]` を返す（無料コアは空配列）。
		 *
		 * @since 1.3.0
		 * @param array $attachments 添付ファイル配列.
		 * @param int   $inquiry_id  問い合わせ ID.
		 */
		$attachments = apply_filters( 'formii_email_attachments', array(), $inquiry_id );

		// 管理画面の問い合わせ詳細ページURL
		$admin_url = admin_url( 'admin.php?page=formii-inquiries&action=view&id=' . $inquiry_id );

		// HTML本文を構築
		ob_start();
		?>
<!DOCTYPE html>
<html lang="ja">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
		<?php echo self::get_dark_mode_head(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 固定文字列のみ。 ?>
</head>
<body class="body" style="margin: 0; padding: 0; background-color: #f1f2f5; font-family: 'Hiragino Kaku Gothic ProN', 'Yu Gothic', Meiryo, sans-serif; line-height: 1.7; color: #0d253d; -webkit-font-smoothing: antialiased;">
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f1f2f5;">
		<tr>
			<td align="center" style="padding: 32px 16px;">
				<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width: 100%; max-width: 600px; background-color: #ffffff; border: 1px solid #e6e8ee; border-radius: 14px; overflow: hidden;">
					<!-- ヘッダーバー（インジゴ・唯一のアクセント面） -->
					<tr>
						<td bgcolor="#533afd" style="background-color: #533afd; background-image: radial-gradient(circle at 88% 6%, rgba(255, 255, 255, 0.16) 0%, rgba(255, 255, 255, 0) 42%), linear-gradient(135deg, #4a32df 0%, #533afd 46%, #6f5cf0 100%); padding: 28px 36px;">
							<div style="color: rgba(255, 255, 255, 0.75); font-size: 12px; font-weight: 600;">
								<span class="formii-blend-screen"><span class="formii-blend-difference"><?php echo esc_html( $site_name ); ?></span></span>
							</div>
							<div style="color: #ffffff; font-size: 20px; font-weight: 700; margin-top: 8px; line-height: 1.4;">
								<span class="formii-blend-screen"><span class="formii-blend-difference"><?php echo esc_html__( 'New inquiry received', 'formii' ); ?></span></span>
							</div>
						</td>
					</tr>
					<!-- 本文 -->
					<tr>
						<td style="padding: 30px 36px 8px;">
							<p style="margin: 0 0 24px; color: #64748d; font-size: 14px;">
								<?php /* translators: %s: form name */ echo esc_html( sprintf( __( 'An inquiry was submitted from the form "%s".', 'formii' ), $form_name ) ); ?>
							</p>

							<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse: collapse;">
								<tr>
									<th style="text-align: left; padding: 12px 0; border-bottom: 1px solid #eef0f3; color: #64748d; font-size: 13px; font-weight: 600; width: 34%; vertical-align: top;">
										<?php echo esc_html__( 'Inquiry ID', 'formii' ); ?>
									</th>
									<td style="padding: 12px 0 12px 16px; border-bottom: 1px solid #eef0f3; color: #0d253d; font-size: 14px; vertical-align: top;">
										#<?php echo esc_html( $inquiry_id ); ?>
									</td>
								</tr>
								<?php if ( $sender_name_display['show_row'] ) : ?>
								<tr>
									<th style="text-align: left; padding: 12px 0; border-bottom: 1px solid #eef0f3; color: #64748d; font-size: 13px; font-weight: 600; vertical-align: top;">
										<?php echo esc_html__( 'Sender name', 'formii' ); ?>
									</th>
									<td style="padding: 12px 0 12px 16px; border-bottom: 1px solid #eef0f3; color: #0d253d; font-size: 14px; vertical-align: top;">
										<?php echo esc_html( $sender_name ); ?>
									</td>
								</tr>
								<?php endif; ?>
								<tr>
									<th style="text-align: left; padding: 12px 0; border-bottom: 1px solid #eef0f3; color: #64748d; font-size: 13px; font-weight: 600; vertical-align: top;">
										<?php echo esc_html__( 'Email address', 'formii' ); ?>
									</th>
									<td style="padding: 12px 0 12px 16px; border-bottom: 1px solid #eef0f3; vertical-align: top;">
										<a href="mailto:<?php echo esc_attr( $sender_email ); ?>" style="color: #533afd; font-size: 14px; text-decoration: none;">
											<?php echo esc_html( $sender_email ); ?>
										</a>
									</td>
								</tr>
								<?php
								$raw_sender_email      = isset( $submission_data['sender_email'] ) ? $submission_data['sender_email'] : '';
								$sender_email_field_id = self::find_source_field_id( $inquiry_data, $raw_sender_email, array( 'email', 'email_confirm' ) );
								foreach ( $inquiry_data as $field_id => $entry ) :
									// 固定の行に出した送信者名・メールアドレスの取得元は、重複を避けるため除く。
									if ( in_array( $field_id, array( 'sender_name', 'sender_email' ), true ) || $field_id === $sender_email_field_id || $field_id === $sender_name_display['skip_field_id'] ) {
										continue;
									}
									// フィールド値は { label, value, type } 形式（Phase F 以降）。
									// 旧形式（スカラー）も後方互換で許容する。
									list( $field_label, $field_value ) = self::resolve_field_entry( $field_id, $entry );
									// 空欄フィールドは出力しない（確認画面と同様、可読性のため）。
									if ( self::is_empty_field_value( $field_value ) ) {
										continue;
									}
									?>
									<tr>
										<th style="text-align: left; padding: 12px 0; border-bottom: 1px solid #eef0f3; color: #64748d; font-size: 13px; font-weight: 600; vertical-align: top;"><?php echo esc_html( $field_label ); ?></th>
										<td style="padding: 12px 0 12px 16px; border-bottom: 1px solid #eef0f3; color: #0d253d; font-size: 14px; vertical-align: top; white-space: pre-wrap;"><?php echo esc_html( self::format_field_value( $field_value ) ); ?></td>
									</tr>
									<?php
								endforeach;
								?>
								<tr>
									<th style="text-align: left; padding: 12px 0; border-bottom: 1px solid #eef0f3; color: #64748d; font-size: 13px; font-weight: 600; vertical-align: top;">
										<?php echo esc_html__( 'Submission date', 'formii' ); ?>
									</th>
									<td style="padding: 12px 0 12px 16px; border-bottom: 1px solid #eef0f3; color: #0d253d; font-size: 14px; vertical-align: top;">
										<?php
										// 日付書式は翻訳可能にする（英語ロケール受信者に
										// 日本語書式が出ないように）。日本語翻訳で
										// 「Y年n月j日 H:i:s」を割り当てる。
										echo esc_html( wp_date( _x( 'Y-m-d H:i:s', 'email submission date format', 'formii' ) ) );
										?>
									</td>
								</tr>
								<?php if ( ! empty( $attachments ) ) : ?>
									<tr>
										<th style="text-align: left; padding: 12px 0; border-bottom: 1px solid #eef0f3; color: #64748d; font-size: 13px; font-weight: 600; vertical-align: top;">
											<?php echo esc_html__( 'Attachments', 'formii' ); ?>
										</th>
										<td style="padding: 12px 0 12px 16px; border-bottom: 1px solid #eef0f3; color: #0d253d; font-size: 14px; vertical-align: top;">
											<?php foreach ( $attachments as $attachment ) : ?>
												<div style="margin-bottom: 5px;">
													📎 <?php echo esc_html( $attachment['file_name'] ); ?>
													(<?php echo esc_html( number_format( $attachment['file_size'] / 1024, 2 ) ); ?> KB)
												</div>
											<?php endforeach; ?>
											<div style="margin-top: 8px; color: #64748d; font-size: 13px;">
												<?php echo esc_html__( 'Please view the attachment in the admin panel.', 'formii' ); ?>
											</div>
										</td>
									</tr>
								<?php endif; ?>
							</table>

							<!-- CTA（bulletproof ピルボタン） -->
							<table role="presentation" cellpadding="0" cellspacing="0" style="margin: 28px auto 8px;">
								<tr>
									<td style="border-radius: 9999px; background-color: #533afd;">
										<a href="<?php echo esc_url( $admin_url ); ?>" style="display: inline-block; padding: 13px 36px; color: #ffffff; font-size: 14px; font-weight: 700; text-decoration: none; border-radius: 9999px;">
											<span class="formii-blend-screen"><span class="formii-blend-difference"><?php echo esc_html__( 'View details in admin panel', 'formii' ); ?></span></span>
										</a>
									</td>
								</tr>
							</table>
						</td>
					</tr>
					<!-- フッター -->
					<tr>
						<td style="padding: 22px 36px; border-top: 1px solid #eef0f3; background-color: #fafbfc;">
							<p style="margin: 0; color: #9aa0ab; font-size: 12px; line-height: 1.7;">
								<?php echo esc_html__( 'This email was sent automatically.', 'formii' ); ?><br>
								<?php echo esc_html( $site_name ); ?> - <?php echo esc_url( home_url() ); ?>
							</p>
						</td>
					</tr>
				</table>
			</td>
		</tr>
	</table>
</body>
</html>
		<?php
		return ob_get_clean();
	}

	/**
	 * 送信者情報の取得元になった入力フィールドの ID を返す。
	 *
	 * 管理者通知は送信者名とメールアドレスを固定の行で出すため、同じ入力値を
	 * 項目一覧で繰り返さないよう取得元のフィールドを特定する。
	 * 値が同じでも別の項目は別項目として残すため、最初に一致したものだけを返す。
	 *
	 * @param array  $inquiry_data 送信データの項目一覧.
	 * @param string $value        エスケープ前の送信者情報の値.
	 * @param array  $types        取得元として探すフィールドの型.
	 * @return string|int|null フィールド ID。該当がなければ null.
	 */
	private static function find_source_field_id( $inquiry_data, $value, $types ) {
		if ( '' === (string) $value ) {
			return null;
		}

		foreach ( $inquiry_data as $field_id => $entry ) {
			if ( is_array( $entry )
				&& isset( $entry['type'], $entry['value'] )
				&& in_array( $entry['type'], $types, true )
				&& $value === $entry['value'] ) {
				return $field_id;
			}
		}

		return null;
	}

	/**
	 * 送信者名の固定の行と、項目一覧から除くフィールドを決める。
	 *
	 * name 型が取得元なら固定の行に表示し、取得元の項目の行を除く。
	 * text 型は会社名など氏名以外の場合もあるため、固定の行を表示せず、
	 * ラベル付きの項目の行を残す。取得元がなければ固定の行に表示する。
	 *
	 * @param array  $inquiry_data 送信データの項目一覧.
	 * @param string $sender_name  エスケープ前の送信者名.
	 * @return array{show_row: bool, skip_field_id: string|int|null} 表示方法.
	 */
	private static function resolve_sender_name_display( $inquiry_data, $sender_name ) {
		$field_id = self::find_source_field_id( $inquiry_data, $sender_name, array( 'name' ) );
		if ( null !== $field_id ) {
			return array(
				'show_row'      => true,
				'skip_field_id' => $field_id,
			);
		}

		$text_field_id = self::find_source_field_id( $inquiry_data, $sender_name, array( 'text' ) );
		// 予約キーは項目のループで必ず除かれるため、本文から値が消えないよう固定の行に残す。
		if ( null !== $text_field_id && ! in_array( $text_field_id, array( 'sender_name', 'sender_email' ), true ) ) {
			return array(
				'show_row'      => false,
				'skip_field_id' => null,
			);
		}

		return array(
			'show_row'      => true,
			'skip_field_id' => null,
		);
	}

	/**
	 * 管理者通知メールのプレーンテキスト版を構築する。
	 *
	 * HTML 本文と同じ内容を、multipart/alternative の text/plain パート用に
	 * 生成する。HTML 非対応の受信環境でも可読になる。
	 *
	 * @since 1.5.0
	 * @param int    $inquiry_id      問い合わせID.
	 * @param int    $form_id         フォームID.
	 * @param string $form_name       フォーム名.
	 * @param array  $submission_data 送信データ.
	 * @return string プレーンテキスト本文.
	 */
	private static function build_admin_email_text( $inquiry_id, $form_id, $form_name, $submission_data ) {
		$site_name    = get_bloginfo( 'name' );
		$sender_name  = isset( $submission_data['sender_name'] ) ? $submission_data['sender_name'] : '';
		$sender_email = isset( $submission_data['sender_email'] ) ? $submission_data['sender_email'] : '';
		$inquiry_data = isset( $submission_data['inquiry_data'] ) ? $submission_data['inquiry_data'] : array();
		$attachments  = apply_filters( 'formii_email_attachments', array(), $inquiry_id );
		$admin_url    = admin_url( 'admin.php?page=formii-inquiries&action=view&id=' . $inquiry_id );
		$rule         = str_repeat( '-', 40 );

		$lines   = array();
		$lines[] = $site_name;
		$lines[] = __( 'New inquiry received', 'formii' );
		$lines[] = '';
		/* translators: %s: form name */
		$lines[] = sprintf( __( 'An inquiry was submitted from the form "%s".', 'formii' ), $form_name );
		$lines[] = '';
		$lines[] = $rule;
		$lines[] = __( 'Inquiry ID', 'formii' ) . ': #' . $inquiry_id;

		$sender_name_display = self::resolve_sender_name_display( $inquiry_data, $sender_name );
		if ( $sender_name_display['show_row'] ) {
			$lines[] = __( 'Sender name', 'formii' ) . ': ' . $sender_name;
		}
		$lines[] = __( 'Email address', 'formii' ) . ': ' . $sender_email;

		$sender_email_field_id = self::find_source_field_id( $inquiry_data, $sender_email, array( 'email', 'email_confirm' ) );
		foreach ( $inquiry_data as $field_id => $entry ) {
			if ( in_array( $field_id, array( 'sender_name', 'sender_email' ), true ) || $field_id === $sender_email_field_id || $field_id === $sender_name_display['skip_field_id'] ) {
				continue;
			}
			list( $field_label, $field_value ) = self::resolve_field_entry( $field_id, $entry );
			if ( self::is_empty_field_value( $field_value ) ) {
				continue;
			}
			$lines[] = $field_label . ': ' . self::format_field_value( $field_value );
		}

		$lines[] = __( 'Submission date', 'formii' ) . ': ' . wp_date( _x( 'Y-m-d H:i:s', 'email submission date format', 'formii' ) );

		if ( ! empty( $attachments ) ) {
			$names = array();
			foreach ( $attachments as $attachment ) {
				$names[] = $attachment['file_name'];
			}
			$lines[] = __( 'Attachments', 'formii' ) . ': ' . implode( ', ', $names );
		}

		$lines[] = $rule;
		$lines[] = '';
		$lines[] = __( 'View details in admin panel', 'formii' ) . ':';
		$lines[] = $admin_url;
		$lines[] = '';
		$lines[] = __( 'This email was sent automatically.', 'formii' );
		$lines[] = $site_name . ' - ' . home_url();

		return implode( "\n", $lines );
	}

	/**
	 * 自動返信メールを送信
	 *
	 * @since 1.0.0
	 * @param int   $inquiry_id      問い合わせID
	 * @param int   $form_id         フォームID
	 * @param array $submission_data 送信データ
	 * @param array $form_config     フォーム設定
	 * @return bool 送信成功時はtrue
	 */
	public static function send_auto_reply( $inquiry_id, $form_id, $submission_data, $form_config ) {
		// 送信先（問い合わせ者のメールアドレス）
		$to_email = isset( $submission_data['sender_email'] ) ? $submission_data['sender_email'] : '';

		if ( empty( $to_email ) ) {
			return false;
		}

		// 同じ宛先への自動返信が上限に達していれば送らない（第三者宛てに送らせる踏み台化を防ぐ）。
		// 問い合わせの保存と管理者通知はこの判定の影響を受けない。
		if ( ! self::reserve_auto_reply_quota( $to_email ) ) {
			self::$auto_reply_limited = true;
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- WP_DEBUG 有効時のみのデバッグログ.
				error_log( sprintf( '[Formii] Auto-reply skipped for inquiry #%d: recipient limit reached', $inquiry_id ) );
			}
			return false;
		}

		// 自動返信設定を取得（フラット構造とネスト構造の両方をサポート）
		$auto_reply_config = self::get_auto_reply_config( $form_config );

		// 件名
		$subject = self::get_auto_reply_subject( $auto_reply_config, $form_config );

		// メール本文（HTML とプレーンテキスト代替の両方）
		$body = self::build_auto_reply_body( $inquiry_id, $form_id, $submission_data, $form_config, $auto_reply_config );
		$text = self::build_auto_reply_text( $inquiry_id, $form_id, $submission_data, $form_config, $auto_reply_config );

		// 送信者情報（From ヘッダーに入れるため改行を取り除く。#106）
		$from_name  = Formii_Sanitizer::strip_line_breaks( self::get_auto_reply_from_name( $auto_reply_config ) );
		$from_email = Formii_Sanitizer::strip_line_breaks( self::get_auto_reply_from_email( $auto_reply_config ) );

		// メールヘッダー
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
		);

		if ( ! empty( $from_name ) && ! empty( $from_email ) ) {
			$headers[] = "From: {$from_name} <{$from_email}>";
		}

		// フィルターフックでカスタマイズ可能に
		$subject = apply_filters( 'formii_auto_reply_subject', $subject, $inquiry_id, $form_id );
		$body    = apply_filters( 'formii_auto_reply_body', $body, $inquiry_id, $form_id, $submission_data );
		$headers = apply_filters( 'formii_auto_reply_headers', $headers, $inquiry_id, $form_id );

		// 件名はヘッダーに入るため、フィルター後に改行を取り除く（#106）。
		$subject = Formii_Sanitizer::strip_line_breaks( $subject );

		// プレーンテキスト代替も同じフィルターで拡張可能にする。
		$text = apply_filters( 'formii_auto_reply_text', $text, $inquiry_id, $form_id, $submission_data );

		// メール送信（phpmailer_init で AltBody を差し込むためテキストを一時保持）
		self::$current_plain_text = $text;
		$result                   = wp_mail( $to_email, $subject, $body, $headers );
		self::$current_plain_text = '';

		// ログ記録（デバッグ用）
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			if ( $result ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- WP_DEBUG 有効時のみのデバッグログ.
				error_log( sprintf( '[Formii] Auto-reply sent for inquiry #%d to %s', $inquiry_id, $to_email ) );
			} else {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- WP_DEBUG 有効時のみのデバッグログ.
				error_log( sprintf( '[Formii] Failed to send auto-reply for inquiry #%d', $inquiry_id ) );
			}
		}

		return $result;
	}

	/**
	 * 直前の送信で自動返信を上限のために送らなかった場合、完了画面に出す文言を返す
	 *
	 * @since 1.6.0
	 * @return string 文言。自動返信を止めていなければ空文字.
	 */
	public static function get_auto_reply_limited_notice() {
		if ( ! self::$auto_reply_limited ) {
			return '';
		}

		return self::get_auto_reply_limited_notice_text();
	}

	/**
	 * 自動返信を上限のために送らなかったときの文言を返す（サンクスページの [formii_notice] でも使う）
	 *
	 * @since 1.6.0
	 * @return string 文言.
	 */
	public static function get_auto_reply_limited_notice_text() {
		/**
		 * 自動返信を上限のために送らなかったとき、完了画面に出す文言。
		 *
		 * @since 1.6.0
		 * @param string $notice 文言.
		 */
		return (string) apply_filters(
			'formii_auto_reply_limited_notice',
			__( 'Your inquiry has been sent. However, because many inquiries were received in a short period, the confirmation email (auto-reply) was not sent for security reasons.', 'formii' )
		);
	}

	/**
	 * 自動返信の送信枠を1通分確保する
	 *
	 * 公開フォームは誰でも任意のメールアドレスを入力できるため、第三者宛てに自動返信を
	 * 繰り返し送らせることができる。宛先ごと（既定 10通/日）とサイト全体（既定 200通/時）の
	 * 2つの枠で数え、どちらかが上限なら false を返す。問い合わせの受付自体は止めない
	 * （受付を止める上限は、攻撃者が枠を埋めて正規の問い合わせを妨げる手段になるため）。
	 *
	 * @since 1.6.0
	 * @param string $to_email 自動返信の宛先.
	 * @return bool 送信してよい場合は true。
	 */
	private static function reserve_auto_reply_quota( $to_email ) {
		$buckets = array(
			array(
				'key'    => 'formii_ar_quota_' . md5( self::normalize_quota_email( $to_email ) ),
				/**
				 * 同じ宛先へ送る自動返信の上限数。0 以下で上限なし。
				 *
				 * @since 1.6.0
				 * @param int    $limit    上限数（既定 10）.
				 * @param string $to_email 宛先.
				 */
				'limit'  => (int) apply_filters( 'formii_auto_reply_recipient_limit', 10, $to_email ),
				/**
				 * 宛先ごとの上限を数える期間（秒）。
				 *
				 * @since 1.6.0
				 * @param int $window 期間（既定 1 日）.
				 */
				'window' => (int) apply_filters( 'formii_auto_reply_recipient_window', DAY_IN_SECONDS ),
			),
			array(
				'key'    => 'formii_ar_quota_site',
				/**
				 * サイト全体で送る自動返信の上限数。0 以下で上限なし。
				 *
				 * @since 1.6.0
				 * @param int $limit 上限数（既定 200）.
				 */
				'limit'  => (int) apply_filters( 'formii_auto_reply_site_limit', 200 ),
				/**
				 * サイト全体の上限を数える期間（秒）。
				 *
				 * @since 1.6.0
				 * @param int $window 期間（既定 1 時間）.
				 */
				'window' => (int) apply_filters( 'formii_auto_reply_site_window', HOUR_IN_SECONDS ),
			),
		);

		$now     = time();
		$entries = array();
		foreach ( $buckets as $i => $bucket ) {
			if ( $bucket['limit'] <= 0 ) {
				continue;
			}
			$window = max( 60, $bucket['window'] );
			$entry  = get_transient( $bucket['key'] );

			// 期間の起点を値に持たせ、送るたびに期限を延ばさない（固定ウィンドウ）。
			// 期限を transient のタイムアウトから読まないので、外部オブジェクトキャッシュでも同じに動く。
			if ( ! is_array( $entry ) || ! isset( $entry['count'], $entry['start'] ) || ( $now - (int) $entry['start'] ) >= $window ) {
				$entry = array(
					'count' => 0,
					'start' => $now,
				);
			}

			// どれか1つでも上限なら、どの枠も減らさずに断る。
			if ( (int) $entry['count'] >= $bucket['limit'] ) {
				return false;
			}
			$entries[ $i ] = array( $entry, $window );
		}

		foreach ( $entries as $i => $pair ) {
			list( $entry, $window ) = $pair;
			$entry['count']         = (int) $entry['count'] + 1;
			set_transient( $buckets[ $i ]['key'], $entry, max( 1, $window - ( $now - (int) $entry['start'] ) ) );
		}

		return true;
	}

	/**
	 * 宛先の上限を数えるために、同じ受信箱に届く表記をまとめる
	 *
	 * 小文字化・前後の空白の除去に加え、ローカル部の「+」以降（サブアドレス）を落とす。
	 * Gmail はローカル部のドットも無視するため、gmail.com・googlemail.com ではドットも除く。
	 *
	 * @since 1.6.0
	 * @param string $email メールアドレス.
	 * @return string 数える単位の文字列.
	 */
	private static function normalize_quota_email( $email ) {
		$email = strtolower( trim( (string) $email ) );
		$at    = strrpos( $email, '@' );
		if ( false === $at ) {
			return $email;
		}

		$local  = substr( $email, 0, $at );
		$domain = substr( $email, $at + 1 );

		$plus = strpos( $local, '+' );
		if ( false !== $plus ) {
			$local = substr( $local, 0, $plus );
		}
		if ( 'gmail.com' === $domain || 'googlemail.com' === $domain ) {
			$local  = str_replace( '.', '', $local );
			$domain = 'gmail.com';
		}

		return $local . '@' . $domain;
	}

	/**
	 * 自動返信設定を取得
	 *
	 * フラット構造（settings.autoReplySubject等）と
	 * ネスト構造（emailNotification.autoReply）の両方をサポート
	 *
	 * @since 1.0.0
	 * @param array $form_config フォーム設定
	 * @return array 自動返信設定
	 */
	public static function get_auto_reply_config( $form_config ) {
		$settings = isset( $form_config['settings'] ) ? $form_config['settings'] : array();

		// フラット構造から設定を構築
		$config = array(
			'subject'   => isset( $settings['autoReplySubject'] ) ? $settings['autoReplySubject'] : '',
			'heading'   => isset( $settings['autoReplyHeading'] ) ? $settings['autoReplyHeading'] : '',
			'body'      => isset( $settings['autoReplyBody'] ) ? $settings['autoReplyBody'] : '',
			'closing'   => isset( $settings['autoReplyClosing'] ) ? $settings['autoReplyClosing'] : '',
			'fromName'  => isset( $settings['autoReplyFromName'] ) ? $settings['autoReplyFromName'] : '',
			'fromEmail' => isset( $settings['autoReplyFromEmail'] ) ? $settings['autoReplyFromEmail'] : '',
		);

		// ネスト構造からのマージ（フラット構造が空の場合はネスト構造を使用）
		if ( isset( $form_config['emailNotification']['autoReply'] ) ) {
			$nested = $form_config['emailNotification']['autoReply'];
			if ( empty( $config['subject'] ) && ! empty( $nested['subject'] ) ) {
				$config['subject'] = $nested['subject'];
			}
			if ( empty( $config['heading'] ) && ! empty( $nested['heading'] ) ) {
				$config['heading'] = $nested['heading'];
			}
			if ( empty( $config['body'] ) && ! empty( $nested['body'] ) ) {
				$config['body'] = $nested['body'];
			}
			if ( empty( $config['closing'] ) && ! empty( $nested['closing'] ) ) {
				$config['closing'] = $nested['closing'];
			}
			if ( empty( $config['fromName'] ) && ! empty( $nested['fromName'] ) ) {
				$config['fromName'] = $nested['fromName'];
			}
			if ( empty( $config['fromEmail'] ) && ! empty( $nested['fromEmail'] ) ) {
				$config['fromEmail'] = $nested['fromEmail'];
			}
		}

		return $config;
	}

	/**
	 * 自動返信の件名を取得
	 *
	 * @since 1.0.0
	 * @param array $auto_reply_config 自動返信設定
	 * @param array $form_config       フォーム設定
	 * @return string 件名
	 */
	public static function get_auto_reply_subject( $auto_reply_config, $form_config ) {
		if ( ! empty( $auto_reply_config['subject'] ) ) {
			$subject   = $auto_reply_config['subject'];
			$form_name = isset( $form_config['form_name'] ) ? $form_config['form_name'] : '';
			$site_name = get_bloginfo( 'name' );

			// プレースホルダーを置換
			$subject = str_replace( '{form_name}', $form_name, $subject );
			$subject = str_replace( '{site_name}', $site_name, $subject );
		} else {
			// デフォルト件名
			$subject = __( 'Thank you for your inquiry', 'formii' );
		}

		// 件名の冒頭にサイト名を付与し、管理者通知と体裁を揃える。
		// 既にサイト名で始まっている場合は二重付与しない。
		$site_name = get_bloginfo( 'name' );
		if ( '' !== $site_name && 0 !== strpos( $subject, '[' . $site_name . ']' ) ) {
			$subject = sprintf( '[%s] %s', $site_name, $subject );
		}

		return $subject;
	}

	/**
	 * 自動返信の送信者名を取得
	 *
	 * @since 1.0.0
	 * @param array $auto_reply_config 自動返信設定
	 * @return string 送信者名
	 */
	public static function get_auto_reply_from_name( $auto_reply_config ) {
		if ( ! empty( $auto_reply_config['fromName'] ) ) {
			return $auto_reply_config['fromName'];
		}

		// プラグイン設定から取得
		$settings = get_option( 'formii_settings', array() );
		if ( ! empty( $settings['sender_name'] ) ) {
			return $settings['sender_name'];
		}

		// サイト名をフォールバック
		return get_bloginfo( 'name' );
	}

	/**
	 * 自動返信の送信元メールアドレスを取得
	 *
	 * @since 1.0.0
	 * @param array $auto_reply_config 自動返信設定
	 * @return string 送信元メールアドレス
	 */
	public static function get_auto_reply_from_email( $auto_reply_config ) {
		if ( ! empty( $auto_reply_config['fromEmail'] ) ) {
			return $auto_reply_config['fromEmail'];
		}

		// プラグイン設定から取得
		$settings = get_option( 'formii_settings', array() );
		if ( ! empty( $settings['sender_email'] ) ) {
			return $settings['sender_email'];
		}

		// WordPress管理者メールアドレスをフォールバック
		return get_option( 'admin_email' );
	}

	/**
	 * 自動返信メール本文を構築
	 *
	 * @since 1.0.0
	 * @param int   $inquiry_id        問い合わせID
	 * @param int   $form_id           フォームID
	 * @param array $submission_data   送信データ
	 * @param array $form_config       フォーム設定
	 * @param array $auto_reply_config 自動返信設定
	 * @return string メール本文（HTML）
	 */
	private static function build_auto_reply_body( $inquiry_id, $form_id, $submission_data, $form_config, $auto_reply_config ) {
		$site_name    = get_bloginfo( 'name' );
		$sender_name  = isset( $submission_data['sender_name'] ) ? esc_html( $submission_data['sender_name'] ) : '';
		$inquiry_data = isset( $submission_data['inquiry_data'] ) ? $submission_data['inquiry_data'] : array();
		$form_name    = isset( $form_config['form_name'] ) ? esc_html( $form_config['form_name'] ) : '';

		// カスタム本文がある場合
		$custom_body = isset( $auto_reply_config['body'] ) ? $auto_reply_config['body'] : '';

		// カスタム結び文がある場合（未設定時は既定の定型文を使用）
		$custom_closing = isset( $auto_reply_config['closing'] ) ? $auto_reply_config['closing'] : '';

		// HTML本文を構築
		ob_start();
		?>
<!DOCTYPE html>
<html lang="ja">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
		<?php echo self::get_dark_mode_head(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 固定文字列のみ。 ?>
</head>
<body class="body" style="margin: 0; padding: 0; background-color: #f1f2f5; font-family: 'Hiragino Kaku Gothic ProN', 'Yu Gothic', Meiryo, sans-serif; line-height: 1.8; color: #0d253d; -webkit-font-smoothing: antialiased;">
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f1f2f5;">
		<tr>
			<td align="center" style="padding: 32px 16px;">
				<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width: 100%; max-width: 600px; background-color: #ffffff; border: 1px solid #e6e8ee; border-radius: 14px; overflow: hidden;">
					<!-- ヘッダーバー（インジゴ・唯一のアクセント面） -->
					<tr>
						<td bgcolor="#533afd" style="background-color: #533afd; background-image: radial-gradient(circle at 88% 6%, rgba(255, 255, 255, 0.16) 0%, rgba(255, 255, 255, 0) 42%), linear-gradient(135deg, #4a32df 0%, #533afd 46%, #6f5cf0 100%); padding: 28px 36px;">
							<div style="color: rgba(255, 255, 255, 0.75); font-size: 12px; font-weight: 600;">
								<span class="formii-blend-screen"><span class="formii-blend-difference"><?php echo esc_html( $site_name ); ?></span></span>
							</div>
							<div style="color: #ffffff; font-size: 20px; font-weight: 700; margin-top: 8px; line-height: 1.4;">
								<span class="formii-blend-screen"><span class="formii-blend-difference"><?php echo esc_html( self::get_auto_reply_heading( $auto_reply_config, $submission_data, $form_name, $site_name, $inquiry_id, $form_config ) ); ?></span></span>
							</div>
						</td>
					</tr>
					<!-- 本文 -->
					<tr>
						<td style="padding: 30px 36px 8px;">
							<?php if ( ! empty( $sender_name ) ) : ?>
								<p style="margin: 0 0 18px; color: #0d253d; font-size: 15px; font-weight: 600;">
									<?php /* translators: %s: 送信者名 */ echo esc_html( sprintf( __( 'Dear %s', 'formii' ), $sender_name ) ); ?>
								</p>
							<?php endif; ?>

							<?php if ( ! empty( $custom_body ) ) : ?>
							<div style="margin: 0 0 24px; color: #0d253d; font-size: 14px;">
								<?php
								// プレースホルダーを置換し、まとめて nl2br( esc_html() ) で安全に出力。
								echo nl2br( esc_html( self::apply_auto_reply_placeholders( $custom_body, $submission_data, $form_name, $site_name, $inquiry_id, $form_config ) ) );
								?>
							</div>
						<?php else : ?>
							<p style="margin: 0 0 24px; color: #0d253d; font-size: 14px;">
								<?php echo esc_html__( 'Thank you very much for contacting us.', 'formii' ); ?><br>
								<?php echo esc_html__( 'We have received your inquiry with the following details.', 'formii' ); ?>
							</p>
						<?php endif; ?>

							<!-- 送信内容（淡グレーカードで本文と分離） -->
							<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f7f8fa; border: 1px solid #eef0f3; border-radius: 10px;">
								<tr>
									<td style="padding: 20px 22px;">
										<div style="margin: 0 0 8px; font-size: 12px; font-weight: 700; color: #64748d; letter-spacing: 0.02em;">
											<?php echo esc_html__( 'Submitted content', 'formii' ); ?>
										</div>
										<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse: collapse;">
											<?php
											foreach ( $inquiry_data as $field_id => $entry ) :
												if ( in_array( $field_id, array( 'sender_name', 'sender_email' ), true ) || self::is_hidden_field_entry( $entry ) ) {
													continue;
												}
												list( $field_label, $field_value ) = self::resolve_field_entry( $field_id, $entry );
												// 空欄フィールドは出力しない（確認画面と同様、可読性のため）。
												if ( self::is_empty_field_value( $field_value ) ) {
													continue;
												}
												?>
												<tr>
													<th style="text-align: left; padding: 10px 0; border-bottom: 1px solid #e6e8ee; color: #64748d; font-size: 13px; font-weight: 600; width: 34%; vertical-align: top;"><?php echo esc_html( $field_label ); ?></th>
													<td style="padding: 10px 0 10px 16px; border-bottom: 1px solid #e6e8ee; color: #0d253d; font-size: 14px; vertical-align: top; white-space: pre-wrap;"><?php echo esc_html( self::format_field_value( $field_value ) ); ?></td>
												</tr>
												<?php
											endforeach;
											?>
											<tr>
												<th style="text-align: left; padding: 10px 0 0; color: #64748d; font-size: 13px; font-weight: 600; vertical-align: top;">
													<?php echo esc_html__( 'Reference number', 'formii' ); ?>
												</th>
												<td style="padding: 10px 0 0 16px; color: #0d253d; font-size: 14px; vertical-align: top;">
													#<?php echo esc_html( $inquiry_id ); ?>
												</td>
											</tr>
										</table>
									</td>
								</tr>
							</table>

							<?php if ( ! empty( $custom_closing ) ) : ?>
								<p style="margin: 24px 0 4px; color: #0d253d; font-size: 14px;">
									<?php
									// カスタム結び文もプレースホルダー置換のうえ安全に出力。
									echo nl2br( esc_html( self::apply_auto_reply_placeholders( $custom_closing, $submission_data, $form_name, $site_name, $inquiry_id, $form_config ) ) );
									?>
								</p>
							<?php else : ?>
								<p style="margin: 24px 0 4px; color: #0d253d; font-size: 14px;">
									<?php echo esc_html__( 'We will review your inquiry and a representative will contact you shortly.', 'formii' ); ?><br>
									<?php echo esc_html__( 'Thank you for your patience.', 'formii' ); ?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<!-- フッター -->
					<tr>
						<td style="padding: 22px 36px; border-top: 1px solid #eef0f3; background-color: #fafbfc;">
							<p style="margin: 0; color: #9aa0ab; font-size: 12px; line-height: 1.7;">
								<?php echo esc_html__( 'This email was sent automatically. Please do not reply to this email.', 'formii' ); ?><br>
								<?php echo esc_html( $site_name ); ?> - <?php echo esc_url( home_url() ); ?>
							</p>
							<?php
							if ( self::is_branding_enabled() ) :
								?>
								<p style="margin: 12px 0 0; color: #9aa0ab; font-size: 11px;">
									<?php
									echo wp_kses_post(
										sprintf(
										/* translators: %s: Formii のリンク */
											__( 'Powered by %s', 'formii' ),
											'<a href="https://formii.net/" target="_blank" rel="noopener" style="color:#533afd;text-decoration:none;">Formii</a>'
										)
									);
									?>
								</p>
								<?php
							endif;
							?>
						</td>
					</tr>
				</table>
			</td>
		</tr>
	</table>
</body>
</html>
		<?php
		return ob_get_clean();
	}

	/**
	 * 自動返信メールのプレーンテキスト版を構築する。
	 *
	 * HTML 本文と同じ内容を text/plain パート用に生成する。カスタム本文・
	 * カスタム結び文のプレースホルダーも HTML 版と同様に置換する。
	 *
	 * @since 1.5.0
	 * @param int   $inquiry_id        問い合わせID.
	 * @param int   $form_id           フォームID.
	 * @param array $submission_data   送信データ.
	 * @param array $form_config       フォーム設定.
	 * @param array $auto_reply_config 自動返信設定.
	 * @return string プレーンテキスト本文.
	 */
	private static function build_auto_reply_text( $inquiry_id, $form_id, $submission_data, $form_config, $auto_reply_config ) {
		$site_name      = get_bloginfo( 'name' );
		$sender_name    = isset( $submission_data['sender_name'] ) ? $submission_data['sender_name'] : '';
		$inquiry_data   = isset( $submission_data['inquiry_data'] ) ? $submission_data['inquiry_data'] : array();
		$form_name      = isset( $form_config['form_name'] ) ? $form_config['form_name'] : '';
		$custom_body    = isset( $auto_reply_config['body'] ) ? $auto_reply_config['body'] : '';
		$custom_closing = isset( $auto_reply_config['closing'] ) ? $auto_reply_config['closing'] : '';
		$rule           = str_repeat( '-', 40 );

		$lines   = array();
		$lines[] = $site_name;
		$lines[] = self::get_auto_reply_heading( $auto_reply_config, $submission_data, $form_name, $site_name, $inquiry_id, $form_config );
		$lines[] = '';

		if ( '' !== $sender_name ) {
			/* translators: %s: 送信者名 */
			$lines[] = sprintf( __( 'Dear %s', 'formii' ), $sender_name );
			$lines[] = '';
		}

		if ( '' !== $custom_body ) {
			$lines[] = self::apply_auto_reply_placeholders( $custom_body, $submission_data, $form_name, $site_name, $inquiry_id, $form_config );
		} else {
			$lines[] = __( 'Thank you very much for contacting us.', 'formii' );
			$lines[] = __( 'We have received your inquiry with the following details.', 'formii' );
		}

		$lines[] = '';
		$lines[] = $rule;
		$lines[] = __( 'Submitted content', 'formii' );

		foreach ( $inquiry_data as $field_id => $entry ) {
			if ( in_array( $field_id, array( 'sender_name', 'sender_email' ), true ) || self::is_hidden_field_entry( $entry ) ) {
				continue;
			}
			list( $field_label, $field_value ) = self::resolve_field_entry( $field_id, $entry );
			if ( self::is_empty_field_value( $field_value ) ) {
				continue;
			}
			$lines[] = $field_label . ': ' . self::format_field_value( $field_value );
		}

		$lines[] = __( 'Reference number', 'formii' ) . ': #' . $inquiry_id;
		$lines[] = $rule;
		$lines[] = '';

		if ( '' !== $custom_closing ) {
			$lines[] = self::apply_auto_reply_placeholders( $custom_closing, $submission_data, $form_name, $site_name, $inquiry_id, $form_config );
		} else {
			$lines[] = __( 'We will review your inquiry and a representative will contact you shortly.', 'formii' );
			$lines[] = __( 'Thank you for your patience.', 'formii' );
		}

		$lines[] = '';
		$lines[] = __( 'This email was sent automatically. Please do not reply to this email.', 'formii' );
		$lines[] = $site_name . ' - ' . home_url();

		if ( self::is_branding_enabled() ) {
			$lines[] = '';
			/* translators: %s: Formii のリンク */
			$lines[] = sprintf( __( 'Powered by %s', 'formii' ), 'Formii (https://formii.net/)' );
		}

		return implode( "\n", $lines );
	}

	/**
	 * 自動返信メール上部の見出しを取得する。
	 *
	 * フォーム設定（autoReplyHeading）があればプレースホルダーを置換して返し、
	 * 未設定なら既定の「お問い合わせありがとうございます」を返す。
	 * 戻り値は未エスケープの生テキスト（呼び出し側でエスケープすること）。
	 *
	 * @since 1.3.0
	 * @param array  $auto_reply_config 自動返信設定.
	 * @param array  $submission_data   送信データ.
	 * @param string $form_name         フォーム名.
	 * @param string $site_name         サイト名.
	 * @param int    $inquiry_id        問い合わせ ID.
	 * @param array  $form_config       フォーム設定（項目の差し込み名を解決する）.
	 * @return string 見出し（生）.
	 */
	private static function get_auto_reply_heading( $auto_reply_config, $submission_data, $form_name, $site_name, $inquiry_id, $form_config = array() ) {
		$custom_heading = isset( $auto_reply_config['heading'] ) ? trim( (string) $auto_reply_config['heading'] ) : '';
		if ( '' === $custom_heading ) {
			return __( 'Thank you for your inquiry', 'formii' );
		}
		return self::apply_auto_reply_placeholders( $custom_heading, $submission_data, $form_name, $site_name, $inquiry_id, $form_config );
	}

	/**
	 * 自動返信テキスト内のプレースホルダーを実値へ置換する。
	 *
	 * 本文（autoReplyBody）と結び文（autoReplyClosing）で共通に使う。
	 * {name}/{email}/{message}（ビルダー案内の短縮形）に加え、後方互換の
	 * {sender_name}/{form_name}/{site_name}/{inquiry_id}/{field_id} を置換する。
	 * 戻り値は未エスケープの生テキスト（呼び出し側で nl2br( esc_html() ) すること）。
	 *
	 * @since 1.5.0
	 * @param string $template        置換対象テキスト.
	 * @param array  $submission_data 送信データ.
	 * @param string $form_name       フォーム名.
	 * @param string $site_name       サイト名.
	 * @param int    $inquiry_id      問い合わせ ID.
	 * @param array  $form_config     フォーム設定。渡すと、項目に付けた差し込み名（{お名前} など）も置換する.
	 * @return string 置換後テキスト（生）.
	 */
	public static function apply_auto_reply_placeholders( $template, $submission_data, $form_name, $site_name, $inquiry_id, $form_config = array() ) {
		$inquiry_data     = isset( $submission_data['inquiry_data'] ) ? $submission_data['inquiry_data'] : array();
		$raw_sender_name  = isset( $submission_data['sender_name'] ) ? (string) $submission_data['sender_name'] : '';
		$raw_sender_email = isset( $submission_data['sender_email'] ) ? (string) $submission_data['sender_email'] : '';

		// {message}: 最初の textarea フィールドの値（問い合わせ本文）。
		$raw_message = '';
		foreach ( $inquiry_data as $mfid => $mentry ) {
			$mtype = ( is_array( $mentry ) && isset( $mentry['type'] ) ) ? $mentry['type'] : '';
			if ( 'textarea' === $mtype ) {
				list( , $mval ) = self::resolve_field_entry( $mfid, $mentry );
				$raw_message    = self::format_field_value( $mval );
				break;
			}
		}

		// 置換表を1つにまとめ、strtr で1回だけ置き換える。順に str_replace をかけると、
		// 送信者が入力した値の中の「{...}」が後の置換で別の差し込みとして展開されてしまうため。
		$map = array(
			// ビルダーが案内する短縮プレースホルダー（{name}/{email}/{message}）。
			'{name}'        => $raw_sender_name,
			'{email}'       => $raw_sender_email,
			'{message}'     => $raw_message,
			// 従来のプレースホルダーも後方互換で置換。
			'{sender_name}' => $raw_sender_name,
			'{form_name}'   => (string) $form_name,
			'{site_name}'   => (string) $site_name,
			'{inquiry_id}'  => (string) $inquiry_id,
		);

		// 問い合わせデータのプレースホルダー（{field_id}）。上の名前と重なる項目は上を優先する（従来と同じ）。
		foreach ( $inquiry_data as $field_id => $entry ) {
			$token = '{' . $field_id . '}';
			if ( array_key_exists( $token, $map ) ) {
				continue;
			}
			list( , $field_value ) = self::resolve_field_entry( $field_id, $entry );
			$map[ $token ]         = self::format_field_value( $field_value );
		}

		// 項目に付けた差し込み名（{お名前} など）。送信データに無い項目（任意で空など）は空文字にする。
		// 上の名前と重なるものは上を優先する。
		foreach ( self::get_field_merge_tags( $form_config ) as $merge_tag => $data_key ) {
			$token = '{' . $merge_tag . '}';
			if ( array_key_exists( $token, $map ) ) {
				continue;
			}
			$value = '';
			if ( array_key_exists( $data_key, $inquiry_data ) ) {
				list( , $field_value ) = self::resolve_field_entry( $data_key, $inquiry_data[ $data_key ] );
				$value                 = self::format_field_value( $field_value );
			}
			$map[ $token ] = $value;
		}

		return strtr( (string) $template, $map );
	}

	/**
	 * 項目に付けた差し込み名と、送信データのキーの対応を返す。
	 *
	 * 差し込み名はフォームビルダーで項目ごとに付ける任意の名前（field.mergeTag）。
	 * 使える文字は文字・数字・「_」「-」で、50文字まで。形式の合わないものは無視する。
	 *
	 * @since 1.12.0
	 * @param array $form_config フォーム設定.
	 * @return array<string,string> 差し込み名 => 送信データのキー.
	 */
	private static function get_field_merge_tags( $form_config ) {
		$tags = array();
		if ( ! is_array( $form_config ) || empty( $form_config['fields'] ) || ! is_array( $form_config['fields'] ) ) {
			return $tags;
		}
		foreach ( $form_config['fields'] as $field ) {
			if ( ! is_array( $field ) || empty( $field['mergeTag'] ) || ! is_string( $field['mergeTag'] ) ) {
				continue;
			}
			$merge_tag = $field['mergeTag'];
			if ( ! preg_match( '/^[\p{L}\p{N}_-]{1,50}$/u', $merge_tag ) || isset( $tags[ $merge_tag ] ) ) {
				continue;
			}
			$id  = isset( $field['id'] ) ? sanitize_key( (string) $field['id'] ) : '';
			$key = isset( $field['name'] ) ? sanitize_key( (string) $field['name'] ) : $id;
			if ( '' !== $key ) {
				$tags[ $merge_tag ] = $key;
			}
		}
		return $tags;
	}

	/**
	 * inquiry_data の 1 エントリが隠しフィールドかどうかを判定する。
	 *
	 * 隠しフィールドは送信者に見せる項目ではないため、確認画面と同様に
	 * 自動返信メールの送信内容から除外する。管理者通知には残す。
	 *
	 * @since 1.3.0
	 * @param mixed $entry inquiry_data のエントリ（配列またはスカラー）.
	 * @return bool 隠しフィールドの場合 true.
	 */
	private static function is_hidden_field_entry( $entry ) {
		return is_array( $entry ) && isset( $entry['type'] ) && 'hidden' === $entry['type'];
	}

	/**
	 * inquiry_data の 1 エントリからラベルと値を解決する。
	 *
	 * Phase F 以降のフィールド値は { label, value, type } 形式で保存される。
	 * 旧形式（field_id => スカラー値）も後方互換で許容する。
	 *
	 * @since 1.4.0
	 * @param string $field_id フィールドID.
	 * @param mixed  $entry    inquiry_data のエントリ（配列またはスカラー）.
	 * @return array [ ラベル文字列, 値（スカラーまたは配列） ] の 2 要素配列.
	 */
	public static function resolve_field_entry( $field_id, $entry ) {
		if ( is_array( $entry ) && array_key_exists( 'value', $entry ) ) {
			$label = ( isset( $entry['label'] ) && '' !== $entry['label'] )
				? $entry['label']
				: self::get_field_label( $field_id );

			$value = $entry['value'];

			// 同意チェック（consent）は同意時に値 "1" で保存されるため、メールでは
			// 「1」ではなく可読な表記（「同意する」）に差し替える。未同意（値なし・
			// "1" 以外）は空値として扱い、呼び出し側で非表示になる。
			if ( isset( $entry['type'] ) && 'consent' === $entry['type'] ) {
				$value = ( '1' === (string) $value ) ? __( 'Agreed', 'formii' ) : '';
			}

			// 日時（datetime）は「Y-m-d H:i」で保存する。それ以前に「Y-m-d\TH:i」の
			// まま保存された問い合わせも、日付と時刻の間の「T」を空白にして表示する。
			if ( isset( $entry['type'] ) && 'datetime' === $entry['type'] && is_string( $value ) ) {
				$value = str_replace( 'T', ' ', $value );
			}

			return array( $label, $value );
		}

		return array( self::get_field_label( $field_id ), $entry );
	}

	/**
	 * フィールド値が空（未入力）かどうかを判定する。
	 *
	 * スカラーは trim して空文字か、配列は全要素が空かで判定する。
	 * 空欄フィールドをメール本文から除外して可読性を高めるために使う。
	 *
	 * @since 1.4.0
	 * @param mixed $value フィールド値.
	 * @return bool 空の場合 true.
	 */
	private static function is_empty_field_value( $value ) {
		if ( is_array( $value ) ) {
			$non_empty = array_filter(
				$value,
				static function ( $item ) {
					return '' !== trim( (string) $item );
				}
			);
			return 0 === count( $non_empty );
		}

		return '' === trim( (string) $value );
	}

	/**
	 * フィールドIDからラベルを取得
	 *
	 * @since 1.0.0
	 * @param string $field_id フィールドID
	 * @return string フィールドラベル
	 */
	private static function get_field_label( $field_id ) {
		// よくあるフィールドIDのラベルマッピング
		$labels = array(
			'name'         => __( 'Name', 'formii' ),
			'sender_name'  => __( 'Name', 'formii' ),
			'email'        => __( 'Email address', 'formii' ),
			'sender_email' => __( 'Email address', 'formii' ),
			'phone'        => __( 'Phone number', 'formii' ),
			'company'      => __( 'Company name', 'formii' ),
			'subject'      => __( 'Subject', 'formii' ),
			'message'      => __( 'Inquiry content', 'formii' ),
			'content'      => __( 'Inquiry content', 'formii' ),
			'inquiry'      => __( 'Inquiry content', 'formii' ),
			'address'      => __( 'Address', 'formii' ),
			'prefecture'   => __( 'Prefecture', 'formii' ),
			'category'     => __( 'Category', 'formii' ),
			'inquiry_type' => __( 'Inquiry type', 'formii' ),
		);

		if ( isset( $labels[ $field_id ] ) ) {
			return $labels[ $field_id ];
		}

		// フィールドIDを人間が読みやすい形式に変換
		// 例: "field_abc123_def" -> "Field abc123 def"
		$label = str_replace( array( '_', '-' ), ' ', $field_id );
		$label = ucfirst( $label );

		return $label;
	}

	/**
	 * メール HTML の <head> 内に置くダークモード対策を返す。
	 *
	 * iOS 版 Gmail はダークモード時に全色を強制反転し、インジゴ面の上の
	 * 白文字まで黒系に変えてしまう（color-scheme 指定も効かない）。
	 * 黒背景＋mix-blend-mode（screen→difference）の二重ラップで反転を
	 * 打ち消す。`u + .body` は Gmail が body を置換した構造にのみ一致するため、
	 * 他のメールクライアントには影響しない。
	 * color-scheme の light 宣言は Apple Mail 等の自動ダーク化を抑止する。
	 *
	 * @return string head 内に出力する HTML
	 */
	private static function get_dark_mode_head() {
		return '<meta name="color-scheme" content="light">' . "\n"
			. "\t" . '<meta name="supported-color-schemes" content="light">' . "\n"
			. "\t" . '<style>'
			. ':root{color-scheme:light;supported-color-schemes:light;}'
			. 'u + .body .formii-blend-screen{background:#000;mix-blend-mode:screen;}'
			. 'u + .body .formii-blend-difference{background:#000;mix-blend-mode:difference;}'
			. '</style>';
	}

	/**
	 * フィールド値をフォーマット
	 *
	 * @since 1.0.0
	 * @param mixed $value フィールド値
	 * @return string フォーマットされた値
	 */
	private static function format_field_value( $value ) {
		if ( is_array( $value ) ) {
			// 住所（複合型）はカンマ区切りにせず、日本の住所表記に整形する。
			if ( self::is_address_value( $value ) ) {
				return self::format_address_value( $value );
			}

			return implode( ', ', array_map( 'strval', $value ) );
		}

		return strval( $value );
	}

	/**
	 * 住所（複合型）の値かどうかを判定する
	 *
	 * 住所は連想配列として保存される（class-formii-form-handler.php）。
	 * 複数選択チェックボックスなどの連番配列や、姓名（last/first）・
	 * 生年月日（year/month/day）と取り違えないよう、住所固有の
	 * prefecture・city の 2 キーで判定する。5 キーすべてを要求すると、
	 * サブフィールドが揃っていない古い保存データを取りこぼす。
	 *
	 * @since 1.4.0
	 * @param array $value フィールド値.
	 * @return bool 住所の場合 true.
	 */
	private static function is_address_value( $value ) {
		return array_key_exists( 'prefecture', $value ) && array_key_exists( 'city', $value );
	}

	/**
	 * 住所を「〒123-4567 東京都渋谷区神宮前1-2-3 建物名」形式に整形する
	 *
	 * 郵便番号と建物名だけを空白で区切り、都道府県〜町名・番地は続けて表記する。
	 * 確認画面（formii-public.js）・問い合わせ詳細（InquiryDetailModal.jsx）と
	 * 同じ組み立てにそろえること。
	 *
	 * @since 1.4.0
	 * @param array $value 住所のサブフィールド値.
	 * @return string 整形した住所.
	 */
	private static function format_address_value( $value ) {
		$part_value = static function ( $key ) use ( $value ) {
			return isset( $value[ $key ] ) ? trim( (string) $value[ $key ] ) : '';
		};

		$postal   = $part_value( 'postal_code' );
		$main     = $part_value( 'prefecture' ) . $part_value( 'city' ) . $part_value( 'town' );
		$building = $part_value( 'building' );

		$parts = array();
		if ( '' !== $postal ) {
			$parts[] = '〒' . $postal;
		}
		if ( '' !== $main ) {
			$parts[] = $main;
		}
		if ( '' !== $building ) {
			$parts[] = $building;
		}

		return implode( ' ', $parts );
	}
}
