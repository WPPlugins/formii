<?php
/**
 * プラン制限クラス
 *
 * ライセンスキーに基づいてプランを判定し、各機能のアクセス可否を制御する。
 * ライセンスキー未設定時は無料プランとして動作する。
 *
 * @package   Formii
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since     1.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * プラン制限クラス
 *
 * @since 1.1.0
 */
class Formii_Plan_Limits {

	/** プラン定数 */
	const PLAN_FREE           = 'free';
	const PLAN_PERSONAL       = 'personal';
	const PLAN_SMALL_BUSINESS = 'small_business';
	const PLAN_BUSINESS       = 'business';

	/** 機能名定数 */
	const FEATURE_FILE_ATTACHMENT      = 'file_attachment';
	const FEATURE_AUTO_REPLY           = 'auto_reply_email';
	const FEATURE_STAR_MARKING         = 'star_marking';
	const FEATURE_ADVANCED_FIELDS      = 'advanced_fields';
	const FEATURE_STATUS_MGMT          = 'status_management';
	const FEATURE_CSV_EXPORT           = 'csv_export';
	const FEATURE_INTERNAL_MEMO        = 'internal_memo';
	const FEATURE_BULK_OPERATIONS      = 'bulk_operations';
	const FEATURE_RECAPTCHA            = 'recaptcha';
	const FEATURE_HONEYPOT             = 'honeypot';
	const FEATURE_RATE_LIMIT           = 'rate_limit';
	const FEATURE_POSTAL_CODE_AUTOFILL = 'postal_code_autofill';
	const FEATURE_FURIGANA_AUTOFILL    = 'furigana_autofill';
	const FEATURE_CONDITIONAL_LOGIC    = 'conditional_logic';
	const FEATURE_CUSTOM_STATUS        = 'custom_status';
	const FEATURE_FORM_AVAILABILITY    = 'form_availability';
	const FEATURE_INQUIRY_RETENTION    = 'inquiry_retention';
	const FEATURE_PAGE_EMBED           = 'page_embed';
	const FEATURE_DASHBOARD_WIDGET     = 'dashboard_widget';
	const FEATURE_INQUIRY_ACCESS       = 'inquiry_access';
	const FEATURE_INQUIRY_REPLY        = 'inquiry_reply';

	/**
	 * プラン別機能フラグ（true = 利用可能）.
	 *
	 * @var array<string, string[]>
	 */
	private static $feature_matrix = array(
		self::FEATURE_FILE_ATTACHMENT      => array( self::PLAN_PERSONAL, self::PLAN_SMALL_BUSINESS, self::PLAN_BUSINESS ),
		// 自動返信メールは無料化（問い合わせフォームの標準装備。WP.org 版の確定方針）.
		self::FEATURE_AUTO_REPLY           => array( self::PLAN_FREE, self::PLAN_PERSONAL, self::PLAN_SMALL_BUSINESS, self::PLAN_BUSINESS ),
		self::FEATURE_STAR_MARKING         => array( self::PLAN_PERSONAL, self::PLAN_SMALL_BUSINESS, self::PLAN_BUSINESS ),
		self::FEATURE_ADVANCED_FIELDS      => array( self::PLAN_PERSONAL, self::PLAN_SMALL_BUSINESS, self::PLAN_BUSINESS ),
		// 郵便番号→住所オートフィル（Pro に同梱した日本郵便データを使い、外部へは通信しない）は
		// パーソナル以上の Pro 機能。無料版の住所は外部通信ゼロ（静的47都道府県＋テキスト）。
		self::FEATURE_POSTAL_CODE_AUTOFILL => array( self::PLAN_PERSONAL, self::PLAN_SMALL_BUSINESS, self::PLAN_BUSINESS ),
		self::FEATURE_FURIGANA_AUTOFILL    => array( self::PLAN_PERSONAL, self::PLAN_SMALL_BUSINESS, self::PLAN_BUSINESS ),
		self::FEATURE_STATUS_MGMT          => array( self::PLAN_SMALL_BUSINESS, self::PLAN_BUSINESS ),
		self::FEATURE_CSV_EXPORT           => array( self::PLAN_BUSINESS ),
		self::FEATURE_INTERNAL_MEMO        => array( self::PLAN_SMALL_BUSINESS, self::PLAN_BUSINESS ),
		self::FEATURE_BULK_OPERATIONS      => array( self::PLAN_SMALL_BUSINESS, self::PLAN_BUSINESS ),
		self::FEATURE_RECAPTCHA            => array( self::PLAN_SMALL_BUSINESS, self::PLAN_BUSINESS ),
		self::FEATURE_HONEYPOT             => array( self::PLAN_PERSONAL, self::PLAN_SMALL_BUSINESS, self::PLAN_BUSINESS ),
		self::FEATURE_RATE_LIMIT           => array( self::PLAN_PERSONAL, self::PLAN_SMALL_BUSINESS, self::PLAN_BUSINESS ),
		self::FEATURE_CONDITIONAL_LOGIC    => array( self::PLAN_BUSINESS ),
		self::FEATURE_CUSTOM_STATUS        => array( self::PLAN_BUSINESS ),
		// 受付期間・定員（開始/終了日時と先着の件数で受付を締め切る）はスモールビジネス以上の Pro 機能。
		// 判定は Formii Pro の Formii_Pro_Form_Availability が formii_form_availability で行う。
		self::FEATURE_FORM_AVAILABILITY    => array( self::PLAN_SMALL_BUSINESS, self::PLAN_BUSINESS ),
		// 問い合わせ本体の保存期間（期限切れを添付・メモごと自動削除）はビジネスのみの Pro 機能。
		// 削除は Formii Pro の Formii_Pro_Inquiry_Retention が日次 cron で行う。
		self::FEATURE_INQUIRY_RETENTION    => array( self::PLAN_BUSINESS ),
		// ダッシュボードウィジェット（未読・対応状況の件数と受信数の前週比、新着を表示）はビジネスのみの Pro 機能。
		// 描画は Formii Pro の Formii_Pro_Dashboard_Widget が行う。
		self::FEATURE_DASHBOARD_WIDGET     => array( self::PLAN_BUSINESS ),
		// 問い合わせ担当者の権限（管理者以外のユーザーへ問い合わせ対応の権限を割り当てる）はビジネスのみの Pro 機能。
		// 割り当ての保存と付与は Formii Pro が行う。
		self::FEATURE_INQUIRY_ACCESS       => array( self::PLAN_BUSINESS ),
		// 管理画面からの返信（問い合わせ詳細から問い合わせ者へメールを送り、履歴を残す）はビジネスのみの Pro 機能。
		// 送信と履歴の保存は Formii Pro の Formii_Pro_Inquiry_Reply が行う。
		self::FEATURE_INQUIRY_REPLY        => array( self::PLAN_BUSINESS ),
		// ページ挿入（フォーム編集画面から固定ページへショートコードを足す）はパーソナル以上の Pro 機能。
		// 処理は Formii Pro の Formii_Pro_Page_Embed_Controller が行う。
		self::FEATURE_PAGE_EMBED           => array( self::PLAN_PERSONAL, self::PLAN_SMALL_BUSINESS, self::PLAN_BUSINESS ),
	);

	/**
	 * プラン別許可フィールドタイプ.
	 *
	 * @var array<string, string[]|null>
	 */
	private static $field_type_matrix = array(
		self::PLAN_FREE           => array(
			'text',
			'email',
			'email_confirm',
			'textarea',
			'checkbox',
			'radio',
			'select',
			'birthdate',
			'gender',
			'name',
			'furigana',
			'address',
			'phone',
			'postal_code',
			'consent',
		),
		self::PLAN_PERSONAL       => array(
			'text',
			'email',
			'email_confirm',
			'textarea',
			'checkbox',
			'radio',
			'select',
			'birthdate',
			'gender',
			'name',
			'furigana',
			'file',
			'address',
			'phone',
			'postal_code',
			'consent',
			'date',
			'time',
			'datetime',
			'number',
			'rating',
			'confirmation',
			'section',
			'hidden',
		),
		self::PLAN_SMALL_BUSINESS => null, // null = すべて許可.
		self::PLAN_BUSINESS       => null, // null = すべて許可.
	);

	/**
	 * 現在のプランを取得する。
	 * ライセンスキー未設定時は無料プランを返す。
	 *
	 * @since  1.1.0
	 * @return string プラン識別子
	 */
	public static function get_current_plan() {
		// 無料コア単体では常に無料プラン。ライセンス概念は Formii Pro の責務であり、
		// 無料コアが DB の formii_license_data を直接信頼するとプラン判定が壊れる
		// （例: Pro 無効化後に残存するライセンスデータで有料機能が誤って解錠され、
		// 実装が Pro 側にしかない機能を無料コアが呼んで 500/404 になる）。
		// プラン昇格は必ず Formii Pro の formii_current_plan フィルタ経由で行う。
		$plan = self::PLAN_FREE;

		/**
		 * 現在のプランをフィルタ可能にする。
		 * Formii Pro がライセンス検証結果で上書きする（無料コア既定は free）。
		 *
		 * @since 1.3.0
		 * @param string $plan プラン識別子.
		 */
		return apply_filters( 'formii_current_plan', $plan );
	}

	/**
	 * 指定した機能が現在のプランで利用可能かを返す。
	 *
	 * @since  1.1.0
	 * @param  string $feature 機能名定数.
	 * @return bool 利用可能なら true
	 */
	public static function is_feature_enabled( $feature ) {
		$enabled = isset( self::$feature_matrix[ $feature ] )
			&& in_array( self::get_current_plan(), self::$feature_matrix[ $feature ], true );

		/**
		 * 機能の有効/無効をフィルタ可能にする。
		 * Formii Pro が現在プランに応じて有料機能を有効化する。
		 *
		 * @since 1.3.0
		 * @param bool   $enabled 有効なら true.
		 * @param string $feature 機能名.
		 */
		return apply_filters( 'formii_feature_enabled', $enabled, $feature );
	}

	/**
	 * 現在のプランで使用可能なフィールドタイプ一覧を返す。
	 * null の場合はすべてのタイプが許可される（business / small_business）。
	 *
	 * @since  1.1.0
	 * @return array|null 許可フィールドタイプ配列、または null（無制限）
	 */
	public static function get_allowed_field_types() {
		$plan  = self::get_current_plan();
		$types = self::$field_type_matrix[ $plan ] ?? null;

		/**
		 * 許可フィールド型をフィルタ可能にする（null = 全許可）。
		 * Formii Pro が高度フィールド型を許可リストへ追加する。
		 *
		 * @since 1.3.0
		 * @param array|null $types 許可フィールド型スラッグ配列、または null.
		 */
		return apply_filters( 'formii_allowed_field_types', $types );
	}

	/**
	 * 指定したフィールドタイプが現在のプランで使用可能かを返す。
	 *
	 * @since  1.1.0
	 * @param  string $field_type フィールドタイプ.
	 * @return bool 使用可能なら true
	 */
	public static function is_field_type_allowed( $field_type ) {
		$allowed = self::get_allowed_field_types();
		if ( null === $allowed ) {
			return true;
		}
		return in_array( $field_type, $allowed, true );
	}

	/**
	 * 指定したフィールドタイプが実際に描画・処理できる（登録済みの）型かを返す。
	 *
	 * 無料コアが自前で扱う型（無料プランの許可型）か、formii_register_field_types で
	 * 登録された型なら true。Pro 無効化後に残った file・date・rating などの未登録型は
	 * false となり、公開フォームの描画・送信時の検証・保存の対象から外す。
	 *
	 * @since  1.3.0
	 * @param  string     $field_type フィールドタイプ.
	 * @param  array|null $registered formii_register_field_types の結果（呼び出し側で取得済みなら渡す）.
	 * @return bool 登録済みなら true
	 */
	public static function is_field_type_registered( string $field_type, ?array $registered = null ): bool {
		if ( in_array( $field_type, self::$field_type_matrix[ self::PLAN_FREE ], true ) ) {
			return true;
		}
		if ( null === $registered ) {
			/** このフィルタの説明は public/partials/form-display.php を参照。 */
			$registered = apply_filters( 'formii_register_field_types', array() );
		}
		return is_array( $registered ) && isset( $registered[ $field_type ] );
	}

	/**
	 * プランの表示名を返す。
	 *
	 * @since  1.1.0
	 * @param  string $plan プラン識別子.
	 * @return string 表示名
	 */
	public static function get_plan_label( $plan = '' ) {
		if ( '' === $plan ) {
			$plan = self::get_current_plan();
		}
		$labels = array(
			self::PLAN_FREE           => __( 'Free', 'formii' ),
			self::PLAN_PERSONAL       => __( 'Personal', 'formii' ),
			self::PLAN_SMALL_BUSINESS => __( 'Small Business', 'formii' ),
			self::PLAN_BUSINESS       => __( 'Business', 'formii' ),
		);
		return $labels[ $plan ] ?? __( 'Free', 'formii' );
	}

	/**
	 * 機能に必要な最低プランの表示名を返す。
	 *
	 * @since  1.1.0
	 * @param  string $feature 機能名定数.
	 * @return string 最低プランの表示名
	 */
	public static function get_required_plan_label( $feature ) {
		if ( ! isset( self::$feature_matrix[ $feature ] ) ) {
			return self::get_plan_label( self::PLAN_BUSINESS );
		}
		$plans = self::$feature_matrix[ $feature ];
		$first = $plans[0] ?? self::PLAN_BUSINESS;
		return self::get_plan_label( $first );
	}

	/**
	 * 現在のプランの全機能フラグを配列で返す（フロントエンド向け）。
	 *
	 * @since  1.1.0
	 * @return array 機能名 => bool のマップ
	 */
	public static function get_features_for_frontend() {
		$result = array();
		foreach ( array_keys( self::$feature_matrix ) as $feature ) {
			$result[ $feature ] = self::is_feature_enabled( $feature );
		}

		/**
		 * フロントエンド向け機能フラグマップをフィルタ可能にする。
		 * Formii Pro が独自機能フラグを merge する。
		 *
		 * @since 1.3.0
		 * @param array $result 機能名 => bool のマップ.
		 */
		return apply_filters( 'formii_features_for_frontend', $result );
	}
}
