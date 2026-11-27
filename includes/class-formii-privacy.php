<?php
/**
 * WordPress 標準のプライバシー機能との連携
 *
 * 「ツール → 個人データのエクスポート」へ問い合わせデータを渡し、
 * 「設定 → プライバシー」のポリシー案内文を登録します。
 *
 * @package    Formii
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @subpackage Formii/includes
 * @since      1.1.0
 */

// このファイルへの直接アクセスを防ぐ
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * プライバシー連携クラス
 *
 * @since 1.1.0
 */
class Formii_Privacy {

	/**
	 * エクスポーター・イレーサーの登録キー
	 *
	 * @var string
	 */
	const EXPORTER_ID = 'formii-inquiries';

	/**
	 * 1ページで処理する問い合わせ件数
	 *
	 * @var int
	 */
	const PER_PAGE = 50;

	/**
	 * フックを登録する。
	 *
	 * @since 1.1.0
	 */
	public static function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'add_privacy_policy_content' ) );
	}

	/**
	 * 個人データのイレーサーを登録する。
	 *
	 * @since 1.1.0
	 * @param array $erasers 登録済みのイレーサー.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers[ self::EXPORTER_ID ] = array(
			'eraser_friendly_name' => __( 'Formii inquiries', 'formii' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * メールアドレスに一致する問い合わせを、添付・メモごと削除する。
	 *
	 * 匿名化はせず削除する。スター付きも対象（本人の消去依頼を優先する）。
	 * 削除でも行が消えていくため、$page は使わず毎回先頭から取り直す
	 * （ページ番号でずらすと、消えた分だけ取りこぼす）。
	 *
	 * @since 1.1.0
	 * @param string $email_address 対象のメールアドレス.
	 * @param int    $page          ページ番号（使わない）.
	 * @return array { items_removed: bool, items_retained: bool, messages: string[], done: bool }
	 */
	public static function erase( $email_address, $page = 1 ) {
		global $wpdb;

		unset( $page );

		$response = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);

		$email_address = sanitize_email( (string) $email_address );
		if ( '' === $email_address ) {
			return $response;
		}

		$inquiries_table = $wpdb->prefix . 'formii_inquiries';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 消去時のみの読み取り.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- テーブル名は接頭辞から組み立てた固定値.
				"SELECT id FROM {$inquiries_table} WHERE sender_email = %s ORDER BY id ASC LIMIT %d",
				$email_address,
				self::PER_PAGE
			)
		);

		if ( empty( $ids ) ) {
			return $response;
		}

		$result = Formii_Inquiry_Deleter::delete( array_map( 'intval', $ids ) );

		if ( empty( $result['success'] ) ) {
			// 同じ行を無限に再試行しないよう、失敗した時点で打ち切る.
			$response['items_retained'] = true;
			$response['messages'][]     = __( 'Some Formii inquiries could not be deleted.', 'formii' );
			return $response;
		}

		$response['items_removed'] = true;
		$response['done']          = count( $ids ) < self::PER_PAGE;
		return $response;
	}

	/**
	 * 個人データのエクスポーターを登録する。
	 *
	 * @since 1.1.0
	 * @param array $exporters 登録済みのエクスポーター.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters[ self::EXPORTER_ID ] = array(
			'exporter_friendly_name' => __( 'Formii inquiries', 'formii' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * メールアドレスに一致する問い合わせを書き出す。
	 *
	 * @since 1.1.0
	 * @param string $email_address 対象のメールアドレス.
	 * @param int    $page          ページ番号（1始まり）.
	 * @return array { data: array, done: bool }
	 */
	public static function export( $email_address, $page = 1 ) {
		global $wpdb;

		$email_address = trim( (string) $email_address );
		$page          = max( 1, (int) $page );

		if ( '' === $email_address ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$inquiries_table   = $wpdb->prefix . 'formii_inquiries';
		$attachments_table = $wpdb->prefix . 'formii_attachments';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- エクスポート時のみの読み取り.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- テーブル名は接頭辞から組み立てた固定値.
				"SELECT id, form_name_snapshot, inquiry_data, sender_name, sender_email, ip_address, user_agent, created_at FROM {$inquiries_table} WHERE sender_email = %s ORDER BY id ASC LIMIT %d OFFSET %d",
				$email_address,
				self::PER_PAGE,
				( $page - 1 ) * self::PER_PAGE
			),
			ARRAY_A
		);

		$data = array();
		foreach ( (array) $rows as $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- エクスポート時のみの読み取り.
			$file_names = $wpdb->get_col(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- テーブル名は接頭辞から組み立てた固定値.
					"SELECT file_name FROM {$attachments_table} WHERE inquiry_id = %d AND deleted_at IS NULL ORDER BY id ASC",
					(int) $row['id']
				)
			);

			$data[] = array(
				'group_id'          => self::EXPORTER_ID,
				'group_label'       => __( 'Formii inquiries', 'formii' ),
				'group_description' => __( 'Inquiries submitted through Formii forms.', 'formii' ),
				'item_id'           => 'formii-inquiry-' . (int) $row['id'],
				'data'              => self::build_item_data( $row, $file_names ),
			);
		}

		return array(
			'data' => $data,
			'done' => count( (array) $rows ) < self::PER_PAGE,
		);
	}

	/**
	 * 問い合わせ1件分の { name, value } 一覧を作る。
	 *
	 * @since 1.1.0
	 * @param array    $row        問い合わせの行.
	 * @param string[] $file_names 添付ファイル名.
	 * @return array
	 */
	private static function build_item_data( array $row, array $file_names ) {
		$items = array(
			array(
				'name'  => __( 'Form', 'formii' ),
				'value' => (string) $row['form_name_snapshot'],
			),
			array(
				'name'  => __( 'Received at', 'formii' ),
				'value' => (string) $row['created_at'],
			),
			array(
				'name'  => __( 'Name', 'formii' ),
				'value' => (string) $row['sender_name'],
			),
			array(
				'name'  => __( 'Email address', 'formii' ),
				'value' => (string) $row['sender_email'],
			),
			array(
				'name'  => __( 'IP address', 'formii' ),
				'value' => (string) $row['ip_address'],
			),
			array(
				'name'  => __( 'User agent', 'formii' ),
				'value' => (string) $row['user_agent'],
			),
		);

		$inquiry_data = json_decode( (string) $row['inquiry_data'], true );
		if ( is_array( $inquiry_data ) ) {
			foreach ( $inquiry_data as $field_id => $entry ) {
				list( $label, $value ) = Formii_Email_Notification::resolve_field_entry( (string) $field_id, $entry );
				$value                 = self::stringify_value( $value );
				if ( '' === $value ) {
					continue;
				}
				$items[] = array(
					'name'  => (string) $label,
					'value' => $value,
				);
			}
		}

		if ( ! empty( $file_names ) ) {
			$items[] = array(
				'name'  => __( 'Attachments', 'formii' ),
				'value' => implode( ', ', array_map( 'strval', $file_names ) ),
			);
		}

		// 空欄の既定項目（IP・User-Agent 未記録など）は書き出さない.
		return array_values(
			array_filter(
				$items,
				static function ( $item ) {
					return '' !== $item['value'];
				}
			)
		);
	}

	/**
	 * フィールド値を1行の文字列にする。
	 *
	 * 住所（連想配列）は空白区切り、複数選択（添字配列）はカンマ区切りで連結する。
	 *
	 * @since 1.1.0
	 * @param mixed $value フィールド値.
	 * @return string
	 */
	private static function stringify_value( $value ) {
		if ( ! is_array( $value ) ) {
			return trim( (string) $value );
		}

		$parts = array_filter(
			array_map(
				static function ( $part ) {
					return is_scalar( $part ) ? trim( (string) $part ) : '';
				},
				$value
			),
			'strlen'
		);

		$is_list = array_keys( $value ) === range( 0, count( $value ) - 1 );
		return implode( $is_list ? ', ' : ' ', $parts );
	}

	/**
	 * プライバシーポリシーの案内文を登録する。
	 *
	 * @since 1.1.0
	 */
	public static function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = '<p class="privacy-policy-tutorial">'
			. esc_html__( 'Formii stores the inquiries submitted through your forms in the database of this site. Review the text below and adapt it to the forms you actually use.', 'formii' )
			. '</p>'
			. '<strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'formii' ) . ' </strong>'
			. '<p>'
			. esc_html__( 'When you submit a contact form on this site, we store the information you enter (such as your name, email address and message), together with the date and time of submission. We use this information to respond to your inquiry.', 'formii' )
			. '</p>';
		if ( Formii_Form_Handler::should_store_technical_info() ) {
			$content .= '<p>' . esc_html__( 'We also store your IP address and browser user agent with your inquiry to help prevent spam and abuse.', 'formii' ) . '</p>';
		}

		$content .= '<p>'
			. esc_html__( 'The content of your inquiry is sent by email to the site administrators and, if enabled, a confirmation email is sent to the address you entered. Files you attach are stored on this site\'s server.', 'formii' )
			. '</p>'
			. '<p>'
			. esc_html__( 'Your inquiries are kept until the site administrators delete them. You can request an export or erasure of the inquiries linked to your email address.', 'formii' )
			. '</p>'
			. '<p>'
			. esc_html__( 'When an erasure request is carried out, the inquiries linked to your email address are deleted, including any attachments, notes and replies sent to you.', 'formii' )
			. '</p>';

		wp_add_privacy_policy_content( 'Formii', wp_kses_post( $content ) );
	}
}
