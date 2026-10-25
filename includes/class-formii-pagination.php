<?php
/**
 * Paginationクラス
 *
 * ページネーション機能を提供します。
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
 * Paginationクラス
 *
 * @since 1.0.0
 */
class Formii_Pagination {

	/**
	 * 現在のページ番号
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    int
	 */
	private $current_page;

	/**
	 * 1ページあたりの件数
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    int
	 */
	private $per_page;

	/**
	 * 総件数
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    int
	 */
	private $total_items;

	/**
	 * 総ページ数
	 *
	 * @since  1.0.0
	 * @access private
	 * @var    int
	 */
	private $total_pages;

	/**
	 * コンストラクタ
	 *
	 * @since 1.0.0
	 * @param int $total_items  総件数.
	 * @param int $current_page 現在のページ番号（デフォルト: 1）.
	 * @param int $per_page     1ページあたりの件数（デフォルト: 20）.
	 */
	public function __construct( $total_items, $current_page = 1, $per_page = 20 ) {
		$this->total_items  = absint( $total_items );
		$this->current_page = max( 1, absint( $current_page ) );
		$this->per_page     = max( 1, absint( $per_page ) );
		$this->total_pages  = (int) ceil( $this->total_items / $this->per_page );

		// 現在のページが総ページ数を超えている場合は調整
		if ( $this->current_page > $this->total_pages && $this->total_pages > 0 ) {
			$this->current_page = $this->total_pages;
		}
	}

	/**
	 * OFFSETを取得（SQL用）
	 *
	 * @since  1.0.0
	 * @return int OFFSET値
	 */
	public function get_offset() {
		return ( $this->current_page - 1 ) * $this->per_page;
	}

	/**
	 * LIMITを取得（SQL用）
	 *
	 * @since  1.0.0
	 * @return int LIMIT値
	 */
	public function get_limit() {
		return $this->per_page;
	}

	/**
	 * 現在のページ番号を取得
	 *
	 * @since  1.0.0
	 * @return int 現在のページ番号
	 */
	public function get_current_page() {
		return $this->current_page;
	}

	/**
	 * 1ページあたりの件数を取得
	 *
	 * @since  1.0.0
	 * @return int 1ページあたりの件数
	 */
	public function get_per_page() {
		return $this->per_page;
	}

	/**
	 * 総件数を取得
	 *
	 * @since  1.0.0
	 * @return int 総件数
	 */
	public function get_total_items() {
		return $this->total_items;
	}

	/**
	 * 総ページ数を取得
	 *
	 * @since  1.0.0
	 * @return int 総ページ数
	 */
	public function get_total_pages() {
		return $this->total_pages;
	}

	/**
	 * 前のページ番号を取得
	 *
	 * @since  1.0.0
	 * @return int|null 前のページ番号（存在しない場合はnull）
	 */
	public function get_prev_page() {
		return $this->has_prev_page() ? $this->current_page - 1 : null;
	}

	/**
	 * 次のページ番号を取得
	 *
	 * @since  1.0.0
	 * @return int|null 次のページ番号（存在しない場合はnull）
	 */
	public function get_next_page() {
		return $this->has_next_page() ? $this->current_page + 1 : null;
	}

	/**
	 * 前のページが存在するかチェック
	 *
	 * @since  1.0.0
	 * @return bool 存在する場合true
	 */
	public function has_prev_page() {
		return $this->current_page > 1;
	}

	/**
	 * 次のページが存在するかチェック
	 *
	 * @since  1.0.0
	 * @return bool 存在する場合true
	 */
	public function has_next_page() {
		return $this->current_page < $this->total_pages;
	}

	/**
	 * 開始番号を取得（「1-20件を表示」の「1」）
	 *
	 * @since  1.0.0
	 * @return int 開始番号
	 */
	public function get_start_number() {
		if ( $this->total_items === 0 ) {
			return 0;
		}

		return ( $this->current_page - 1 ) * $this->per_page + 1;
	}

	/**
	 * 終了番号を取得（「1-20件を表示」の「20」）
	 *
	 * @since  1.0.0
	 * @return int 終了番号
	 */
	public function get_end_number() {
		$end = $this->current_page * $this->per_page;
		return min( $end, $this->total_items );
	}

	/**
	 * ページネーション情報を配列で取得
	 *
	 * @since  1.0.0
	 * @return array ページネーション情報
	 */
	public function to_array() {
		return array(
			'current_page' => $this->current_page,
			'per_page'     => $this->per_page,
			'total_items'  => $this->total_items,
			'total_pages'  => $this->total_pages,
			'prev_page'    => $this->get_prev_page(),
			'next_page'    => $this->get_next_page(),
			'has_prev'     => $this->has_prev_page(),
			'has_next'     => $this->has_next_page(),
			'start_number' => $this->get_start_number(),
			'end_number'   => $this->get_end_number(),
		);
	}

	/**
	 * ページ番号の範囲を取得（ページネーション表示用）
	 *
	 * @since  1.0.0
	 * @param  int $max_links 表示する最大リンク数（デフォルト: 7）.
	 * @return array ページ番号の配列
	 */
	public function get_page_range( $max_links = 7 ) {
		if ( $this->total_pages <= $max_links ) {
			return range( 1, $this->total_pages );
		}

		$half_links = floor( $max_links / 2 );
		$start      = max( 1, $this->current_page - $half_links );
		$end        = min( $this->total_pages, $this->current_page + $half_links );

		// 範囲を調整
		if ( $end - $start < $max_links - 1 ) {
			if ( $start === 1 ) {
				$end = min( $this->total_pages, $start + $max_links - 1 );
			} else {
				$start = max( 1, $end - $max_links + 1 );
			}
		}

		return range( $start, $end );
	}

	/**
	 * REST API用のレスポンスヘッダーを生成
	 *
	 * @since  1.0.0
	 * @return array ヘッダー配列
	 */
	public function get_rest_headers() {
		return array(
			'X-WP-Total'      => $this->total_items,
			'X-WP-TotalPages' => $this->total_pages,
		);
	}
}
