<?php
/**
 * フォーム表示テンプレート
 *
 * [formii_form] ショートコードで使用されます。
 *
 * @package    Formii
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @subpackage Formii/public/partials
 * @since      1.0.0
 *
 * @var int    $form_id               フォームID
 * @var string $form_name             フォーム名
 * @var array  $fields                フィールド配列
 * @var array  $settings              フォーム設定
 * @var string $submit_button_text    送信ボタンテキスト
 * @var string $confirmation_message  確認メッセージ
 * @var bool   $formii_confirmation_enabled  確認画面の有効・無効
 */

// このファイルへの直接アクセスを防ぐ
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ショートコード以外（テスト用の描画ヘルパー等）から読み込まれた場合は未定義のため、有効として扱う。
$formii_confirmation_enabled = isset( $formii_confirmation_enabled ) ? (bool) $formii_confirmation_enabled : true;

// JS 無効時の通常 POST の送信結果（Formii_Form_Handler::consume_submission_result()）。
// ショートコード以外（テスト用の描画ヘルパー等）から読み込まれた場合は未定義のため null とする。
$formii_result        = isset( $formii_result ) && is_array( $formii_result ) ? $formii_result : null;
$formii_result_type   = isset( $formii_result['type'] ) ? $formii_result['type'] : '';
$formii_result_errors = 'error' === $formii_result_type && isset( $formii_result['errors'] ) && is_array( $formii_result['errors'] )
	? $formii_result['errors']
	: array();
$formii_result_values = 'error' === $formii_result_type && isset( $formii_result['values'] ) && is_array( $formii_result['values'] )
	? $formii_result['values']
	: array();
?>

<div class="formii-form-container" id="formii-form-<?php echo esc_attr( $form_id ); ?>" data-form-id="<?php echo esc_attr( $form_id ); ?>">
	<!-- 送信成功メッセージ（送信成功時に JS がサンクスページ設定の完了メッセージで
		上書きする。ここはメッセージ未設定時のフォールバック文言）。 -->
	<?php if ( 'success' === $formii_result_type ) : ?>
		<div class="formii-form-success" role="alert" aria-live="polite">
			<p><?php echo esc_html( $formii_result['message'] ); ?></p>
			<?php if ( ! empty( $formii_result['notice'] ) ) : ?>
				<div class="formii-form-notice"><?php echo esc_html( $formii_result['notice'] ); ?></div>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<div class="formii-form-success" style="display: none;" role="alert" aria-live="polite">
			<p><?php esc_html_e( 'Your inquiry has been received.', 'formii' ); ?></p>
		</div>
	<?php endif; ?>

	<!-- フォーム本体 -->
	<form class="formii-form" method="post" action="" enctype="multipart/form-data" data-form-id="<?php echo esc_attr( $form_id ); ?>"<?php echo $formii_confirmation_enabled ? '' : ' data-confirmation="disabled"'; ?> novalidate>
		<?php
		// Nonceフィールド
		Formii_Nonce::field( 'submit_form_' . $form_id );

		// フォームID（hidden）
		?>
		<input type="hidden" name="formii_form_id" value="<?php echo esc_attr( $form_id ); ?>">
		<input type="hidden" name="action" value="formii_submit_form">

		<!-- フォーム全体のバリデーションエラー（送信時に誤りがある場合に JS が表示） -->
		<!-- フロントは Font Awesome を読み込まないため、依存のないインライン SVG アイコンを使う -->
		<div class="formii-form-validation-error" role="alert" aria-live="assertive"<?php echo 'error' === $formii_result_type ? '' : ' style="display: none;"'; ?>>
			<svg class="formii-form-validation-error__icon" viewBox="0 0 20 20" width="20" height="20" aria-hidden="true" focusable="false">
				<circle cx="10" cy="10" r="8" fill="currentColor" />
				<path d="M10 5.25a1 1 0 011 1v4.25a1 1 0 11-2 0V6.25a1 1 0 011-1z" fill="#fff" />
				<circle cx="10" cy="13.9" r="1.15" fill="#fff" />
			</svg>
			<?php if ( 'error' === $formii_result_type ) : ?>
				<span><?php echo esc_html( $formii_result['message'] ); ?></span>
			<?php else : ?>
				<span><?php esc_html_e( 'There are errors in your input. Please check the highlighted fields.', 'formii' ); ?></span>
			<?php endif; ?>
		</div>

		<?php
		/**
		 * フォームフィールド出力前のアクション。
		 * Formii Pro がハニーポット等の隠しフィールドをここへ注入する
		 * （無料コアはスパム対策を持たない）。
		 *
		 * @since 1.3.0
		 * @param int $form_id フォーム ID.
		 */
		do_action( 'formii_form_before_fields', $form_id );
		?>

		<?php if ( ! empty( $fields ) ) : ?>
			<?php
			// フィールドをorderでソート
			/**
			 * 高度フィールド型の描画/検証ディスパッチ表。
			 * Formii Pro が `[ type => [ 'render' => callable, 'validate' => callable ] ]`
			 * を登録する。無料コアは高度型の描画コードを持たず、ここへ委譲する。
			 *
			 * @since 1.3.0
			 * @param array $types 型スラッグ => コールバック定義。
			 */
			$formii_registered_field_types = apply_filters( 'formii_register_field_types', array() );

			usort(
				$fields,
				function ( $a, $b ) {
					$order_a = isset( $a['order'] ) ? intval( $a['order'] ) : 0;
					$order_b = isset( $b['order'] ) ? intval( $b['order'] ) : 0;
					return $order_a - $order_b;
				}
			);
			?>

			<?php foreach ( $fields as $field ) : ?>
				<?php
				$field_id      = isset( $field['id'] ) ? sanitize_key( $field['id'] ) : '';
				$field_type    = isset( $field['type'] ) ? sanitize_text_field( $field['type'] ) : 'text';
				$field_label   = isset( $field['label'] ) ? sanitize_text_field( $field['label'] ) : '';
				$field_name    = isset( $field['name'] ) ? sanitize_key( $field['name'] ) : $field_id;
				$is_required   = isset( $field['required'] ) && $field['required'];
				$placeholder   = isset( $field['placeholder'] ) ? sanitize_text_field( $field['placeholder'] ) : '';
				// ビルダーは既定値を defaultValue キーで保存する。旧キー default も後方互換で許容する。
				$default_value = isset( $field['defaultValue'] )
					? sanitize_text_field( $field['defaultValue'] )
					: ( isset( $field['default'] ) ? sanitize_text_field( $field['default'] ) : '' );
				$description   = isset( $field['description'] ) ? sanitize_text_field( $field['description'] ) : '';
				$validation    = isset( $field['validation'] ) ? $field['validation'] : array();
				// ビルダーは検証エラー文言を validation.message に保存する（旧キー errorMessage も許容）。
				$error_message = '';
				if ( isset( $validation['message'] ) && '' !== $validation['message'] ) {
					$error_message = sanitize_text_field( $validation['message'] );
				} elseif ( isset( $validation['errorMessage'] ) && '' !== $validation['errorMessage'] ) {
					$error_message = sanitize_text_field( $validation['errorMessage'] );
				}
				$css_class        = isset( $field['cssClass'] ) ? sanitize_text_field( $field['cssClass'] ) : '';
				$aria_describedby = array();

				// JS 無効時の送信でエラーになった場合は、入力した値をフォームへ戻す（単一値の欄のみ）。
				if ( isset( $formii_result_values[ $field_name ] ) && is_string( $formii_result_values[ $field_name ] ) ) {
					$default_value = $formii_result_values[ $field_name ];
				}
				// 配列・複合型（チェックボックス群・姓名・住所・生年月日）の前回値と、確認用メールの再入力値。
				$formii_old_parts   = isset( $formii_result_values[ $field_name ] ) && is_array( $formii_result_values[ $field_name ] )
					? $formii_result_values[ $field_name ]
					: array();
				$formii_old_confirm = isset( $formii_result_values[ $field_name . '_confirm' ] ) && is_string( $formii_result_values[ $field_name . '_confirm' ] )
					? $formii_result_values[ $field_name . '_confirm' ]
					: '';

				// 未登録の型（Pro 無効化後に残った file・date・rating など）は描画しない。
				// 送信時の検証でも同じ判定で除外するため、欄が消えても送信は通る。
				if ( ! Formii_Plan_Limits::is_field_type_registered( $field_type, is_array( $formii_registered_field_types ) ? $formii_registered_field_types : array() ) ) {
					continue;
				}

				if ( $description ) {
					$aria_describedby[] = $field_id . '-description';
				}
				// JS 無効時の送信でこの欄にエラーがあった場合は、入力にエラー状態を付け、
				// 表示したエラー文（-error）を参照させる（JS の showError と同じ扱い）。
				$formii_has_error = isset( $formii_result_errors[ $field_id ] );
				if ( $formii_has_error ) {
					$aria_describedby[] = $field_id . '-error';
				}

				// 条件分岐設定（表示/非表示の条件）。無料コアは設定を DOM へ出力するのみで
				// 評価しない。Formii Pro のフロント/サーバがこの設定を読み取り評価する。
				$has_conditional = ! empty( $field['conditional']['enabled'] )
					&& ! empty( $field['conditional']['rules'] );

				// グループ系（複数コントロールを束ねる型）かどうか。
				// これらの型は $field_id を持つフォームコントロールが存在しないため、
				// 共通ラベルを <label for> で出すと参照先の無い for になってしまう。
				// span + コンテナ側の aria-labelledby で関連付ける（WCAG 1.3.1 / 3.3.2）。
				// Pro などが formii_register_field_types で登録する型も、
				// 'is_group' => true を宣言すればグループ扱いにする（例: rating）。
				// これを見ないと、登録型は <label for> 側に落ちて参照先の無い for になる。
				$has_options    = isset( $field['options'] ) && is_array( $field['options'] ) && ! empty( $field['options'] );
				$is_group       = in_array( $field_type, array( 'radio', 'gender', 'birthdate', 'name', 'furigana', 'address' ), true )
					|| ( 'checkbox' === $field_type && $has_options )
					|| ! empty( $formii_registered_field_types[ $field_type ]['is_group'] );
				$group_label_id = $field_id . '-label';
				?>

				<?php
				// 高度型: Pro が formii_register_field_types で render callback を
				// 登録していれば委譲する（無料コアは高度型の描画コードを持たない）。
				if ( isset( $formii_registered_field_types[ $field_type ]['render'] )
					&& is_callable( $formii_registered_field_types[ $field_type ]['render'] ) ) {
					call_user_func(
						$formii_registered_field_types[ $field_type ]['render'],
						$field,
						array(
							'field_id'      => $field_id,
							'field_name'    => $field_name,
							'field_label'   => $field_label,
							'css_class'     => $css_class,
							'default_value' => $default_value,
							'is_required'   => $is_required,
						)
					);
					continue;
				}

				?>

				<div class="formii-form-field formii-field-<?php echo esc_attr( $field_type ); ?> <?php echo esc_attr( $css_class ); ?>" data-field-id="<?php echo esc_attr( $field_id ); ?>"
					<?php if ( $error_message ) : ?>
					data-formii-error-message="<?php echo esc_attr( $error_message ); ?>"
					<?php endif; ?>
					<?php if ( $has_conditional ) : ?>
					data-formii-conditional="<?php echo esc_attr( wp_json_encode( $field['conditional'] ) ); ?>"
					<?php endif; ?>
					<?php
					/**
					 * フィールドラッパーに追加する data 属性を絞り込む。
					 *
					 * @since 1.6.0
					 * @param array $attributes 属性名 => 属性値。既定は空配列。
					 * @param array $field      フィールド定義。
					 * @param int   $form_id    フォーム ID。
					 */
					$formii_wrapper_attributes = apply_filters( 'formii_field_wrapper_attributes', array(), $field, (int) $form_id );
					// 配列以外が返っても描画を壊さない。属性名は data-* だけを許可する。
					foreach ( is_array( $formii_wrapper_attributes ) ? $formii_wrapper_attributes : array() as $formii_attr_name => $formii_attr_value ) {
						if ( is_string( $formii_attr_name ) && is_scalar( $formii_attr_value )
							&& preg_match( '/^data-[a-z0-9-]+$/', $formii_attr_name ) ) {
							echo ' ' . esc_attr( $formii_attr_name ) . '="' . esc_attr( (string) $formii_attr_value ) . '"';
						}
					}
					?>
				>
					<?php if ( $is_group ) : ?>
						<span class="formii-form-label" id="<?php echo esc_attr( $group_label_id ); ?>">
							<?php echo esc_html( $field_label ); ?>
							<?php if ( $is_required ) : ?>
								<span class="formii-required"><?php esc_html_e( 'Required', 'formii' ); ?></span>
							<?php endif; ?>
						</span>
					<?php else : ?>
						<label class="formii-form-label" for="<?php echo esc_attr( $field_id ); ?>">
							<?php echo esc_html( $field_label ); ?>
							<?php if ( $is_required ) : ?>
								<span class="formii-required"><?php esc_html_e( 'Required', 'formii' ); ?></span>
							<?php endif; ?>
						</label>
					<?php endif; ?>

					<?php if ( $description ) : ?>
						<p class="formii-field-description" id="<?php echo esc_attr( $field_id ); ?>-description">
							<?php echo esc_html( $description ); ?>
						</p>
					<?php endif; ?>

					<?php
					// フィールドタイプ別のレンダリング
					switch ( $field_type ) {
						case 'textarea':
							?>
							<textarea
								id="<?php echo esc_attr( $field_id ); ?>"
								name="<?php echo esc_attr( $field_name ); ?>"
								class="formii-form-textarea"
								placeholder="<?php echo esc_attr( $placeholder ); ?>"
								<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
								<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
								<?php echo $formii_has_error ? 'aria-invalid="true"' : ''; ?>
								<?php
								// 検証属性（クライアント側 validateField が参照する）。
								if ( isset( $validation['minLength'] ) && '' !== $validation['minLength'] ) {
									echo 'minlength="' . esc_attr( $validation['minLength'] ) . '"';
								}
								if ( isset( $validation['maxLength'] ) && '' !== $validation['maxLength'] ) {
									echo 'maxlength="' . esc_attr( $validation['maxLength'] ) . '"';
								}
								?>
								rows="5"
							><?php echo esc_textarea( $default_value ); ?></textarea>
							<?php
							break;

						case 'select':
							?>
							<select
								id="<?php echo esc_attr( $field_id ); ?>"
								name="<?php echo esc_attr( $field_name ); ?>"
								class="formii-form-select"
								<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
								<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
								<?php echo $formii_has_error ? 'aria-invalid="true"' : ''; ?>
							>
								<option value=""><?php esc_html_e( 'Please select', 'formii' ); ?></option>
								<?php
								if ( isset( $field['options'] ) && is_array( $field['options'] ) ) {
									foreach ( $field['options'] as $option ) {
										$option_value = isset( $option['value'] ) ? sanitize_text_field( $option['value'] ) : '';
										$option_label = isset( $option['label'] ) ? sanitize_text_field( $option['label'] ) : $option_value;
										$selected     = ( $default_value === $option_value ) ? 'selected' : '';
										?>
										<option value="<?php echo esc_attr( $option_value ); ?>" <?php echo esc_attr( $selected ); ?>>
											<?php echo esc_html( $option_label ); ?>
										</option>
										<?php
									}
								}
								?>
							</select>
							<?php
							break;

						case 'birthdate':
							// 生年月日: 年/月/日の3セレクト。年は降順（開始〜終了年、既定 1900〜当年）。
							// 日はフロント JS がうるう年対応で動的調整する（初期は 1〜31）。
							$formii_bstart = ( isset( $field['birthYearStart'] ) && $field['birthYearStart'] )
								? intval( $field['birthYearStart'] ) : 1900;
							$formii_bend   = ( isset( $field['birthYearEnd'] ) && $field['birthYearEnd'] )
								? intval( $field['birthYearEnd'] ) : intval( current_time( 'Y' ) );
							if ( $formii_bend < $formii_bstart ) {
								$formii_bend = $formii_bstart;
							}
							?>
							<div class="formii-birthdate-group" id="<?php echo esc_attr( $field_id ); ?>" data-formii-field-type="birthdate" role="group" aria-labelledby="<?php echo esc_attr( $group_label_id ); ?>"<?php echo ! empty( $aria_describedby ) ? ' aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>>
								<span class="formii-birthdate-part">
									<select id="<?php echo esc_attr( $field_id ); ?>_year" name="<?php echo esc_attr( $field_name ); ?>[year]" class="formii-form-select" data-formii-date-part="year" <?php echo $is_required ? 'required aria-required="true"' : ''; ?><?php echo ! empty( $aria_describedby ) ? ' aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?><?php echo $formii_has_error ? ' aria-invalid="true"' : ''; ?>>
										<option value="">--</option>
										<?php for ( $formii_y = $formii_bend; $formii_y >= $formii_bstart; $formii_y-- ) : ?>
											<option value="<?php echo esc_attr( $formii_y ); ?>" <?php selected( isset( $formii_old_parts['year'] ) ? (string) $formii_old_parts['year'] : '', (string) $formii_y ); ?>><?php echo esc_html( $formii_y ); ?></option>
										<?php endfor; ?>
									</select>
									<label class="formii-birthdate-unit" for="<?php echo esc_attr( $field_id ); ?>_year"><?php esc_html_e( 'Year', 'formii' ); ?></label>
								</span>
								<span class="formii-birthdate-part">
									<select id="<?php echo esc_attr( $field_id ); ?>_month" name="<?php echo esc_attr( $field_name ); ?>[month]" class="formii-form-select" data-formii-date-part="month" <?php echo $is_required ? 'required aria-required="true"' : ''; ?><?php echo ! empty( $aria_describedby ) ? ' aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?><?php echo $formii_has_error ? ' aria-invalid="true"' : ''; ?>>
										<option value="">--</option>
										<?php for ( $formii_m = 1; $formii_m <= 12; $formii_m++ ) : ?>
											<option value="<?php echo esc_attr( $formii_m ); ?>" <?php selected( isset( $formii_old_parts['month'] ) ? (string) $formii_old_parts['month'] : '', (string) $formii_m ); ?>><?php echo esc_html( $formii_m ); ?></option>
										<?php endfor; ?>
									</select>
									<label class="formii-birthdate-unit" for="<?php echo esc_attr( $field_id ); ?>_month"><?php esc_html_e( 'Month', 'formii' ); ?></label>
								</span>
								<span class="formii-birthdate-part">
									<select id="<?php echo esc_attr( $field_id ); ?>_day" name="<?php echo esc_attr( $field_name ); ?>[day]" class="formii-form-select" data-formii-date-part="day" <?php echo $is_required ? 'required aria-required="true"' : ''; ?><?php echo ! empty( $aria_describedby ) ? ' aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?><?php echo $formii_has_error ? ' aria-invalid="true"' : ''; ?>>
										<option value="">--</option>
										<?php for ( $formii_d = 1; $formii_d <= 31; $formii_d++ ) : ?>
											<option value="<?php echo esc_attr( $formii_d ); ?>" <?php selected( isset( $formii_old_parts['day'] ) ? (string) $formii_old_parts['day'] : '', (string) $formii_d ); ?>><?php echo esc_html( $formii_d ); ?></option>
										<?php endfor; ?>
									</select>
									<label class="formii-birthdate-unit" for="<?php echo esc_attr( $field_id ); ?>_day"><?php esc_html_e( 'Day', 'formii' ); ?></label>
								</span>
							</div>
							<?php
							break;

						case 'gender': // 性別はラジオと同一描画（既定選択肢はビルダーで投入済み）。
						case 'radio':
							?>
							<div class="formii-radio-group" role="radiogroup" aria-labelledby="<?php echo esc_attr( $group_label_id ); ?>"
								<?php echo $is_required ? 'aria-required="true"' : ''; ?>
								<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
							>
								<?php
								if ( isset( $field['options'] ) && is_array( $field['options'] ) ) {
									foreach ( $field['options'] as $index => $option ) {
										$option_value = isset( $option['value'] ) ? sanitize_text_field( $option['value'] ) : '';
										$option_label = isset( $option['label'] ) ? sanitize_text_field( $option['label'] ) : $option_value;
										$checked      = ( $default_value === $option_value ) ? 'checked' : '';
										$radio_id     = $field_id . '_' . $index;
										?>
										<label class="formii-radio-label">
											<input
												type="radio"
												id="<?php echo esc_attr( $radio_id ); ?>"
												name="<?php echo esc_attr( $field_name ); ?>"
												value="<?php echo esc_attr( $option_value ); ?>"
												<?php echo esc_attr( $checked ); ?>
												<?php echo $is_required ? 'required' : ''; ?>
												<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
												<?php echo $formii_has_error ? 'aria-invalid="true"' : ''; ?>
											>
											<span><?php echo esc_html( $option_label ); ?></span>
										</label>
										<?php
									}
								}
								?>
							</div>
							<?php
							break;

						case 'checkbox':
							// チェックボックスは選択肢（options）を複数選択のグループとして描画する。
							// name は配列（[]）で送信し、サーバ側で結合保存する。
							?>
							<div class="formii-checkbox-group" role="group"
								<?php echo $is_group ? 'aria-labelledby="' . esc_attr( $group_label_id ) . '"' : ''; ?>
								<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
							>
								<?php
								if ( isset( $field['options'] ) && is_array( $field['options'] ) && ! empty( $field['options'] ) ) {
									// 初期チェック: JS 無効時のエラー戻りでは前回の入力を優先し、
									// それ以外はビルダーの既定値（選択肢の値をカンマ区切り）を使う。
									$formii_checked_values = ! empty( $formii_result_values )
										? $formii_old_parts
										: array_filter( array_map( 'trim', explode( ',', $default_value ) ), 'strlen' );
									foreach ( $field['options'] as $index => $option ) {
										$option_value = isset( $option['value'] ) ? sanitize_text_field( $option['value'] ) : '';
										$option_label = isset( $option['label'] ) ? sanitize_text_field( $option['label'] ) : $option_value;
										$checkbox_id  = $field_id . '_' . $index;
										?>
										<label class="formii-checkbox-label">
											<input
												type="checkbox"
												id="<?php echo esc_attr( $checkbox_id ); ?>"
												name="<?php echo esc_attr( $field_name ); ?>[]"
												value="<?php echo esc_attr( $option_value ); ?>"
												<?php echo $is_required ? 'data-formii-required-group="1"' : ''; ?>
												<?php checked( in_array( $option_value, $formii_checked_values, true ) ); ?>
												<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
												<?php echo $formii_has_error ? 'aria-invalid="true"' : ''; ?>
											>
											<span><?php echo esc_html( $option_label ); ?></span>
										</label>
										<?php
									}
								} else {
									// 選択肢が無い場合は従来どおり単一チェックボックス（同意用途）。
									// ラベル文言は上部の共通ラベル（label for）に一本化し、
									// ここでは重複して描画しない（B-5）。
									?>
									<label class="formii-checkbox-label">
										<input
											type="checkbox"
											id="<?php echo esc_attr( $field_id ); ?>"
											name="<?php echo esc_attr( $field_name ); ?>"
											value="1"
											<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
											<?php checked( $default_value, '1' ); ?>
											<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
											<?php echo $formii_has_error ? 'aria-invalid="true"' : ''; ?>
										>
									</label>
									<?php
								}
								?>
							</div>
							<?php
							break;

						case 'name':
						case 'furigana':
							// 姓・名（およびフリガナ）: 2 入力の複合フィールド。
							// name="{field}[last]" / "[first]" で送られ、サーバで結合・検証する。
							$formii_sub     = isset( $field['subLabels'] ) && is_array( $field['subLabels'] ) ? $field['subLabels'] : array();
							$formii_is_kana = ( 'furigana' === $field_type );
							// サーバと同じ規則で旧設定から文字種を読み替える。
							$formii_kana_type = $formii_is_kana ? Formii_Validator::resolve_kana_type( $field ) : 'any';
							$formii_last      = ! empty( $formii_sub['last'] )
								? sanitize_text_field( $formii_sub['last'] )
								: ( $formii_is_kana ? __( 'Last name (kana)', 'formii' ) : __( 'Last name', 'formii' ) );
							$formii_first     = ! empty( $formii_sub['first'] )
								? sanitize_text_field( $formii_sub['first'] )
								: ( $formii_is_kana ? __( 'First name (kana)', 'formii' ) : __( 'First name', 'formii' ) );
							// サブフィールドごとのプレースホルダー（任意）。未設定なら属性を出力しない。
							$formii_ph       = isset( $field['subPlaceholders'] ) && is_array( $field['subPlaceholders'] ) ? $field['subPlaceholders'] : array();
							$formii_ph_last  = ! empty( $formii_ph['last'] ) ? sanitize_text_field( $formii_ph['last'] ) : '';
							$formii_ph_first = ! empty( $formii_ph['first'] ) ? sanitize_text_field( $formii_ph['first'] ) : '';
							?>
							<div class="formii-name-group" id="<?php echo esc_attr( $field_id ); ?>" role="group" aria-labelledby="<?php echo esc_attr( $group_label_id ); ?>"<?php echo ! empty( $aria_describedby ) ? ' aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>>
								<div class="formii-name-part">
									<label class="formii-name-sublabel" for="<?php echo esc_attr( $field_id ); ?>_last">
										<?php echo esc_html( $formii_last ); ?>
									</label>
									<input
										type="text"
										id="<?php echo esc_attr( $field_id ); ?>_last"
										name="<?php echo esc_attr( $field_name ); ?>[last]"
										value="<?php echo esc_attr( isset( $formii_old_parts['last'] ) ? $formii_old_parts['last'] : '' ); ?>"
										class="formii-form-input formii-composite-part"
										data-formii-name-part="last"
										<?php echo '' !== $formii_ph_last ? 'placeholder="' . esc_attr( $formii_ph_last ) . '"' : ''; ?>
										<?php echo 'any' !== $formii_kana_type ? 'data-formii-kana="1" data-formii-kana-type="' . esc_attr( $formii_kana_type ) . '"' : ''; ?>
										<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
										<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
										<?php echo $formii_has_error ? 'aria-invalid="true"' : ''; ?>
									>
								</div>
								<div class="formii-name-part">
									<label class="formii-name-sublabel" for="<?php echo esc_attr( $field_id ); ?>_first">
										<?php echo esc_html( $formii_first ); ?>
									</label>
									<input
										type="text"
										id="<?php echo esc_attr( $field_id ); ?>_first"
										name="<?php echo esc_attr( $field_name ); ?>[first]"
										value="<?php echo esc_attr( isset( $formii_old_parts['first'] ) ? $formii_old_parts['first'] : '' ); ?>"
										class="formii-form-input formii-composite-part"
										data-formii-name-part="first"
										<?php echo '' !== $formii_ph_first ? 'placeholder="' . esc_attr( $formii_ph_first ) . '"' : ''; ?>
										<?php echo 'any' !== $formii_kana_type ? 'data-formii-kana="1" data-formii-kana-type="' . esc_attr( $formii_kana_type ) . '"' : ''; ?>
										<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
										<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
										<?php echo $formii_has_error ? 'aria-invalid="true"' : ''; ?>
									>
								</div>
							</div>
							<?php
							break;

						case 'address':
							/*
							 * 郵便番号→住所オートフィルは Formii Pro（Small Business+）の機能で、
							 * Pro が下記の住所フィールドに JS で自動入力を付け足す。
							 * このフィルタは住所フィールドの HTML を差し替えたい拡張向け。
							 * 無料版は下記の静的レンダリング（外部通信ゼロ）。
							 */
							$formii_address_override = apply_filters(
								'formii_render_address_field',
								null,
								$field,
								array(
									'field_id'    => $field_id,
									'field_name'  => $field_name,
									'is_required' => $is_required,
								)
							);
							if ( null !== $formii_address_override ) {
								// フィルタの戻り値は信頼せず、住所フィールドに必要なフォーム部品だけを許可して出力する。
								$formii_address_common_attrs = array(
									'id'               => true,
									'class'            => true,
									'style'            => true,
									'role'             => true,
									'hidden'           => true,
									'aria-label'       => true,
									'aria-describedby' => true,
									'aria-required'    => true,
									'aria-invalid'     => true,
									'aria-live'        => true,
									'aria-hidden'      => true,
									'data-*'           => true,
								);
								$formii_address_input_attrs  = array_merge(
									$formii_address_common_attrs,
									array(
										'type'         => true,
										'name'         => true,
										'value'        => true,
										'placeholder'  => true,
										'required'     => true,
										'disabled'     => true,
										'readonly'     => true,
										'maxlength'    => true,
										'pattern'      => true,
										'inputmode'    => true,
										'autocomplete' => true,
									)
								);
								$formii_address_allowed_html = array(
									'div'      => $formii_address_common_attrs,
									'span'     => $formii_address_common_attrs,
									'p'        => $formii_address_common_attrs,
									'small'    => $formii_address_common_attrs,
									'fieldset' => $formii_address_common_attrs,
									'legend'   => $formii_address_common_attrs,
									'label'    => array_merge( $formii_address_common_attrs, array( 'for' => true ) ),
									'input'    => $formii_address_input_attrs,
									'select'   => $formii_address_input_attrs,
									'option'   => array(
										'value'    => true,
										'selected' => true,
										'disabled' => true,
									),
									'button'   => array_merge(
										$formii_address_common_attrs,
										array(
											'type'     => true,
											'disabled' => true,
										)
									),
								);
								echo wp_kses( (string) $formii_address_override, $formii_address_allowed_html );
								break;
							}

							// 住所フィールド（郵便番号＋都道府県〜建物名まで一体表示）
							$address_labels = isset( $field['addressLabels'] ) && is_array( $field['addressLabels'] ) ? $field['addressLabels'] : array();
							$postal_label   = ! empty( $address_labels['postal_code'] ) ? sanitize_text_field( $address_labels['postal_code'] ) : __( 'Postal code', 'formii' );
							$pref_label     = ! empty( $address_labels['prefecture'] ) ? sanitize_text_field( $address_labels['prefecture'] ) : __( 'Prefecture', 'formii' );
							$city_label     = ! empty( $address_labels['city'] ) ? sanitize_text_field( $address_labels['city'] ) : __( 'City / Ward / Town', 'formii' );
							$town_label     = ! empty( $address_labels['town'] ) ? sanitize_text_field( $address_labels['town'] ) : __( 'Town / Street address', 'formii' );
							$building_label = ! empty( $address_labels['building'] ) ? sanitize_text_field( $address_labels['building'] ) : __( 'Building / Room number', 'formii' );
							?>
							<div class="formii-address-wrapper" data-formii-field-type="address" role="group" aria-labelledby="<?php echo esc_attr( $group_label_id ); ?>"<?php echo ! empty( $aria_describedby ) ? ' aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>>
								<!-- 郵便番号（自動入力は Formii Pro が注入。無料版はプレーン入力） -->
								<div class="formii-address-row">
									<label class="formii-address-sublabel" for="<?php echo esc_attr( $field_id ); ?>_postal_code">
										<?php echo esc_html( $postal_label ); ?>
									</label>
									<div class="formii-postal-code-inner">
										<input
											type="text"
											id="<?php echo esc_attr( $field_id ); ?>_postal_code"
											name="<?php echo esc_attr( $field_name ); ?>[postal_code]"
											value="<?php echo esc_attr( isset( $formii_old_parts['postal_code'] ) ? $formii_old_parts['postal_code'] : '' ); ?>"
											class="formii-form-input formii-postal-code-input"
											placeholder="123-4567"
											data-formii-address-part="postal_code"
											inputmode="numeric"
											maxlength="8"
											autocomplete="postal-code"
											<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
											<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
											<?php echo $formii_has_error ? 'aria-invalid="true"' : ''; ?>
										>
									</div>
								</div>

								<!-- 都道府県（静的47都道府県・オフライン） -->
								<div class="formii-address-row">
									<label class="formii-address-sublabel" for="<?php echo esc_attr( $field_id ); ?>_prefecture">
										<?php echo esc_html( $pref_label ); ?>
									</label>
									<select
										id="<?php echo esc_attr( $field_id ); ?>_prefecture"
										name="<?php echo esc_attr( $field_name ); ?>[prefecture]"
										class="formii-form-select formii-address-input formii-prefecture-select"
										data-formii-address-part="prefecture"
										autocomplete="address-level1"
										<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
										<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
										<?php echo $formii_has_error ? 'aria-invalid="true"' : ''; ?>
									>
										<option value=""><?php esc_html_e( 'Select prefecture', 'formii' ); ?></option>
										<?php foreach ( formii_get_prefectures_ja() as $pref ) : ?>
											<option value="<?php echo esc_attr( $pref ); ?>" <?php selected( isset( $formii_old_parts['prefecture'] ) ? $formii_old_parts['prefecture'] : '', $pref ); ?>><?php echo esc_html( $pref ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>

								<!-- 市区町村（無料版はテキスト入力。連動ドロップダウンは Formii Pro が注入） -->
								<div class="formii-address-row">
									<label class="formii-address-sublabel" for="<?php echo esc_attr( $field_id ); ?>_city">
										<?php echo esc_html( $city_label ); ?>
									</label>
									<input
										type="text"
										id="<?php echo esc_attr( $field_id ); ?>_city"
										name="<?php echo esc_attr( $field_name ); ?>[city]"
										value="<?php echo esc_attr( isset( $formii_old_parts['city'] ) ? $formii_old_parts['city'] : '' ); ?>"
										class="formii-form-input formii-address-input"
										placeholder="<?php echo esc_attr( $city_label ); ?>"
										data-formii-address-part="city"
										autocomplete="address-level2"
										<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
										<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
										<?php echo $formii_has_error ? 'aria-invalid="true"' : ''; ?>
									>
								</div>

								<!-- 町名・番地（郵便番号自動入力で町域が入り、利用者が番地を追記する） -->
								<div class="formii-address-row">
									<label class="formii-address-sublabel" for="<?php echo esc_attr( $field_id ); ?>_town">
										<?php echo esc_html( $town_label ); ?>
									</label>
									<input
										type="text"
										id="<?php echo esc_attr( $field_id ); ?>_town"
										name="<?php echo esc_attr( $field_name ); ?>[town]"
										value="<?php echo esc_attr( isset( $formii_old_parts['town'] ) ? $formii_old_parts['town'] : '' ); ?>"
										class="formii-form-input formii-address-input"
										placeholder="<?php echo esc_attr( $town_label ); ?>"
										data-formii-address-part="town"
										autocomplete="address-line1"
										<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
										<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
										<?php echo $formii_has_error ? 'aria-invalid="true"' : ''; ?>
									>
								</div>

								<!-- 建物名・部屋番号（戸建てには存在しないため必須にしない） -->
								<div class="formii-address-row">
									<label class="formii-address-sublabel" for="<?php echo esc_attr( $field_id ); ?>_building">
										<?php echo esc_html( $building_label ); ?>
									</label>
									<input
										type="text"
										id="<?php echo esc_attr( $field_id ); ?>_building"
										name="<?php echo esc_attr( $field_name ); ?>[building]"
										value="<?php echo esc_attr( isset( $formii_old_parts['building'] ) ? $formii_old_parts['building'] : '' ); ?>"
										class="formii-form-input formii-address-input"
										placeholder="<?php echo esc_attr( $building_label ); ?>"
										data-formii-address-part="building"
										autocomplete="address-line2"
									>
								</div>
							</div>
							<?php
							break;

						case 'phone':
							// 電話番号フィールド（ハイフン自動挿入は autoHyphen 設定で制御）。
							// 既定は ON。OFF のときは data 属性で JS 側の整形処理を無効化する。
							$phone_auto_hyphen = ! isset( $field['autoHyphen'] ) || false !== $field['autoHyphen'];
							?>
							<input
								type="tel"
								id="<?php echo esc_attr( $field_id ); ?>"
								name="<?php echo esc_attr( $field_name ); ?>"
								class="formii-form-input formii-phone-input"
								value="<?php echo esc_attr( $default_value ); ?>"
								placeholder="<?php echo esc_attr( $placeholder ? $placeholder : '090-1234-5678' ); ?>"
								data-formii-field-type="phone"
								data-formii-auto-hyphen="<?php echo $phone_auto_hyphen ? '1' : '0'; ?>"
								inputmode="tel"
								maxlength="14"
								autocomplete="tel"
								pattern="^[0-9]{2,4}-?[0-9]{2,4}-?[0-9]{4}$"
								<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
								<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
								<?php echo $formii_has_error ? 'aria-invalid="true"' : ''; ?>
							>
							<?php
							break;

						case 'consent':
							$privacy_url = isset( $field['privacyUrl'] ) ? esc_url( $field['privacyUrl'] ) : '';
							// URL があるときに既定文を使うと、リンクが文の後ろへ重ねて付くため {link} 入りの文にする.
							$default_text = $privacy_url ? __( 'I agree to the {link}', 'formii' ) : __( 'I agree to the privacy policy', 'formii' );
							$consent_text = isset( $field['consentText'] ) && '' !== $field['consentText']
								? sanitize_text_field( $field['consentText'] )
								: $default_text;
							?>
							<label class="formii-consent-label">
								<input
									type="checkbox"
									id="<?php echo esc_attr( $field_id ); ?>"
									name="<?php echo esc_attr( $field_name ); ?>"
									class="formii-consent-checkbox"
									value="1"
									<?php checked( $default_value, '1' ); ?>
									<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
									<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
									<?php echo $formii_has_error ? 'aria-invalid="true"' : ''; ?>
								>
								<span class="formii-consent-text">
									<?php
									if ( $privacy_url ) {
										$parts = explode( '{link}', $consent_text, 2 );
										echo esc_html( $parts[0] );
										// リンクの前後に空白が入らないよう、改行を挟まずに出力する。
										echo '<a href="' . esc_url( $privacy_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( __( 'privacy policy', 'formii' ) ) . '</a>';
										echo isset( $parts[1] ) ? esc_html( $parts[1] ) : '';
									} else {
										echo esc_html( str_replace( '{link}', __( 'privacy policy', 'formii' ), $consent_text ) );
									}
									?>
								</span>
							</label>
							<?php
							break;


						case 'email_confirm':
							// 入力確認付きメール: メール入力＋確認用の再入力。
							// 確認欄は name="{field}_confirm" で送られ、サーバで一致を検証する。
							?>
							<div class="formii-email-confirm">
								<input
									type="email"
									id="<?php echo esc_attr( $field_id ); ?>"
									name="<?php echo esc_attr( $field_name ); ?>"
									class="formii-form-input"
									value="<?php echo esc_attr( $default_value ); ?>"
									placeholder="<?php echo esc_attr( $placeholder ); ?>"
									autocomplete="email"
									<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
									<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
									<?php echo $formii_has_error ? 'aria-invalid="true"' : ''; ?>
									<?php
									// 検証属性（クライアント側 validateField が参照する）。
									if ( isset( $validation['minLength'] ) && '' !== $validation['minLength'] ) {
										echo 'minlength="' . esc_attr( $validation['minLength'] ) . '"';
									}
									if ( isset( $validation['maxLength'] ) && '' !== $validation['maxLength'] ) {
										echo 'maxlength="' . esc_attr( $validation['maxLength'] ) . '"';
									}
									if ( isset( $validation['pattern'] ) && '' !== $validation['pattern'] ) {
										echo 'pattern="' . esc_attr( $validation['pattern'] ) . '"';
									}
									?>
								>
								<input
									type="email"
									id="<?php echo esc_attr( $field_id ); ?>_confirm"
									name="<?php echo esc_attr( $field_name ); ?>_confirm"
									class="formii-form-input formii-email-confirm__retype"
									value="<?php echo esc_attr( $formii_old_confirm ); ?>"
									placeholder="<?php esc_attr_e( 'Re-enter for confirmation', 'formii' ); ?>"
									<?php
									// 共通の <label for> は本入力だけを指すため、再入力欄には aria-label で名前を付ける。
									/* translators: %s: field label of the email confirmation field. */
									$formii_confirm_aria_label = sprintf( __( '%s (confirmation)', 'formii' ), $field_label );
									?>
									aria-label="<?php echo esc_attr( $formii_confirm_aria_label ); ?>"
									autocomplete="email"
									data-formii-confirm-for="<?php echo esc_attr( $field_id ); ?>"
									<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
									<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
									<?php echo $formii_has_error ? 'aria-invalid="true"' : ''; ?>
								>
							</div>
							<?php
							break;

						default: // text, email, tel, url等（未登録型）／高度入力型は委譲
							// 高度な入力コントロール型: Pro が render_control を登録していれば
							// 標準ラッパー内のコントロール描画を委譲する。
							if ( isset( $formii_registered_field_types[ $field_type ]['render_control'] )
								&& is_callable( $formii_registered_field_types[ $field_type ]['render_control'] ) ) {
								call_user_func(
									$formii_registered_field_types[ $field_type ]['render_control'],
									$field,
									array(
										'field_id'         => $field_id,
										'field_name'       => $field_name,
										'default_value'    => $default_value,
										'placeholder'      => $placeholder,
										'is_required'      => $is_required,
										'aria_describedby' => $aria_describedby,
										'validation'       => $validation,
									)
								);
								break;
							}
							?>
							<input
								type="<?php echo esc_attr( $field_type ); ?>"
								id="<?php echo esc_attr( $field_id ); ?>"
								name="<?php echo esc_attr( $field_name ); ?>"
								class="formii-form-input"
								value="<?php echo esc_attr( $default_value ); ?>"
								placeholder="<?php echo esc_attr( $placeholder ); ?>"
								<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
								<?php echo ! empty( $aria_describedby ) ? 'aria-describedby="' . esc_attr( implode( ' ', $aria_describedby ) ) . '"' : ''; ?>
								<?php echo $formii_has_error ? 'aria-invalid="true"' : ''; ?>
								<?php
								// バリデーション属性
								if ( isset( $validation['minLength'] ) ) {
									echo 'minlength="' . esc_attr( $validation['minLength'] ) . '"';
								}
								if ( isset( $validation['maxLength'] ) ) {
									echo 'maxlength="' . esc_attr( $validation['maxLength'] ) . '"';
								}
								if ( isset( $validation['pattern'] ) ) {
									echo 'pattern="' . esc_attr( $validation['pattern'] ) . '"';
								}
								?>
							>
							<?php
							break;
					}
					?>

					<!-- エラーメッセージ表示エリア -->
					<?php if ( isset( $formii_result_errors[ $field_id ] ) ) : ?>
						<!-- JS 無効時の送信でこの欄にエラーがあった場合は表示状態で出す -->
						<div class="formii-form-error" id="<?php echo esc_attr( $field_id ); ?>-error" role="alert">
							<?php echo esc_html( is_string( $formii_result_errors[ $field_id ] ) ? $formii_result_errors[ $field_id ] : $error_message ); ?>
						</div>
					<?php else : ?>
						<div class="formii-form-error" id="<?php echo esc_attr( $field_id ); ?>-error" role="alert" style="display: none;">
							<?php echo $error_message ? esc_html( $error_message ) : ''; ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>

		<?php else : ?>
			<p class="formii-no-fields"><?php esc_html_e( 'No form fields have been configured.', 'formii' ); ?></p>
		<?php endif; ?>

		<!-- 送信ボタン -->
		<div class="formii-form-submit-wrapper">
			<button type="submit" class="formii-form-submit">
				<span class="formii-submit-text"><?php echo esc_html( $submit_button_text ); ?></span>
				<span class="formii-submit-loading" style="display: none;" aria-hidden="true">
					<?php esc_html_e( 'Submitting...', 'formii' ); ?>
				</span>
			</button>
		</div>
	</form>

	<?php
	// 確認画面を読み込み（フォーム設定で無効のときは出力しない）
	if ( $formii_confirmation_enabled ) {
		require plugin_dir_path( __FILE__ ) . 'form-confirmation.php';
	}
	?>
</div>
