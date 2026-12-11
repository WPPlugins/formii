/**
 * FormEditorPage — Phase 15 T333 ヘッダー刷新
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 * @since 1.0.0
 */

import {
	Fragment,
	useState,
	useEffect,
	useRef,
	useCallback,
	useSyncExternalStore,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { restFetch } from '../utils/restFetch';
import { findInvalidEmails } from '../utils/emailList';
import {
	FormiiButton,
	FormiiBreadcrumbs,
	FormiiSkeleton,
} from '../components/ui';
import ThanksPageSettings from '../components/ThanksPageSettings';
import FormBuilder from '../components/FormBuilder';
import ConsentPolicyNotice from '../components/FormBuilder/ConsentPolicyNotice';
import { isConsentMissingPolicyLink } from '../data/standardContactForm';
import FormSettings from '../components/FormBuilder/FormSettings';
import { validateFormSettingsPanels } from '../data/formSettingsPanels';
import {
	getFormEditorAsideSections,
	subscribeFormEditorAsideSections,
	getFormEditorAsideSectionsVersion,
} from '../data/formEditorAsideSections';
import FormPreview from '../components/FormBuilder/FormPreview';
import SpotlightTour from '../components/SpotlightTour';
import { fetchWithUserLocale } from '../utils/userLocale';

/** ツアー中にフィールドが0件の場合に一時表示するダミーフィールド */
const DUMMY_FIELDS = [
	{
		id: '__dummy_f1',
		type: 'text',
		label: __( 'Full Name', 'formii' ),
		required: true,
	},
	{
		id: '__dummy_f2',
		type: 'email',
		label: __( 'Email Address', 'formii' ),
		required: true,
	},
	{
		id: '__dummy_f3',
		type: 'textarea',
		label: __( 'Inquiry content', 'formii' ),
		required: false,
	},
];

/** フォームビルダー画面のスポットライトツアーステップ定義 */
const BUILDER_TOUR_STEPS = [
	{
		target: '.formii-editor-bar',
		title: __( 'Editor Bar', 'formii' ),
		description: __(
			'Edit the form name, check save status, and save the form from here.',
			'formii'
		),
	},
	{
		target: '.formii-editor-tabs',
		title: __( 'Tab Navigation', 'formii' ),
		description: __(
			'Build your form using the Settings, Fields, and Preview tabs.',
			'formii'
		),
	},
	{
		target: '.formii-field-palette',
		title: __( 'Field Palette', 'formii' ),
		description: __(
			'Click a field type to add it to the form canvas.',
			'formii'
		),
	},
	{
		target: '.formii-form-canvas',
		title: __( 'Form Canvas', 'formii' ),
		description: __(
			'Reorder fields or click one to edit its settings.',
			'formii'
		),
	},
	{
		target: '.formii-field-editor-sidebar',
		title: __( 'Field Settings', 'formii' ),
		description: __(
			'Configure the selected field here: its label, whether it is required, options, and more. Your changes appear on the form canvas right away.',
			'formii'
		),
	},
	{
		target: '.formii-editor-bar__save',
		title: __( 'Save Form', 'formii' ),
		description: __(
			'When you are done editing, click Save Form to store your changes.',
			'formii'
		),
	},
	{
		target: null,
		title: __( 'All set!', 'formii' ),
		description: __(
			'You have reviewed the basic features of the form builder. You can reopen this tour anytime from the Help button.',
			'formii'
		),
	},
];

/**
 * 失敗した応答の本文から、サーバが返した理由（message）を取り出す。
 * 本文が JSON でない・読めない場合は空文字を返す。
 *
 * @param {Response} res fetch の応答.
 * @return {Promise<string>} 理由の文言（無ければ空文字）.
 */
const readErrorMessage = async ( res ) => {
	try {
		const body = await res.json();
		return body && typeof body.message === 'string' ? body.message : '';
	} catch {
		return '';
	}
};

const FormEditorPage = ( { formId } ) => {
	// 後から登録された区画も描けるよう、登録の版を購読する。
	useSyncExternalStore(
		subscribeFormEditorAsideSections,
		getFormEditorAsideSectionsVersion
	);
	const asideSections = getFormEditorAsideSections();
	const [ tutorialOpen, setTutorialOpen ] = useState( false );
	const [ isTourActive, setIsTourActive ] = useState( false );
	const [ form, setForm ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ saveStatus, setSaveStatus ] = useState( 'saved' ); // 'saved' | 'dirty' | 'saving'
	const [ savedAt, setSavedAt ] = useState( null );
	const [ editFieldRequest, setEditFieldRequest ] = useState( null );
	const [ activeTab, setActiveTab ] = useState( 'basic' );
	const [ formName, setFormName ] = useState( '' );
	const [ formStatus, setFormStatus ] = useState( 'draft' );
	const [ togglingStatus, setTogglingStatus ] = useState( false );
	const [ formFields, setFormFields ] = useState( [] );
	const [ formSettings, setFormSettings ] = useState( {
		submitLabel: __( 'Submit', 'formii' ),
		confirmationMessage: __( 'Please confirm your submission.', 'formii' ),
		enableConfirmation: true,
		enableAutoReply: false,
		autoReplySubject: '',
		autoReplyHeading: '',
		autoReplyBody: '',
		autoReplyClosing: '',
		adminEmail: '',
		adminSubject: '',
		adminCc: '',
		adminBcc: '',
		redirectUrl: '',
	} );
	const [ thanksPageSettings, setThanksPageSettings ] = useState( {
		thanksPageType: 'message',
		thanksPageUrl: '',
		thanksPageMessage: __( 'Thank you for your inquiry.', 'formii' ),
	} );
	// form_config のうち fields・settings 以外の最上位キー（Formii Pro の受付期間・定員
	// availability など）。保存時に書き戻さないと、保存のたびに消えてしまう。
	const [ extraConfig, setExtraConfig ] = useState( {} );

	// 同意確認の案内を閉じたかどうか。閉じたらタブの横の小さなボタンだけを残す。
	// 見る人ごとの表示の好みなので、フォームごとにブラウザへ覚えておく。
	const consentNoticeKey = `formii_consent_notice_collapsed_${ formId }`;
	const [ consentNoticeCollapsed, setConsentNoticeCollapsed ] = useState(
		() => {
			try {
				return window.localStorage.getItem( consentNoticeKey ) === '1';
			} catch {
				return false;
			}
		}
	);
	// 開閉したあと、消えたボタンの代わりにどこへフォーカスを移すか。
	const consentFocusRef = useRef( null );
	const consentBadgeRef = useRef( null );
	const consentNoticeRef = useRef( null );
	const toggleConsentNotice = ( collapsed ) => {
		try {
			if ( collapsed ) {
				window.localStorage.setItem( consentNoticeKey, '1' );
			} else {
				window.localStorage.removeItem( consentNoticeKey );
			}
		} catch {
			// 覚えられなくても、この画面の開閉はできる。
		}
		consentFocusRef.current = collapsed ? 'badge' : 'notice';
		setConsentNoticeCollapsed( collapsed );
	};
	useEffect( () => {
		const target =
			consentFocusRef.current === 'badge'
				? consentBadgeRef.current
				: consentNoticeRef.current;
		if ( consentFocusRef.current && target ) {
			target.focus();
		}
		consentFocusRef.current = null;
	}, [ consentNoticeCollapsed ] );

	// 編集バーの高さを CSS 変数 --formii-editor-bar-h に入れる。
	// フィールドタブの左右の列は、この高さの下に sticky で留まる。バーは画面幅で折り返して高さが変わるため測る。
	const editorBarObserverRef = useRef( null );
	const editorBarRef = useCallback( ( node ) => {
		editorBarObserverRef.current?.disconnect();
		editorBarObserverRef.current = null;
		if ( ! node || typeof window.ResizeObserver !== 'function' ) {
			return;
		}
		const page = node.parentElement;
		const observer = new window.ResizeObserver( () => {
			page?.style.setProperty(
				'--formii-editor-bar-h',
				`${ node.offsetHeight }px`
			);
		} );
		observer.observe( node );
		editorBarObserverRef.current = observer;
	}, [] );

	const nameInputRef = useRef( null );
	const originalRef = useRef( null );
	const formBuilderRef = useRef( null );

	// 編集画面のタブ（設定・フィールド・プレビュー）。
	const tabRefs = useRef( {} );
	const editorTabs = [
		{ key: 'basic', icon: 'fa-gear', label: __( 'Settings', 'formii' ) },
		{ key: 'fields', icon: 'fa-list', label: __( 'Fields', 'formii' ) },
		{ key: 'preview', icon: 'fa-eye', label: __( 'Preview', 'formii' ) },
	];

	/**
	 * タブの並びでのキー操作。左右の矢印で隣へ、Home・End で端へ移り、移った先を選ぶ。
	 *
	 * @param {KeyboardEvent} event キーボードイベント
	 */
	const handleTabKeyDown = ( event ) => {
		const keys = editorTabs.map( ( tab ) => tab.key );
		const current = keys.indexOf( activeTab );
		let next;
		switch ( event.key ) {
			case 'ArrowRight':
				next = ( current + 1 ) % keys.length;
				break;
			case 'ArrowLeft':
				next = ( current - 1 + keys.length ) % keys.length;
				break;
			case 'Home':
				next = 0;
				break;
			case 'End':
				next = keys.length - 1;
				break;
			default:
				return;
		}
		event.preventDefault();
		setActiveTab( keys[ next ] );
		tabRefs.current[ keys[ next ] ]?.focus();
	};

	/**
	 * タブの中身（tabpanel）の属性。選ばれていない中身は hidden にして空のまま置く。
	 *
	 * @param {string} key タブのキー
	 * @return {Object} tabpanel に付ける属性
	 */
	const getTabPanelProps = ( key ) => ( {
		role: 'tabpanel',
		id: `formii-editor-panel-${ key }`,
		'aria-labelledby': `formii-editor-tab-${ key }`,
		hidden: activeTab !== key,
	} );

	const snapshotState = useCallback(
		( name, fields, settings, thanks, extra ) =>
			JSON.stringify( { name, fields, settings, thanks, extra } ),
		[]
	);

	const fetchFormData = useCallback( async () => {
		setLoading( true );
		try {
			const res = await fetchWithUserLocale(
				`${ window.formiiAdmin.restUrl }forms/${ formId }`,
				{
					headers: { 'X-WP-Nonce': window.formiiAdmin.nonce },
				}
			);
			if ( ! res.ok ) {
				throw new Error( __( 'Failed to fetch form data', 'formii' ) );
			}
			const data = await res.json();
			setForm( data );

			const name = data.name || '';
			setFormName( name );
			setFormStatus( data.status || 'draft' );

			let fields = [];
			let settings = formSettings;
			let thanks = thanksPageSettings;
			let extra = {};

			if ( data.form_config ) {
				const cfg =
					typeof data.form_config === 'string'
						? JSON.parse( data.form_config )
						: data.form_config;
				fields = cfg.fields || [];
				extra = Object.fromEntries(
					Object.entries( cfg || {} ).filter(
						( [ key ] ) => key !== 'fields' && key !== 'settings'
					)
				);
				settings = {
					submitLabel:
						cfg.settings?.submitLabel || __( 'Submit', 'formii' ),
					// 空文字は「既定の文を使う」という保存値として尊重する（公開側の
					// form-confirmation.php が空のとき既定の説明文を出す）。キーが無い
					// 古いフォームだけ、新規作成時と同じ初期値で補う。
					confirmationMessage:
						cfg.settings?.confirmationMessage ??
						__( 'Please confirm your submission.', 'formii' ),
					enableConfirmation:
						cfg.settings?.enableConfirmation !== undefined
							? cfg.settings.enableConfirmation
							: true,
					enableAutoReply: cfg.settings?.enableAutoReply || false,
					autoReplySubject: cfg.settings?.autoReplySubject || '',
					autoReplyHeading: cfg.settings?.autoReplyHeading || '',
					autoReplyBody: cfg.settings?.autoReplyBody || '',
					autoReplyClosing: cfg.settings?.autoReplyClosing || '',
					adminEmail: cfg.settings?.adminEmail || '',
					// adminSubject を持たない古い設定は、メールが使う旧キーの件名を初期値に出す
					// （保存すると adminSubject に移り、送信時の件名と画面の表示が一致する）。
					adminSubject:
						( cfg.settings?.adminSubject !== undefined
							? cfg.settings.adminSubject
							: cfg.emailNotification?.adminEmail?.subject ) ||
						'',
					adminCc: cfg.settings?.adminCc || '',
					adminBcc: cfg.settings?.adminBcc || '',
					redirectUrl: cfg.settings?.redirectUrl || '',
				};
			}
			if ( data.thanks_page ) {
				thanks = {
					thanksPageType: data.thanks_page.type || 'message',
					thanksPageUrl: data.thanks_page.url || '',
					thanksPageMessage:
						data.thanks_page.message ||
						__( 'Thank you for your inquiry.', 'formii' ),
				};
			}

			setFormFields( fields );
			setFormSettings( settings );
			setThanksPageSettings( thanks );
			setExtraConfig( extra );
			originalRef.current = snapshotState(
				name,
				fields,
				settings,
				thanks,
				extra
			);
			setSaveStatus( 'saved' );
			setError( null );
		} catch ( err ) {
			setError( err.message );
		} finally {
			setLoading( false );
		}
		// formSettings / thanksPageSettings は「取得結果に値が無いときの
		// 既定値」としてしか読んでおらず、依存に含めると保存のたびに
		// 再取得が走る。初期化時の一度きりで良いため意図的に外している。
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ formId, snapshotState ] );

	useEffect( () => {
		if ( formId ) {
			fetchFormData();
		}
	}, [ formId, fetchFormData ] );

	const displayedFields =
		isTourActive && formFields.length === 0 ? DUMMY_FIELDS : formFields;

	/* ツアー開始時に rAF 1フレーム後にタブを切り替え（位置計算と同フレームを避ける） */
	useEffect( () => {
		if ( ! isTourActive ) {
			return;
		}
		const raf = requestAnimationFrame( () => setActiveTab( 'fields' ) );
		return () => cancelAnimationFrame( raf );
	}, [ isTourActive ] );

	/* dirty state tracking */
	useEffect( () => {
		if ( ! originalRef.current ) {
			return;
		}
		const current = snapshotState(
			formName,
			formFields,
			formSettings,
			thanksPageSettings,
			extraConfig
		);
		setSaveStatus( current === originalRef.current ? 'saved' : 'dirty' );
	}, [
		formName,
		formFields,
		formSettings,
		thanksPageSettings,
		extraConfig,
		snapshotState,
	] );

	const handleSaveForm = async () => {
		// 編集パネルの変更は入力のたびに formFields へ反映済みなので、そのまま保存する。
		const fieldsToSave = formFields;
		const configToSave = {
			...extraConfig,
			fields: fieldsToSave,
			settings: formSettings,
		};

		// 差し込まれた設定欄（Formii Pro の受付期間・定員など）の入力に誤りがあれば保存しない。
		const panelErrors = validateFormSettingsPanels(
			configToSave,
			window.formiiAdmin?.plan || {}
		);
		if ( panelErrors.length > 0 ) {
			setError( panelErrors.join( ' ' ) );
			setActiveTab( 'basic' );
			return;
		}

		// 管理者通知の CC・BCC に形式の合わないアドレスがあれば保存しない
		// （サーバー側は合わないアドレスを捨てて保存するため、黙って消えるのを防ぐ）。
		const invalidCopyAddresses = [
			...findInvalidEmails( formSettings.adminCc ),
			...findInvalidEmails( formSettings.adminBcc ),
		];
		if ( invalidCopyAddresses.length > 0 ) {
			setError(
				sprintf(
					/* translators: %s: 形式の合わないメールアドレス（カンマ区切り） */
					__( 'Check the CC/BCC email addresses: %s', 'formii' ),
					invalidCopyAddresses.join( ', ' )
				)
			);
			setActiveTab( 'basic' );
			return;
		}

		setSaving( true );
		setSaveStatus( 'saving' );
		setError( null );
		try {
			const res = await fetchWithUserLocale(
				`${ window.formiiAdmin.restUrl }forms/${ formId }`,
				{
					method: 'PUT',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': window.formiiAdmin.nonce,
					},
					body: JSON.stringify( {
						name: formName,
						form_config: configToSave,
						// サンクスページ設定は Formii_Thanks_Page_Settings へ別保存される。
						// update_form が受け取る { type, url, message } 形式で送る。
						thanks_page: {
							type: thanksPageSettings.thanksPageType,
							url: thanksPageSettings.thanksPageUrl,
							message: thanksPageSettings.thanksPageMessage,
						},
					} ),
				}
			);
			if ( ! res.ok ) {
				// サーバが返した理由（例: 使えない型の名前）を優先して表示する。
				const reason = await readErrorMessage( res );
				throw new Error(
					reason ||
						__(
							'Could not save. Your changes are still here — try again.',
							'formii'
						)
				);
			}
			originalRef.current = snapshotState(
				formName,
				fieldsToSave,
				formSettings,
				thanksPageSettings,
				extraConfig
			);
			setSaveStatus( 'saved' );
			setSavedAt( new Date() );
		} catch ( err ) {
			setError( err.message );
			setSaveStatus( 'dirty' );
		} finally {
			setSaving( false );
		}
	};

	const handleToggleStatus = async () => {
		const next = formStatus === 'published' ? 'draft' : 'published';
		setTogglingStatus( true );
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
				// サーバが返した理由を優先して表示する。
				const reason = await readErrorMessage( res );
				throw new Error(
					reason || __( 'Failed to update status', 'formii' )
				);
			}
			setFormStatus( next );
		} catch ( err ) {
			setError( err.message );
		} finally {
			setTogglingStatus( false );
		}
	};

	/** リンクが足りない同意確認の項目へ、サイトのポリシーページの URL を入れる */
	const handleUseSitePolicy = () => {
		const applyUrl = ( fields ) =>
			fields.map( ( field ) =>
				isConsentMissingPolicyLink( field )
					? {
							...field,
							privacyUrl: window.formiiAdmin.privacyPolicyUrl,
						}
					: field
			);
		if ( formBuilderRef.current ) {
			formBuilderRef.current.updateFields( applyUrl );
		} else {
			setFormFields( applyUrl );
		}
	};

	/** ショートコードをクリップボードへコピー */
	const handleCopyShortcode = () => {
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( `[formii_form id="${ formId }"]` );
		}
	};

	if ( loading ) {
		// 読み込み中も編集バーとタブの枠は出したままにし、本文だけを
		// スケルトンにする（B-12）。フォーム名や保存状態はまだ無いため、
		// 操作できない骨組みだけを描画する。
		return (
			<div className="formii-admin formii-editor-page">
				<div className="formii-editor-bar" aria-hidden="true">
					<div className="formii-editor-bar__left" />
					<div className="formii-editor-bar__actions" />
				</div>
				<nav className="formii-editor-tabs" aria-hidden="true">
					<span className="formii-editor-tabs__tab">
						{ __( 'Basic', 'formii' ) }
					</span>
					<span className="formii-editor-tabs__tab">
						{ __( 'Fields', 'formii' ) }
					</span>
					<span className="formii-editor-tabs__tab">
						{ __( 'Preview', 'formii' ) }
					</span>
				</nav>
				<div className="formii-editor-content">
					<FormiiSkeleton
						variant="card"
						label={ __( 'Loading form', 'formii' ) }
					/>
				</div>
			</div>
		);
	}

	if ( error && ! form ) {
		return (
			<div className="formii-admin">
				<div
					className="formii-notice formii-notice--error"
					role="alert"
				>
					<i
						className="fa-solid fa-circle-exclamation"
						aria-hidden="true"
					/>
					{ error }
				</div>
			</div>
		);
	}

	if ( ! form ) {
		return (
			<div className="formii-admin">
				<div className="formii-notice formii-notice--warning">
					<i
						className="fa-solid fa-triangle-exclamation"
						aria-hidden="true"
					/>
					{ __( 'Form not found', 'formii' ) }
				</div>
			</div>
		);
	}

	const consentFieldMissingLink = formFields.find(
		isConsentMissingPolicyLink
	);

	return (
		<div className="formii-admin formii-editor-page">
			{ /* スポットライトツアー — 初回訪問時に自動表示、ヘルプボタンで再表示 */ }
			<SpotlightTour
				steps={ BUILDER_TOUR_STEPS }
				page="builder"
				forceShow={ tutorialOpen }
				onShow={ () => setIsTourActive( true ) }
				onClose={ () => {
					setIsTourActive( false );
					setTutorialOpen( false );
				} }
			/>
			{ /* ── スティッキーエディターバー ── */ }
			<div className="formii-editor-bar" ref={ editorBarRef }>
				{ /* 左: ブレッドクラム + インラインフォーム名 */ }
				<div className="formii-editor-bar__left">
					<FormiiBreadcrumbs
						items={ [
							{
								label: __( 'Form name', 'formii' ),
								icon: 'fa-solid fa-file-lines',
							},
						] }
					/>
					<input
						ref={ nameInputRef }
						type="text"
						className="formii-editor-bar__name"
						value={ formName }
						onChange={ ( e ) => setFormName( e.target.value ) }
						aria-label={ __( 'Form name', 'formii' ) }
					/>
				</div>

				{ /* 中央: 保存状態インジケータ */ }
				<div className="formii-editor-bar__status" aria-live="polite">
					{ saveStatus === 'saving' && (
						<>
							<i
								className="fa-solid fa-spinner fa-spin"
								aria-hidden="true"
							/>
							{ __( 'Saving…', 'formii' ) }
						</>
					) }
					{ saveStatus === 'dirty' && (
						<>
							<span
								className="formii-editor-bar__dot"
								aria-hidden="true"
							/>
							{ __( 'Unsaved changes', 'formii' ) }
						</>
					) }
					{ saveStatus === 'saved' && savedAt && (
						<>
							<i
								className="fa-solid fa-circle-check"
								aria-hidden="true"
							/>
							<span aria-hidden="true">
								{ __( 'Saved', 'formii' ) }
							</span>
							{ /* スクリーンリーダー向けに文脈を補う（視覚上の表示は「Saved」のまま） */ }
							<span className="screen-reader-text">
								{ __( 'Form saved', 'formii' ) }
							</span>
						</>
					) }
				</div>

				{ /* 右: アクション */ }
				<div className="formii-editor-bar__actions">
					<FormiiButton
						variant="ghost"
						icon="fa-solid fa-circle-question"
						onClick={ () => {
							// 成否によらずツアーは開く。リセットに失敗しても
							// 案内が見られなくなる方が困るため。
							restFetch( 'tutorial/reset', {
								method: 'POST',
								params: { page: 'builder' },
							} ).finally( () => setTutorialOpen( true ) );
						} }
					>
						{ /* スマホでは文字を隠してアイコンだけにする（読み上げには残す） */ }
						<span className="formii-editor-bar__btn-label">
							{ __( 'Help', 'formii' ) }
						</span>
					</FormiiButton>
					{ error && (
						<span
							className="formii-editor-bar__error"
							title={ error }
						>
							<i
								className="fa-solid fa-circle-exclamation"
								aria-hidden="true"
							/>
							{ /* 失敗の理由（サーバの message）をそのまま表示する */ }
							{ error }
						</span>
					) }
					<FormiiButton
						variant="ghost"
						icon="fa-solid fa-arrow-left"
						onClick={ () => {
							window.location.href = `${ window.formiiAdmin.adminUrl }admin.php?page=formii-form-builder`;
						} }
					>
						<span className="formii-editor-bar__btn-label">
							{ __( 'Back to forms', 'formii' ) }
						</span>
					</FormiiButton>
					<FormiiButton
						variant="primary"
						className={ `formii-editor-bar__save${
							saveStatus === 'dirty' && ! saving
								? ' formii-save-pulse'
								: ''
						}` }
						icon={
							saving
								? 'fa-solid fa-spinner fa-spin'
								: 'fa-solid fa-floppy-disk'
						}
						onClick={ handleSaveForm }
						disabled={ saving || saveStatus === 'saved' }
					>
						{ saving
							? __( 'Saving…', 'formii' )
							: __( 'Save Form', 'formii' ) }
					</FormiiButton>
				</div>
			</div>

			{ /* ── タブナビ ── */ }
			<nav
				className="formii-editor-tabs"
				aria-label={ __( 'Editor sections', 'formii' ) }
			>
				{ /* WAI-ARIA のタブ。左右の矢印キー・Home・End で移り、選ばれていないタブは Tab キーで止まらない。
				     畳んだ同意確認のボタンはタブではないため、tablist の外に置く。 */ }
				<div
					className="formii-editor-tabs__list"
					role="tablist"
					aria-label={ __( 'Editor sections', 'formii' ) }
				>
					{ editorTabs.map( ( tab ) => {
						const selected = activeTab === tab.key;
						return (
							<button
								key={ tab.key }
								type="button"
								ref={ ( el ) => {
									tabRefs.current[ tab.key ] = el;
								} }
								id={ `formii-editor-tab-${ tab.key }` }
								role="tab"
								aria-selected={ selected }
								aria-controls={ `formii-editor-panel-${ tab.key }` }
								tabIndex={ selected ? 0 : -1 }
								className={ `formii-editor-tabs__tab${
									selected
										? ' formii-editor-tabs__tab--active'
										: ''
								}` }
								onClick={ () => setActiveTab( tab.key ) }
								onKeyDown={ handleTabKeyDown }
							>
								<i
									className={ `fa-solid ${ tab.icon }` }
									aria-hidden="true"
								/>
								{ tab.label }
							</button>
						);
					} ) }
				</div>
				{ consentFieldMissingLink &&
					! isTourActive &&
					consentNoticeCollapsed && (
						<button
							type="button"
							ref={ consentBadgeRef }
							className="formii-editor-tabs__notice-badge"
							aria-expanded="false"
							onClick={ () => toggleConsentNotice( false ) }
						>
							<i
								className="fa-solid fa-triangle-exclamation"
								aria-hidden="true"
							/>
							{ __( 'Consent settings', 'formii' ) }
						</button>
					) }
			</nav>

			{ /* ── タブコンテンツ ── */ }
			<div className="formii-editor-content">
				{ consentFieldMissingLink &&
					! isTourActive &&
					! consentNoticeCollapsed && (
						<ConsentPolicyNotice
							ref={ consentNoticeRef }
							onDismiss={ () => toggleConsentNotice( true ) }
							sitePolicyUrl={
								window.formiiAdmin?.privacyPolicyUrl || ''
							}
							privacySettingsUrl={
								window.formiiAdmin?.privacySettingsUrl || ''
							}
							onUseSitePolicy={ handleUseSitePolicy }
							onEditField={ () => {
								setActiveTab( 'fields' );
								setEditFieldRequest(
									consentFieldMissingLink.id
								);
							} }
						/>
					) }
				<div { ...getTabPanelProps( 'basic' ) }>
					{ activeTab === 'basic' && (
						<div className="formii-editor-settings-layout">
							{ /* メインカラム: 設定フォーム */ }
							<div className="formii-editor-settings-layout__main">
								<FormSettings
									formSettings={ formSettings }
									onSettingsChange={ setFormSettings }
									formConfig={ {
										...extraConfig,
										fields: formFields,
										settings: formSettings,
									} }
									onConfigChange={ ( patch ) =>
										setExtraConfig( ( prev ) => ( {
											...prev,
											...patch,
										} ) )
									}
									plan={ window.formiiAdmin?.plan || {} }
									formId={ formId }
									afterSubmit={
										<ThanksPageSettings
											thanksPageType={
												thanksPageSettings.thanksPageType
											}
											thanksPageUrl={
												thanksPageSettings.thanksPageUrl
											}
											thanksPageMessage={
												thanksPageSettings.thanksPageMessage
											}
											onSettingsChange={
												setThanksPageSettings
											}
										/>
									}
								/>
								<p className="formii-form-settings__hint">
									{ __(
										'Settings will not be applied until you click the Save button',
										'formii'
									) }
								</p>
							</div>

							{ /* 右カラム: フォームサマリー + ヒント */ }
							<aside
								className="formii-editor-settings-layout__aside"
								aria-label={ __( 'Form summary', 'formii' ) }
							>
								<div className="formii-settings-aside">
									{ /* 公開ステータス */ }
									<div className="formii-settings-aside__section">
										<h3 className="formii-settings-aside__section-title">
											<i
												className="fa-solid fa-toggle-on"
												aria-hidden="true"
											/>
											{ __(
												'Publication Status',
												'formii'
											) }
										</h3>
										<div className="formii-status-panel">
											<button
												type="button"
												className={ `formii-form-card__status formii-form-card__status--${
													formStatus === 'published'
														? 'published'
														: 'draft'
												}` }
												onClick={ handleToggleStatus }
												disabled={ togglingStatus }
												aria-pressed={
													formStatus === 'published'
												}
											>
												{ togglingStatus ? (
													<i
														className="fa-solid fa-spinner fa-spin"
														aria-hidden="true"
													/>
												) : (
													<i
														className={
															formStatus ===
															'published'
																? 'fa-solid fa-circle-check'
																: 'fa-regular fa-circle'
														}
														aria-hidden="true"
													/>
												) }
												{ formStatus === 'published'
													? __( 'Active', 'formii' )
													: __( 'Draft', 'formii' ) }
											</button>
											<p className="formii-status-panel__desc">
												{ formStatus === 'published'
													? __(
															'This form is publicly visible and accepting submissions.',
															'formii'
														)
													: __(
															'This form is hidden from visitors and not accepting submissions. Only administrators can preview it.',
															'formii'
														) }
											</p>
										</div>
									</div>

									{ /* ショートコード */ }
									<div className="formii-settings-aside__section">
										<h3 className="formii-settings-aside__section-title">
											<i
												className="fa-solid fa-code"
												aria-hidden="true"
											/>
											{ __( 'Shortcode', 'formii' ) }
										</h3>
										<div className="formii-status-panel">
											{ /*
											 * クリックでコピーできる要素なので、role を
											 * 被せるのではなく本物の button にする。
											 * これだけで Enter / Space・フォーカス移動が
											 * ブラウザ標準の挙動として手に入る。
											 */ }
											<button
												type="button"
												className="formii-status-panel__shortcode"
												aria-label={ __(
													'Copy shortcode',
													'formii'
												) }
												onClick={ handleCopyShortcode }
											>
												<code>
													{ `[formii_form id="${ formId }"]` }
												</code>
											</button>
											<p className="formii-status-panel__desc">
												{ __(
													'Paste this shortcode into any page or post to embed the form.',
													'formii'
												) }
											</p>
										</div>
									</div>

									{ asideSections.map( ( section ) => (
										<Fragment key={ section.id }>
											{ section.render( {
												formId,
												formTitle: formName,
												formStatus,
												isDirty: saveStatus !== 'saved',
												plan: window.formiiAdmin.plan,
											} ) }
										</Fragment>
									) ) }

									{ /* フォームサマリー */ }
									<div className="formii-settings-aside__section">
										<h3 className="formii-settings-aside__section-title">
											<i
												className="fa-solid fa-chart-simple"
												aria-hidden="true"
											/>
											{ __( 'Form Summary', 'formii' ) }
										</h3>
										<dl className="formii-settings-aside__summary">
											<div className="formii-settings-aside__summary-row">
												<dt>
													{ __( 'Fields', 'formii' ) }
												</dt>
												<dd>
													<span className="formii-settings-aside__badge">
														{ formFields.length }
													</span>
												</dd>
											</div>
											<div className="formii-settings-aside__summary-row">
												<dt>
													{ __(
														'Submit text',
														'formii'
													) }
												</dt>
												<dd className="formii-settings-aside__summary-val">
													{ formSettings.submitLabel ||
														__(
															'Submit',
															'formii'
														) }
												</dd>
											</div>
											<div className="formii-settings-aside__summary-row">
												<dt>
													{ __(
														'Auto-reply',
														'formii'
													) }
												</dt>
												<dd>
													{ formSettings.enableAutoReply ? (
														<span className="formii-settings-aside__pill formii-settings-aside__pill--on">
															{ __(
																'On',
																'formii'
															) }
														</span>
													) : (
														<span className="formii-settings-aside__pill formii-settings-aside__pill--off">
															{ __(
																'Off',
																'formii'
															) }
														</span>
													) }
												</dd>
											</div>
										</dl>
									</div>

									{ /* ヒント */ }
									<div className="formii-settings-aside__section">
										<h3 className="formii-settings-aside__section-title">
											<i
												className="fa-solid fa-lightbulb"
												aria-hidden="true"
											/>
											{ __( 'Tips', 'formii' ) }
										</h3>
										<ul className="formii-settings-aside__tips">
											<li className="formii-settings-aside__tip">
												<i
													className="fa-solid fa-envelope"
													aria-hidden="true"
												/>
												<span>
													{ __(
														'Add a notification email to receive inquiries instantly.',
														'formii'
													) }
												</span>
											</li>
											<li className="formii-settings-aside__tip">
												<i
													className="fa-solid fa-circle-check"
													aria-hidden="true"
												/>
												<span>
													{ __(
														'Enable the confirmation screen to let users review before submitting.',
														'formii'
													) }
												</span>
											</li>
											<li className="formii-settings-aside__tip">
												<i
													className="fa-solid fa-list"
													aria-hidden="true"
												/>
												<span>
													{ __(
														'Switch to the Fields tab to add or reorder form fields.',
														'formii'
													) }
												</span>
											</li>
										</ul>
									</div>
								</div>
							</aside>
						</div>
					) }
				</div>

				<div { ...getTabPanelProps( 'fields' ) }>
					{ activeTab === 'fields' && (
						<FormBuilder
							ref={ formBuilderRef }
							editFieldRequest={ editFieldRequest }
							onEditFieldRequestHandled={ () =>
								setEditFieldRequest( null )
							}
							fields={ displayedFields }
							isTourActive={ isTourActive }
							onFieldsChange={ ( newFields ) => {
								if ( isTourActive && formFields.length === 0 ) {
									return;
								}
								setFormFields( newFields );
							} }
						/>
					) }
				</div>

				<div { ...getTabPanelProps( 'preview' ) }>
					{ activeTab === 'preview' && (
						<div className="formii-editor-preview-wrap">
							<FormPreview
								fields={ formFields }
								formSettings={ formSettings }
							/>
						</div>
					) }
				</div>
			</div>
		</div>
	);
};

export default FormEditorPage;
