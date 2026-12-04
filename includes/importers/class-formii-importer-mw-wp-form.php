<?php
/**
 * MW WP Form からの取り込み
 *
 * 投稿タイプ mw-wp-form の post_content（[mwform_*] ショートコード入りの HTML）と、
 * post meta mw-wp-form（validation・メール設定）を読み、Formii のフォームにする。
 *
 * @package    Formii
 * @subpackage Formii/includes/importers
 * @license    https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since      1.10.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MW WP Form の変換
 *
 * @since 1.10.0
 */
class Formii_Importer_MW_WP_Form extends Formii_Importer {

	/**
	 * ショートコードの種類 → 項目の種類。
	 *
	 * @var array<string, string>
	 */
	const FIELD_KINDS = array(
		'mwform_text'        => 'text',
		'mwform_email'       => 'email',
		'mwform_url'         => 'url',
		'mwform_password'    => 'password',
		'mwform_tel'         => 'phone',
		'mwform_zip'         => 'zip',
		'mwform_textarea'    => 'textarea',
		'mwform_radio'       => 'radio',
		'mwform_checkbox'    => 'checkbox',
		'mwform_select'      => 'select',
		'mwform_datepicker'  => 'date',
		'mwform_monthpicker' => 'month',
		'mwform_number'      => 'number',
		'mwform_range'       => 'number',
		'mwform_file'        => 'file',
		'mwform_image'       => 'file',
		'mwform_hidden'      => 'hidden',
	);

	/**
	 * ボタンのショートコード（送信ボタンの文字列と確認画面の有無に使う）。
	 *
	 * @var string[]
	 */
	const BUTTONS = array( 'mwform_bconfirm', 'mwform_bback', 'mwform_bsubmit', 'mwform_submit', 'mwform_backbutton', 'mwform_confirmbutton', 'mwform_submitbutton' );

	/**
	 * 知らせずに読み捨てる補助用のショートコード。
	 *
	 * エラーの表示位置（mwform_error・mwform_akismet_error）は Formii が項目ごとに出し、
	 * 送信の照合用の鍵（mwform_formkey）は Formii が nonce で持つため、移さなくても働きは失われない。
	 *
	 * @var string[]
	 */
	const IGNORED = array( 'mwform_error', 'mwform_akismet_error', 'mwform_formkey' );

	/**
	 * 移せないことを一覧に出す表示用のショートコード（独自の差し込みを画面に出すもの）。
	 *
	 * @var string[]
	 */
	const DISPLAY_TAGS = array( 'mwform_custom_mail_tag' );

	/**
	 * 項目の型そのものが表している検証規則（ここでは読み捨てる）。規則名 → 項目の種類。
	 *
	 * 項目がテキスト項目になって日付・年月の検証が残らないときは、項目を足す処理（add_field）が知らせる。
	 *
	 * @var array<string, string>
	 */
	const RULES_COVERED_BY_TYPE = array(
		'date'  => 'date',
		'month' => 'month',
		'zip'   => 'zip',
		'url'   => 'url',
	);

	/**
	 * {@inheritDoc}
	 */
	public function get_slug() {
		return 'mw-wp-form';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label() {
		return 'MW WP Form';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_post_type() {
		return 'mw-wp-form';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_plugin_file() {
		return 'mw-wp-form/mw-wp-form.php';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param WP_Post $post 元のフォームの投稿.
	 */
	protected function parse( WP_Post $post ) {
		$setting = get_post_meta( $post->ID, 'mw-wp-form', true );
		$setting = is_array( $setting ) ? $setting : array();
		$content = (string) $post->post_content;

		$rules = $this->collect_rules( isset( $setting['validation'] ) ? $setting['validation'] : array() );

		$descriptors = array();
		$submit      = '';
		$has_confirm = false;

		foreach ( $this->find_shortcodes( $content ) as $shortcode ) {
			$tag  = strtolower( $shortcode['tag'] );
			$atts = $shortcode['atts'];

			if ( in_array( $tag, self::BUTTONS, true ) ) {
				if ( in_array( $tag, array( 'mwform_bconfirm', 'mwform_confirmbutton' ), true ) ) {
					$has_confirm = true;
				}
				if ( in_array( $tag, array( 'mwform_bsubmit', 'mwform_submitbutton', 'mwform_submit' ), true ) ) {
					$text = '' !== trim( $shortcode['content'] ) ? $shortcode['content'] : ( isset( $atts['value'] ) ? $atts['value'] : '' );
					if ( 'mwform_submit' === $tag && isset( $atts['value'] ) ) {
						$text = $atts['value'];
					}
					$submit = $this->trim_spaces( wp_strip_all_tags( (string) $text ) );
				}
				continue;
			}
			if ( in_array( $tag, self::IGNORED, true ) ) {
				continue;
			}
			if ( in_array( $tag, self::DISPLAY_TAGS, true ) ) {
				$this->add_display_tag_notice( $tag );
				continue;
			}

			$name = isset( $atts['name'] ) ? (string) $atts['name'] : '';
			$kind = isset( self::FIELD_KINDS[ $tag ] ) ? self::FIELD_KINDS[ $tag ] : 'unknown';
			$desc = array(
				'name'        => $name,
				'source_type' => $tag,
				'kind'        => $kind,
				'label'       => $this->guess_label( $shortcode['before'] ),
				'placeholder' => isset( $atts['placeholder'] ) ? (string) $atts['placeholder'] : '',
			);

			if ( isset( $atts['maxlength'] ) && is_numeric( $atts['maxlength'] ) ) {
				$desc['max_length'] = (int) $atts['maxlength'];
			}
			if ( isset( $atts['min'] ) ) {
				$desc['min'] = (string) $atts['min'];
			}
			if ( isset( $atts['max'] ) ) {
				$desc['max'] = (string) $atts['max'];
			}
			if ( in_array( $kind, array( 'radio', 'checkbox', 'select' ), true ) ) {
				$desc['options'] = $this->parse_children( isset( $atts['children'] ) ? (string) $atts['children'] : '' );
			}
			if ( 'hidden' === $kind ) {
				$desc['value'] = isset( $atts['value'] ) ? (string) $atts['value'] : '';
			} elseif ( isset( $atts['value'] ) && '' !== (string) $atts['value'] ) {
				$desc['default'] = (string) $atts['value'];
			}

			if ( '' !== $name && isset( $rules[ $name ] ) ) {
				$desc = $this->apply_rules( $desc, $rules[ $name ] );
			}

			$descriptors[] = $desc;
		}

		$descriptors = $this->merge_email_confirmation( $descriptors );
		foreach ( $descriptors as $desc ) {
			$id = $this->add_field( $desc );
			if ( null !== $id && ! empty( $desc['aliases'] ) ) {
				foreach ( $desc['aliases'] as $alias ) {
					$this->name_map[ $alias ] = $id;
				}
			}
		}

		if ( $this->has_custom_layout( $content ) || ! empty( $setting['style'] ) ) {
			$this->add_layout_notice();
		}
		if ( ! empty( $setting['complete_message'] ) || ! empty( $setting['complete_url'] ) || ! empty( $setting['input_url'] )
			|| ! empty( $setting['confirmation_url'] ) || ! empty( $setting['validation_error_url'] ) ) {
			$this->add_completion_notice();
		}
		if ( ! empty( $setting['querystring'] ) ) {
			$this->add_notice( 'skipped_setting', __( 'The setting that fills in fields from the URL query string was not imported.', 'formii' ) );
		}
		if ( ! empty( $setting['akismet_author'] ) || ! empty( $setting['akismet_author_email'] ) || ! empty( $setting['akismet_author_url'] ) ) {
			$this->add_notice( 'skipped_setting', __( 'The Akismet spam check settings were not imported.', 'formii' ) );
		}
		if ( ! empty( $setting['scroll'] ) ) {
			$this->add_notice( 'skipped_setting', __( 'The setting that scrolls to the form when the screen changes was not imported.', 'formii' ) );
		}

		return $this->convert_mail( $setting, $submit, $has_confirm );
	}

	/**
	 * フォームの本文から [mwform_*] のショートコードを出てくる順に取り出す。
	 *
	 * @param string $content フォームの本文.
	 * @return array<int, array{tag: string, atts: array, content: string, before: string}>
	 */
	private function find_shortcodes( $content ) {
		if ( ! preg_match_all( '/\[(mwform_[a-zA-Z0-9_]+)/', $content, $tag_matches ) ) {
			return array();
		}
		$tags  = array_values( array_unique( $tag_matches[1] ) );
		$regex = get_shortcode_regex( $tags );

		if ( ! preg_match_all( '/' . $regex . '/s', $content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return array();
		}

		$result   = array();
		$last_end = 0;
		foreach ( $matches as $match ) {
			// 二重の角括弧で囲んだショートコードは、表示用の文字列なので読まない。
			if ( '[' === $match[1][0] && ']' === $match[6][0] ) {
				continue;
			}
			$start    = $match[0][1];
			$atts     = shortcode_parse_atts( $match[3][0] );
			$result[] = array(
				'tag'     => $match[2][0],
				'atts'    => is_array( $atts ) ? $atts : array(),
				'content' => isset( $match[5][0] ) ? (string) $match[5][0] : '',
				'before'  => substr( $content, $last_end, $start - $last_end ),
			);
			$last_end = $start + strlen( $match[0][0] );
		}
		return $result;
	}

	/**
	 * children 属性（カンマ区切り、「値:表示名」）を選択肢にする。「::」は「:」そのもの。
	 *
	 * @param string $children children 属性.
	 * @return array<int, array{label: string, value: string}>
	 */
	private function parse_children( $children ) {
		$options = array();
		foreach ( explode( ',', $children ) as $item ) {
			$item  = str_replace( '::', "\x00", $item );
			$parts = explode( ':', $item, 2 );
			if ( 2 === count( $parts ) ) {
				$value = $parts[0];
				$label = $parts[1];
			} else {
				$value = $parts[0];
				$label = $parts[0];
			}
			$options[] = array(
				'value' => $this->trim_spaces( str_replace( "\x00", ':', $value ) ),
				'label' => $this->trim_spaces( str_replace( "\x00", ':', $label ) ),
			);
		}
		return $options;
	}

	/**
	 * validation を項目名ごとの規則の配列にまとめる。
	 *
	 * @param mixed $validation 設定の validation.
	 * @return array<string, array>
	 */
	private function collect_rules( $validation ) {
		$rules = array();
		foreach ( (array) $validation as $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['target'] ) ) {
				continue;
			}
			$target = (string) $rule['target'];
			unset( $rule['target'] );
			$rules[ $target ] = isset( $rules[ $target ] ) ? array_merge( $rules[ $target ], $rule ) : $rule;
		}
		return $rules;
	}

	/**
	 * 検証規則を項目の記述子に当てる。
	 *
	 * @param array $desc  項目の記述子.
	 * @param array $rules その項目の規則.
	 * @return array
	 */
	private function apply_rules( array $desc, array $rules ) {
		$shown = '' !== $desc['label'] ? $desc['label'] : $desc['name'];

		foreach ( $rules as $rule => $setting ) {
			if ( empty( $setting ) && '0' !== $setting ) {
				continue;
			}
			if ( isset( self::RULES_COVERED_BY_TYPE[ $rule ] ) && self::RULES_COVERED_BY_TYPE[ $rule ] === $desc['kind'] ) {
				continue;
			}
			switch ( $rule ) {
				case 'noempty':
				case 'required':
					$desc['required'] = true;
					break;

				case 'mail':
					if ( 'text' === $desc['kind'] ) {
						$desc['kind'] = 'email';
					}
					break;

				case 'tel':
					if ( 'text' === $desc['kind'] ) {
						$desc['kind'] = 'phone';
					}
					break;

				case 'zip':
				case 'url':
				case 'numeric':
				case 'alpha':
				case 'alphanumeric':
				case 'katakana':
				case 'hiragana':
				case 'kana':
					// 形式の pattern は text だけに効く（textarea は Formii が pattern を検証しない）。
					if ( 'text' === $desc['kind'] && empty( $desc['format'] ) ) {
						$desc['format'] = $rule;
						break;
					}
					$this->add_notice(
						'skipped_rule',
						/* translators: 1: validation rule name in the source plugin, 2: field label or name. */
						sprintf( __( 'The validation rule "%1$s" on "%2$s" was not imported.', 'formii' ), $rule, $shown )
					);
					break;

				case 'minlength':
					if ( is_array( $setting ) && isset( $setting['min'] ) && is_numeric( $setting['min'] ) ) {
						$desc['min_length'] = (int) $setting['min'];
					}
					break;

				case 'between':
					if ( is_array( $setting ) ) {
						if ( isset( $setting['min'] ) && is_numeric( $setting['min'] ) ) {
							$desc['min_length'] = (int) $setting['min'];
						}
						if ( isset( $setting['max'] ) && is_numeric( $setting['max'] ) ) {
							$desc['max_length'] = (int) $setting['max'];
						}
					}
					break;

				case 'eq':
					$desc['eq'] = is_array( $setting ) ? ( isset( $setting['target'] ) ? (string) $setting['target'] : '' ) : (string) $setting;
					break;

				default:
					$this->add_notice(
						'skipped_rule',
						/* translators: 1: validation rule name in the source plugin, 2: field label or name. */
						sprintf( __( 'The validation rule "%1$s" on "%2$s" was not imported.', 'formii' ), $rule, $shown )
					);
					break;
			}
		}
		return $desc;
	}

	/**
	 * 「eq」でメール項目を突き合わせている2項目の組を、入力確認付きメール（email_confirm）1つにまとめる。
	 *
	 * @param array $descriptors 項目の記述子.
	 * @return array
	 */
	private function merge_email_confirmation( array $descriptors ) {
		$by_name = array();
		foreach ( $descriptors as $index => $desc ) {
			if ( '' !== $desc['name'] ) {
				$by_name[ $desc['name'] ] = $index;
			}
		}

		foreach ( $descriptors as $index => $desc ) {
			if ( empty( $desc['eq'] ) ) {
				continue;
			}
			$other = $desc['eq'];
			// 互いに eq を付けた組や、すでに別の組に入った項目は、2回まとめない
			// （foreach は配列の写しを回すため、まとめた印は $descriptors 側で確かめる）。
			if ( ! empty( $descriptors[ $index ]['merged_into_main'] ) || ! empty( $descriptors[ $index ]['confirm'] )
				|| ( isset( $by_name[ $other ] ) && ! empty( $descriptors[ $by_name[ $other ] ]['merged_into_main'] ) ) ) {
				continue;
			}
			if ( ! isset( $by_name[ $other ] ) || 'email' !== $desc['kind'] || 'email' !== $descriptors[ $by_name[ $other ] ]['kind'] ) {
				$this->add_notice(
					'skipped_rule',
					/* translators: 1: validation rule name in the source plugin, 2: field label or name. */
					sprintf( __( 'The validation rule "%1$s" on "%2$s" was not imported.', 'formii' ), 'eq', '' !== $desc['label'] ? $desc['label'] : $desc['name'] )
				);
				continue;
			}
			$main_index                                = $by_name[ $other ];
			$descriptors[ $main_index ]['confirm']     = true;
			$descriptors[ $main_index ]['required']    = ! empty( $descriptors[ $main_index ]['required'] ) || ! empty( $desc['required'] );
			$descriptors[ $main_index ]['aliases'][]   = $desc['name'];
			$descriptors[ $index ]['merged_into_main'] = true;
		}

		$result = array();
		foreach ( $descriptors as $desc ) {
			if ( ! empty( $desc['merged_into_main'] ) ) {
				continue;
			}
			if ( ! empty( $desc['confirm'] ) ) {
				$desc['kind'] = 'email_confirm';
			}
			$result[] = $desc;
		}
		return $result;
	}

	/**
	 * {@inheritDoc}
	 *
	 * email_confirm は共通処理の種類にないため、ここで email として足してから型を変える。
	 *
	 * @param array $desc 項目の記述子.
	 */
	protected function add_field( array $desc ) {
		if ( isset( $desc['kind'] ) && 'email_confirm' === $desc['kind'] ) {
			$desc['kind'] = 'email';
			$id           = parent::add_field( $desc );
			foreach ( $this->fields as $index => $field ) {
				if ( $field['id'] === $id ) {
					$this->fields[ $index ]['type'] = 'email_confirm';
				}
			}
			return $id;
		}
		return parent::add_field( $desc );
	}

	/**
	 * メール設定を Formii の settings・emailNotification にする。
	 *
	 * @param array  $setting     MW WP Form の設定.
	 * @param string $submit      送信ボタンの文字列.
	 * @param bool   $has_confirm 確認ボタンがあるか.
	 * @return array
	 */
	private function convert_mail( array $setting, $submit, $has_confirm ) {
		$get = function ( $key ) use ( $setting ) {
			return isset( $setting[ $key ] ) && is_string( $setting[ $key ] ) ? $setting[ $key ] : '';
		};
		// MW WP Form は、管理者宛ての欄が空なら自動返信の同じ欄を使って送る。取り込みでも同じ値を見る。
		$admin = function ( $key ) use ( $get ) {
			$value = $get( 'admin_' . $key );
			return '' !== trim( $value ) ? $value : $get( $key );
		};

		$settings = array(
			'enableConfirmation' => (bool) $has_confirm,
			'adminEmail'         => $this->convert_addresses( $get( 'mail_to' ) ),
			'adminCc'            => $this->convert_addresses( $get( 'mail_cc' ) ),
			'adminBcc'           => $this->convert_addresses( $get( 'mail_bcc' ) ),
			'adminSubject'       => $this->convert_template( $admin( 'mail_subject' ), true ),
			'enableAutoReply'    => '' !== $get( 'automatic_reply_email' ),
		);
		if ( '' !== $submit ) {
			$settings['submitLabel'] = $submit;
		}

		if ( '' !== trim( $admin( 'mail_content' ) ) ) {
			$this->add_admin_body_notice();
		}
		$reply_to = trim( $admin( 'mail_reply_to' ) );
		if ( '' !== trim( $admin( 'mail_sender' ) ) || '' !== trim( $admin( 'mail_from' ) ) || '' !== trim( $get( 'mail_return_path' ) )
			|| ( '' !== $reply_to && ! $this->is_email_field_tag( $reply_to ) ) ) {
			$this->add_admin_sender_notice();
		}

		$auto_reply = array();
		if ( $settings['enableAutoReply'] ) {
			$settings['autoReplySubject'] = $this->convert_template( $get( 'mail_subject' ), false );
			$settings['autoReplyBody']    = $this->convert_template(
				$this->strip_leading_greeting_line( $get( 'mail_content' ), '\{([^{}\s]+)\}' ),
				true
			);

			$this->arrange_auto_reply_recipient( $get( 'automatic_reply_email' ) );
			if ( '' !== trim( $settings['autoReplyBody'] ) ) {
				$this->add_auto_reply_list_notice();
			}

			$from_name = $this->strip_placeholders( $get( 'mail_sender' ) );
			if ( '' !== $from_name ) {
				$auto_reply['fromName'] = $from_name;
			}
			$from_email = $this->trim_spaces( $get( 'mail_from' ) );
			if ( is_email( $from_email ) ) {
				$auto_reply['fromEmail'] = $from_email;
			} elseif ( '' !== $from_email ) {
				$this->add_notice(
					'skipped_address',
					/* translators: %s: email address or placeholder in the source plugin. */
					sprintf( __( 'The email address "%s" was not imported because it is not valid or contains a placeholder.', 'formii' ), $from_email )
				);
			}
			if ( '' !== trim( $get( 'mail_reply_to' ) ) ) {
				$this->add_notice( 'skipped_mail_setting', __( 'The auto-reply Reply-To was not imported.', 'formii' ) );
			}
		}

		$result = array( 'settings' => $settings );
		if ( ! empty( $auto_reply ) ) {
			$result['emailNotification'] = array( 'autoReply' => $auto_reply );
		}
		return $result;
	}

	/**
	 * 差し込み（{name}）を Formii の書き方にする。
	 *
	 * @param string $template    件名や本文.
	 * @param bool   $allow_field 項目の差し込みが使える欄か.
	 * @return string
	 */
	private function convert_template( $template, $allow_field ) {
		$converted = (string) preg_replace_callback(
			'/\{([^{}\s]+)\}/u',
			function ( $matches ) use ( $allow_field ) {
				$name     = $matches[1];
				$original = $matches[0];
				if ( 'tracking_number' === $name ) {
					// 自動返信の件名は {inquiry_id} を置き換えないため、項目の差し込みと同じく取り除く。
					if ( ! $allow_field ) {
						return $this->field_token( $name, $original, false ) . self::REMOVED_MARK;
					}
					$this->add_serial_number_notice( $original );
					return '{inquiry_id}';
				}
				if ( 0 === strpos( $name, 'user_' ) ) {
					$this->add_removed_placeholder_notice( $original );
					return self::REMOVED_MARK;
				}
				$token = $this->field_token( $name, $original, $allow_field );
				return '' !== $token ? $token : self::REMOVED_MARK;
			},
			(string) $template
		);
		return $this->clean_removed_placeholder_residue( $converted );
	}

	/**
	 * 差出人名などから差し込みを取り除く（知らせる）。
	 *
	 * @param string $text 文字列.
	 * @return string
	 */
	private function strip_placeholders( $text ) {
		$stripped = (string) preg_replace( '/\{[^{}\s]+\}/u', '', (string) $text );
		if ( $stripped !== $text ) {
			$this->add_notice( 'removed_placeholder', __( 'Placeholders in the auto-reply sender name were removed.', 'formii' ) );
		}
		return $this->trim_spaces( $stripped );
	}

	/**
	 * 「{メール項目}」だけの値か（Formii が自動で入れる Reply-To と同じ）。
	 *
	 * @param string $value 値.
	 * @return bool
	 */
	private function is_email_field_tag( $value ) {
		if ( ! preg_match( '/^\{([^{}\s]+)\}$/u', $value, $matches ) || ! isset( $this->name_map[ $matches[1] ] ) ) {
			return false;
		}
		$id = $this->name_map[ $matches[1] ];
		foreach ( $this->fields as $field ) {
			if ( $field['id'] === $id ) {
				return in_array( $field['type'], array( 'email', 'email_confirm' ), true );
			}
		}
		return false;
	}
}
