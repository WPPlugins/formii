/**
 * Paginationコンポーネント
 *
 * 問い合わせ一覧などのページネーション機能を提供します。
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since   1.0.0
 */

import { __ } from '@wordpress/i18n';

/**
 * Paginationコンポーネント
 *
 * @param {Object}   props              コンポーネントのプロパティ
 * @param {number}   props.currentPage  現在のページ番号
 * @param {number}   props.totalPages   総ページ数
 * @param {number}   props.totalItems   総件数
 * @param {number}   props.perPage      1ページあたりの件数
 * @param {Function} props.onPageChange ページ変更時のコールバック関数
 * @return {Element|null} ページネーションコンポーネント
 */
const Pagination = ( {
	currentPage,
	totalPages,
	totalItems,
	perPage,
	onPageChange,
} ) => {
	// 総ページ数が1以下の場合は表示しない
	if ( totalPages <= 1 ) {
		return null;
	}

	/**
	 * ページ番号の配列を生成
	 *
	 * @param {number} maxLinks 表示する最大リンク数
	 * @return {Array} ページ番号の配列
	 */
	const getPageRange = ( maxLinks = 7 ) => {
		if ( totalPages <= maxLinks ) {
			return Array.from( { length: totalPages }, ( _, i ) => i + 1 );
		}

		const halfLinks = Math.floor( maxLinks / 2 );
		let start = Math.max( 1, currentPage - halfLinks );
		let end = Math.min( totalPages, currentPage + halfLinks );

		// 範囲を調整
		if ( end - start < maxLinks - 1 ) {
			if ( start === 1 ) {
				end = Math.min( totalPages, start + maxLinks - 1 );
			} else {
				start = Math.max( 1, end - maxLinks + 1 );
			}
		}

		return Array.from( { length: end - start + 1 }, ( _, i ) => start + i );
	};

	/**
	 * 開始番号を取得
	 *
	 * @return {number} 開始番号
	 */
	const getStartNumber = () => {
		if ( totalItems === 0 ) {
			return 0;
		}
		return ( currentPage - 1 ) * perPage + 1;
	};

	/**
	 * 終了番号を取得
	 *
	 * @return {number} 終了番号
	 */
	const getEndNumber = () => {
		const end = currentPage * perPage;
		return Math.min( end, totalItems );
	};

	const pageRange = getPageRange();
	const hasPrev = currentPage > 1;
	const hasNext = currentPage < totalPages;

	return (
		<div
			className="formii-pagination"
			role="navigation"
			aria-label={ __( 'Pagination', 'formii' ) }
		>
			<div className="formii-pagination__info">
				{ __( 'Showing', 'formii' ) }
				<strong>{ getStartNumber() }</strong>
				{ __( 'to', 'formii' ) }
				<strong>{ getEndNumber() }</strong>
				{ __( 'of', 'formii' ) }
				<strong>{ totalItems }</strong>
				{ __( 'items', 'formii' ) }
			</div>

			<div className="formii-pagination__controls">
				{ /* 最初へ */ }
				<button
					type="button"
					className="formii-pagination__button formii-pagination__button--first"
					onClick={ () => onPageChange( 1 ) }
					disabled={ ! hasPrev }
					aria-label={ __( 'First page', 'formii' ) }
				>
					&laquo;
				</button>

				{ /* 前へ */ }
				<button
					type="button"
					className="formii-pagination__button formii-pagination__button--prev"
					onClick={ () => onPageChange( currentPage - 1 ) }
					disabled={ ! hasPrev }
					aria-label={ __( 'Previous page', 'formii' ) }
				>
					&lsaquo;
				</button>

				{ /* ページ番号 */ }
				<div className="formii-pagination__pages">
					{ pageRange[ 0 ] > 1 && (
						<>
							<button
								type="button"
								className="formii-pagination__button formii-pagination__button--page"
								onClick={ () => onPageChange( 1 ) }
							>
								1
							</button>
							{ pageRange[ 0 ] > 2 && (
								<span className="formii-pagination__ellipsis">
									&hellip;
								</span>
							) }
						</>
					) }

					{ pageRange.map( ( page ) => (
						<button
							key={ page }
							type="button"
							className={ `formii-pagination__button formii-pagination__button--page ${
								page === currentPage
									? 'formii-pagination__button--current'
									: ''
							}` }
							onClick={ () => onPageChange( page ) }
							disabled={ page === currentPage }
							aria-current={
								page === currentPage ? 'page' : undefined
							}
						>
							{ page }
						</button>
					) ) }

					{ pageRange[ pageRange.length - 1 ] < totalPages && (
						<>
							{ pageRange[ pageRange.length - 1 ] <
								totalPages - 1 && (
								<span className="formii-pagination__ellipsis">
									&hellip;
								</span>
							) }
							<button
								type="button"
								className="formii-pagination__button formii-pagination__button--page"
								onClick={ () => onPageChange( totalPages ) }
							>
								{ totalPages }
							</button>
						</>
					) }
				</div>

				{ /* 次へ */ }
				<button
					type="button"
					className="formii-pagination__button formii-pagination__button--next"
					onClick={ () => onPageChange( currentPage + 1 ) }
					disabled={ ! hasNext }
					aria-label={ __( 'Next page', 'formii' ) }
				>
					&rsaquo;
				</button>

				{ /* 最後へ */ }
				<button
					type="button"
					className="formii-pagination__button formii-pagination__button--last"
					onClick={ () => onPageChange( totalPages ) }
					disabled={ ! hasNext }
					aria-label={ __( 'Last page', 'formii' ) }
				>
					&raquo;
				</button>
			</div>
		</div>
	);
};

export default Pagination;
