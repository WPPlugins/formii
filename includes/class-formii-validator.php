<?php
/**
 * Validatorクラス
 *
 * 入力値のバリデーション処理を提供します。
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
 * Validatorクラス
 *
 * @since 1.0.0
 */
class Formii_Validator {

	/**
	 * メールアドレスが有効かチェック
	 *
	 * @since  1.0.0
	 * @param  string $email チェックするメールアドレス.
	 * @return bool 有効な場合true
	 */
	public static function is_valid_email( $email ) {
		return is_email( $email ) !== false;
	}

	/**
	 * URLが有効かチェック
	 *
	 * @since  1.0.0
	 * @param  string $url チェックするURL.
	 * @return bool 有効な場合true
	 */
	public static function is_valid_url( $url ) {
		return filter_var( $url, FILTER_VALIDATE_URL ) !== false;
	}

	/**
	 * 郵便番号が有効かチェック（日本の郵便番号: 000-0000 or 0000000）
	 *
	 * @since  1.0.0
	 * @param  string $postal_code チェックする郵便番号.
	 * @return bool 有効な場合true
	 */
	public static function is_valid_postal_code( $postal_code ) {
		// ハイフンあり: 000-0000
		// ハイフンなし: 0000000
		$pattern = '/^[0-9]{3}-?[0-9]{4}$/';
		return preg_match( $pattern, $postal_code ) === 1;
	}

	/**
	 * 電話番号が有効かチェック（日本の電話番号）
	 *
	 * @since  1.0.0
	 * @param  string $phone チェックする電話番号.
	 * @return bool 有効な場合true
	 */
	public static function is_valid_phone( $phone ) {
		// 日本の電話番号パターン（ハイフンあり/なし）
		// 固定電話: 03-1234-5678, 0312345678
		// 携帯電話: 090-1234-5678, 09012345678
		$pattern = '/^0[0-9]{1,4}-?[0-9]{1,4}-?[0-9]{4}$/';
		return preg_match( $pattern, $phone ) === 1;
	}

	/**
	 * 全角カタカナのみかチェック（フリガナ用）。
	 *
	 * カタカナ（U+30A0〜U+30FF: 長音符ー・中黒・ヴ等を含む）と
	 * 全角/半角スペースのみを許容する。空文字は true。
	 *
	 * @since  1.4.0
	 * @param  string $value チェックする文字列.
	 * @return bool 全角カタカナのみなら true
	 */
	public static function is_katakana( $value ) {
		if ( '' === trim( (string) $value ) ) {
			return true;
		}
		return preg_match( '/^[\x{30A0}-\x{30FF}\x{3000}\s]+$/u', $value ) === 1;
	}

	/**
	 * 文字種設定を解決し、旧設定のみの場合は互換性を保つ。
	 *
	 * @param array $field フィールド設定。
	 * @return string 文字種。
	 */
	public static function resolve_kana_type( array $field ): string {
		if ( isset( $field['kanaType'] ) && in_array( $field['kanaType'], array( 'katakana', 'hiragana', 'any' ), true ) ) {
			return $field['kanaType'];
		}
		return isset( $field['kanaOnly'] ) && false === $field['kanaOnly'] ? 'any' : 'katakana';
	}

	/**
	 * ひらがな・長音記号・空白のみかを判定する。
	 *
	 * @param string $value チェックする文字列。
	 * @return bool 空文字または許可された文字のみなら true。
	 */
	public static function is_hiragana( string $value ): bool {
		if ( '' === $value ) {
			return true;
		}
		return preg_match( '/^[\x{3041}-\x{3096}\x{309D}\x{309E}\x{30FC}\x{3000}\s]+$/u', $value ) === 1;
	}

	/**
	 * 指定された文字種へかなを変換する。
	 *
	 * @param string $value     入力文字列。
	 * @param string $kana_type 文字種。
	 * @return string 変換後の文字列。
	 */
	public static function normalize_kana( string $value, string $kana_type ): string {
		if ( 'katakana' === $kana_type ) {
			return mb_convert_kana( $value, 'C', 'UTF-8' );
		}
		if ( 'hiragana' === $kana_type ) {
			return mb_convert_kana( $value, 'c', 'UTF-8' );
		}
		return $value;
	}

	/**
	 * 必須フィールドが空でないかチェック
	 *
	 * @since  1.0.0
	 * @param  mixed $value チェックする値.
	 * @return bool 空でない場合true
	 */
	public static function is_required( $value ) {
		if ( is_string( $value ) ) {
			return trim( $value ) !== '';
		}

		if ( is_array( $value ) ) {
			return ! empty( $value );
		}

		return $value !== null && $value !== false;
	}

	/**
	 * 文字列の長さが範囲内かチェック
	 *
	 * ブラウザは送信時に改行を CRLF（2文字）に変えるが、入力中の文字数は改行を1文字と数える。
	 * 数え方をそろえるため、CRLF と CR を LF にしてから数える。
	 *
	 * @since  1.0.0
	 * @since  1.9.0 改行を1文字として数える。
	 * @param  string   $value チェックする文字列.
	 * @param  int      $min   最小文字数.
	 * @param  int|null $max   最大文字数（nullの場合は無制限）.
	 * @return bool 範囲内の場合true
	 */
	public static function is_length_between( $value, $min, $max = null ) {
		$normalized = str_replace( array( "\r\n", "\r" ), "\n", (string) $value );
		$length     = mb_strlen( $normalized, 'UTF-8' );

		if ( $length < $min ) {
			return false;
		}

		if ( $max !== null && $length > $max ) {
			return false;
		}

		return true;
	}

	/**
	 * 整数値が範囲内かチェック
	 *
	 * @since  1.0.0
	 * @param  int      $value チェックする値.
	 * @param  int|null $min   最小値（nullの場合は無制限）.
	 * @param  int|null $max   最大値（nullの場合は無制限）.
	 * @return bool 範囲内の場合true
	 */
	public static function is_between( $value, $min = null, $max = null ) {
		if ( $min !== null && $value < $min ) {
			return false;
		}

		if ( $max !== null && $value > $max ) {
			return false;
		}

		return true;
	}

	/**
	 * 正規表現パターンにマッチするかチェック
	 *
	 * @since  1.0.0
	 * @param  string $value   チェックする値.
	 * @param  string $pattern 正規表現パターン.
	 * @return bool マッチする場合true
	 */
	public static function matches_pattern( $value, $pattern ) {
		return preg_match( $pattern, $value ) === 1;
	}

	/**
	 * 値が配列内に存在するかチェック
	 *
	 * @since  1.0.0
	 * @param  mixed $value   チェックする値.
	 * @param  array $allowed 許可される値の配列.
	 * @return bool 存在する場合true
	 */
	public static function is_in_array( $value, $allowed ) {
		return in_array( $value, $allowed, true );
	}

	/**
	 * IPアドレスが有効かチェック
	 *
	 * @since  1.0.0
	 * @param  string $ip チェックするIPアドレス.
	 * @return bool 有効な場合true
	 */
	public static function is_valid_ip( $ip ) {
		return filter_var( $ip, FILTER_VALIDATE_IP ) !== false;
	}

	/**
	 * ファイルサイズが制限内かチェック
	 *
	 * @since  1.0.0
	 * @param  int $size        ファイルサイズ（バイト）.
	 * @param  int $max_size_mb 最大サイズ（MB）.
	 * @return bool 制限内の場合true
	 */
	public static function is_file_size_valid( $size, $max_size_mb = 2 ) {
		$max_bytes = $max_size_mb * 1024 * 1024;
		return $size <= $max_bytes;
	}

	/**
	 * ファイルタイプが許可されているかチェック
	 *
	 * @since  1.0.0
	 * @param  string $mime_type       チェックするMIMEタイプ.
	 * @param  array  $allowed_types   許可されるMIMEタイプの配列.
	 * @return bool 許可されている場合true
	 */
	public static function is_allowed_file_type( $mime_type, $allowed_types = array() ) {
		if ( empty( $allowed_types ) ) {
			// デフォルト許可タイプ
			$allowed_types = array(
				'image/jpeg',
				'image/png',
				'image/gif',
				'application/pdf',
				'application/msword',
				'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			);
		}

		return in_array( $mime_type, $allowed_types, true );
	}

	/**
	 * 複数の検証ルールを実行
	 *
	 * @since  1.0.0
	 * @param  mixed $value チェックする値.
	 * @param  array $rules 検証ルールの配列.
	 * @return array エラーメッセージの配列（エラーがない場合は空配列）
	 */
	public static function validate( $value, $rules ) {
		$errors = array();

		foreach ( $rules as $rule => $params ) {
			switch ( $rule ) {
				case 'required':
					if ( ! self::is_required( $value ) ) {
						$errors[] = __( 'This field is required', 'formii' );
					}
					break;

				case 'email':
					if ( ! empty( $value ) && ! self::is_valid_email( $value ) ) {
						$errors[] = __( 'Please enter a valid email address', 'formii' );
					}
					break;

				case 'postal_code':
					if ( ! empty( $value ) && ! self::is_valid_postal_code( $value ) ) {
						$errors[] = __( 'Please enter a valid postal code (e.g. 123-4567)', 'formii' );
					}
					break;

				case 'phone':
					if ( ! empty( $value ) && ! self::is_valid_phone( $value ) ) {
						$errors[] = __( 'Please enter a valid phone number', 'formii' );
					}
					break;

				case 'min_length':
					if ( ! empty( $value ) && ! self::is_length_between( $value, $params, null ) ) {
						// translators: %d: 最小文字数
						$errors[] = sprintf( __( 'Please enter at least %d characters', 'formii' ), $params );
					}
					break;

				case 'max_length':
					if ( ! empty( $value ) && ! self::is_length_between( $value, 0, $params ) ) {
						// translators: %d: 最大文字数
						$errors[] = sprintf( __( 'Please enter no more than %d characters', 'formii' ), $params );
					}
					break;

				case 'pattern':
					if ( ! empty( $value ) && ! self::matches_pattern( $value, $params ) ) {
						$errors[] = __( 'Invalid input format', 'formii' );
					}
					break;

				// 高度なフィールド: consent（同意チェック）
				case 'consent':
					if ( empty( $value ) || '1' !== (string) $value ) {
						$errors[] = __( 'You must agree to the terms to proceed', 'formii' );
					}
					break;

				default:
					/**
					 * 未知の検証ルールを拡張へ委譲する。
					 * Formii Pro が高度フィールド（number/rating/date/time/datetime/
					 * confirmation 等）の検証をここで実行し、エラー配列を返す。
					 * 無料コアは高度型の検証コードを持たない。
					 *
					 * @since 1.3.0
					 * @param array  $errors 既存のエラー配列.
					 * @param string $rule   ルール名.
					 * @param mixed  $value  検証対象の値.
					 * @param mixed  $params ルールのパラメータ.
					 */
					$errors = apply_filters( 'formii_validate_field_rule', $errors, $rule, $value, $params );
					break;
			}
		}

		return $errors;
	}
}
