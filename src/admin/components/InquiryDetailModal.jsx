/**
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import { __, sprintf } from '@wordpress/i18n';
import {
	useState,
	useEffect,
	useCallback,
	useSyncExternalStore,
} from '@wordpress/element';
import {
	FormiiDialog,
	FormiiSection,
	FormiiRow,
	FormiiBadge,
	FormiiButton,
	normalizeReadStatus,
} from './ui';
import ConfirmDialog from './ConfirmDialog';
import { can } from '../data/capabilities';
import {
	subscribeInquiryListExtensions,
	getInquiryListExtensionsVersion,
	getInquiryDetailFields,
} from '../data/inquiryListExtensions';
import { fetchWithUserLocale } from '../utils/userLocale';

/**
 * 住所（複合型）の値かどうかを判定する
 *
 * 姓名（last/first）・生年月日（year/month/day）と取り違えないよう、住所固有の
 * prefecture・city の 2 キーで判定する。サブフィールド 5 キーすべてを要求すると、
 * キーが揃っていない古い保存データを取りこぼす。
 * @param {Object} val フィールド値
 */
function isAddressValue( val ) {
	return (
		Object.prototype.hasOwnProperty.call( val, 'prefecture' ) &&
		Object.prototype.hasOwnProperty.call( val, 'city' )
	);
}

/**
 * 住所を「〒123-4567 東京都渋谷区神宮前1-2-3 建物名」形式に整形する
 *
 * 郵便番号と建物名だけを空白で区切り、都道府県〜町名・番地は続けて表記する。
 * 確認画面（formii-public.js）・メール（class-formii-email-notification.php）と
 * 同じ組み立てにそろえること。
 * @param {Object} val 住所のサブフィールド値
 */
function formatAddressValue( val ) {
	const partValue = ( key ) => String( val[ key ] ?? '' ).trim();
	const postal = partValue( 'postal_code' );
	const main =
		partValue( 'prefecture' ) + partValue( 'city' ) + partValue( 'town' );
	const building = partValue( 'building' );

	const parts = [];
	if ( postal ) {
		parts.push( `〒${ postal }` );
	}
	if ( main ) {
		parts.push( main );
	}
	if ( building ) {
		parts.push( building );
	}

	return parts.join( ' ' );
}

/**
 * ファイルアイコンをファイル名拡張子から返す
 * @param {string} name ファイル名
 */
function fileIcon( name ) {
	const ext = ( name || '' ).split( '.' ).pop().toLowerCase();
	if ( [ 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg' ].includes( ext ) ) {
		return 'fa-solid fa-image';
	}
	if ( [ 'pdf' ].includes( ext ) ) {
		return 'fa-solid fa-file-pdf';
	}
	if ( [ 'doc', 'docx' ].includes( ext ) ) {
		return 'fa-solid fa-file-word';
	}
	if ( [ 'xls', 'xlsx' ].includes( ext ) ) {
		return 'fa-solid fa-file-excel';
	}
	if ( [ 'zip', 'tar', 'gz' ].includes( ext ) ) {
		return 'fa-solid fa-file-zipper';
	}
	return 'fa-solid fa-file';
}

function formatDate( dateString ) {
	if ( ! dateString ) {
		return '—';
	}
	return new Date( dateString ).toLocaleString( 'ja-JP', {
		year: 'numeric',
		month: '2-digit',
		day: '2-digit',
		hour: '2-digit',
		minute: '2-digit',
	} );
}

function formatSize( bytes ) {
	if ( bytes < 1024 ) {
		return `${ bytes } B`;
	}
	if ( bytes < 1024 * 1024 ) {
		return `${ ( bytes / 1024 ).toFixed( 1 ) } KB`;
	}
	return `${ ( bytes / ( 1024 * 1024 ) ).toFixed( 1 ) } MB`;
}

/**
 * 問い合わせ詳細モーダル (T304 — Phase 15 デザインシステム刷新)
 *
 * @param {Object}      root0
 * @param {boolean}     root0.isOpen
 * @param {number|null} root0.inquiryId
 * @param {Function}    root0.onClose
 * @param {Function}    [root0.onInquiryChange] - 一覧側の行へ変更（patch）を反映するコールバック
 * @param {Function}    [root0.onDelete]        - 削除実行時のコールバック
 * @param {Object}      [root0.extensionProps]  - 差し込み項目へ渡す共通 props（request・plan・config など）
 */
const InquiryDetailModal = ( {
	isOpen,
	inquiryId,
	onClose,
	onInquiryChange,
	onDelete,
	extensionProps = {},
} ) => {
	const [ inquiry, setInquiry ] = useState( null );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState( null );

	// Formii Pro が詳細項目を後から登録しても描き直す。
	useSyncExternalStore(
		subscribeInquiryListExtensions,
		getInquiryListExtensionsVersion
	);
	const metaFields = getInquiryDetailFields( 'meta' );
	const sectionFields = getInquiryDetailFields( 'section' );

	// 差し込み部品へ渡す共通 props。モーダル側の値（refresh・showError など）で上書きする。
	const fieldProps = {
		ui: { ConfirmDialog },
		...extensionProps,
	};

	const fetchDetail = useCallback( async () => {
		setLoading( true );
		setError( null );
		try {
			const res = await fetchWithUserLocale(
				`${ window.formiiAdmin.restUrl }inquiries/${ inquiryId }`,
				{ headers: { 'X-WP-Nonce': window.formiiAdmin.nonce } }
			);
			if ( ! res.ok ) {
				throw new Error(
					__( 'Failed to fetch inquiry details', 'formii' )
				);
			}
			const data = await res.json();
			setInquiry( data );
			// 詳細を開くと未読は既読になるため、一覧側の表示もそろえる。
			onInquiryChange?.( data.id, { status: data.status } );
		} catch ( err ) {
			setError( err.message );
		} finally {
			setLoading( false );
		}
	}, [ inquiryId, onInquiryChange ] );

	useEffect( () => {
		if ( isOpen && inquiryId ) {
			fetchDetail();
		}
		if ( ! isOpen ) {
			setInquiry( null );
		}
	}, [ isOpen, inquiryId, fetchDetail ] );

	// 差し込み項目と自身の変更を、モーダルの表示と一覧の両方へ反映する（楽観的更新）。
	const updateInquiry = useCallback(
		( id, patch ) => {
			setInquiry( ( q ) =>
				q && q.id === id ? { ...q, ...patch } : q
			);
			onInquiryChange?.( id, patch );
		},
		[ onInquiryChange ]
	);

	// 既読を未読に戻す。失敗したら表示を既読へ戻す。
	const handleMarkUnread = async () => {
		const id = inquiry.id;
		setError( null );
		updateInquiry( id, { status: 'unread' } );
		try {
			const res = await fetchWithUserLocale(
				`${ window.formiiAdmin.restUrl }inquiries/${ id }`,
				{
					method: 'PUT',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': window.formiiAdmin.nonce,
					},
					body: JSON.stringify( { status: 'unread' } ),
				}
			);
			if ( ! res.ok ) {
				throw new Error( 'Failed to update status' );
			}
		} catch {
			updateInquiry( id, { status: 'read' } );
			setError(
				__( 'Could not change the status. Try again.', 'formii' )
			);
		}
	};

	const formLabel = inquiry
		? ( inquiry.form_name ?? __( 'Inquiry', 'formii' ) ) +
			( inquiry.form_deleted ? ' ' + __( '(Deleted)', 'formii' ) : '' )
		: null;
	const dialogTitle = inquiry
		? `#${ inquiry.id } — ${ formLabel }`
		: __( 'Inquiry Details', 'formii' );

	const hasData = inquiry?.data && Object.keys( inquiry.data ).length > 0;
	const activeAttachments =
		inquiry?.attachments?.filter( ( f ) => ! f.deleted ) || [];
	const deletedAttachmentCount =
		inquiry?.attachments?.filter( ( f ) => f.deleted ).length || 0;
	const hasAttachments =
		activeAttachments.length > 0 || deletedAttachmentCount > 0;

	return (
		<FormiiDialog
			open={ isOpen }
			onClose={ onClose }
			title={ dialogTitle }
			large
			footer={
				inquiry && can( 'canDeleteInquiries' ) ? (
					<FormiiButton
						variant="danger"
						icon="fa-solid fa-trash-can"
						onClick={ () => onDelete?.( inquiry ) }
					>
						{ __( 'Delete this inquiry', 'formii' ) }
					</FormiiButton>
				) : (
					<FormiiButton variant="ghost" onClick={ onClose }>
						{ __( 'Close', 'formii' ) }
					</FormiiButton>
				)
			}
		>
			{ loading && (
				<div className="formii-loading">
					<i
						className="fa-solid fa-circle-notch fa-spin formii-spinner"
						aria-hidden="true"
					/>
					<span>{ __( 'Loading…', 'formii' ) }</span>
				</div>
			) }

			{ error && (
				<div className="formii-detail-error">
					<i
						className="fa-solid fa-triangle-exclamation"
						aria-hidden="true"
					/>
					{ error }
					<FormiiButton variant="ghost" onClick={ fetchDetail }>
						{ __( 'Retry', 'formii' ) }
					</FormiiButton>
				</div>
			) }

			{ inquiry && ! loading && (
				<div className="formii-detail-layout">
					{ /* ── メタヘッダー ── */ }
					<div className="formii-detail-meta">
						<dl className="formii-detail-meta__list">
							<div className="formii-detail-meta__item">
								<dt>{ __( 'Submitted', 'formii' ) }</dt>
								<dd>
									<i
										className="fa-regular fa-clock"
										aria-hidden="true"
									/>
									{ formatDate( inquiry.created_at ) }
								</dd>
							</div>
							<div className="formii-detail-meta__item">
								<dt>{ __( 'Read Status', 'formii' ) }</dt>
								<dd>
									<FormiiBadge status={ inquiry.status } />
									{ normalizeReadStatus( inquiry.status ) ===
										'read' && (
										<FormiiButton
											variant="secondary"
											className="formii-detail-meta__action"
											icon="fa-solid fa-envelope"
											onClick={ handleMarkUnread }
										>
											{ __( 'Mark as unread', 'formii' ) }
										</FormiiButton>
									) }
								</dd>
							</div>
							{ metaFields.map( ( field ) => (
								<div
									key={ field.key }
									className="formii-detail-meta__item"
								>
									<dt>{ field.label }</dt>
									<dd>
										<field.Component
											{ ...fieldProps }
											inquiry={ inquiry }
											updateInquiry={ updateInquiry }
											refresh={ fetchDetail }
											showError={ setError }
											isDummy={ false }
										/>
									</dd>
								</div>
							) ) }
						</dl>
					</div>

					{ /* ── 送信データ ── */ }
					{ hasData && (
						<FormiiSection
							icon="fa-solid fa-list-ul"
							title={ __( 'Submitted Content', 'formii' ) }
							caption={ __(
								'Fields submitted through the form',
								'formii'
							) }
						>
							{ Object.entries( inquiry.data ).map(
								( [ key, entry ] ) => {
									const label = entry?.label || key;
									let val = entry?.value ?? entry;
									// 同意（consent）は同意時に値 "1" で保存されるため、
									// 「1」ではなく可読な表記に差し替える（自動返信・管理者
									// メールの resolve_field_entry と表示を揃える）。
									if ( entry?.type === 'consent' ) {
										val =
											String( val ) === '1'
												? __( 'Agreed', 'formii' )
												: '';
									}
									// 日時（datetime）は「Y-m-d H:i」で保存する。それ以前に
									// 「Y-m-d\TH:i」のまま保存された問い合わせも「T」を空白に
									// して表示する（メールの resolve_field_entry と揃える）。
									if (
										entry?.type === 'datetime' &&
										typeof val === 'string'
									) {
										val = val.replace( 'T', ' ' );
									}
									let display;
									if (
										val !== null &&
										typeof val === 'object' &&
										! Array.isArray( val )
									) {
										// 住所は住所表記に整形し、その他の複合型は
										// サブフィールドを空白でつないで表示する。
										display = isAddressValue( val )
											? formatAddressValue( val )
											: Object.entries( val )
													.filter( ( [ , v ] ) => v )
													.map( ( [ , v ] ) => v )
													.join( ' ' );
									} else {
										display = String( val ?? '' );
									}
									return (
										<FormiiRow key={ key } label={ label }>
											<span className="formii-detail-value">
												{ display }
											</span>
										</FormiiRow>
									);
								}
							) }
						</FormiiSection>
					) }

					{ /* ── 添付ファイル ── */ }
					{ hasAttachments && (
						<FormiiSection
							icon="fa-solid fa-paperclip"
							chipVariant="neutral"
							title={ __( 'Attachments', 'formii' ) }
							caption={ `${ activeAttachments.length } ${ __(
								'file(s)',
								'formii'
							) }` }
						>
							<div className="formii-attachment-grid">
								{ activeAttachments.map( ( file ) => (
									<a
										key={ file.id }
										href={ file.url }
										target="_blank"
										rel="noopener noreferrer"
										className="formii-attachment-card"
										title={ file.name }
									>
										<span className="formii-attachment-card__icon">
											<i
												className={ fileIcon(
													file.name
												) }
												aria-hidden="true"
											/>
										</span>
										<span className="formii-attachment-card__meta">
											<span className="formii-attachment-card__name">
												{ file.name }
											</span>
											<span className="formii-attachment-card__size">
												{ formatSize( file.size ) }
											</span>
										</span>
										<i
											className="fa-solid fa-download formii-attachment-card__dl"
											aria-hidden="true"
										/>
									</a>
								) ) }
							</div>
							{ deletedAttachmentCount > 0 && (
								<p className="formii-attachment-deleted-note">
									<i
										className="fa-solid fa-clock-rotate-left"
										aria-hidden="true"
									/>{ ' ' }
									{ sprintf(
										/* translators: %d: 削除された添付ファイル数 */
										__(
											'%d attachment(s) were automatically deleted after the retention period.',
											'formii'
										),
										deletedAttachmentCount
									) }
								</p>
							) }
						</FormiiSection>
					) }

					{ /* ── 差し込みセクション（例: Formii Pro の内部メモ） ── */ }
					{ sectionFields.map( ( field ) => (
						<FormiiSection
							key={ field.key }
							icon={ field.icon }
							chipVariant="teal"
							title={ field.label }
						>
							<field.Component
								{ ...fieldProps }
								inquiry={ inquiry }
								updateInquiry={ updateInquiry }
								refresh={ fetchDetail }
								showError={ setError }
								isDummy={ false }
							/>
						</FormiiSection>
					) ) }

					{ /* 保存していない問い合わせ（既定。#102）では欄ごと隠す */ }
					{ ( inquiry.ip_address || inquiry.user_agent ) && (
						<FormiiSection
							icon="fa-solid fa-circle-info"
							chipVariant="neutral"
							title={ __( 'Technical Information', 'formii' ) }
						>
							<FormiiRow label={ __( 'IP Address', 'formii' ) }>
								<code className="formii-detail-mono">
									{ inquiry.ip_address || '—' }
								</code>
							</FormiiRow>
							<FormiiRow label={ __( 'User-Agent', 'formii' ) }>
								<span className="formii-detail-ua">
									{ inquiry.user_agent ||
										__( 'Unknown', 'formii' ) }
								</span>
							</FormiiRow>
						</FormiiSection>
					) }
				</div>
			) }
		</FormiiDialog>
	);
};

export default InquiryDetailModal;
