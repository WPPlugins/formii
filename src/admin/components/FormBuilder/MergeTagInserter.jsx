/**
 * 差し込みタグの挿入ボタン
 *
 * メールの件名・本文の入力欄の下に「＋お名前」などのボタンを並べ、
 * 押すとカーソル位置にタグ（{お名前} など）を入れる。
 * ボタンは差し込み先の種類（送信者・フォーム・フィールド）ごとに1行にまとめ、
 * 折り返した2行目以降も、その行の最初のボタンの左端にそろえる。
 * どの差し込みにも当たらないタグが入っていれば、その下に警告を出す。
 *
 * @package
 * @license https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.12.0
 */

import { __, sprintf } from '@wordpress/i18n';
import { findUnknownTags } from '../../utils/mergeTags';

/**
 * 差し込みタグの挿入ボタン
 *
 * @param {Object}                  props             - コンポーネントプロパティ
 * @param {Object}                  props.inputRef    - 挿入先の入力欄の ref
 * @param {string}                  props.value       - 入力欄の今の値
 * @param {(value: string) => void} props.onChange    - 挿入後の値を受け取る関数
 * @param {Array}                   props.groups      - 差し込みのまとまり（{key, label, items: [{key, token, label}]}）
 * @param {string[]}                props.knownTokens - 置換されるタグの一覧（警告の判定に使う）
 * @param {string}                  props.id          - 警告文の id（入力欄の aria-describedby に使う）
 * @return {Element} 挿入ボタンの並び
 */
const MergeTagInserter = ( {
	inputRef,
	value,
	onChange,
	groups,
	knownTokens,
	id,
} ) => {
	const current = String( value ?? '' );
	const unknown = findUnknownTags( current, knownTokens );
	const visibleGroups = ( groups ?? [] ).filter(
		( group ) => group.items.length > 0
	);

	/**
	 * カーソル位置（選択範囲があれば置き換え）にタグを入れる。
	 *
	 * @param {string} token 入れるタグ
	 */
	const insert = ( token ) => {
		const el = inputRef?.current;
		const start =
			el && typeof el.selectionStart === 'number'
				? el.selectionStart
				: current.length;
		const end =
			el && typeof el.selectionEnd === 'number' ? el.selectionEnd : start;
		onChange( current.slice( 0, start ) + token + current.slice( end ) );
		if ( el ) {
			const caret = start + token.length;
			// 値が反映されてから、入力欄にフォーカスとカーソルを戻す。
			window.requestAnimationFrame( () => {
				el.focus();
				el.setSelectionRange?.( caret, caret );
			} );
		}
	};

	return (
		<>
			<div
				className="formii-merge-tags"
				role="group"
				aria-label={ __( 'Insert a merge tag', 'formii' ) }
			>
				<span className="formii-merge-tags__label" aria-hidden="true">
					{ __( 'Insert:', 'formii' ) }
				</span>
				<div className="formii-merge-tags__groups">
					{ visibleGroups.map( ( group ) => (
						<div
							key={ group.key }
							className="formii-merge-tags__group"
							role="group"
							aria-label={ group.label }
						>
							<span
								className="formii-merge-tags__group-label"
								aria-hidden="true"
							>
								{ group.label }
							</span>
							<div className="formii-merge-tags__buttons">
								{ group.items.map( ( item ) => (
									<button
										key={ item.key }
										type="button"
										className="formii-merge-tags__button"
										title={ item.token }
										aria-label={ sprintf(
											/* translators: 1: 項目名, 2: 差し込みタグ（例 {お名前}） */
											__(
												'Insert %1$s (%2$s)',
												'formii'
											),
											item.label,
											item.token
										) }
										onClick={ () => insert( item.token ) }
									>
										<span
											className="formii-merge-tags__plus"
											aria-hidden="true"
										>
											+
										</span>
										{ item.label }
									</button>
								) ) }
							</div>
						</div>
					) ) }
				</div>
			</div>
			{ unknown.length > 0 && (
				<p
					id={ id }
					className="formii-form-help formii-form-help--warning"
					role="status"
				>
					{ sprintf(
						/* translators: %s: 置換されないタグ（カンマ区切り） */
						__(
							'These tags do not match any field and will not be replaced: %s',
							'formii'
						),
						unknown.join( ', ' )
					) }
				</p>
			) }
		</>
	);
};

export default MergeTagInserter;
