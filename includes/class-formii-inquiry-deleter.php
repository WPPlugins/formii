<?php
/**
 * 問い合わせ削除処理
 *
 * 1件削除・一括削除（Pro）・保存期間による削除（Pro）のすべてが通る唯一の削除処理。
 * 関連データ（添付ファイル行・メモ行）と問い合わせ行の削除を1つのトランザクションで括り、
 * コミット後に添付の実ファイルを削除する。
 *
 * @package    Formii
 * @license    https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @subpackage Formii/includes
 * @since      1.1.0
 */

// このファイルへの直接アクセスを防ぐ.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 問い合わせ削除クラス
 *
 * @since 1.1.0
 */
final class Formii_Inquiry_Deleter {

	/**
	 * 問い合わせを削除する。
	 *
	 * 存在確認は行わない（存在しない ID は削除件数に数えられないだけ）。
	 *
	 * @since  1.1.0
	 * @param  array $ids 削除対象の問い合わせ ID.
	 * @return array {
	 *     @type bool $success       すべての削除が成功した場合 true.
	 *     @type int  $deleted_count 削除した問い合わせの件数.
	 * }
	 */
	public static function delete( array $ids ) {
		global $wpdb;

		$ids = self::normalize_ids( $ids );
		if ( empty( $ids ) ) {
			return array(
				'success'       => true,
				'deleted_count' => 0,
			);
		}

		foreach ( $ids as $id ) {
			/**
			 * 問い合わせ削除の直前に発火（ID ごと）。
			 *
			 * @since 1.0.0
			 * @param int $id 削除対象の問い合わせ ID.
			 */
			do_action( 'formii_before_delete_inquiry', $id );
		}

		$inquiries_table   = $wpdb->prefix . 'formii_inquiries';
		$attachments_table = $wpdb->prefix . 'formii_attachments';
		$memos_table       = $wpdb->prefix . 'formii_memos';
		$placeholders      = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// 実ファイルのパスはトランザクション開始前に取得し、削除はコミット後に行う.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- プレースホルダーは動的に生成.
		$file_paths = $wpdb->get_col( $wpdb->prepare( "SELECT file_path FROM {$attachments_table} WHERE inquiry_id IN ({$placeholders})", ...$ids ) );
		$file_paths = is_array( $file_paths ) ? $file_paths : array();

		$failure = array(
			'success'       => false,
			'deleted_count' => 0,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return $failure;
		}

		// 関連データを削除（添付ファイル行 → メモ行）.
		$related_queries = array(
			"DELETE FROM {$attachments_table} WHERE inquiry_id IN ({$placeholders})",
			"DELETE FROM {$memos_table} WHERE inquiry_id IN ({$placeholders})",
		);

		foreach ( $related_queries as $related_query ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- プレースホルダーは動的に生成.
			if ( false === $wpdb->query( $wpdb->prepare( $related_query, ...$ids ) ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query( 'ROLLBACK' );
				return $failure;
			}
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- プレースホルダーは動的に生成.
		$deleted_count = $wpdb->query( $wpdb->prepare( "DELETE FROM {$inquiries_table} WHERE id IN ({$placeholders})", ...$ids ) );

		if ( false === $deleted_count ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( 'ROLLBACK' );
			return $failure;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( 'ROLLBACK' );
			return $failure;
		}

		// コミット後に実ファイルを削除する（トランザクション内でファイル I/O を待たない）.
		foreach ( $file_paths as $file_path ) {
			$real = self::resolve_attachment_path( $file_path );
			if ( '' !== $real ) {
				wp_delete_file( $real );
				// 削除できずに残った場合はデバッグログに残す（個人情報を避けファイル名だけ記録する）.
				if ( file_exists( $real ) && defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
					error_log( '[Formii] 添付ファイルを削除できませんでした: ' . basename( $real ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
			}
		}

		/**
		 * 問い合わせ削除の確定後に発火。
		 *
		 * @since 1.1.0
		 * @param int[] $ids 削除した問い合わせ ID（昇順）.
		 */
		do_action( 'formii_after_delete_inquiries', $ids );

		return array(
			'success'       => true,
			'deleted_count' => (int) $deleted_count,
		);
	}

	/**
	 * ID を正の整数に揃え、重複を除き昇順に並べる（IN 句のデッドロック回避）。
	 *
	 * @since  1.1.0
	 * @param  array $ids ID 配列.
	 * @return int[]
	 */
	private static function normalize_ids( array $ids ) {
		$valid = array();
		foreach ( $ids as $id ) {
			$int_id = (int) $id;
			if ( $int_id > 0 ) {
				$valid[ $int_id ] = $int_id;
			}
		}
		$valid = array_values( $valid );
		sort( $valid, SORT_NUMERIC );
		return $valid;
	}

	/**
	 * 添付の保存パスを実ファイルの絶対パスへ解決する。
	 *
	 * 保存パスは絶対パス（現行）と uploads 基準の相対パス（旧データ）の両方を受け付ける。
	 * uploads/formii 配下の通常ファイルでなければ空文字を返す（トラバーサル対策）。
	 *
	 * @since  1.1.0
	 * @param  string $file_path 保存パス.
	 * @return string 削除してよい絶対パス。対象外なら空文字.
	 */
	private static function resolve_attachment_path( $file_path ) {
		$file_path = (string) $file_path;
		if ( '' === $file_path ) {
			return '';
		}

		$basedir = wp_upload_dir()['basedir'];
		$base    = realpath( $basedir . '/formii' );
		if ( false === $base ) {
			return '';
		}

		$candidates = array( $file_path, trailingslashit( $basedir ) . ltrim( $file_path, '/' ) );
		foreach ( $candidates as $candidate ) {
			$real = realpath( $candidate );
			if ( false !== $real && 0 === strpos( $real, trailingslashit( $base ) ) && is_file( $real ) ) {
				return $real;
			}
		}

		return '';
	}
}
