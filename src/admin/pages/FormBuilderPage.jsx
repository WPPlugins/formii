/**
 * FormBuilderPage — テーブル形式フォーム一覧
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import { useState, useEffect, useCallback } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import ConfirmDialog from '../components/ConfirmDialog';
import {
	FormiiPageHero,
	FormiiSkeleton,
	FormiiButton,
	FormiiEmptyState,
} from '../components/ui';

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
	const [ forms, setForms ] = useState( [] );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( null );
	const [ creating, setCreating ] = useState( false );
	const [ deleting, setDeleting ] = useState( null );
	const [ deleteConfirm, setDeleteConfirm ] = useState( null );
	const [ togglingStatus, setTogglingStatus ] = useState( null );

	const fetchForms = useCallback( async () => {
		setLoading( true );
		try {
			const res = await fetch( `${ window.formiiAdmin.restUrl }forms`, {
				headers: { 'X-WP-Nonce': window.formiiAdmin.nonce },
			} );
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

	const handleCreateForm = async () => {
		setCreating( true );
		try {
			const res = await fetch( `${ window.formiiAdmin.restUrl }forms`, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': window.formiiAdmin.nonce,
				},
				body: JSON.stringify( {
					name: __( 'New Form', 'formii' ),
					status: 'draft',
					form_config: {
						fields: [],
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
			} );
			if ( ! res.ok ) {
				const body = await res.json();
				setError( {
					message:
						body.message || __( 'Failed to create form', 'formii' ),
				} );
				setCreating( false );
				return;
			}
			const created = await res.json();
			window.location.href = `${ window.formiiAdmin.adminUrl }admin.php?page=formii-form-builder&action=edit&form_id=${ created.id }`;
		} catch ( err ) {
			setError( { message: err.message } );
			setCreating( false );
		}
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
			const res = await fetch(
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
			const res = await fetch(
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
						<FormiiButton
							variant="secondary"
							icon="fa-solid fa-rotate"
							onClick={ fetchForms }
						>
							{ __( 'Refresh', 'formii' ) }
						</FormiiButton>
						<FormiiButton
							variant="primary"
							icon={
								creating
									? 'fa-solid fa-spinner fa-spin'
									: 'fa-solid fa-plus'
							}
							onClick={ handleCreateForm }
							disabled={ creating }
						>
							{ creating
								? __( 'Creating…', 'formii' )
								: __( 'New Form', 'formii' ) }
						</FormiiButton>
					</>
				}
			/>

			{ loading && <FormiiSkeleton variant="row" /> }
			{ ! loading && forms.length === 0 ? (
				<FormiiEmptyState
					icon="fa-solid fa-table-list"
					title={ __( 'No forms yet', 'formii' ) }
					description={ __(
						'Create your first contact form to get started.',
						'formii'
					) }
					action={
						<FormiiButton
							variant="primary"
							icon="fa-solid fa-plus"
							onClick={ handleCreateForm }
							disabled={ creating }
						>
							{ __( 'Create your first form', 'formii' ) }
						</FormiiButton>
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
							<table className="formii-table">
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
											<td className="formii-table__cell-mono">
												{ `#${ form.id }` }
											</td>
											<td className="formii-table__col-name">
												<span className="formii-forms-table__name">
													{ form.name }
												</span>
												<AvailabilityBadge
													availability={
														form.availability
													}
												/>
											</td>
											<td>
												<code className="formii-forms-table__shortcode">
													{ `[formii_form id="${ form.id }"]` }
												</code>
											</td>
											<td>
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
											<td className="formii-table__cell-date">
												{ form.updated_at
													? new Date(
															form.updated_at
														).toLocaleDateString(
															'ja-JP'
														)
													: '—' }
											</td>
											<td>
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
		</div>
	);
};

export default FormBuilderPage;
