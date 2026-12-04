<?php
/**
 * フォーム確認画面テンプレート
 *
 * フォームの入力内容確認画面として使用されます。
 *
 * @package    Formii
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @subpackage Formii/public/partials
 * @since      1.0.0
 *
 * @var int    $form_id               フォームID
 * @var string $form_name             フォーム名
 * @var array  $fields                フィールド配列
 */

// このファイルへの直接アクセスを防ぐ
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="formii-confirmation-screen"
	style="display: none;"
	data-form-id="<?php echo esc_attr( $form_id ); ?>"
	role="dialog"
	aria-modal="true"
	aria-labelledby="formii-confirmation-title-<?php echo esc_attr( $form_id ); ?>"
	aria-describedby="formii-confirmation-desc-<?php echo esc_attr( $form_id ); ?>">
	<div class="formii-confirmation-header">
		<h3 id="formii-confirmation-title-<?php echo esc_attr( $form_id ); ?>" class="formii-confirmation-title"><?php esc_html_e( 'Review Your Input', 'formii' ); ?></h3>
		<p id="formii-confirmation-desc-<?php echo esc_attr( $form_id ); ?>" class="formii-confirmation-description">
			<?php
			// フォーム設定「確認画面メッセージ」（settings.confirmationMessage）が
			// あればそれを表示し、無ければ既定の説明文にフォールバックする。
			// $confirmation_message は form-display.php から同一スコープで渡される。
			$formii_conf_msg = isset( $confirmation_message ) ? trim( (string) $confirmation_message ) : '';
			if ( '' !== $formii_conf_msg ) {
				echo nl2br( esc_html( $formii_conf_msg ) );
			} else {
				esc_html_e( 'Please check the details below before submitting.', 'formii' );
				echo '<br>';
				esc_html_e( 'If you need to make changes, click the Back button.', 'formii' );
			}
			?>
		</p>
	</div>

	<div class="formii-confirmation-body">
		<!-- 確認内容がJavaScriptで動的に挿入されます -->
	</div>

	<div class="formii-confirmation-footer">
		<button type="button"
				class="formii-button formii-button-secondary formii-confirmation-back"
				aria-label="<?php esc_attr_e( 'Go back to input screen', 'formii' ); ?>">
			<?php // 文字の「←」はフォントによって字面が下がるため、SVG で描いてラベルと縦中心を揃える。 ?>
			<span class="formii-button-icon" aria-hidden="true"><svg viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M13 8H3M7 4L3 8l4 4"/></svg></span>
			<span class="formii-button-text"><?php esc_html_e( 'Back', 'formii' ); ?></span>
		</button>
		<button type="button"
				class="formii-button formii-button-primary formii-confirmation-submit"
				aria-label="<?php esc_attr_e( 'Submit the form', 'formii' ); ?>">
			<span class="formii-button-text formii-submit-text"><?php echo esc_html( isset( $submit_button_text ) && '' !== $submit_button_text ? $submit_button_text : __( 'Submit', 'formii' ) ); ?></span>
			<span class="formii-button-loading formii-submit-loading" style="display: none;" aria-hidden="true" aria-live="polite">
				<?php esc_html_e( 'Sending...', 'formii' ); ?>
			</span>
		</button>
	</div>
</div>
