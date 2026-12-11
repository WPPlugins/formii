<?php
/**
 * 項目の差し込み名（field.mergeTag）を補う処理
 *
 * 差し込み名のない項目に、ラベルから作った差し込み名を入れる。
 * 名前の作り方は管理画面の src/admin/utils/mergeTags.js の suggestMergeTag() と同じにする。
 * 差し込み名を入れても、従来の {項目ID} のタグはそのまま使える。
 *
 * @package Formii
 * @license https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since   1.12.0
 */

// 直接アクセスを防止.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 項目の差し込み名を補うクラス
 *
 * @since 1.12.0
 */
class Formii_Merge_Tags {

	/**
	 * 既存フォームへの一括入力を済ませたかを記録するオプション名.
	 *
	 * @var string
	 */
	const BACKFILL_OPTION = 'formii_merge_tags_backfilled';

	/**
	 * 差し込み名の最大文字数（mergeTags.js の MERGE_TAG_MAX_LENGTH と同じ）.
	 *
	 * @var int
	 */
	const MAX_LENGTH = 50;

	/**
	 * 項目の差し込み名に使えない名前（mergeTags.js の RESERVED_MERGE_TAGS と同じ）.
	 *
	 * @var string[]
	 */
	const RESERVED = array( 'name', 'email', 'message', 'sender_name', 'form_name', 'site_name', 'inquiry_id' );

	/**
	 * 入力された文字列を、差し込み名に使える文字だけに整える.
	 *
	 * 空白は「_」に置き換え、それ以外の使えない文字は取り除く.
	 *
	 * @param  mixed $value 入力値.
	 * @return string 整えた差し込み名.
	 */
	public static function sanitize( $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		$value = (string) preg_replace( '/\s+/u', '_', $value );
		$value = (string) preg_replace( '/[^\p{L}\p{N}_-]/u', '', $value );
		return mb_substr( $value, 0, self::MAX_LENGTH, 'UTF-8' );
	}

	/**
	 * 項目の送信データのキー（従来の {項目ID} タグの中身）を返す.
	 *
	 * @param  array $field 項目.
	 * @return string 送信データのキー.
	 */
	private static function data_key( $field ) {
		if ( isset( $field['name'] ) && is_scalar( $field['name'] ) ) {
			return sanitize_key( (string) $field['name'] );
		}
		return isset( $field['id'] ) && is_scalar( $field['id'] ) ? sanitize_key( (string) $field['id'] ) : '';
	}

	/**
	 * 差し込みの対象になる項目か（ID があり、値を持たない見出しではない）.
	 *
	 * @param  mixed $field 項目.
	 * @return bool 対象なら true.
	 */
	private static function is_input_field( $field ) {
		return is_array( $field )
			&& ! empty( $field['id'] ) && is_scalar( $field['id'] )
			&& ( $field['type'] ?? '' ) !== 'section';
	}

	/**
	 * 差し込み名がほかの名前と重なるかを調べる.
	 *
	 * @param  string $tag     差し込み名.
	 * @param  array  $fields  項目の一覧.
	 * @param  string $self_id 調べている項目の ID（自分自身は除く）.
	 * @return bool 重なるとき true.
	 */
	private static function is_taken( $tag, $fields, $self_id ) {
		$lower = mb_strtolower( $tag, 'UTF-8' );
		if ( in_array( $lower, self::RESERVED, true ) ) {
			return true;
		}
		foreach ( $fields as $field ) {
			if ( ! self::is_input_field( $field ) || (string) $field['id'] === $self_id ) {
				continue;
			}
			$other = isset( $field['mergeTag'] ) && is_scalar( $field['mergeTag'] ) ? (string) $field['mergeTag'] : '';
			if ( mb_strtolower( $other, 'UTF-8' ) === $lower || self::data_key( $field ) === $lower ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * ラベルから差し込み名の候補を作る。重なるときは _2・_3 … を付ける.
	 *
	 * @param  mixed  $label   項目のラベル.
	 * @param  array  $fields  項目の一覧.
	 * @param  string $self_id 対象の項目の ID.
	 * @return string 差し込み名の候補（作れなければ空文字）.
	 */
	public static function suggest( $label, $fields, $self_id ) {
		$label = is_scalar( $label ) ? (string) $label : '';
		$base  = self::sanitize( (string) preg_replace( '/^\s+|\s+$/u', '', $label ) );
		if ( '' === $base ) {
			$base = 'field';
		}
		if ( ! self::is_taken( $base, $fields, $self_id ) ) {
			return $base;
		}
		for ( $i = 2; $i < 1000; $i++ ) {
			$suffix    = '_' . $i;
			$candidate = mb_substr( $base, 0, self::MAX_LENGTH - strlen( $suffix ), 'UTF-8' ) . $suffix;
			if ( ! self::is_taken( $candidate, $fields, $self_id ) ) {
				return $candidate;
			}
		}
		return '';
	}

	/**
	 * 差し込み名のない項目に、ラベルから作った差し込み名を入れる.
	 *
	 * すでに差し込み名がある項目は、正しくない名前でも変えない.
	 * 前の項目に入れた名前と重ならないよう、上から順に入れる.
	 *
	 * @param  mixed $form_config フォーム設定.
	 * @return mixed 差し込み名を補ったフォーム設定（配列でなければそのまま返す）.
	 */
	public static function fill_missing( $form_config ) {
		if ( ! is_array( $form_config ) || empty( $form_config['fields'] ) || ! is_array( $form_config['fields'] ) ) {
			return $form_config;
		}
		foreach ( $form_config['fields'] as $index => $field ) {
			if ( ! self::is_input_field( $field ) ) {
				continue;
			}
			if ( isset( $field['mergeTag'] ) && is_scalar( $field['mergeTag'] ) && '' !== (string) $field['mergeTag'] ) {
				continue;
			}
			$tag = self::suggest( $field['label'] ?? '', $form_config['fields'], (string) $field['id'] );
			if ( '' !== $tag ) {
				$form_config['fields'][ $index ]['mergeTag'] = $tag;
			}
		}
		return $form_config;
	}

	/**
	 * 既存のフォームすべてに、差し込み名を一度だけ入れる.
	 *
	 * プラグインの更新後の最初の読み込みで動く。済んだらオプションに記録し、二度と動かない.
	 * 管理者が後から差し込み名を消しても、入れ直さない.
	 * フォームの更新日時は変えない.
	 *
	 * @since 1.12.0
	 */
	public static function maybe_backfill_existing_forms() {
		if ( get_option( self::BACKFILL_OPTION ) ) {
			return;
		}
		global $wpdb;
		$table_name = $wpdb->prefix . 'formii_forms';

		// テーブルがまだない（有効化の途中など）ときは、次の読み込みでやり直す.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) ) ) !== $table_name ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT id, form_config FROM {$table_name}", ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$config = json_decode( (string) $row['form_config'], true );
			$filled = self::fill_missing( $config );
			if ( $filled === $config ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table_name,
				array( 'form_config' => wp_json_encode( $filled ) ),
				array( 'id' => (int) $row['id'] ),
				array( '%s' ),
				array( '%d' )
			);
			Formii_Cache::delete_form( (int) $row['id'] );
		}
		Formii_Cache::flush_forms();
		update_option( self::BACKFILL_OPTION, 1, false );
	}
}
