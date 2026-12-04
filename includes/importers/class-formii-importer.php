<?php
/**
 * 他のフォームプラグインからの取り込み（共通処理）
 *
 * 取り込み元ごとのクラス（MW WP Form・Contact Form 7）が、元のフォームを
 * 「項目の下書き（記述子）」とメール設定に読み解き、このクラスが Formii の
 * form_config に組み立てる。取り込み元のプラグインのコードは呼ばず、
 * 投稿と post meta を直接読む（取り込み元が無効でも動くようにするため）。
 *
 * 移せないものがあっても止めず、notices に理由を積んで返す。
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
 * 取り込みの共通処理
 *
 * @since 1.10.0
 */
abstract class Formii_Importer {

	/**
	 * メール型の項目の既定の検証パターン（フォームビルダーの createField と同じ）。
	 */
	const EMAIL_PATTERN = '^[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}$';

	/**
	 * 取り除いた差し込みの位置に一時的に置く印（Unicode の私用領域の文字。clean_removed_placeholder_residue() で消える）。
	 */
	const REMOVED_MARK = "\u{E000}";

	/**
	 * 取り込みの対象にする投稿の状態（ゴミ箱と自動下書きは対象外）。
	 *
	 * @var string[]
	 */
	const SOURCE_STATUSES = array( 'publish', 'draft', 'private', 'pending', 'future' );

	/**
	 * 形式の検証規則に対応する正規表現（JavaScript の pattern 属性と PHP の両方で働く書き方）。
	 *
	 * @var array<string, string>
	 */
	const FORMAT_PATTERNS = array(
		'zip'          => '[0-9]{3}-?[0-9]{4}',
		'url'          => 'https?://\S+',
		'numeric'      => '-?[0-9]+(?:\.[0-9]+)?',
		'alpha'        => '[A-Za-z]+',
		'alphanumeric' => '[A-Za-z0-9]+',
		'katakana'     => '[ァ-ヶー\s]+',
		'hiragana'     => '[ぁ-ゖー\s]+',
		'kana'         => '[ぁ-ゖァ-ヶー\s]+',
	);

	/**
	 * 変換中の項目（Formii の項目の配列）。
	 *
	 * @var array
	 */
	protected $fields = array();

	/**
	 * 元の項目名 → Formii の項目ID。差し込みの変換に使う。
	 *
	 * @var array<string, string>
	 */
	protected $name_map = array();

	/**
	 * 元の項目名 → 元の項目の種類（取り込まなかった項目も含む）。
	 *
	 * @var array<string, string>
	 */
	protected $source_names = array();

	/**
	 * 移せなかったもの・変えたものの知らせ（重複なし）。
	 *
	 * @var array<int, array{code: string, message: string}>
	 */
	protected $notices = array();

	/**
	 * 項目IDの重複を避けるための連番。
	 *
	 * @var int
	 */
	private $id_counter = 0;

	/**
	 * 取り込み元の識別子（importSource.plugin に入る値）。
	 *
	 * @return string
	 */
	abstract public function get_slug();

	/**
	 * 取り込み元の表示名。
	 *
	 * @return string
	 */
	abstract public function get_label();

	/**
	 * 取り込み元のフォームの投稿タイプ。
	 *
	 * @return string
	 */
	abstract public function get_post_type();

	/**
	 * 取り込み元のプラグインのメインファイル（plugins ディレクトリからの相対パス）。
	 *
	 * @return string
	 */
	abstract public function get_plugin_file();

	/**
	 * 元のフォームを読み、項目とメール設定を $this->fields などに組み立てる。
	 *
	 * @param WP_Post $post 元のフォームの投稿.
	 * @return array settings と emailNotification（任意）を持つ配列.
	 */
	abstract protected function parse( WP_Post $post );

	/**
	 * 取り込み元のクラスの一覧を返す。
	 *
	 * @return Formii_Importer[] 識別子をキーにした配列.
	 */
	public static function get_importers() {
		$importers = array(
			new Formii_Importer_MW_WP_Form(),
			new Formii_Importer_Contact_Form_7(),
		);

		$result = array();
		foreach ( $importers as $importer ) {
			$result[ $importer->get_slug() ] = $importer;
		}
		return $result;
	}

	/**
	 * 識別子から取り込み元のクラスを返す。
	 *
	 * @param string $slug 取り込み元の識別子.
	 * @return Formii_Importer|null
	 */
	public static function get_importer( $slug ) {
		$importers = self::get_importers();
		return isset( $importers[ $slug ] ) ? $importers[ $slug ] : null;
	}

	/**
	 * 取り込み元のプラグインが有効かどうか。
	 *
	 * @return bool
	 */
	public function is_plugin_active() {
		$file   = $this->get_plugin_file();
		$active = (array) get_option( 'active_plugins', array() );
		if ( in_array( $file, $active, true ) ) {
			return true;
		}
		if ( is_multisite() ) {
			$network = (array) get_site_option( 'active_sitewide_plugins', array() );
			return isset( $network[ $file ] );
		}
		return false;
	}

	/**
	 * 取り込み元のプラグインのバージョン。フォルダーが無ければ空文字。
	 *
	 * @return string
	 */
	public function get_plugin_version() {
		$path = WP_PLUGIN_DIR . '/' . $this->get_plugin_file();
		if ( ! file_exists( $path ) ) {
			return '';
		}
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$data = get_plugin_data( $path, false, false );
		return isset( $data['Version'] ) ? (string) $data['Version'] : '';
	}

	/**
	 * 取り込み元のフォームの一覧（投稿IDの昇順）。
	 *
	 * get_posts() は既定で suppress_filters が true のため、クエリのフィルターは掛からない
	 * （明示すると Plugin Check が ERROR にするので書かない）。
	 *
	 * @return WP_Post[]
	 */
	public function get_source_posts() {
		return get_posts(
			array(
				'post_type'   => $this->get_post_type(),
				'post_status' => self::SOURCE_STATUSES,
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
	}

	/**
	 * 投稿IDから取り込み元のフォームを返す。投稿タイプが違うか、一覧に出さない状態（ゴミ箱など）なら null。
	 *
	 * @param int $post_id 投稿ID.
	 * @return WP_Post|null
	 */
	public function get_source_post( $post_id ) {
		$post = get_post( absint( $post_id ) );
		if ( ! $post instanceof WP_Post || $this->get_post_type() !== $post->post_type
			|| ! in_array( $post->post_status, self::SOURCE_STATUSES, true ) ) {
			return null;
		}
		return $post;
	}

	/**
	 * 元のフォームを Formii のフォームに変換する（保存はしない）。
	 *
	 * @param WP_Post $post 元のフォームの投稿.
	 * @return array{name: string, form_config: array, notices: array}
	 */
	public function convert( WP_Post $post ) {
		$this->fields       = array();
		$this->name_map     = array();
		$this->source_names = array();
		$this->notices      = array();
		$this->id_counter   = 0;

		$parsed = $this->parse( $post );

		$form_config = array(
			'fields'       => array_values( $this->fields ),
			'settings'     => isset( $parsed['settings'] ) ? $parsed['settings'] : array(),
			'importSource' => array(
				'plugin'        => $this->get_slug(),
				'postId'        => (int) $post->ID,
				'importedAt'    => wp_date( 'c' ),
				'sourceVersion' => $this->get_plugin_version(),
			),
		);
		if ( ! empty( $parsed['emailNotification'] ) ) {
			$form_config['emailNotification'] = $parsed['emailNotification'];
		}

		$name = trim( wp_strip_all_tags( $post->post_title ) );

		return array(
			'name'        => '' !== $name ? $name : $this->get_label(),
			'form_config' => $form_config,
			'notices'     => array_values( $this->notices ),
		);
	}

	/**
	 * 知らせを積む（同じ文は1回だけ）。
	 *
	 * @param string $code    知らせの種類.
	 * @param string $message 画面に出す文（翻訳済み）.
	 */
	protected function add_notice( $code, $message ) {
		$this->notices[ md5( $message ) ] = array(
			'code'    => $code,
			'message' => $message,
		);
	}

	/**
	 * 新しい項目IDを振る（フォームビルダーと同じ field_<時刻>_<乱数> の形）。
	 *
	 * @return string
	 */
	protected function new_field_id() {
		++$this->id_counter;
		$random = strtolower( wp_generate_password( 6, false, false ) );
		return sprintf( 'field_%d%03d_%s', (int) ( microtime( true ) * 1000 ), $this->id_counter, $random );
	}

	/**
	 * 項目の記述子を Formii の項目にして $this->fields に足す。
	 *
	 * 記述子のキー:
	 * - kind: text / email / textarea / phone / zip / url / radio / checkbox / select / select_multiple /
	 *         consent / number / date / month / file / hidden / password / spam / unknown
	 * - name, source_type, label, required, placeholder, default, options（label・value の配列）,
	 *   min_length, max_length, min, max, format（FORMAT_PATTERNS のキー）, consent_text, value
	 *
	 * @param array $desc 項目の記述子.
	 * @return string|null 足した項目のID。取り込まなければ null.
	 */
	protected function add_field( array $desc ) {
		$name        = isset( $desc['name'] ) ? (string) $desc['name'] : '';
		$source_type = isset( $desc['source_type'] ) ? (string) $desc['source_type'] : '';
		$kind        = isset( $desc['kind'] ) ? (string) $desc['kind'] : 'unknown';
		$label       = isset( $desc['label'] ) && '' !== $desc['label'] ? (string) $desc['label'] : $name;
		$shown_name  = '' !== $label ? $label : $source_type;

		if ( '' !== $name ) {
			$this->source_names[ $name ] = $source_type;
		}

		switch ( $kind ) {
			case 'password':
				/* translators: %s: field name in the source form. */
				$this->add_notice( 'skipped_field', sprintf( __( 'The password field "%s" was not imported.', 'formii' ), $shown_name ) );
				return null;

			case 'spam':
				$this->add_notice(
					'skipped_field',
					/* translators: 1: field label or name, 2: field type in the source plugin. */
					sprintf( __( 'The spam protection field "%1$s" (%2$s) was not imported.', 'formii' ), $shown_name, $source_type )
				);
				return null;

			case 'unknown':
				$this->add_notice(
					'unsupported_field',
					/* translators: 1: field label or name, 2: field type in the source plugin. */
					sprintf( __( 'The field "%1$s" (%2$s) was not imported because Formii has no matching field type.', 'formii' ), $shown_name, $source_type )
				);
				return null;
		}

		$field = array(
			'id'           => $this->new_field_id(),
			'type'         => 'text',
			'label'        => $label,
			'placeholder'  => isset( $desc['placeholder'] ) ? (string) $desc['placeholder'] : '',
			'defaultValue' => '',
			'required'     => ! empty( $desc['required'] ),
			'validation'   => array(
				'minLength' => isset( $desc['min_length'] ) ? (int) $desc['min_length'] : null,
				'maxLength' => isset( $desc['max_length'] ) ? (int) $desc['max_length'] : null,
				'pattern'   => null,
				'message'   => '',
			),
			'options'      => null,
		);

		$format = isset( $desc['format'] ) ? (string) $desc['format'] : '';

		switch ( $kind ) {
			case 'email':
				$field['type']                  = 'email';
				$field['validation']['pattern'] = self::EMAIL_PATTERN;
				$field['validation']['message'] = __( 'Please enter a valid email address', 'formii' );
				$format                         = '';
				break;

			case 'textarea':
				$field['type'] = 'textarea';
				break;

			case 'phone':
				$field['type'] = 'phone';
				$format        = '';
				break;

			case 'zip':
				$format = 'zip';
				break;

			case 'url':
				$format = 'url';
				break;

			case 'radio':
			case 'checkbox':
			case 'select':
			case 'select_multiple':
				$field['type']    = 'select_multiple' === $kind ? 'checkbox' : $kind;
				$field['options'] = $this->normalize_options( isset( $desc['options'] ) ? $desc['options'] : array() );
				if ( 'select_multiple' === $kind ) {
					$this->add_notice(
						'changed_field',
						/* translators: %s: field label or name. */
						sprintf( __( 'The multiple-choice select "%s" was imported as checkboxes.', 'formii' ), $shown_name )
					);
				}
				if ( isset( $desc['default'] ) && '' !== (string) $desc['default'] ) {
					if ( 'checkbox' !== $field['type'] ) {
						$field['defaultValue'] = (string) $desc['default'];
					} else {
						$this->add_notice(
							'skipped_field_setting',
							/* translators: %s: field label or name. */
							sprintf( __( 'The initial selection of the checkboxes "%s" was not imported because Formii checkboxes always start unchecked.', 'formii' ), $shown_name )
						);
					}
				}
				$field['placeholder'] = '';
				$format               = '';
				break;

			case 'consent':
				$field['type']        = 'consent';
				$field['consentText'] = isset( $desc['consent_text'] ) ? (string) $desc['consent_text'] : '';
				$field['privacyUrl']  = '';
				$format               = '';
				break;

			case 'number':
				if ( Formii_Plan_Limits::is_field_type_allowed( 'number' ) ) {
					$field['type'] = 'number';
					$field['min']  = isset( $desc['min'] ) ? (string) $desc['min'] : '';
					$field['max']  = isset( $desc['max'] ) ? (string) $desc['max'] : '';
					$format        = '';
				} else {
					$format = 'numeric';
					$this->add_imported_as_text_notice( $shown_name, $source_type );
					$this->add_lost_range_notice( $desc, $shown_name );
				}
				break;

			case 'date':
				if ( Formii_Plan_Limits::is_field_type_allowed( 'date' ) ) {
					$field['type']    = 'date';
					$field['minDate'] = isset( $desc['min'] ) ? (string) $desc['min'] : '';
					$field['maxDate'] = isset( $desc['max'] ) ? (string) $desc['max'] : '';
				} else {
					if ( '' === $field['placeholder'] ) {
						$field['placeholder'] = 'YYYY-MM-DD';
					}
					$this->add_imported_as_text_notice( $shown_name, $source_type );
					$this->add_lost_range_notice( $desc, $shown_name );
					$this->add_lost_format_check_notice( $shown_name );
				}
				$format = '';
				break;

			case 'month':
				// Formii に年月の項目はないため、どのプランでもテキスト項目になり、年月の形の検証も残らない。
				if ( '' === $field['placeholder'] ) {
					$field['placeholder'] = 'YYYY-MM';
				}
				$this->add_imported_as_text_notice( $shown_name, $source_type );
				$this->add_lost_range_notice( $desc, $shown_name );
				$this->add_lost_format_check_notice( $shown_name );
				$format = '';
				break;

			case 'file':
			case 'hidden':
				if ( ! Formii_Plan_Limits::is_field_type_allowed( $kind ) ) {
					$this->add_notice(
						'free_unavailable_field',
						/* translators: 1: field label or name, 2: field type in the source plugin. */
						sprintf( __( 'The field "%1$s" (%2$s) was not imported because this field type is not available in the free version.', 'formii' ), $shown_name, $source_type )
					);
					return null;
				}
				$field['type'] = $kind;
				if ( 'hidden' === $kind ) {
					$field['defaultValue'] = isset( $desc['value'] ) ? (string) $desc['value'] : '';
					$field['required']     = false;
				}
				$format = '';
				break;

			default: // text.
				break;
		}

		if ( ! in_array( $field['type'], array( 'radio', 'checkbox', 'select', 'consent', 'hidden', 'file' ), true )
			&& '' === $field['defaultValue'] && isset( $desc['default'] ) ) {
			$field['defaultValue'] = (string) $desc['default'];
		}

		if ( '' !== $format && isset( self::FORMAT_PATTERNS[ $format ] ) ) {
			$field['validation']['pattern'] = self::FORMAT_PATTERNS[ $format ];
		}

		$this->fields[] = $field;
		if ( '' !== $name ) {
			$this->name_map[ $name ] = $field['id'];
		}
		return $field['id'];
	}

	/**
	 * 「テキスト項目として取り込んだ」知らせを積む。
	 *
	 * @param string $shown_name  項目のラベルか名前.
	 * @param string $source_type 元の種類.
	 */
	private function add_imported_as_text_notice( $shown_name, $source_type ) {
		$this->add_notice(
			'changed_field',
			/* translators: 1: field label or name, 2: field type in the source plugin. */
			sprintf( __( 'The field "%1$s" (%2$s) was imported as a text field.', 'formii' ), $shown_name, $source_type )
		);
	}

	/**
	 * テキスト項目にしたため最小値・最大値が残らないとき、知らせを積む。
	 *
	 * @param array  $desc       項目の記述子.
	 * @param string $shown_name 項目のラベルか名前.
	 */
	private function add_lost_range_notice( array $desc, $shown_name ) {
		$has_min = isset( $desc['min'] ) && '' !== (string) $desc['min'];
		$has_max = isset( $desc['max'] ) && '' !== (string) $desc['max'];
		if ( ! $has_min && ! $has_max ) {
			return;
		}
		$this->add_notice(
			'skipped_field_setting',
			/* translators: %s: field label or name. */
			sprintf( __( 'The minimum and maximum values of "%s" were not imported because it was imported as a text field.', 'formii' ), $shown_name )
		);
	}

	/**
	 * テキスト項目にしたため日付・年月の形の検証が残らないとき、知らせを積む。
	 *
	 * @param string $shown_name 項目のラベルか名前.
	 */
	private function add_lost_format_check_notice( $shown_name ) {
		$this->add_notice(
			'skipped_rule',
			/* translators: %s: field label or name. */
			sprintf( __( 'The date or year-month format check on "%s" was not imported because it was imported as a text field.', 'formii' ), $shown_name )
		);
	}

	/**
	 * 選択肢を {label, value} の配列にそろえ、値が空の行（未選択の行）を除く。
	 *
	 * @param array $options 選択肢.
	 * @return array
	 */
	private function normalize_options( array $options ) {
		$result = array();
		foreach ( $options as $option ) {
			$value = isset( $option['value'] ) ? (string) $option['value'] : '';
			$label = isset( $option['label'] ) ? (string) $option['label'] : $value;
			if ( '' === trim( $value ) ) {
				continue;
			}
			$result[] = array(
				'label' => '' !== $label ? $label : $value,
				'value' => $value,
			);
		}
		return $result;
	}

	/**
	 * 項目タグの直前の文からラベルを推定する。
	 *
	 * HTML タグの区切り（br・p・label・th・td など）を改行にし、タグを除いた最後の空でない行を使う。
	 * 「（必須）」「*」などの印は行ごとに末尾から外してから選ぶ
	 * （「お名前<span>必須</span>」のように印だけが別の行になる書き方でも、お名前を拾うため）。
	 *
	 * @param string $before 直前の項目タグのあとから、この項目タグまでの文.
	 * @return string
	 */
	protected function guess_label( $before ) {
		$text  = preg_replace( '#<\s*(?:br\s*/?|/\s*(?:p|label|th|td|tr|div|li|dt|dd|h[1-6]|span)\s*)>#i', "\n", (string) $before );
		$text  = wp_strip_all_tags( (string) $text );
		$text  = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$lines = preg_split( '/\R/u', $text );
		foreach ( array_reverse( (array) $lines ) as $line ) {
			$line = $this->strip_required_mark( $line );
			if ( '' !== $line ) {
				return $line;
			}
		}
		return '';
	}

	/**
	 * ラベルの末尾の「必須」の印を外す。
	 *
	 * @param string $label ラベル.
	 * @return string
	 */
	protected function strip_required_mark( $label ) {
		$pattern = '/(?:[\s\x{3000}]*(?:[（(【\[［]\s*(?:必須|required)\s*[）)】\]］]|必須|\*|＊|※))+[\s\x{3000}]*$/iu';
		return $this->trim_spaces( (string) preg_replace( $pattern, '', (string) $label ) );
	}

	/**
	 * 前後の空白（全角スペースを含む）を除く。
	 *
	 * @param string $text 文字列.
	 * @return string
	 */
	protected function trim_spaces( $text ) {
		return (string) preg_replace( '/^[\s\x{3000}]+|[\s\x{3000}]+$/u', '', (string) $text );
	}

	/**
	 * 自動返信の宛先の項目を、最初のメール型の項目になるよう並べ替える。
	 *
	 * Formii は最初のメール型（email・email_confirm）の項目に自動返信を送るため。
	 *
	 * @param string $source_name 宛先の項目の元の名前.
	 */
	protected function arrange_auto_reply_recipient( $source_name ) {
		$target_id = isset( $this->name_map[ $source_name ] ) ? $this->name_map[ $source_name ] : '';

		$target_index = null;
		$first_index  = null;
		foreach ( $this->fields as $index => $field ) {
			$is_email = in_array( $field['type'], array( 'email', 'email_confirm' ), true );
			if ( $is_email && null === $first_index ) {
				$first_index = $index;
			}
			if ( $field['id'] === $target_id ) {
				$target_index = $is_email ? $index : null;
			}
		}

		if ( null === $target_index ) {
			$this->add_notice(
				'auto_reply_recipient',
				/* translators: %s: field name of the auto-reply recipient in the source form. */
				sprintf( __( 'The auto-reply recipient "%s" was not found among the imported email fields, so the auto-reply is sent to the first email field.', 'formii' ), $source_name )
			);
			return;
		}

		if ( $target_index === $first_index ) {
			return;
		}

		$fields = array_values( $this->fields );
		$moved  = $fields[ $target_index ];
		array_splice( $fields, $target_index, 1 );
		array_splice( $fields, $first_index, 0, array( $moved ) );
		$this->fields = $fields;

		$this->add_notice(
			'auto_reply_recipient',
			/* translators: %s: field label. */
			sprintf( __( 'The field "%s" was moved before the other email fields so that the auto-reply is sent to it.', 'formii' ), $moved['label'] )
		);
	}

	/**
	 * 項目の差し込み（元の項目名）を Formii の {項目ID} にする。
	 *
	 * 取り込まなかった項目や存在しない名前は空にして知らせる。
	 *
	 * @param string $source_name 元の項目名.
	 * @param string $original    元の差し込みの書き方（知らせに出す）.
	 * @param bool   $allow_field 項目の差し込みが使える欄か（自動返信の件名などは false）.
	 * @return string
	 */
	protected function field_token( $source_name, $original, $allow_field = true ) {
		if ( ! $allow_field ) {
			$this->add_notice(
				'removed_placeholder',
				/* translators: %s: placeholder in the source plugin, such as {your_name} or [your-name]. */
				sprintf( __( 'Field placeholders cannot be used in the auto-reply subject, so "%s" was removed.', 'formii' ), $original )
			);
			return '';
		}
		if ( isset( $this->name_map[ $source_name ] ) ) {
			return '{' . $this->name_map[ $source_name ] . '}';
		}
		$this->add_removed_placeholder_notice( $original );
		return '';
	}

	/**
	 * 「差し込みを取り除いた」知らせを積む。
	 *
	 * @param string $original 元の差し込みの書き方.
	 */
	protected function add_removed_placeholder_notice( $original ) {
		$this->add_notice(
			'removed_placeholder',
			/* translators: %s: placeholder in the source plugin, such as {your_name} or [your-name]. */
			sprintf( __( 'The placeholder "%s" was removed because the field was not imported or is not supported.', 'formii' ), $original )
		);
	}

	/**
	 * 「連番を問い合わせ番号に置き換えた」知らせを積む。
	 *
	 * @param string $original 元の差し込みの書き方.
	 */
	protected function add_serial_number_notice( $original ) {
		$this->add_notice(
			'changed_placeholder',
			/* translators: %s: placeholder in the source plugin, such as {tracking_number}. */
			sprintf( __( 'The placeholder "%s" was replaced with the Formii inquiry ID, which is numbered differently.', 'formii' ), $original )
		);
	}

	/**
	 * 差し込みを取り除いたあとに残る跡（中身が空になった引用符や括弧、宛名の敬称、重なった空白）を片付ける。
	 *
	 * 各取り込み処理は、取り除いた差し込みの位置に REMOVED_MARK を置いてからこの処理に渡す。
	 * 印のまわりだけを片付けるため、元の文にあった括弧や空白はそのまま残る。
	 *
	 * @param string $text 差し込みを変換した件名や本文（取り除いた位置に REMOVED_MARK がある）.
	 * @return string
	 */
	protected function clean_removed_placeholder_residue( $text ) {
		$text = (string) $text;
		$mark = self::REMOVED_MARK;
		if ( false === strpos( $text, $mark ) ) {
			return $text;
		}
		$plain = str_replace( $mark, '', $text );
		$space = '[ \t\x{3000}]';

		// 中身が印と空白だけになった引用符・括弧の組を印に置き換える（入れ子の組も外側まで片付ける）。
		$pairs = array( '""', "''", '「」', '『』', '()', '（）', '[]', '【】', '“”', '‘’', '〈〉', '《》' );
		do {
			$before = $text;
			foreach ( $pairs as $pair ) {
				$open_char = mb_substr( $pair, 0, 1 );
				$pattern   = '/' . preg_quote( $open_char, '/' ) . $space . '*(?:' . $mark . $space . '*)+' . preg_quote( mb_substr( $pair, 1, 1 ), '/' ) . '/u';
				if ( mb_substr( $pair, 1, 1 ) !== $open_char ) {
					$text = (string) preg_replace( $pattern, $mark, $text );
					continue;
				}
				// 開きと閉じが同じ字の引用符は、その行で開きに当たる位置（前に同じ字が偶数個）から始まる組だけを外す。
				// 「"{a}" 印 "{b}"」の、a の閉じと b の開きを1組と取り違えないため。
				$text = (string) preg_replace_callback(
					$pattern,
					function ( $matches ) use ( $text, $open_char, $mark ) {
						$offset     = $matches[0][1];
						$line_start = strrpos( substr( $text, 0, $offset ), "\n" );
						$line_head  = substr( $text, false === $line_start ? 0 : $line_start + 1, $offset - ( false === $line_start ? 0 : $line_start + 1 ) );
						return 0 === substr_count( $line_head, $open_char ) % 2 ? $mark : $matches[0][0];
					},
					$text,
					-1,
					$count,
					PREG_OFFSET_CAPTURE
				);
			}
		} while ( $before !== $text );

		// 取り除いた宛名のすぐあとの敬称（「{お名前}様」の「様」など）も外す。
		// 「様式」「さまざま」のような語の頭は外さないよう、漢字の敬称のあとに漢字、ひらがなの敬称のあとにひらがなが続くときは残す。
		$text = (string) preg_replace( '/' . $mark . $space . '*(?:(?:様|殿|御中)(?!\p{Han})|(?:さま|さん)(?!\p{Hiragana}))/u', $mark, $text );

		// 印のまわりの空白をまとめる。行の頭では元の字下げを残し、行の終わりでは空白ごと外す。
		// 印と空白だけの行は、改行ごと外す（取り除いた差し込みだけの行が空行として残らないように）。
		$lines = preg_split( '/(\R)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( $lines as $index => $line ) {
			if ( false === strpos( $line, $mark ) ) {
				continue;
			}
			if ( preg_match( '/^' . $space . '*(?:' . $mark . $space . '*)+$/u', $line ) ) {
				$lines[ $index ] = '';
				if ( isset( $lines[ $index + 1 ] ) ) {
					$lines[ $index + 1 ] = '';
				} elseif ( $index > 0 ) {
					$lines[ $index - 1 ] = '';
				}
				continue;
			}
			$lines[ $index ] = (string) preg_replace_callback(
				'/(' . $space . '*)' . $mark . '(?:' . $space . '*' . $mark . ')*(' . $space . '*)/u',
				function ( $matches ) use ( $line ) {
					$start = $matches[0][1];
					$end   = $start + strlen( $matches[0][0] );
					$left  = $matches[1][0];
					$right = $matches[2][0];
					if ( strlen( $line ) === $end ) {
						return '';
					}
					if ( 0 === $start ) {
						return $left;
					}
					if ( '' !== $left && '' !== $right ) {
						return mb_substr( $left, 0, 1 );
					}
					if ( '' === $left && '' === $right ) {
						return '';
					}
					// 片側だけに空白があるときは、英数字の語どうしがつながる場合に限って1つ残す。
					// ctype_alnum() は地域設定によって UTF-8 の途中のバイトを英数字と判定するため、ASCII に限って調べる。
					$prev = substr( $line, $start - 1, 1 );
					$next = substr( $line, $end, 1 );
					return ( preg_match( '/^[A-Za-z0-9]$/', $prev ) && preg_match( '/^[A-Za-z0-9]$/', $next ) ) ? ' ' : '';
				},
				$line,
				-1,
				$count,
				PREG_OFFSET_CAPTURE
			);
		}
		$text = implode( '', $lines );

		if ( $text !== $plain ) {
			$this->add_notice(
				'removed_placeholder',
				__( 'Empty quotation marks and brackets, honorifics and extra spaces left after removing placeholders were also removed.', 'formii' )
			);
		}
		return $text;
	}

	/**
	 * 自動返信の本文が「宛名の差し込みと敬称」だけの行で始まるなら、その行を外す（知らせる）。
	 *
	 * Formii は自動返信の本文の前に「（送信者の名前） 様」のあいさつを自動で入れる。送信者の名前には、
	 * 最初に値が入ったテキスト項目の値を使う（Formii_Form_Handler）。元の宛名の行がその項目の差し込み1つだけなら、
	 * 残すと名前が2回並ぶため外す。別の項目を指す行や、差し込みが2つ以上ある行（会社名と氏名など）は、
	 * 外すと宛名が変わるため残す。
	 *
	 * 項目を足し終えてから呼ぶこと（取り込んだ項目と突き合わせるため）。
	 *
	 * @param string $body              元の自動返信の本文（差し込みは元のプラグインの書き方）.
	 * @param string $placeholder_regex 元のプラグインの差し込み1つに当たる正規表現（区切り文字なし）。項目名を1つ目の組で取り出すこと.
	 * @return string
	 */
	protected function strip_leading_greeting_line( $body, $placeholder_regex ) {
		$body    = (string) $body;
		$space   = '[ \t\x{3000}]';
		$pattern = '/\A(?:' . $space . '*\R)*(' . $space . '*' . $placeholder_regex . $space . '*(?:様|さま|さん|殿|御中)' . $space . '*)(?:\R(?:' . $space . '*\R)*|\z)/u';
		if ( ! preg_match( $pattern, $body, $matches ) || ! isset( $this->name_map[ $matches[2] ] ) ) {
			return $body;
		}

		$sender_field = null;
		foreach ( $this->fields as $field ) {
			if ( 'text' === $field['type'] ) {
				$sender_field = $field;
				break;
			}
		}
		if ( null === $sender_field || $sender_field['id'] !== $this->name_map[ $matches[2] ] ) {
			return $body;
		}

		$this->add_notice(
			'auto_reply_body',
			sprintf(
				/* translators: 1: the removed greeting line, such as "{your_name} 様", 2: field label. */
				__( 'The greeting line "%1$s" at the start of the auto-reply body was removed because Formii adds a greeting with the value of the field "%2$s".', 'formii' ),
				$this->trim_spaces( $matches[1] ),
				$sender_field['label']
			)
		);
		return (string) substr( $body, strlen( $matches[0] ) );
	}

	/**
	 * カンマ区切りの宛先からメールアドレスだけを残す。差し込みが残るものや形式の合わないものは知らせる。
	 *
	 * @param string $value     宛先（カンマ区切り）.
	 * @param array  $drop_list 黙って捨てる要素（Formii の既定で補われるもの）.
	 * @return string カンマ区切りのアドレス.
	 */
	protected function convert_addresses( $value, array $drop_list = array() ) {
		$kept = array();
		foreach ( preg_split( '/[,\r\n]+/', (string) $value ) as $item ) {
			$item = $this->trim_spaces( $item );
			if ( '' === $item || in_array( $item, $drop_list, true ) ) {
				continue;
			}
			// 「名前 <アドレス>」の形はアドレスだけを取り出す。
			if ( preg_match( '/<([^<>]+)>\s*$/', $item, $matches ) ) {
				$item = trim( $matches[1] );
			}
			if ( is_email( $item ) ) {
				$kept[] = $item;
				continue;
			}
			$this->add_notice(
				'skipped_address',
				/* translators: %s: email address or placeholder in the source plugin. */
				sprintf( __( 'The email address "%s" was not imported because it is not valid or contains a placeholder.', 'formii' ), $item )
			);
		}
		return implode( ', ', array_unique( $kept ) );
	}

	/**
	 * 「管理者宛ての本文は移せない」知らせを積む。
	 */
	protected function add_admin_body_notice() {
		$this->add_notice( 'skipped_mail_setting', __( 'The admin email body was not imported. Formii lists all submitted fields in a fixed format.', 'formii' ) );
	}

	/**
	 * 「管理者宛ての差出人・Reply-To・Return-Path は移せない」知らせを積む。
	 */
	protected function add_admin_sender_notice() {
		$this->add_notice( 'skipped_mail_setting', __( 'The admin email sender, Reply-To and Return-Path were not imported. Formii sets Reply-To to the email address of the person who submitted the form.', 'formii' ) );
	}

	/**
	 * 「自動返信の本文のあとに送信内容の一覧が入る」知らせを積む。
	 */
	protected function add_auto_reply_list_notice() {
		$this->add_notice( 'auto_reply_body', __( 'Formii adds a list of the submitted fields after the auto-reply body. If the original body also lists the fields, remove them to avoid showing them twice.', 'formii' ) );
	}

	/**
	 * 「表示用のタグは移せない」知らせを積む。
	 *
	 * @param string $tag 元のタグやショートコードの種類.
	 */
	protected function add_display_tag_notice( $tag ) {
		$this->add_notice(
			'skipped_field',
			/* translators: %s: tag or shortcode type in the source plugin. */
			sprintf( __( 'The display tag "%s" was not imported because Formii has no matching feature.', 'formii' ), $tag )
		);
	}

	/**
	 * 「レイアウトは移せない」知らせを積む。
	 */
	protected function add_layout_notice() {
		$this->add_notice( 'skipped_layout', __( 'The layout (tables, headings, descriptions, CSS classes and styles) was not imported. Formii shows the fields one per row in their original order.', 'formii' ) );
	}

	/**
	 * 「完了画面の設定は移せない」知らせを積む。
	 */
	protected function add_completion_notice() {
		$this->add_notice( 'skipped_completion', __( 'The completion message and redirect settings were not imported.', 'formii' ) );
	}

	/**
	 * フォームの本文に独自のレイアウトがあるか。
	 *
	 * @param string $content フォームの本文.
	 * @return bool
	 */
	protected function has_custom_layout( $content ) {
		// ショートコードやフォームタグの属性（MW のボタンの class など）は HTML のレイアウトではないため、先に除く。
		$html = (string) preg_replace( '/\[[^\[\]]*\]/', '', (string) $content );
		return (bool) preg_match( '/<(?:table|h[1-6]|dl|ul|ol|fieldset)\b|<[^>]*\b(?:class|style)\s*=/i', $html );
	}
}
