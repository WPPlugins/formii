/**
 * FormBuilderPage — テーブル形式フォーム一覧
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import {
	useState,
	useEffect,
	useCallback,
	useRef,
	useSyncExternalStore,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	buildStandardContactFields,
	createConsentField,
	isJapaneseSite,
} from '../data/standardContactForm';
import { createField } from '../data/createField';
import {
	subscribeFormTemplates,
	getFormTemplatesVersion,
	getFormTemplates,
} from '../data/formTemplates';
import ConfirmDialog from '../components/ConfirmDialog';
import ImportDialog from '../components/ImportDialog';
import OverflowMenu from '../components/OverflowMenu';
import ShortcodeCopyButton from '../components/ShortcodeCopyButton';
import {
	FormiiPageHero,
	FormiiSkeleton,
	FormiiButton,
	FormiiEmptyState,
} from '../components/ui';
import { fetchWithUserLocale } from '../utils/userLocale';

/**
 * 受付状態の札（Formii Pro が受付期間・定員で管理しているフォームだけに出す）。
 *
 * @param {Object} props              プロパティ
 * @param {Object} props.availability GET /formii/v1/forms の availability（open・reason・managed）
 * @return {Element|null} 札
 */
const AvailabilityBadge = ( { availability } ) => {
	if ( ! availability || availability.managed !== true ) {
		return null;
	}
	const labels = {
		open: __( 'Accepting entries', 'formii' ),
		before: __( 'Not yet open', 'formii' ),
		after: __( 'Closed', 'formii' ),
		full: __( 'Capacity reached', 'formii' ),
	};
	const key = availability.open ? 'open' : availability.reason;
	if ( ! labels[ key ] ) {
		return null;
	}
	return (
		<span
			className={ `formii-availability-badge formii-availability-badge--${ key }` }
		>
			{ labels[ key ] }
		</span>
	);
};

const FormBuilderPage = () => {
	useSyncExternalStore( subscribeFormTemplates, getFormTemplatesVersion );
	const formTemplates = getFormTemplates();
	const [ forms, setForms ] = useState( [] );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( null );
	const [ creating, setCreating ] = useState( null );
	const [ newFormOpen, setNewFormOpen ] = useState( false );
	const newFormRef = useRef( null );
	const newFormMenuRef = useRef( null );
	const openedByKeyboardRef = useRef( false );
	const creatingRef = useRef( false );
	const restoreFocusRef = useRef( false );
	const [ deleting, setDeleting ] = useState( null );
	const [ deleteConfirm, setDeleteConfirm ] = useState( null );
	const [ togglingStatus, setTogglingStatus ] = useState( null );
	const [ importOpen, setImportOpen ] = useState( false );

	const fetchForms = useCallback( async () => {
		setLoading( true );
		try {
			const res = await fetchWithUserLocale(
				`${ window.formiiAdmin.restUrl }forms`,
				{
					headers: { 'X-WP-Nonce': window.formiiAdmin.nonce },
				}
			);
			if ( ! res.ok ) {
				throw new Error( __( 'Failed to fetch forms', 'formii' ) );
			}
			setForms( await res.json() );
			setError( null );
		} catch ( err ) {
			setError( { message: err.message } );
		} finally {
			setLoading( false );
		}
	}, [] );

	useEffect( () => {
		fetchForms();
	}, [ fetchForms ] );

	useEffect( () => {
		if ( ! newFormOpen ) {
			return;
		}
		const handleMouseDown = ( event ) => {
			if (
				newFormRef.current &&
				! newFormRef.current.contains( event.target )
			) {
				setNewFormOpen( false );
			}
		};
		const handleKeyDown = ( event ) => {
			if ( event.key === 'Escape' ) {
				setNewFormOpen( false );
				newFormRef.current?.querySelector( 'button' )?.focus();
			}
		};
		document.addEventListener( 'mousedown', handleMouseDown );
		document.addEventListener( 'keydown', handleKeyDown );
		return () => {
			document.removeEventListener( 'mousedown', handleMouseDown );
			document.removeEventListener( 'keydown', handleKeyDown );
		};
	}, [ newFormOpen ] );

	useEffect( () => {
		if ( newFormOpen ) {
			// マウスで開いたときは行を強調せず、キーボード操作の開始点をメニュー本体にする。
			if ( openedByKeyboardRef.current ) {
				newFormMenuRef.current
					?.querySelector( '[role="menuitem"]' )
					?.focus();
			} else {
				newFormMenuRef.current?.focus();
			}
		}
	}, [ newFormOpen ] );

	useEffect( () => {
		if ( ! creating && restoreFocusRef.current ) {
			restoreFocusRef.current = false;
			newFormRef.current?.querySelector( 'button' )?.focus();
		}
	}, [ creating ] );

	const handleMenuKeyDown = ( event ) => {
		if ( event.key === 'Tab' ) {
			setNewFormOpen( false );
			return;
		}
		const items = Array.from(
			newFormMenuRef.current.querySelectorAll( '[role="menuitem"]' )
		);
		const index = items.indexOf(
			newFormMenuRef.current.ownerDocument.activeElement
		);
		let nextIndex;
		switch ( event.key ) {
			case 'ArrowDown':
				nextIndex = ( index + 1 ) % items.length;
				break;
			case 'ArrowUp':
				nextIndex =
					index === -1
						? items.length - 1
						: ( index - 1 + items.length ) % items.length;
				break;
			case 'Home':
				nextIndex = 0;
				break;
			case 'End':
				nextIndex = items.length - 1;
				break;
			default:
				return;
		}
		event.preventDefault();
		items[ nextIndex ]?.focus();
	};

	const createForm = async ( kind, name, fields ) => {
		if ( creatingRef.current ) {
			return;
		}
		creatingRef.current = true;
		setCreating( kind );
		try {
			const res = await fetchWithUserLocale(
				`${ window.formiiAdmin.restUrl }forms`,
				{
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': window.formiiAdmin.nonce,
					},
					body: JSON.stringify( {
						name,
						status: 'draft',
						form_config: {
							fields,
							settings: {
								submitButtonText: __( 'Submit', 'formii' ),
								confirmationMessage: __(
									'Please confirm your submission.',
									'formii'
								),
							},
							thanksPage: {
								type: 'message',
								message: __(
									'Thank you for your inquiry.',
									'formii'
								),
								redirectUrl: '',
							},
						},
					} ),
				}
			);
			if ( ! res.ok ) {
				const body = await res.json();
				setError( {
					message:
						body.message || __( 'Failed to create form', 'formii' ),
				} );
				creatingRef.current = false;
				setCreating( null );
				return;
			}
			const created = await res.json();
			window.location.href = `${ window.formiiAdmin.adminUrl }admin.php?page=formii-form-builder&action=edit&form_id=${ created.id }`;
		} catch ( err ) {
			setError( { message: err.message } );
			creatingRef.current = false;
			setCreating( null );
		}
	};

	const handleCreateForm = () =>
		createForm( 'blank', __( 'New Form', 'formii' ), [] );
	const handleCreateStandardForm = () =>
		createForm(
			'standard',
			__( 'Contact Form', 'formii' ),
			buildStandardContactFields( {
				siteLocale: window.formiiAdmin.siteLocale,
				privacyPolicyUrl: window.formiiAdmin.privacyPolicyUrl,
			} )
		);

	const handleCreateFromTemplate = ( template ) => {
		let fields;
		try {
			fields = template.buildFields( {
				createField,
				createConsentField: () =>
					createConsentField( window.formiiAdmin.privacyPolicyUrl ),
				isJapaneseSite: isJapaneseSite( window.formiiAdmin.siteLocale ),
			} );
		} catch {
			fields = null;
		}
		// 項目のないフォームを作らないよう、配列以外は作成の失敗として扱う。
		if ( ! Array.isArray( fields ) ) {
			setError( { message: __( 'Failed to create form', 'formii' ) } );
			return;
		}
		createForm( `template:${ template.id }`, template.label, fields );
	};

	const handleEditForm = ( id ) => {
		window.location.href = `${ window.formiiAdmin.adminUrl }admin.php?page=formii-form-builder&action=edit&form_id=${ id }`;
	};

	const handleDeleteConfirm = async () => {
		if ( ! deleteConfirm ) {
			return;
		}
		const { id } = deleteConfirm;
		setDeleting( id );
		setDeleteConfirm( null );
		try {
			const res = await fetchWithUserLocale(
				`${ window.formiiAdmin.restUrl }forms/${ id }`,
				{
					method: 'DELETE',
					headers: { 'X-WP-Nonce': window.formiiAdmin.nonce },
				}
			);
			if ( ! res.ok ) {
				throw new Error( __( 'Failed to delete form', 'formii' ) );
			}
			setForms( ( prev ) => prev.filter( ( f ) => f.id !== id ) );
		} catch ( err ) {
			setError( { message: err.message } );
		} finally {
			setDeleting( null );
		}
	};

	const handleToggleStatus = async ( formId, current ) => {
		const next = current === 'published' ? 'draft' : 'published';
		setTogglingStatus( formId );
		try {
			const res = await fetchWithUserLocale(
				`${ window.formiiAdmin.restUrl }forms/${ formId }`,
				{
					method: 'PUT',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': window.formiiAdmin.nonce,
					},
					body: JSON.stringify( { status: next } ),
				}
			);
			if ( ! res.ok ) {
				throw new Error( __( 'Failed to update status', 'formii' ) );
			}
			setForms( ( prev ) =>
				prev.map( ( f ) =>
					f.id === formId ? { ...f, status: next } : f
				)
			);
		} catch ( err ) {
			setError( { message: err.message } );
		} finally {
			setTogglingStatus( null );
		}
	};

	const createOptions = (
		<>
			<FormiiButton
				variant="primary"
				icon={
					creating === 'standard'
						? 'fa-solid fa-spinner fa-spin'
						: 'fa-solid fa-wand-magic-sparkles'
				}
				onClick={ handleCreateStandardForm }
				disabled={ !! creating }
			>
				{ creating === 'standard'
					? __( 'Creating…', 'formii' )
					: __( 'Start with common fields', 'formii' ) }
			</FormiiButton>
			{ formTemplates.map( ( template ) => (
				<FormiiButton
					key={ template.id }
					variant="secondary"
					icon={
						creating === `template:${ template.id }`
							? 'fa-solid fa-spinner fa-spin'
							: template.icon
					}
					onClick={ () => handleCreateFromTemplate( template ) }
					disabled={ !! creating }
				>
					{ creating === `template:${ template.id }`
						? __( 'Creating…', 'formii' )
						: template.label }
				</FormiiButton>
			) ) }
			<FormiiButton
				variant="secondary"
				icon={
					creating === 'blank'
						? 'fa-solid fa-spinner fa-spin'
						: 'fa-solid fa-plus'
				}
				onClick={ handleCreateForm }
				disabled={ !! creating }
			>
				{ __( 'Start from a blank form', 'formii' ) }
			</FormiiButton>
		</>
	);

	// 読み込み中も見出し・枠は残し、一覧領域だけをスケルトンにする（B-12）。
	// 全画面をスピナーへ差し替えると、戻ったときに視線とフォーカスを失う。

	return (
		<div className="formii-admin">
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
						{ error.message || error }
					</span>
					<button
						type="button"
						className="formii-notice__dismiss"
						onClick={ () => setError( null ) }
						aria-label={ __( 'Dismiss', 'formii' ) }
					>
						<i className="fa-solid fa-xmark" aria-hidden="true" />
					</button>
				</div>
			) }

			<FormiiPageHero
				breadcrumbs={ [
					{
						icon: 'fa-solid fa-puzzle-piece',
						label: __( 'Formii', 'formii' ),
					},
					{ label: __( 'Forms', 'formii' ) },
				] }
				icon="fa-solid fa-table-list"
				title={ __( 'Forms', 'formii' ) }
				description={ __(
					'Create and manage forms. Embed any form into a page using its shortcode.',
					'formii'
				) }
				actions={
					<>
						{ /* 782px 以下ではこの2つを隠し、末尾の「…」メニューにしまう。 */ }
						<FormiiButton
							variant="secondary"
							className="formii-forms-hero__wide-only"
							icon="fa-solid fa-rotate"
							onClick={ fetchForms }
						>
							{ __( 'Refresh', 'formii' ) }
						</FormiiButton>
						{ /* 取り込み元が1件もないサイトでも出し、ダイアログの中で「見つからない」と伝える。 */ }
						<FormiiButton
							variant="secondary"
							className="formii-forms-hero__wide-only"
							icon="fa-solid fa-file-import"
							onClick={ () => setImportOpen( true ) }
						>
							{ __( 'Import from another plugin', 'formii' ) }
						</FormiiButton>
						{ /* 初回読み込み後にメニューが消えないよう既存フォームがあるときだけ表示し、再取得中は一覧を保持する。 */ }
						{ forms.length > 0 && (
							<div className="formii-new-form" ref={ newFormRef }>
								<FormiiButton
									variant="primary"
									icon={
										creating
											? 'fa-solid fa-spinner fa-spin'
											: 'fa-solid fa-plus'
									}
									onClick={ ( event ) => {
										openedByKeyboardRef.current =
											event.detail === 0;
										setNewFormOpen( ( open ) => ! open );
									} }
									onKeyDown={ ( event ) => {
										if ( event.key === 'ArrowDown' ) {
											event.preventDefault();
											openedByKeyboardRef.current = true;
											setNewFormOpen( true );
										}
									} }
									disabled={ !! creating }
									aria-haspopup="menu"
									aria-expanded={ newFormOpen }
									aria-controls="formii-new-form-options"
								>
									{ creating
										? __( 'Creating…', 'formii' )
										: __( 'New Form', 'formii' ) }
									<i
										className="fa-solid fa-chevron-down formii-new-form__chevron"
										aria-hidden="true"
									/>
								</FormiiButton>
								{ /* 閉じている間は CSS の visibility: hidden によりフォーカスも当たらない。 */ }
								<div
									id="formii-new-form-options"
									className={ `formii-new-form-menu${ newFormOpen ? ' is-open' : '' }` }
									role="menu"
									tabIndex={ -1 }
									aria-label={ __( 'New Form', 'formii' ) }
									aria-hidden={ ! newFormOpen }
									onKeyDown={ handleMenuKeyDown }
									ref={ newFormMenuRef }
								>
									<button
										type="button"
										role="menuitem"
										aria-labelledby="formii-new-form-common-label"
										aria-describedby="formii-new-form-common-desc"
										tabIndex={ -1 }
										className="formii-new-form-menu__item"
										disabled={ !! creating }
										onClick={ () => {
											setNewFormOpen( false );
											handleCreateStandardForm();
											restoreFocusRef.current = true;
										} }
									>
										<i
											className="fa-solid fa-wand-magic-sparkles"
											aria-hidden="true"
										/>
										<span className="formii-new-form-menu__text">
											<span
												id="formii-new-form-common-label"
												className="formii-new-form-menu__label"
											>
												{ __(
													'Start with common fields',
													'formii'
												) }
											</span>
											<span
												id="formii-new-form-common-desc"
												className="formii-new-form-menu__desc"
											>
												{ __(
													'Name, email, inquiry details, and more',
													'formii'
												) }
											</span>
										</span>
									</button>
									{ formTemplates.map( ( template ) => (
										<button
											key={ template.id }
											type="button"
											role="menuitem"
											aria-labelledby={ `formii-new-form-template-${ template.id }-label` }
											aria-describedby={ `formii-new-form-template-${ template.id }-desc` }
											tabIndex={ -1 }
											className="formii-new-form-menu__item"
											disabled={ !! creating }
											onClick={ () => {
												setNewFormOpen( false );
												handleCreateFromTemplate(
													template
												);
												restoreFocusRef.current = true;
											} }
										>
											<i
												className={ template.icon }
												aria-hidden="true"
											/>
											<span className="formii-new-form-menu__text">
												<span
													id={ `formii-new-form-template-${ template.id }-label` }
													className="formii-new-form-menu__label"
												>
													{ template.label }
												</span>
												<span
													id={ `formii-new-form-template-${ template.id }-desc` }
													className="formii-new-form-menu__desc"
												>
													{ template.description }
												</span>
											</span>
										</button>
									) ) }
									<button
										type="button"
										role="menuitem"
										aria-labelledby="formii-new-form-blank-label"
										aria-describedby="formii-new-form-blank-desc"
										tabIndex={ -1 }
										className="formii-new-form-menu__item"
										disabled={ !! creating }
										onClick={ () => {
											setNewFormOpen( false );
											handleCreateForm();
											restoreFocusRef.current = true;
										} }
									>
										<i
											className="fa-solid fa-plus"
											aria-hidden="true"
										/>
										<span className="formii-new-form-menu__text">
											<span
												id="formii-new-form-blank-label"
												className="formii-new-form-menu__label"
											>
												{ __(
													'Start from a blank form',
													'formii'
												) }
											</span>
											<span
												id="formii-new-form-blank-desc"
												className="formii-new-form-menu__desc"
											>
												{ __(
													'Add fields yourself',
													'formii'
												) }
											</span>
										</span>
									</button>
								</div>
							</div>
						) }
						<OverflowMenu
							id="formii-forms-more-options"
							className="formii-forms-hero__narrow-only"
							label={ __( 'More actions', 'formii' ) }
							items={ [
								{
									key: 'refresh',
									icon: 'fa-solid fa-rotate',
									label: __( 'Refresh', 'formii' ),
									onClick: fetchForms,
								},
								{
									key: 'import',
									icon: 'fa-solid fa-file-import',
									label: __(
										'Import from another plugin',
										'formii'
									),
									onClick: () => setImportOpen( true ),
								},
							] }
						/>
					</>
				}
			/>

			{ loading && <FormiiSkeleton variant="row" /> }
			{ ! loading && forms.length === 0 ? (
				<FormiiEmptyState
					icon="fa-solid fa-table-list"
					title={ __( 'No forms yet', 'formii' ) }
					description={ __(
						'Start with a form that includes name, email, inquiry details, and more, or build your own from a blank form.',
						'formii'
					) }
					action={
						<div className="formii-empty-state__actions">
							{ createOptions }
						</div>
					}
				/>
			) : (
				! loading && (
					<div className="formii-forms-table-block">
						<div className="formii-forms-count">
							<i
								className="fa-solid fa-table-list"
								aria-hidden="true"
							/>
							<span>
								{ sprintf(
									/* translators: %d = form count */
									__( '%d form(s)', 'formii' ),
									forms.length
								) }
							</span>
						</div>
						<div className="formii-table-wrap">
							{ /* 782px 以下では CSS で1件ずつのカードに組み替える（formii-admin.css の「フォーム一覧のカード表示」）。 */ }
							<table className="formii-table formii-forms-table">
								<thead>
									<tr>
										<th
											className="formii-table__col-id"
											scope="col"
										>
											{ __( 'ID', 'formii' ) }
										</th>
										<th
											className="formii-table__col-name"
											scope="col"
										>
											{ __( 'Form Name', 'formii' ) }
										</th>
										<th scope="col">
											{ __( 'Shortcode', 'formii' ) }
										</th>
										<th
											className="formii-table__col-status"
											scope="col"
										>
											{ __( 'Status', 'formii' ) }
										</th>
										<th
											className="formii-forms-table__col-date"
											scope="col"
										>
											{ __( 'Updated', 'formii' ) }
										</th>
										<th
											className="formii-table__col-actions"
											scope="col"
										>
											{ __( 'Actions', 'formii' ) }
										</th>
									</tr>
								</thead>
								<tbody>
									{ forms.map( ( form ) => (
										<tr key={ form.id }>
											<td className="formii-table__cell-mono formii-forms-table__id">
												{ `#${ form.id }` }
											</td>
											<td className="formii-table__col-name formii-forms-table__name-cell">
												<span className="formii-forms-table__name">
													{ form.name }
												</span>
												<AvailabilityBadge
													availability={
														form.availability
													}
												/>
											</td>
											<td className="formii-forms-table__shortcode-cell">
												<div className="formii-forms-table__shortcode-row">
													<code className="formii-forms-table__shortcode">
														{ `[formii_form id="${ form.id }"]` }
													</code>
													<ShortcodeCopyButton
														text={ `[formii_form id="${ form.id }"]` }
													/>
												</div>
											</td>
											<td className="formii-forms-table__status-cell">
												<button
													type="button"
													className={ `formii-form-card__status formii-form-card__status--${
														form.status ===
														'published'
															? 'published'
															: 'draft'
													}` }
													onClick={ () =>
														handleToggleStatus(
															form.id,
															form.status
														)
													}
													disabled={
														togglingStatus ===
														form.id
													}
													aria-pressed={
														form.status ===
														'published'
													}
													aria-label={
														form.status ===
														'published'
															? __(
																	'Disable this form',
																	'formii'
																)
															: __(
																	'Enable this form',
																	'formii'
																)
													}
												>
													{ togglingStatus ===
													form.id ? (
														<i
															className="fa-solid fa-spinner fa-spin"
															aria-hidden="true"
														/>
													) : (
														<i
															className={
																form.status ===
																'published'
																	? 'fa-solid fa-circle-check'
																	: 'fa-regular fa-circle'
															}
															aria-hidden="true"
														/>
													) }
													{ form.status ===
													'published'
														? __(
																'Active',
																'formii'
															)
														: __(
																'Draft',
																'formii'
															) }
												</button>
											</td>
											<td className="formii-table__cell-date formii-forms-table__date">
												{ /* カード表示では列見出しが消えるため、日付の前に「更新」を添える。 */ }
												<span className="formii-forms-table__date-label">
													{ __(
														'Updated',
														'formii'
													) }
												</span>
												{ form.updated_at
													? new Date(
															form.updated_at
														).toLocaleDateString(
															'ja-JP'
														)
													: '—' }
											</td>
											<td className="formii-forms-table__actions-cell">
												<div className="formii-table__actions">
													<FormiiButton
														variant="primary"
														icon="fa-solid fa-pen-to-square"
														onClick={ () =>
															handleEditForm(
																form.id
															)
														}
													>
														{ __(
															'Edit',
															'formii'
														) }
													</FormiiButton>
													<FormiiButton
														variant="ghost-danger"
														icon={
															deleting === form.id
																? 'fa-solid fa-spinner fa-spin'
																: 'fa-solid fa-trash'
														}
														onClick={ () =>
															setDeleteConfirm( {
																id: form.id,
																name: form.name,
															} )
														}
														disabled={
															deleting === form.id
														}
													>
														{ __(
															'Delete',
															'formii'
														) }
													</FormiiButton>
												</div>
											</td>
										</tr>
									) ) }
								</tbody>
							</table>
						</div>
					</div>
				)
			) }

			<ConfirmDialog
				isOpen={ deleteConfirm !== null }
				title={ __( 'Delete Form', 'formii' ) }
				message={
					deleteConfirm
						? sprintf(
								/* translators: %s = 削除するフォーム名 */
								__(
									'Are you sure you want to delete "%s"? This action cannot be undone. Inquiries submitted through this form will be retained, but will be marked as "(Deleted)".',
									'formii'
								),
								deleteConfirm.name
							)
						: ''
				}
				onConfirm={ handleDeleteConfirm }
				onCancel={ () => setDeleteConfirm( null ) }
				confirmText={ __( 'Delete', 'formii' ) }
				confirmStyle="danger"
			/>

			<ImportDialog
				open={ importOpen }
				onClose={ () => setImportOpen( false ) }
				onImported={ fetchForms }
			/>
		</div>
	);
};

export default FormBuilderPage;
