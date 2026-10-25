<?php
/**
 * Permissionsクラス
 *
 * ユーザー権限チェック処理を提供します。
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
 * Permissionsクラス
 *
 * @since 1.0.0
 */
class Formii_Permissions {

	/**
	 * 管理者権限をチェック
	 *
	 * @since  1.0.0
	 * @param  int|null $user_id ユーザーID（nullの場合は現在のユーザー）.
	 * @return bool 管理者権限がある場合true
	 */
	public static function is_admin( $user_id = null ) {
		if ( $user_id === null ) {
			return current_user_can( 'manage_options' );
		}

		$user = get_user_by( 'ID', $user_id );
		return $user && user_can( $user, 'manage_options' );
	}

	/**
	 * 編集者権限をチェック
	 *
	 * @since  1.0.0
	 * @param  int|null $user_id ユーザーID（nullの場合は現在のユーザー）.
	 * @return bool 編集者権限がある場合true
	 */
	public static function is_editor( $user_id = null ) {
		if ( $user_id === null ) {
			return current_user_can( 'edit_posts' );
		}

		$user = get_user_by( 'ID', $user_id );
		return $user && user_can( $user, 'edit_posts' );
	}

	/**
	 * 投稿者権限をチェック
	 *
	 * @since  1.0.0
	 * @param  int|null $user_id ユーザーID（nullの場合は現在のユーザー）.
	 * @return bool 投稿者権限がある場合true
	 */
	public static function is_author( $user_id = null ) {
		if ( $user_id === null ) {
			return current_user_can( 'publish_posts' );
		}

		$user = get_user_by( 'ID', $user_id );
		return $user && user_can( $user, 'publish_posts' );
	}

	/**
	 * 読者権限をチェック
	 *
	 * @since  1.0.0
	 * @param  int|null $user_id ユーザーID（nullの場合は現在のユーザー）.
	 * @return bool 読者権限がある場合true
	 */
	public static function is_subscriber( $user_id = null ) {
		if ( $user_id === null ) {
			return current_user_can( 'read' );
		}

		$user = get_user_by( 'ID', $user_id );
		return $user && user_can( $user, 'read' );
	}

	/**
	 * ログイン済みかチェック
	 *
	 * @since  1.0.0
	 * @return bool ログイン済みの場合true
	 */
	public static function is_logged_in() {
		return is_user_logged_in();
	}

	/**
	 * フォーム管理権限をチェック（管理者・編集者）
	 *
	 * @since  1.0.0
	 * @param  int|null $user_id ユーザーID（nullの場合は現在のユーザー）.
	 * @return bool 権限がある場合true
	 */
	public static function can_manage_forms( $user_id = null ) {
		return self::is_admin( $user_id ) || self::is_editor( $user_id );
	}

	/**
	 * 問い合わせ閲覧権限をチェック（管理者・編集者・投稿者）
	 *
	 * @since  1.0.0
	 * @param  int|null $user_id ユーザーID（nullの場合は現在のユーザー）.
	 * @return bool 権限がある場合true
	 */
	public static function can_view_inquiries( $user_id = null ) {
		return self::is_admin( $user_id ) || self::is_editor( $user_id ) || self::is_author( $user_id );
	}

	/**
	 * 問い合わせ編集権限をチェック（管理者・編集者）
	 *
	 * @since  1.0.0
	 * @param  int|null $user_id ユーザーID（nullの場合は現在のユーザー）.
	 * @return bool 権限がある場合true
	 */
	public static function can_edit_inquiries( $user_id = null ) {
		return self::is_admin( $user_id ) || self::is_editor( $user_id );
	}

	/**
	 * 問い合わせ削除権限をチェック（管理者のみ）
	 *
	 * @since  1.0.0
	 * @param  int|null $user_id ユーザーID（nullの場合は現在のユーザー）.
	 * @return bool 権限がある場合true
	 */
	public static function can_delete_inquiries( $user_id = null ) {
		return self::is_admin( $user_id );
	}

	/**
	 * 設定変更権限をチェック（管理者のみ）
	 *
	 * @since  1.0.0
	 * @param  int|null $user_id ユーザーID（nullの場合は現在のユーザー）.
	 * @return bool 権限がある場合true
	 */
	public static function can_manage_settings( $user_id = null ) {
		return self::is_admin( $user_id );
	}

	/**
	 * エクスポート権限をチェック（管理者・編集者）
	 *
	 * @since  1.0.0
	 * @param  int|null $user_id ユーザーID（nullの場合は現在のユーザー）.
	 * @return bool 権限がある場合true
	 */
	public static function can_export_data( $user_id = null ) {
		return self::is_admin( $user_id ) || self::is_editor( $user_id );
	}

	/**
	 * メモ追加権限をチェック（管理者・編集者・投稿者）
	 *
	 * @since  1.0.0
	 * @param  int|null $user_id ユーザーID（nullの場合は現在のユーザー）.
	 * @return bool 権限がある場合true
	 */
	public static function can_add_memo( $user_id = null ) {
		return self::is_admin( $user_id ) || self::is_editor( $user_id ) || self::is_author( $user_id );
	}

	/**
	 * メモ削除権限をチェック
	 *
	 * 管理者は全てのメモを削除可能。
	 * 編集者・投稿者は自分のメモのみ削除可能。
	 *
	 * @since  1.0.0
	 * @param  int      $memo_owner_id メモの作成者ユーザーID.
	 * @param  int|null $user_id       ユーザーID（nullの場合は現在のユーザー）.
	 * @return bool 権限がある場合true
	 */
	public static function can_delete_memo( $memo_owner_id, $user_id = null ) {
		// 管理者は全て削除可能
		if ( self::is_admin( $user_id ) ) {
			return true;
		}

		// 編集者・投稿者は自分のメモのみ削除可能
		if ( self::is_editor( $user_id ) || self::is_author( $user_id ) ) {
			$current_user_id = $user_id === null ? get_current_user_id() : $user_id;
			return absint( $memo_owner_id ) === absint( $current_user_id );
		}

		return false;
	}

	/**
	 * カスタム権限をチェック
	 *
	 * @since  1.0.0
	 * @param  string   $capability チェックする権限.
	 * @param  int|null $user_id    ユーザーID（nullの場合は現在のユーザー）.
	 * @return bool 権限がある場合true
	 */
	public static function has_capability( $capability, $user_id = null ) {
		if ( $user_id === null ) {
			return current_user_can( $capability );
		}

		$user = get_user_by( 'ID', $user_id );
		return $user && user_can( $user, $capability );
	}

	/**
	 * 権限エラーメッセージを取得
	 *
	 * @since  1.0.0
	 * @return string エラーメッセージ
	 */
	public static function get_permission_error_message() {
		return __( 'You do not have permission to perform this action.', 'formii' );
	}

	/**
	 * 権限エラーを返す（REST API用）
	 *
	 * @since  1.0.0
	 * @return WP_Error
	 */
	public static function permission_error() {
		return new WP_Error(
			'formii_permission_denied',
			self::get_permission_error_message(),
			array( 'status' => 403 )
		);
	}
}
