<?php
/**
 * フォームビルダー画面テンプレート
 *
 * @package    Formii
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @subpackage Formii/admin/partials
 * @since      1.0.0
 */

// このファイルへの直接アクセスを防ぐ
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="wrap formii-admin">
	<div id="formii-form-builder-root" class="formii-admin">
		<!-- Reactコンポーネントがマウントされます -->
		<div class="formii-loading">
			<i class="fa-solid fa-circle-notch fa-spin formii-spinner" aria-hidden="true"></i>
			<span><?php esc_html_e( 'Loading...', 'formii' ); ?></span>
		</div>
	</div>
</div>
