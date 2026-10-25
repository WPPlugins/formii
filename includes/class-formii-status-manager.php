<?php
/**
 * 未読/既読の判定
 *
 * 無料版の問い合わせの状態は未読/既読だけ。status 列が unread なら未読、
 * それ以外（Formii Pro の移行前に残った in_progress などを含む）は既読とみなす。
 * 対応ステータス（未対応・対応中・完了・スパム・カスタム）は Formii Pro が
 * work_status 列で持つ。
 *
 * @package    Formii
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @subpackage Formii/includes
 * @since      1.0.0
 */

// このファイルへの直接アクセスを防ぐ.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 未読/既読の判定
 *
 * @since 1.0.0
 */
class Formii_Status_Manager {

	/**
	 * 未読。
	 *
	 * @var string
	 */
	const UNREAD = 'unread';

	/**
	 * 既読。
	 *
	 * @var string
	 */
	const READ = 'read';

	/**
	 * 無料版が受け付ける値。
	 *
	 * @var string[]
	 */
	const STATUSES = array( self::UNREAD, self::READ );

	/**
	 * status 列の値を未読/既読に丸める。
	 *
	 * @since  1.6.0
	 * @param  mixed $status status 列の値.
	 * @return string unread または read
	 */
	public static function normalize( $status ) {
		return self::UNREAD === $status ? self::UNREAD : self::READ;
	}

	/**
	 * 更新で受け付ける値か（unread / read）。
	 *
	 * @since  1.6.0
	 * @param  mixed $status 値.
	 * @return bool
	 */
	public static function is_valid( $status ) {
		return in_array( $status, self::STATUSES, true );
	}
}
