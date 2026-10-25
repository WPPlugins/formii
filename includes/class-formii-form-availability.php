<?php
/**
 * 受付可否（受付期間・定員）の受け口
 *
 * 無料コアは判定を持たない。`formii_form_availability` フィルタの結果を正規化し、
 * ショートコードの描画・送信の共通経路・フォーム一覧の REST で使う。
 * 判定の中身は Formii Pro が差し込む（WordPress.org の配布物に Pro の機能を入れないため）。
 *
 * @package   Formii
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since     1.5.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 受付可否の受け口クラス
 *
 * @since 1.5.0
 */
class Formii_Form_Availability {

	/** ショートコードの描画 */
	const CONTEXT_RENDER = 'render';

	/** 送信の共通経路（JS あり・JS なし・submit_from_data） */
	const CONTEXT_SUBMIT = 'submit';

	/** 管理画面のフォーム一覧（GET /formii/v1/forms） */
	const CONTEXT_ADMIN = 'admin';

	/**
	 * 既定の状態（受付中・Pro の管理外）を返す。
	 *
	 * @since  1.5.0
	 * @return array{open: bool, reason: string, message: string, managed: bool}
	 */
	public static function default_state() {
		return array(
			'open'    => true,
			'reason'  => '',
			'message' => '',
			'managed' => false,
		);
	}

	/**
	 * フォームが送信を受け付けるかを問い合わせる。
	 *
	 * @since  1.5.0
	 * @param  int    $form_id     フォーム ID.
	 * @param  array  $form_config フォーム設定（form_config をデコードした配列）.
	 * @param  string $context     'render' | 'submit' | 'admin'.
	 * @return array{open: bool, reason: string, message: string, managed: bool}
	 */
	public static function check( $form_id, array $form_config, $context ) {
		$default = self::default_state();

		try {
			/**
			 * フォームの受付可否をフィルタする。
			 *
			 * 無料コアの既定は受付中。Formii Pro が受付期間・定員で判定する。
			 * reason は before（開始前）・after（終了後）・full（定員到達）・busy（混雑。送信時のみ）。
			 * managed は「このフォームを Pro が期間・定員で管理しているか」。
			 *
			 * @since 1.5.0
			 * @param array  $state       既定の状態 { open, reason, message, managed }.
			 * @param int    $form_id     フォーム ID.
			 * @param array  $form_config フォーム設定.
			 * @param string $context     'render' | 'submit' | 'admin'.
			 */
			$result = apply_filters( 'formii_form_availability', $default, (int) $form_id, $form_config, (string) $context );
		} catch ( \Throwable $e ) {
			// Pro の不具合でフォームが止まらないよう、受付中に倒す。
			return $default;
		}

		return self::normalize( $result );
	}

	/**
	 * フィルタの戻り値を正規化する。配列でない・open が真偽値でない場合は受付中。
	 *
	 * @since  1.5.0
	 * @param  mixed $result フィルタの戻り値.
	 * @return array{open: bool, reason: string, message: string, managed: bool}
	 */
	public static function normalize( $result ) {
		if ( ! is_array( $result ) || ! array_key_exists( 'open', $result ) || ! is_bool( $result['open'] ) ) {
			return self::default_state();
		}

		return array(
			'open'    => $result['open'],
			'reason'  => isset( $result['reason'] ) && is_string( $result['reason'] ) ? sanitize_key( $result['reason'] ) : '',
			'message' => isset( $result['message'] ) && is_string( $result['message'] ) ? $result['message'] : '',
			'managed' => ! empty( $result['managed'] ),
		);
	}

	/**
	 * 判定が文言を返さなかったときの既定の文言。
	 *
	 * @since  1.5.0
	 * @return string
	 */
	public static function fallback_message() {
		return __( 'This form is not accepting submissions right now.', 'formii' );
	}

	/**
	 * 状態から表示する文言を返す。
	 *
	 * @since  1.5.0
	 * @param  array $state normalize() 済みの状態.
	 * @return string
	 */
	public static function message_for( array $state ) {
		return isset( $state['message'] ) && '' !== $state['message'] ? $state['message'] : self::fallback_message();
	}

	/**
	 * フォームの代わりに出す締め切りの HTML を返す。
	 *
	 * 文言は esc_html してから改行だけ <br> にする（公開 JS の差し替えも同じ構造にする）。
	 *
	 * @since  1.5.0
	 * @param  int   $form_id  フォーム ID.
	 * @param  array $state    normalize() 済みの状態.
	 * @param  bool  $not_sent 「入力した内容は送信されていません。」を添えるか.
	 * @return string
	 */
	public static function render_closed_html( $form_id, array $state, $not_sent = false ) {
		$reason = isset( $state['reason'] ) && '' !== $state['reason'] ? $state['reason'] : 'closed';

		$html = sprintf(
			'<div class="formii-form-closed formii-form-closed--%1$s" role="status">%2$s</div>',
			esc_attr( $reason ),
			nl2br( esc_html( self::message_for( $state ) ), false )
		);

		if ( $not_sent ) {
			$html .= '<p class="formii-form-closed__note">' . esc_html__( 'Your entry has not been sent.', 'formii' ) . '</p>';
		}

		return sprintf(
			'<div class="formii-form-container" id="formii-form-%1$d" data-form-id="%1$d">%2$s</div>',
			(int) $form_id,
			$html
		);
	}
}
