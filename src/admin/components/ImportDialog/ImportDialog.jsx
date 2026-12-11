/**
 * ImportDialog — 他のプラグイン（MW WP Form・Contact Form 7）のフォームを取り込むダイアログ
 *
 * 選択 → 確認 → 結果 の3段階。REST の import/sources・import/preview・import を使う。
 * REST は1回に1つの取り込み元しか受け付けないため、複数の取り込み元から選んだときは
 * 取り込み元ごとに順にリクエストして結果をまとめる。
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.10.0
 */

import { useState, useEffect, useRef, useCallback } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { FormiiDialog, FormiiButton, FormiiEmptyState } from '../ui';
import { getFieldTypeInfo } from '../../data/fieldTypes';
import { fetchWithUserLocale } from '../../utils/userLocale';

/**
 * Formii のフォーム編集画面の URL を返す。
 *
 * @param {number} formId フォームID
 * @return {string} URL
 */
const editUrlOf = ( formId ) =>
	`${ window.formiiAdmin.adminUrl }admin.php?page=formii-form-builder&action=edit&form_id=${ formId }`;

/**
 * REST の失敗レスポンスから表示する文言を取り出す。
 *
 * @param {Response} res      fetch のレスポンス
 * @param {string}   fallback 本文に message がないときの文言
 * @return {Promise<string>} 文言
 */
const errorMessageOf = async ( res, fallback ) => {
	try {
		const body = await res.json();
		return body?.message || fallback;
	} catch {
		return fallback;
	}
};

/**
 * 取り込み元の REST に POST する。
 *
 * @param {string}   path    restUrl からの相対パス
 * @param {string}   plugin  取り込み元のスラッグ
 * @param {number[]} postIds 取り込み元の投稿ID
 * @return {Promise<Response>} レスポンス
 */
const postImport = ( path, plugin, postIds ) =>
	fetchWithUserLocale( `${ window.formiiAdmin.restUrl }${ path }`, {
		method: 'POST',
		headers: {
			'Content-Type': 'application/json',
			'X-WP-Nonce': window.formiiAdmin.nonce,
		},
		body: JSON.stringify( { plugin, post_ids: postIds } ),
	} );

// REST の post_ids は1回に100件まで（class-formii-rest-api.php の maxItems）。
const IDS_PER_REQUEST = 100;

/**
 * 投稿IDを、1回のリクエストで送れる件数ずつに分ける。
 *
 * @param {number[]} ids 投稿ID
 * @return {number[][]} 分けた投稿ID
 */
const chunkIds = ( ids ) => {
	const chunks = [];
	for ( let i = 0; i < ids.length; i += IDS_PER_REQUEST ) {
		chunks.push( ids.slice( i, i + IDS_PER_REQUEST ) );
	}
	return chunks;
};

/**
 * 取り込み元から出た注意書きの一覧。
 *
 * @param {Object}   props         プロパティ
 * @param {Object[]} props.notices { code, message } の配列
 * @return {Element|null} 一覧
 */
const NoticeList = ( { notices } ) => {
	if ( ! Array.isArray( notices ) || notices.length === 0 ) {
		return null;
	}
	return (
		<div className="formii-import__notices">
			<h4 className="formii-import__subheading">
				{ __( 'Not transferred and things to check', 'formii' ) }
			</h4>
			<ul>
				{ notices.map( ( notice, index ) => (
					<li key={ `${ notice.code }-${ index }` }>
						{ notice.message }
					</li>
				) ) }
			</ul>
		</div>
	);
};

/**
 * 確認画面の1フォーム分（項目・メール設定の要約・注意書き）。
 *
 * @param {Object} props      プロパティ
 * @param {Object} props.item preview の1件（sourceLabel を足したもの）
 * @return {Element} 要約
 */
const PreviewItem = ( { item } ) => {
	const fields = Array.isArray( item.form_config?.fields )
		? item.form_config.fields
		: [];
	const settings = item.form_config?.settings ?? {};
	const autoReply = item.form_config?.emailNotification?.autoReply ?? {};
	const sender = [ autoReply.fromName, autoReply.fromEmail ]
		.filter( Boolean )
		.join( ' ' );

	const mailRows = [
		[
			__( 'Admin notification recipient', 'formii' ),
			settings.adminEmail ||
				__( 'Site administrator email (default)', 'formii' ),
		],
		settings.adminCc ? [ __( 'CC', 'formii' ), settings.adminCc ] : null,
		settings.adminBcc ? [ __( 'BCC', 'formii' ), settings.adminBcc ] : null,
		[
			__( 'Admin notification subject', 'formii' ),
			settings.adminSubject || __( 'Default subject', 'formii' ),
		],
		[
			__( 'Auto-reply', 'formii' ),
			settings.enableAutoReply
				? __( 'On', 'formii' )
				: __( 'Off', 'formii' ),
		],
		settings.enableAutoReply
			? [
					__( 'Auto-reply subject', 'formii' ),
					settings.autoReplySubject ||
						__( 'Default subject', 'formii' ),
				]
			: null,
		settings.enableAutoReply && sender
			? [ __( 'Auto-reply sender', 'formii' ), sender ]
			: null,
	].filter( Boolean );

	return (
		<section className="formii-import__item">
			<h3 className="formii-import__item-title">
				{ item.name }
				<span className="formii-import__item-source">
					{ sprintf(
						/* translators: 1: 取り込み元のプラグイン名, 2: 取り込み元の投稿ID */
						__( '%1$s / ID %2$d', 'formii' ),
						item.sourceLabel,
						item.postId
					) }
				</span>
			</h3>
			<h4 className="formii-import__subheading">
				{ __( 'Fields', 'formii' ) }
			</h4>
			{ fields.length === 0 ? (
				<p className="formii-import__muted">
					{ __( 'No fields will be imported.', 'formii' ) }
				</p>
			) : (
				<ul className="formii-import__fields">
					{ fields.map( ( field ) => (
						<li key={ field.id }>
							<span className="formii-import__field-label">
								{ field.label || __( '(No label)', 'formii' ) }
							</span>
							<span className="formii-import__field-type">
								{ getFieldTypeInfo( field.type ).label }
							</span>
							{ field.required && (
								<span className="formii-import__field-required">
									{ __( 'Required', 'formii' ) }
								</span>
							) }
						</li>
					) ) }
				</ul>
			) }
			<h4 className="formii-import__subheading">
				{ __( 'Email settings', 'formii' ) }
			</h4>
			<dl className="formii-import__mail">
				{ mailRows.map( ( [ term, value ] ) => (
					<div key={ term } className="formii-import__mail-row">
						<dt>{ term }</dt>
						<dd>{ value }</dd>
					</div>
				) ) }
			</dl>
			<NoticeList notices={ item.notices } />
		</section>
	);
};

/**
 * 取り込みダイアログ
 *
 * @param {Object}     props              プロパティ
 * @param {boolean}    props.open         開いているか
 * @param {() => void} props.onClose      閉じるときに呼ぶ
 * @param {() => void} [props.onImported] フォームを1件以上作ったときに呼ぶ（一覧の再取得用）
 * @return {Element|null} ダイアログ
 */
export default function ImportDialog( { open, onClose, onImported } ) {
	const [ step, setStep ] = useState( 'select' );
	const [ sources, setSources ] = useState( [] );
	const [ loading, setLoading ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ selected, setSelected ] = useState( {} );
	const [ previewItems, setPreviewItems ] = useState( [] );
	const [ resultItems, setResultItems ] = useState( [] );
	// 閉じたあとに届いた応答で state を書き換えないよう、開くたびに番号を進める。
	const sessionRef = useRef( 0 );
	const busyRef = useRef( false );

	const loadSources = useCallback( async ( session ) => {
		setLoading( true );
		try {
			const res = await fetchWithUserLocale(
				`${ window.formiiAdmin.restUrl }import/sources`,
				{ headers: { 'X-WP-Nonce': window.formiiAdmin.nonce } }
			);
			if ( ! res.ok ) {
				throw new Error(
					await errorMessageOf(
						res,
						__( 'Failed to load forms to import.', 'formii' )
					)
				);
			}
			const body = await res.json();
			if ( session === sessionRef.current ) {
				setSources(
					Array.isArray( body?.sources ) ? body.sources : []
				);
			}
		} catch ( err ) {
			if ( session === sessionRef.current ) {
				setError( err.message );
			}
		} finally {
			if ( session === sessionRef.current ) {
				setLoading( false );
			}
		}
	}, [] );

	useEffect( () => {
		if ( ! open ) {
			sessionRef.current += 1;
			busyRef.current = false;
			return;
		}
		sessionRef.current += 1;
		setStep( 'select' );
		setSources( [] );
		setError( '' );
		setSelected( {} );
		setPreviewItems( [] );
		setResultItems( [] );
		setBusy( false );
		loadSources( sessionRef.current );
	}, [ open, loadSources ] );

	const labelOf = ( plugin ) =>
		sources.find( ( source ) => source.plugin === plugin )?.label ?? plugin;

	const selectedEntries = Object.entries( selected ).filter(
		( [ , ids ] ) => ids.length > 0
	);
	const selectedCount = selectedEntries.reduce(
		( sum, [ , ids ] ) => sum + ids.length,
		0
	);

	const toggle = ( plugin, postId ) => {
		setSelected( ( prev ) => {
			const ids = prev[ plugin ] ?? [];
			return {
				...prev,
				[ plugin ]: ids.includes( postId )
					? ids.filter( ( id ) => id !== postId )
					: [ ...ids, postId ],
			};
		} );
	};

	const handlePreview = async () => {
		if ( busyRef.current || selectedCount === 0 ) {
			return;
		}
		const session = sessionRef.current;
		busyRef.current = true;
		setBusy( true );
		setError( '' );
		try {
			const items = [];
			for ( const [ plugin, ids ] of selectedEntries ) {
				for ( const chunk of chunkIds( ids ) ) {
					const res = await postImport(
						'import/preview',
						plugin,
						chunk
					);
					if ( ! res.ok ) {
						throw new Error(
							await errorMessageOf(
								res,
								__(
									'Failed to check the selected forms.',
									'formii'
								)
							)
						);
					}
					const body = await res.json();
					( body?.items ?? [] ).forEach( ( item ) =>
						items.push( {
							...item,
							plugin,
							sourceLabel: labelOf( plugin ),
						} )
					);
				}
			}
			if ( session === sessionRef.current ) {
				setPreviewItems( items );
				setStep( 'preview' );
			}
		} catch ( err ) {
			if ( session === sessionRef.current ) {
				setError( err.message );
			}
		} finally {
			if ( session === sessionRef.current ) {
				busyRef.current = false;
				setBusy( false );
			}
		}
	};

	const handleImport = async () => {
		if ( busyRef.current ) {
			return;
		}
		const session = sessionRef.current;
		busyRef.current = true;
		setBusy( true );
		setError( '' );
		// 取り込むのは確認画面に出したフォーム。確認のあとに選択が変わっても対象を変えない。
		const targets = {};
		previewItems.forEach( ( item ) => {
			targets[ item.plugin ] = [
				...( targets[ item.plugin ] ?? [] ),
				item.postId,
			];
		} );
		const nameOf = ( plugin, postId ) =>
			previewItems.find(
				( item ) => item.plugin === plugin && item.postId === postId
			)?.name ?? String( postId );

		const items = [];
		// 応答を読めなかったときは、サーバー側でフォームができている可能性がある。
		let uncertain = false;
		for ( const [ plugin, ids ] of Object.entries( targets ) ) {
			for ( const chunk of chunkIds( ids ) ) {
				// 取り込み元・リクエストの単位で失敗しても、ほかの結果は捨てずに出す。
				const failAll = ( message ) =>
					chunk.forEach( ( postId ) =>
						items.push( {
							plugin,
							postId,
							name: nameOf( plugin, postId ),
							error: message,
						} )
					);
				let body;
				try {
					const res = await postImport( 'import', plugin, chunk );
					if ( ! res.ok ) {
						failAll(
							await errorMessageOf(
								res,
								__( 'Failed to import the form.', 'formii' )
							)
						);
						continue;
					}
					body = await res.json();
				} catch {
					uncertain = true;
					failAll(
						__(
							'The result could not be confirmed. Check the form list to see whether the form was created.',
							'formii'
						)
					);
					continue;
				}
				( body?.items ?? [] ).forEach( ( item ) =>
					items.push( { ...item, plugin } )
				);
			}
		}
		if ( session !== sessionRef.current ) {
			return;
		}
		busyRef.current = false;
		setBusy( false );
		setResultItems( items );
		setStep( 'result' );
		if ( uncertain || items.some( ( item ) => ! item.error ) ) {
			onImported?.();
		}
	};

	const totalForms = sources.reduce(
		( sum, source ) =>
			sum + ( Array.isArray( source.forms ) ? source.forms.length : 0 ),
		0
	);

	const renderSelect = () => {
		if ( loading ) {
			return (
				<p className="formii-import__muted" role="status">
					<i
						className="fa-solid fa-spinner fa-spin"
						aria-hidden="true"
					/>{ ' ' }
					{ __( 'Loading…', 'formii' ) }
				</p>
			);
		}
		if ( totalForms === 0 ) {
			if ( error ) {
				return null;
			}
			return (
				<FormiiEmptyState
					icon="fa-solid fa-file-import"
					title={ __( 'No forms to import were found', 'formii' ) }
					description={ __(
						'Forms created with MW WP Form or Contact Form 7 on this site will appear here.',
						'formii'
					) }
				/>
			);
		}
		return (
			<>
				<p className="formii-import__lead">
					{ __(
						'Select the forms to import. They are created as Formii drafts, and the original forms are not changed.',
						'formii'
					) }
				</p>
				{ sources
					.filter( ( source ) => source.forms?.length > 0 )
					.map( ( source ) => (
						<fieldset
							key={ source.plugin }
							className="formii-import__source"
						>
							<legend className="formii-import__source-title">
								{ source.label }
								<span
									className={ `formii-import__state formii-import__state--${
										source.active ? 'active' : 'inactive'
									}` }
								>
									{ source.active
										? __( 'Active', 'formii' )
										: __( 'Inactive', 'formii' ) }
								</span>
							</legend>
							<ul className="formii-import__forms">
								{ source.forms.map( ( form ) => {
									const inputId = `formii-import-${ source.plugin }-${ form.postId }`;
									return (
										<li
											key={ form.postId }
											className="formii-import__form"
										>
											<input
												type="checkbox"
												disabled={ busy }
												id={ inputId }
												checked={ (
													selected[ source.plugin ] ??
													[]
												).includes( form.postId ) }
												onChange={ () =>
													toggle(
														source.plugin,
														form.postId
													)
												}
											/>
											<label htmlFor={ inputId }>
												<span className="formii-import__form-title">
													{ form.title ||
														__(
															'(No title)',
															'formii'
														) }
												</span>
												<span className="formii-import__form-id">
													{ sprintf(
														/* translators: %d = 取り込み元の投稿ID */
														__( 'ID %d', 'formii' ),
														form.postId
													) }
												</span>
											</label>
											{ form.imported?.length > 0 && (
												<span className="formii-import__imported">
													{ __(
														'Imported:',
														'formii'
													) }{ ' ' }
													{ form.imported.map(
														( imported, index ) => (
															<span
																key={
																	imported.id
																}
															>
																{ index > 0 &&
																	', ' }
																<a
																	href={ editUrlOf(
																		imported.id
																	) }
																>
																	{
																		imported.name
																	}
																</a>
															</span>
														)
													) }
												</span>
											) }
										</li>
									);
								} ) }
							</ul>
						</fieldset>
					) ) }
			</>
		);
	};

	const renderPreview = () => (
		<>
			<p className="formii-import__lead">
				{ __(
					'Review what will be imported. Nothing is saved until you click Import.',
					'formii'
				) }
			</p>
			{ previewItems.map( ( item ) => (
				<PreviewItem
					key={ `${ item.plugin }-${ item.postId }` }
					item={ item }
				/>
			) ) }
		</>
	);

	const renderResult = () => {
		const succeeded = resultItems.filter( ( item ) => ! item.error );
		return (
			<>
				{ resultItems.map( ( item ) =>
					item.error ? (
						<section
							key={ `${ item.plugin }-${ item.postId }` }
							className="formii-import__item formii-import__item--error"
						>
							<h3 className="formii-import__item-title">
								{ item.name }
							</h3>
							<p className="formii-import__error" role="alert">
								<i
									className="fa-solid fa-circle-exclamation"
									aria-hidden="true"
								/>{ ' ' }
								{ item.error }
							</p>
						</section>
					) : (
						<section
							key={ `${ item.plugin }-${ item.postId }` }
							className="formii-import__item"
						>
							<h3 className="formii-import__item-title">
								<a href={ item.editUrl }>{ item.name }</a>
							</h3>
							<p className="formii-import__shortcode">
								{ __( 'Shortcode:', 'formii' ) }{ ' ' }
								<code>{ item.shortcode }</code>
							</p>
							<NoticeList notices={ item.notices } />
						</section>
					)
				) }
				{ succeeded.length > 0 && (
					<div className="formii-import__next">
						<h4 className="formii-import__subheading">
							{ __( 'Before you publish', 'formii' ) }
						</h4>
						<ol>
							<li>
								{ __(
									'Open each imported form in the form builder and check the fields and email settings.',
									'formii'
								) }
							</li>
							<li>
								{ __(
									'Enable the form in the form list. Imported forms are saved as drafts.',
									'formii'
								) }
							</li>
							<li>
								{ __(
									'On each page that shows the original form, replace the original shortcode with the Formii shortcode shown above, such as [formii_form id="N"].',
									'formii'
								) }
							</li>
						</ol>
					</div>
				) }
			</>
		);
	};

	let footer;
	if ( step === 'select' ) {
		footer = (
			<>
				<FormiiButton
					variant="secondary"
					onClick={ onClose }
					disabled={ busy }
				>
					{ __( 'Cancel', 'formii' ) }
				</FormiiButton>
				<FormiiButton
					variant="primary"
					icon={
						busy
							? 'fa-solid fa-spinner fa-spin'
							: 'fa-solid fa-arrow-right'
					}
					onClick={ handlePreview }
					disabled={ busy || selectedCount === 0 }
				>
					{ __( 'Review', 'formii' ) }
				</FormiiButton>
			</>
		);
	} else if ( step === 'preview' ) {
		footer = (
			<>
				<FormiiButton
					variant="secondary"
					onClick={ () => {
						setError( '' );
						setStep( 'select' );
					} }
					disabled={ busy }
				>
					{ __( 'Back', 'formii' ) }
				</FormiiButton>
				<FormiiButton
					variant="primary"
					icon={
						busy
							? 'fa-solid fa-spinner fa-spin'
							: 'fa-solid fa-file-import'
					}
					onClick={ handleImport }
					disabled={ busy || previewItems.length === 0 }
				>
					{ sprintf(
						/* translators: %d = 取り込むフォームの数 */
						_n(
							'Import %d form',
							'Import %d forms',
							previewItems.length,
							'formii'
						),
						previewItems.length
					) }
				</FormiiButton>
			</>
		);
	} else {
		footer = (
			<FormiiButton variant="primary" onClick={ onClose }>
				{ __( 'Close', 'formii' ) }
			</FormiiButton>
		);
	}

	const titles = {
		select: __( 'Import from another plugin', 'formii' ),
		preview: __( 'Review the import', 'formii' ),
		result: __( 'Import results', 'formii' ),
	};

	return (
		<FormiiDialog
			open={ open }
			onClose={ busy ? () => {} : onClose }
			title={ titles[ step ] }
			large
			footer={ footer }
		>
			<div className="formii-import">
				{ error && (
					<div
						className="formii-notice formii-notice--error"
						role="alert"
					>
						<i
							className="fa-solid fa-circle-exclamation"
							aria-hidden="true"
						/>
						<span className="formii-notice__message">
							{ error }
						</span>
					</div>
				) }
				{ step === 'select' && renderSelect() }
				{ step === 'preview' && renderPreview() }
				{ step === 'result' && renderResult() }
			</div>
		</FormiiDialog>
	);
}
