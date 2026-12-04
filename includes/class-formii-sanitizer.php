<?php
/**
 * Sanitizerクラス
 *
 * 入力値のサニタイズ処理を提供します。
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
 * Sanitizerクラス
 *
 * @since 1.0.0
 */
class Formii_Sanitizer {

	/**
	 * テキストフィールドをサニタイズ
	 *
	 * @since  1.0.0
	 * @param  string $value サニタイズする値.
	 * @return string サニタイズされた値
	 */
	public static function sanitize_text( $value ) {
		return sanitize_text_field( $value );
	}

	/**
	 * メールアドレスをサニタイズ
	 *
	 * @since  1.0.0
	 * @param  string $email サニタイズするメールアドレス.
	 * @return string サニタイズされたメールアドレス
	 */
	public static function sanitize_email( $email ) {
		return sanitize_email( $email );
	}

	/**
	 * URLをサニタイズ
	 *
	 * @since  1.0.0
	 * @param  string $url サニタイズするURL.
	 * @return string サニタイズされたURL
	 */
	public static function sanitize_url( $url ) {
		return esc_url_raw( $url );
	}

	/**
	 * テキストエリアをサニタイズ
	 *
	 * @since  1.0.0
	 * @param  string $value サニタイズする値.
	 * @return string サニタイズされた値
	 */
	public static function sanitize_textarea( $value ) {
		return sanitize_textarea_field( $value );
	}

	/**
	 * 整数値をサニタイズ
	 *
	 * @since  1.0.0
	 * @param  mixed $value サニタイズする値.
	 * @return int サニタイズされた整数値
	 */
	public static function sanitize_int( $value ) {
		return absint( $value );
	}

	/**
	 * 浮動小数点数をサニタイズ
	 *
	 * @since  1.0.0
	 * @param  mixed $value サニタイズする値.
	 * @return float サニタイズされた浮動小数点数
	 */
	public static function sanitize_float( $value ) {
		return floatval( $value );
	}

	/**
	 * ブール値をサニタイズ
	 *
	 * @since  1.0.0
	 * @param  mixed $value サニタイズする値.
	 * @return bool サニタイズされたブール値
	 */
	public static function sanitize_bool( $value ) {
		return filter_var( $value, FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * 配列をサニタイズ
	 *
	 * @since  1.0.0
	 * @param  array  $array    サニタイズする配列.
	 * @param  string $callback サニタイズコールバック関数.
	 * @return array サニタイズされた配列
	 */
	public static function sanitize_array( $array, $callback = 'sanitize_text_field' ) {
		if ( ! is_array( $array ) ) {
			return array();
		}

		return array_map( $callback, $array );
	}

	/**
	 * JSONデータをサニタイズ
	 *
	 * @since  1.0.0
	 * @param  string $json JSONデータ.
	 * @return string|null サニタイズされたJSON文字列、失敗時はnull
	 */
	public static function sanitize_json( $json ) {
		$decoded = json_decode( $json, true );

		if ( json_last_error() !== JSON_ERROR_NONE ) {
			return null;
		}

		return wp_json_encode( $decoded );
	}

	/**
	 * フォーム設定（form_config）をサニタイズ
	 *
	 * 管理画面から REST API で受け取るフォーム設定を、保存前にキーごとの規則で処理する。
	 * 出力側でもエスケープしているが、受け取った時点でもサニタイズしておく。
	 * 通常の文字列（& や < を含むラベル等）は変更しない。実体参照に変えると、出力時の
	 * エスケープと重なって二重に表示が崩れるため。
	 *
	 * - thanks_page / thanksPage の message: 安全な HTML を残す（出力も wp_kses_post）
	 * - pattern: 正規表現なので変更しない（出力は esc_attr、照合は区切り文字付きで実行）
	 * - url / 末尾が Url のキー: esc_url_raw
	 * - その他の文字列: タグらしきものを含むときだけタグを取り除く
	 * - 真偽値・数値・null: そのまま
	 *
	 * @since  1.0.0
	 * @param  mixed $config フォーム設定.
	 * @return array サニタイズしたフォーム設定（配列でなければ空配列）
	 */
	public static function sanitize_form_config( $config ) {
		if ( ! is_array( $config ) ) {
			return array();
		}

		$sanitized = self::sanitize_form_config_node( $config, '' );

		// 受付期間・定員（Formii Pro が判定する設定）は既知のキーだけに正規化する。
		if ( array_key_exists( 'availability', $sanitized ) ) {
			$sanitized['availability'] = self::sanitize_availability( $sanitized['availability'] );
		}

		// 管理者通知の CC・BCC は、検証を通ったアドレスだけを「, 」区切りで保存する。
		// 汎用の処理は改行を取り除いて前後のアドレスをつなげてしまうため、元の入力値を区切り直す
		// （改行も区切りとして扱い、1件ずつ is_email() で確かめる）。
		if ( isset( $sanitized['settings'] ) && is_array( $sanitized['settings'] ) ) {
			foreach ( array( 'adminCc', 'adminBcc' ) as $copy_key ) {
				if ( array_key_exists( $copy_key, $sanitized['settings'] ) ) {
					$raw = $config['settings'][ $copy_key ] ?? '';

					$sanitized['settings'][ $copy_key ] = implode(
						', ',
						self::sanitize_email_list( is_string( $raw ) ? $raw : '' )
					);
				}
			}
		}

		return $sanitized;
	}

	/**
	 * カンマ区切りのメールアドレスを、検証を通ったものだけの配列にする
	 *
	 * カンマと改行（CR・LF）で区切り、各要素の前後の空白（全角スペースを含む）を除いて
	 * is_email() で確かめる。改行は区切りとして扱うため、ヘッダーには入らない。
	 * 同じアドレスは1つにまとめる。文字列以外は空配列を返す。
	 *
	 * @since  1.10.0
	 * @param  mixed $value カンマ区切りのメールアドレス.
	 * @return string[] 検証を通ったメールアドレスの配列
	 */
	public static function sanitize_email_list( $value ) {
		if ( ! is_string( $value ) ) {
			return array();
		}

		$addresses = array();
		foreach ( preg_split( '/[,\r\n]+/', $value ) as $candidate ) {
			$candidate = (string) preg_replace( '/^[\s\x{3000}]+|[\s\x{3000}]+$/u', '', $candidate );
			if ( '' === $candidate || ! is_email( $candidate ) ) {
				continue;
			}
			if ( ! in_array( $candidate, $addresses, true ) ) {
				$addresses[] = $candidate;
			}
		}

		return $addresses;
	}

	/**
	 * 受付期間・定員の設定（form_config.availability）を正規化する
	 *
	 * - start / end: サイトのタイムゾーンでの YYYY-MM-DDTHH:MM だけを受け付ける。それ以外は空文字
	 * - capacity: 1 以上の整数だけ。0・負数・数値以外は 0（制限なし）
	 * - messageBefore / messageAfter / messageFull: 文字列以外は空文字（タグの除去は sanitize_form_config_node が行う）
	 *
	 * @since  1.5.0
	 * @param  mixed $value 保存しようとしている値.
	 * @return array{start: string, end: string, capacity: int, messageBefore: string, messageAfter: string, messageFull: string}
	 */
	public static function sanitize_availability( $value ) {
		$value = is_array( $value ) ? $value : array();

		$raw_capacity = isset( $value['capacity'] ) ? $value['capacity'] : 0;
		if ( is_int( $raw_capacity ) ) {
			$capacity = $raw_capacity;
		} elseif ( is_string( $raw_capacity ) && 1 === preg_match( '/^\d+$/', $raw_capacity ) ) {
			$capacity = (int) $raw_capacity;
		} else {
			$capacity = 0;
		}

		return array(
			'start'         => self::sanitize_availability_datetime( isset( $value['start'] ) ? $value['start'] : '' ),
			'end'           => self::sanitize_availability_datetime( isset( $value['end'] ) ? $value['end'] : '' ),
			'capacity'      => $capacity >= 1 ? $capacity : 0,
			'messageBefore' => isset( $value['messageBefore'] ) && is_string( $value['messageBefore'] ) ? $value['messageBefore'] : '',
			'messageAfter'  => isset( $value['messageAfter'] ) && is_string( $value['messageAfter'] ) ? $value['messageAfter'] : '',
			'messageFull'   => isset( $value['messageFull'] ) && is_string( $value['messageFull'] ) ? $value['messageFull'] : '',
		);
	}

	/**
	 * 受付期間の日時を YYYY-MM-DDTHH:MM の実在する日時だけに絞る
	 *
	 * @since  1.5.0
	 * @param  mixed $value 日時.
	 * @return string 正しければそのまま、それ以外は空文字.
	 */
	private static function sanitize_availability_datetime( $value ) {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value ) ) {
			return '';
		}
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value );
		return ( $parsed && $parsed->format( 'Y-m-d\TH:i' ) === $value ) ? $value : '';
	}

	/**
	 * 受付期間の終了が開始より前でないかを確かめる
	 *
	 * サニタイズ後の form_config を受け取る（日時は YYYY-MM-DDTHH:MM のため文字列比較で前後が分かる）。
	 * 開始・終了のどちらかが空なら制限が片方だけなので true。
	 *
	 * @since  1.5.0
	 * @param  mixed $form_config フォーム設定.
	 * @return bool 終了が開始以降（または片方が空）なら true.
	 */
	public static function is_availability_range_valid( $form_config ) {
		if ( ! is_array( $form_config ) || ! isset( $form_config['availability'] ) || ! is_array( $form_config['availability'] ) ) {
			return true;
		}
		$start = isset( $form_config['availability']['start'] ) && is_string( $form_config['availability']['start'] ) ? $form_config['availability']['start'] : '';
		$end   = isset( $form_config['availability']['end'] ) && is_string( $form_config['availability']['end'] ) ? $form_config['availability']['end'] : '';
		if ( '' === $start || '' === $end ) {
			return true;
		}
		return strcmp( $end, $start ) >= 0;
	}

	/**
	 * フォーム設定の配列を再帰的にサニタイズ
	 *
	 * @since  1.0.0
	 * @param  array  $node       対象の配列.
	 * @param  string $parent_key 親のキー名（数値添字の配列では、その上のキー名を引き継ぐ）.
	 * @return array サニタイズした配列
	 */
	private static function sanitize_form_config_node( $node, $parent_key ) {
		$sanitized = array();

		foreach ( $node as $key => $value ) {
			if ( is_array( $value ) ) {
				$sanitized[ $key ] = self::sanitize_form_config_node( $value, is_string( $key ) ? $key : $parent_key );
				continue;
			}

			if ( ! is_string( $value ) ) {
				$sanitized[ $key ] = $value;
				continue;
			}

			$sanitized[ $key ] = self::sanitize_form_config_string( $value, (string) $key, $parent_key );
		}

		return $sanitized;
	}

	/**
	 * フォーム設定の文字列値をキーに応じてサニタイズ
	 *
	 * @since  1.0.0
	 * @param  string $value      値.
	 * @param  string $key        キー名.
	 * @param  string $parent_key 親のキー名.
	 * @return string サニタイズした値
	 */
	private static function sanitize_form_config_string( $value, $key, $parent_key ) {
		$value = wp_check_invalid_utf8( $value );

		if ( self::is_mail_header_key( $key, $parent_key ) ) {
			$value = self::strip_line_breaks( $value );
		}

		if ( 'pattern' === $key ) {
			return $value;
		}

		if ( 'message' === $key && in_array( $parent_key, array( 'thanks_page', 'thanksPage' ), true ) ) {
			return wp_kses_post( $value );
		}

		if ( preg_match( '/(?:^url|Url)$/', $key ) ) {
			return esc_url_raw( $value );
		}

		if ( preg_match( '/<[a-zA-Z\/!?]/', $value ) ) {
			return wp_strip_all_tags( $value );
		}

		return $value;
	}

	/**
	 * 文字列から改行（CR・LF）を取り除く
	 *
	 * メールヘッダーに入れる値に使う。wp_mail は文字列のヘッダーを改行で分割するため、
	 * 改行が残ると Bcc: などの任意のヘッダーを足せてしまう（#106）。
	 *
	 * @since  1.6.1
	 * @param  mixed $value 値.
	 * @return string 改行を取り除いた文字列
	 */
	public static function strip_line_breaks( $value ) {
		return (string) preg_replace( '/[\r\n]+/', '', (string) $value );
	}

	/**
	 * フォーム設定のキーが、メールヘッダー（差出人・宛先・件名）に入る値かを判定
	 *
	 * フラット構造（settings.autoReplyFromName など）と、
	 * ネスト構造（emailNotification.adminEmail.to・emailNotification.autoReply.fromName など）の両方を対象にする。
	 *
	 * @since  1.6.1
	 * @param  string $key        キー名.
	 * @param  string $parent_key 親のキー名.
	 * @return bool メールヘッダーに入る値なら true
	 */
	private static function is_mail_header_key( $key, $parent_key ) {
		$flat_keys = array( 'adminEmail', 'adminCc', 'adminBcc', 'adminSubject', 'autoReplyFromName', 'autoReplyFromEmail', 'autoReplySubject' );
		if ( in_array( $key, $flat_keys, true ) ) {
			return true;
		}

		$nested_keys = array( 'to', 'subject', 'fromName', 'fromEmail', 'replyTo' );
		return in_array( $parent_key, array( 'adminEmail', 'autoReply' ), true ) && in_array( $key, $nested_keys, true );
	}

	/**
	 * 郵便番号をサニタイズ（ハイフンあり/なし両対応）
	 *
	 * @since  1.0.0
	 * @param  string $postal_code サニタイズする郵便番号.
	 * @return string サニタイズされた郵便番号
	 */
	public static function sanitize_postal_code( $postal_code ) {
		// 数字とハイフンのみを許可
		$cleaned = preg_replace( '/[^0-9\-]/', '', $postal_code );

		// 先頭の0を保持
		return $cleaned;
	}

	/**
	 * 電話番号をサニタイズ（ハイフンあり/なし両対応）
	 *
	 * @since  1.0.0
	 * @param  string $phone サニタイズする電話番号.
	 * @return string サニタイズされた電話番号
	 */
	public static function sanitize_phone( $phone ) {
		// 数字とハイフンのみを許可
		return preg_replace( '/[^0-9\-]/', '', $phone );
	}

	/**
	 * IPアドレスをサニタイズ
	 *
	 * @since  1.0.0
	 * @param  string $ip サニタイズするIPアドレス.
	 * @return string|null サニタイズされたIPアドレス、無効な場合はnull
	 */
	public static function sanitize_ip( $ip ) {
		$sanitized = filter_var( $ip, FILTER_VALIDATE_IP );
		return $sanitized !== false ? $sanitized : null;
	}

	/**
	 * ファイル名をサニタイズ
	 *
	 * @since  1.0.0
	 * @param  string $filename サニタイズするファイル名.
	 * @return string サニタイズされたファイル名
	 */
	public static function sanitize_filename( $filename ) {
		return sanitize_file_name( $filename );
	}
}
