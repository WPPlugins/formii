<?php
/**
 * Contact Form 7 からの取り込み
 *
 * 投稿タイプ wpcf7_contact_form の post meta（_form・_mail・_mail_2・_additional_settings）を読み、
 * Formii のフォームにする。フォームタグの解析は CF7 の WPCF7_FormTagsManager::tag_regex() と
 * 同じ組み立てで自前で行う（CF7 が無効でも動くようにするため）。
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
 * Contact Form 7 の変換
 *
 * @since 1.10.0
 */
class Formii_Importer_Contact_Form_7 extends Formii_Importer {

	/**
	 * フォームタグの種類 → 項目の種類。
	 *
	 * @var array<string, string>
	 */
	const FIELD_KINDS = array(
		'text'       => 'text',
		'email'      => 'email',
		'url'        => 'url',
		'tel'        => 'phone',
		'number'     => 'number',
		'range'      => 'number',
		'date'       => 'date',
		'textarea'   => 'textarea',
		'select'     => 'select',
		'checkbox'   => 'checkbox',
		'radio'      => 'radio',
		'acceptance' => 'consent',
		'file'       => 'file',
		'hidden'     => 'hidden',
		'quiz'       => 'spam',
		'captchac'   => 'spam',
		'captchar'   => 'spam',
	);

	/**
	 * 知らせずに読み捨てるタグ。
	 *
	 * 送信結果の表示位置（response）は Formii が自分で送信結果を出すため、移さなくても働きは失われない。
	 *
	 * @var string[]
	 */
	const IGNORED = array( 'response' );

	/**
	 * 移せないことを一覧に出す表示用のタグ（文字数の表示、入力内容の写し、値の表示）。
	 *
	 * @var string[]
	 */
	const DISPLAY_TAGS = array( 'count', 'reflection', 'output' );

	/**
	 * {@inheritDoc}
	 */
	public function get_slug() {
		return 'contact-form-7';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label() {
		return 'Contact Form 7';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_post_type() {
		return 'wpcf7_contact_form';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_plugin_file() {
		return 'contact-form-7/wp-contact-form-7.php';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param WP_Post $post 元のフォームの投稿.
	 */
	protected function parse( WP_Post $post ) {
		$form = get_post_meta( $post->ID, '_form', true );
		$form = is_string( $form ) ? $form : '';

		$submit = '';
		foreach ( $this->find_tags( $form ) as $tag ) {
			$type = $tag['type'];

			if ( 'submit' === $type ) {
				$submit = isset( $tag['values'][0] ) ? $this->trim_spaces( $tag['values'][0] ) : '';
				continue;
			}
			if ( in_array( $type, self::IGNORED, true ) ) {
				continue;
			}
			if ( in_array( $type, self::DISPLAY_TAGS, true ) ) {
				$this->add_display_tag_notice( $type );
				continue;
			}

			$this->add_field( $this->build_descriptor( $tag ) );
		}

		if ( $this->has_custom_layout( $form ) ) {
			$this->add_layout_notice();
		}
		// CF7 のメッセージ（送信完了の文など）は今回の範囲外のため移さない。
		$this->add_completion_notice();

		$additional = get_post_meta( $post->ID, '_additional_settings', true );
		if ( is_string( $additional ) && $this->has_effective_additional_settings( $additional ) ) {
			$this->add_notice( 'skipped_additional', __( 'The additional settings of the source form were not imported.', 'formii' ) );
		}

		$mail   = get_post_meta( $post->ID, '_mail', true );
		$mail_2 = get_post_meta( $post->ID, '_mail_2', true );

		return $this->convert_mail(
			is_array( $mail ) ? $mail : array(),
			is_array( $mail_2 ) ? $mail_2 : array(),
			$submit
		);
	}

	/**
	 * フォームタグを出てくる順に取り出す。
	 *
	 * @param string $form フォームの本文（_form）.
	 * @return array<int, array{type: string, required: bool, name: string, options: string[], values: string[], content: string, before: string}>
	 */
	private function find_tags( $form ) {
		$regex = '/(\[?)\[([a-zA-Z][0-9a-zA-Z:._-]*)(\*?)(?:[\r\n\t ](.*?))?(?:[\r\n\t ](\/))?\](?:([^[]*?)\[\/\2\])?(\]?)/s';
		if ( ! preg_match_all( $regex, $form, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return array();
		}

		$result   = array();
		$last_end = 0;
		foreach ( $matches as $match ) {
			// [[text your-name]] のように二重の角括弧で囲んだものは表示用の文字列なので読まない。
			if ( '[' === $match[1][0] && isset( $match[7] ) && ']' === $match[7][0] ) {
				continue;
			}

			$start = $match[0][1];
			$attr  = isset( $match[4] ) ? (string) $match[4][0] : '';

			preg_match_all( '/"[^"]*"|\'[^\']*\'|[^\s"\']+/', $attr, $tokens );
			$name    = '';
			$options = array();
			$values  = array();
			foreach ( $tokens[0] as $index => $token ) {
				$first = $token[0];
				if ( '"' === $first || "'" === $first ) {
					$values[] = substr( $token, 1, -1 );
				} elseif ( 0 === $index && 'submit' !== strtolower( $match[2][0] ) ) {
					$name = $token;
				} else {
					$options[] = $token;
				}
			}

			// 知らない種類で名前もないもの（本文の「[required]」などの角括弧の文）は、フォームタグとして扱わない。
			// CF7 も登録された種類だけをタグとして読むため。直前の文にも含めたまま次の項目へ進む。
			$type = strtolower( $match[2][0] );
			if ( '' === $name && 'submit' !== $type && ! isset( self::FIELD_KINDS[ $type ] )
				&& ! in_array( $type, self::IGNORED, true ) && ! in_array( $type, self::DISPLAY_TAGS, true ) ) {
				continue;
			}

			$result[] = array(
				'type'     => $type,
				'required' => '*' === $match[3][0],
				'name'     => $name,
				'options'  => $options,
				'values'   => $values,
				'content'  => isset( $match[6] ) && -1 !== $match[6][1] ? (string) $match[6][0] : '',
				'before'   => substr( $form, $last_end, $start - $last_end ),
			);
			$last_end = $start + strlen( $match[0][0] );
		}
		return $result;
	}

	/**
	 * フォームタグを項目の記述子にする。
	 *
	 * @param array $tag フォームタグ.
	 * @return array
	 */
	private function build_descriptor( array $tag ) {
		$type    = $tag['type'];
		$kind    = isset( self::FIELD_KINDS[ $type ] ) ? self::FIELD_KINDS[ $type ] : 'unknown';
		$options = $this->parse_options( $tag['options'] );
		$values  = $tag['values'];

		$desc = array(
			'name'        => $tag['name'],
			'source_type' => $type . ( $tag['required'] ? '*' : '' ),
			'kind'        => $kind,
			'label'       => $this->guess_label( $tag['before'] ),
			'required'    => $tag['required'],
		);

		if ( isset( $options['minlength'] ) && is_numeric( $options['minlength'] ) ) {
			$desc['min_length'] = (int) $options['minlength'];
		}
		if ( isset( $options['maxlength'] ) && is_numeric( $options['maxlength'] ) ) {
			$desc['max_length'] = (int) $options['maxlength'];
		}
		if ( isset( $options['min'] ) ) {
			$desc['min'] = $options['min'];
		}
		if ( isset( $options['max'] ) ) {
			$desc['max'] = $options['max'];
		}

		$shown = '' !== $desc['label'] ? $desc['label'] : $tag['name'];
		if ( isset( $options['free_text'] ) ) {
			$this->add_notice(
				'skipped_field_setting',
				/* translators: %s: field label or name. */
				sprintf( __( 'The free text input of the last option in "%s" was not imported.', 'formii' ), $shown )
			);
		}
		if ( isset( $options['exclusive'] ) ) {
			$this->add_notice(
				'skipped_field_setting',
				/* translators: %s: field label or name. */
				sprintf( __( 'The setting that allows only one checkbox to be checked in "%s" was not imported.', 'formii' ), $shown )
			);
		}
		foreach ( array_keys( $options ) as $option ) {
			if ( 0 === strpos( $option, 'akismet' ) ) {
				$this->add_notice( 'skipped_setting', __( 'The Akismet spam check settings were not imported.', 'formii' ) );
				break;
			}
		}

		switch ( $kind ) {
			case 'radio':
			case 'checkbox':
			case 'select':
				if ( 'select' === $kind && isset( $options['multiple'] ) ) {
					$desc['kind'] = 'select_multiple';
				}
				if ( isset( $options['first_as_label'] ) && ! empty( $values ) ) {
					array_shift( $values );
				}
				$desc['options'] = array();
				foreach ( $values as $value ) {
					$parts             = explode( '|', $value, 2 );
					$desc['options'][] = array(
						'label' => $this->trim_spaces( $parts[0] ),
						'value' => $this->trim_spaces( isset( $parts[1] ) ? $parts[1] : $parts[0] ),
					);
				}
				if ( isset( $options['default'] ) && preg_match( '/^(\d+)/', $options['default'], $default ) ) {
					$position = (int) $default[1] - 1;
					if ( isset( $desc['options'][ $position ] ) ) {
						$desc['default'] = $desc['options'][ $position ]['value'];
					}
				}
				break;

			case 'consent':
				$desc['consent_text'] = $this->trim_spaces( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $tag['content'] ) ) );
				$desc['required']     = ! isset( $options['optional'] );
				if ( '' === $desc['label'] ) {
					$desc['label'] = $desc['consent_text'];
				}
				break;

			case 'hidden':
				$desc['value'] = isset( $values[0] ) ? $values[0] : '';
				break;

			default:
				if ( isset( $options['placeholder'] ) || isset( $options['watermark'] ) ) {
					$desc['placeholder'] = isset( $values[0] ) ? $values[0] : '';
				} elseif ( isset( $values[0] ) ) {
					$desc['default'] = $values[0];
				} elseif ( 'textarea' === $kind && '' !== trim( $tag['content'] ) ) {
					$desc['default'] = $tag['content'];
				}
				break;
		}

		// 既定値のオプションのうち、選択肢の番号として移せなかったもの（default:get・default:user_email などの
		// 送信時に決まる値、同意確認の default:on）は知らせる。選択肢のない項目の default: は、どれも送信時に決まる値。
		$is_choice = in_array( $kind, array( 'radio', 'checkbox', 'select' ), true );
		if ( isset( $options['default'] ) && ( ! $is_choice || ! isset( $desc['default'] ) ) ) {
			// 同意確認はラベルを本文から補うため、補ったあとのラベルで知らせる。
			$label = '' !== $desc['label'] ? $desc['label'] : $tag['name'];
			$this->add_notice(
				'skipped_field_setting',
				/* translators: 1: default value option in the source plugin, such as default:get, 2: field label or name. */
				sprintf( __( 'The default value option "%1$s" on "%2$s" was not imported.', 'formii' ), 'default:' . $options['default'], $label )
			);
		}

		return $desc;
	}

	/**
	 * オプション（「名前:値」またはフラグ）を連想配列にする。
	 *
	 * @param string[] $tokens オプション.
	 * @return array<string, string>
	 */
	private function parse_options( array $tokens ) {
		$options = array();
		foreach ( $tokens as $token ) {
			$parts = explode( ':', $token, 2 );
			$key   = strtolower( $parts[0] );
			if ( ! isset( $options[ $key ] ) ) {
				$options[ $key ] = isset( $parts[1] ) ? $parts[1] : '';
			}
		}
		return $options;
	}

	/**
	 * 追加設定に、既定（off）以外の行があるか。
	 *
	 * @param string $additional 追加設定.
	 * @return bool
	 */
	private function has_effective_additional_settings( $additional ) {
		foreach ( preg_split( '/\R/u', $additional ) as $line ) {
			$line = $this->trim_spaces( $line );
			if ( '' === $line || preg_match( '/^[a-z_]+\s*:\s*off$/i', $line ) ) {
				continue;
			}
			return true;
		}
		return false;
	}

	/**
	 * メール設定を Formii の settings・emailNotification にする。
	 *
	 * @param array  $mail   管理者宛て（_mail）.
	 * @param array  $mail_2 自動返信（_mail_2）.
	 * @param string $submit 送信ボタンの文字列.
	 * @return array
	 */
	private function convert_mail( array $mail, array $mail_2, $submit ) {
		$get = function ( $source, $key ) {
			return isset( $source[ $key ] ) && is_string( $source[ $key ] ) ? $source[ $key ] : '';
		};

		$headers = $this->parse_headers( $get( $mail, 'additional_headers' ) );

		$settings = array(
			'enableConfirmation' => false,
			'adminEmail'         => $this->convert_addresses( $get( $mail, 'recipient' ), array( '[_site_admin_email]' ) ),
			'adminCc'            => $this->convert_addresses( isset( $headers['cc'] ) ? $headers['cc'] : '' ),
			'adminBcc'           => $this->convert_addresses( isset( $headers['bcc'] ) ? $headers['bcc'] : '' ),
			'adminSubject'       => $this->convert_template( $this->strip_site_title_prefix( $get( $mail, 'subject' ) ), true ),
			'enableAutoReply'    => ! empty( $mail_2['active'] ),
		);
		if ( '' !== $submit ) {
			$settings['submitLabel'] = $submit;
		}

		if ( '' !== trim( $get( $mail, 'body' ) ) ) {
			$this->add_admin_body_notice();
		}
		$sender   = $this->trim_spaces( $get( $mail, 'sender' ) );
		$reply_to = isset( $headers['reply-to'] ) ? $headers['reply-to'] : '';
		if ( ( '' !== $sender && ! $this->is_default_sender( $sender ) ) || ( '' !== $reply_to && ! $this->is_email_field_tag( $reply_to ) ) ) {
			$this->add_admin_sender_notice();
		}
		foreach ( array_keys( $headers ) as $header ) {
			if ( ! in_array( $header, array( 'cc', 'bcc', 'reply-to' ), true ) ) {
				$this->add_notice(
					'skipped_mail_setting',
					/* translators: %s: email header name, such as X-Priority. */
					sprintf( __( 'The additional email header "%s" was not imported.', 'formii' ), $header )
				);
			}
		}
		if ( '' !== trim( $get( $mail, 'attachments' ) ) || '' !== trim( $get( $mail_2, 'attachments' ) ) ) {
			$this->add_notice( 'skipped_mail_setting', __( 'Email attachments were not imported.', 'formii' ) );
		}
		// 自動返信が無効なら _mail_2 の設定は使われていないため、管理者宛てだけを見る。
		$used_mails = ! empty( $mail_2['active'] ) ? array( $mail, $mail_2 ) : array( $mail );
		foreach ( $used_mails as $source ) {
			if ( ! empty( $source['use_html'] ) ) {
				$this->add_notice( 'skipped_mail_setting', __( 'The setting that sends the email body as HTML was not imported. Formii sends its own email format.', 'formii' ) );
			}
			if ( ! empty( $source['exclude_blank'] ) ) {
				$this->add_notice( 'skipped_mail_setting', __( 'The setting that excludes lines with blank fields from the email was not imported.', 'formii' ) );
			}
		}

		$auto_reply = array();
		if ( $settings['enableAutoReply'] ) {
			$settings['autoReplySubject'] = $this->convert_template( $this->strip_site_title_prefix( $get( $mail_2, 'subject' ) ), false );
			$settings['autoReplyBody']    = $this->convert_template(
				$this->strip_leading_greeting_line( $get( $mail_2, 'body' ), '\[(?:_raw_)?([a-zA-Z][0-9a-zA-Z:._-]*)\]' ),
				true
			);

			$recipient = $this->trim_spaces( $get( $mail_2, 'recipient' ) );
			$this->arrange_auto_reply_recipient( preg_match( '/^\[(?:_raw_)?([^\[\]\s]+)\]$/', $recipient, $matches ) ? $matches[1] : $recipient );

			if ( '' !== trim( $settings['autoReplyBody'] ) ) {
				$this->add_auto_reply_list_notice();
			}

			$auto_reply = $this->convert_sender( $get( $mail_2, 'sender' ) );

			$headers_2 = $this->parse_headers( $get( $mail_2, 'additional_headers' ) );
			if ( ( isset( $headers_2['reply-to'] ) && '[_site_admin_email]' !== $headers_2['reply-to'] ) || isset( $headers_2['cc'] ) || isset( $headers_2['bcc'] ) ) {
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
	 * 追加ヘッダー（1行に「名前: 値」）を、小文字の名前をキーにした配列にする。
	 *
	 * @param string $text 追加ヘッダー.
	 * @return array<string, string>
	 */
	private function parse_headers( $text ) {
		$headers = array();
		foreach ( preg_split( '/\R/u', (string) $text ) as $line ) {
			if ( ! preg_match( '/^\s*([A-Za-z0-9-]+)\s*:\s*(.*)$/', $line, $matches ) ) {
				continue;
			}
			$key             = strtolower( $matches[1] );
			$value           = trim( $matches[2] );
			$headers[ $key ] = isset( $headers[ $key ] ) ? $headers[ $key ] . ', ' . $value : $value;
		}
		return $headers;
	}

	/**
	 * 件名の先頭の [_site_title] を取り除く（Formii がサイト名を自動で付けるため）。
	 *
	 * @param string $subject 件名.
	 * @return string
	 */
	private function strip_site_title_prefix( $subject ) {
		return (string) preg_replace( '/^\s*\[_site_title\]\s*/', '', (string) $subject );
	}

	/**
	 * CF7 が新しいフォームに入れる既定の差出人か（「[_site_title] <wordpress@…>」）。
	 *
	 * @param string $sender 差出人.
	 * @return bool
	 */
	private function is_default_sender( $sender ) {
		return (bool) preg_match( '/^\[_site_title\]\s*<wordpress@[^<>\s]+>$/', $sender );
	}

	/**
	 * 「[メール項目]」だけの値か（Formii が自動で入れる Reply-To と同じ）。
	 *
	 * @param string $value 値.
	 * @return bool
	 */
	private function is_email_field_tag( $value ) {
		if ( ! preg_match( '/^\[(?:_raw_)?([^\[\]\s]+)\]$/', $value, $matches ) || ! isset( $this->name_map[ $matches[1] ] ) ) {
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

	/**
	 * 自動返信の差出人（「名前 <アドレス>」）を fromName・fromEmail に分ける。
	 *
	 * 名前が [_site_title] だけなら空にする（Formii の既定がサイト名のため）。
	 *
	 * @param string $sender 差出人.
	 * @return array
	 */
	private function convert_sender( $sender ) {
		$sender = $this->trim_spaces( $sender );
		// CF7 の既定の差出人（サイト名 <wordpress@ドメイン>）は移さない。
		// 移すとドメインを固定して保存してしまい、サイトを移したあとも古いドメインから送られるため。
		if ( $this->is_default_sender( $sender ) ) {
			return array();
		}
		$name    = $sender;
		$address = '';
		if ( preg_match( '/^(.*)<([^<>]+)>\s*$/u', $sender, $matches ) ) {
			$name    = $this->trim_spaces( $matches[1] );
			$address = trim( $matches[2] );
		} elseif ( is_email( $sender ) ) {
			$name    = '';
			$address = $sender;
		}

		$result = array();
		if ( '' !== $name && '[_site_title]' !== $name ) {
			$stripped = $this->trim_spaces( (string) preg_replace( '/\[[^\[\]]+\]/', '', $name ) );
			if ( $stripped !== $name ) {
				$this->add_notice( 'removed_placeholder', __( 'Placeholders in the auto-reply sender name were removed.', 'formii' ) );
			}
			if ( '' !== $stripped ) {
				$result['fromName'] = $stripped;
			}
		}
		if ( 0 === strpos( $address, 'wordpress@' ) ) {
			// WordPress の既定の差出人アドレスは、Formii の既定に任せる（上と同じ理由）。
			return $result;
		}
		if ( is_email( $address ) ) {
			$result['fromEmail'] = $address;
		} elseif ( '' !== $address ) {
			$this->add_notice(
				'skipped_address',
				/* translators: %s: email address or placeholder in the source plugin. */
				sprintf( __( 'The email address "%s" was not imported because it is not valid or contains a placeholder.', 'formii' ), $address )
			);
		}
		return $result;
	}

	/**
	 * メールタグ（[name]・[_raw_name]・特殊メールタグ）を Formii の書き方にする。
	 *
	 * @param string $template    件名や本文.
	 * @param bool   $allow_field 項目の差し込みが使える欄か.
	 * @return string
	 */
	private function convert_template( $template, $allow_field ) {
		$converted = (string) preg_replace_callback(
			'/\[(_raw_)?([a-zA-Z_][0-9a-zA-Z:._-]*)\]/',
			function ( $matches ) use ( $allow_field ) {
				$original = $matches[0];
				$name     = $matches[2];
				switch ( $name ) {
					case '_site_title':
						return '{site_name}';
					case '_contact_form_title':
						return '{form_name}';
					case '_site_url':
						return home_url( '/' );
					case '_site_admin_email':
						return (string) get_option( 'admin_email' );
					case '_serial_number':
						// 自動返信の件名は {inquiry_id} を置き換えないため、項目の差し込みと同じく取り除く。
						if ( ! $allow_field ) {
							return $this->field_token( $name, $original, false ) . self::REMOVED_MARK;
						}
						$this->add_serial_number_notice( $original );
						return '{inquiry_id}';
				}
				if ( 0 === strpos( $name, '_' ) ) {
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
}
