/**
 * 設定ページコンポーネント — Formii（無料コア）
 *
 * 無料コアでは基本設定（送信者情報・通知）とメールクレジットの表示切り替えを提供する。
 * reCAPTCHA / スパム対策 / カスタムステータス管理は Formii Pro が
 * 独自の設定 UI を注入して提供する。
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import { useState, useEffect, useSyncExternalStore } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	FormiiPageHero,
	FormiiSection,
	FormiiRow,
	FormiiInput,
	FormiiToggle,
	FormiiSaveBar,
	FormiiSectionNav,
	FormiiTwoColumnLayout,
	FormiiSkeleton,
} from '../components/ui';
import {
	getSettingsTabs,
	subscribe as subscribeSettingsTabs,
	getVersion as getSettingsTabsVersion,
} from '../data/settingsTabs';
import { fetchWithUserLocale } from '../utils/userLocale';

const DEFAULT_SETTINGS = {
	sender_email: '',
	sender_name: '',
	admin_email: '',
	enable_notifications: true,
	email_show_branding: false,
	store_sender_technical_info: false,
};

// 保存完了メッセージの表示時間（ミリ秒）
const SAVED_NOTICE_MS = 4000;

const SettingsPage = () => {
	const [ settings, setSettings ] = useState( DEFAULT_SETTINGS );
	const [ original, setOriginal ] = useState( DEFAULT_SETTINGS );
	const [ loading, setLoading ] = useState( true );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ saved, setSaved ] = useState( false );
	const [ activeTab, setActiveTab ] = useState( 'basic' );

	// Formii Pro が registerSettingsTab で追加したタブ（reCAPTCHA/スパム/ステータス管理）。
	useSyncExternalStore( subscribeSettingsTabs, getSettingsTabsVersion );
	const proTabs = getSettingsTabs();

	const dirty = JSON.stringify( settings ) !== JSON.stringify( original );

	useEffect( () => {
		fetchSettings();
	}, [] );

	// 保存完了の表示は数秒で消す
	useEffect( () => {
		if ( ! saved ) {
			return;
		}
		const timer = setTimeout( () => setSaved( false ), SAVED_NOTICE_MS );
		return () => clearTimeout( timer );
	}, [ saved ] );

	const fetchSettings = async () => {
		try {
			setLoading( true );
			setError( null );
			const response = await fetchWithUserLocale(
				`${ window.formiiAdmin.restUrl }settings`,
				{
					headers: { 'X-WP-Nonce': window.formiiAdmin.nonce },
				}
			);

			if ( ! response.ok ) {
				throw new Error( __( 'Failed to fetch settings', 'formii' ) );
			}

			const data = await response.json();
			// 無料コアが管理する基本キーのみを取り込む（Pro のキーには触れない）
			const normalized = {
				sender_email: data.sender_email || '',
				sender_name: data.sender_name || '',
				admin_email: data.admin_email || '',
				enable_notifications: data.enable_notifications !== false,
				// メールクレジット: 保存値優先、無ければ非表示（既定オフ。WP.org ガイドライン 10）。
				email_show_branding:
					typeof data.email_show_branding === 'boolean'
						? data.email_show_branding
						: false,
				// IP・User-Agent の保存: 保存値優先、無ければ保存しない（既定オフ。#102）
				store_sender_technical_info:
					typeof data.store_sender_technical_info === 'boolean'
						? data.store_sender_technical_info
						: false,
			};

			setSettings( normalized );
			setOriginal( normalized );
		} catch ( err ) {
			setError( err.message );
		} finally {
			setLoading( false );
		}
	};

	const handleSave = async () => {
		// 不正な形式のメールアドレスは保存前に止める（サーバー側でも 400 で拒否する）
		const invalidEmail = [
			settings.sender_email,
			settings.admin_email,
		].some(
			( value ) =>
				value.trim() !== '' &&
				! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( value.trim() )
		);
		if ( invalidEmail ) {
			setError( __( 'Please enter a valid email address', 'formii' ) );
			return;
		}

		try {
			setSaving( true );
			setError( null );
			setSaved( false );
			const response = await fetchWithUserLocale(
				`${ window.formiiAdmin.restUrl }settings`,
				{
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': window.formiiAdmin.nonce,
					},
					body: JSON.stringify( settings ),
				}
			);

			if ( ! response.ok ) {
				// サーバーが理由（形式エラーなど）を返した場合はそれを表示する
				const body = await response.json().catch( () => ( {} ) );
				throw new Error(
					body?.message || __( 'Failed to save settings', 'formii' )
				);
			}

			setOriginal( settings );
			setSaved( true );
		} catch ( err ) {
			setError( err.message );
		} finally {
			setSaving( false );
		}
	};

	const handleReset = () => setSettings( original );

	const set = ( key, value ) =>
		setSettings( ( prev ) => ( { ...prev, [ key ]: value } ) );

	// 読み込み中も画面を丸ごとスピナーへ差し替えない。
	// 見出し・左ナビ・枠は残したまま、本文領域だけをスケルトンにする（B-12）。
	// 全画面差し替えは、戻ってきたときに視線の位置とフォーカスを失わせる。

	// 基本設定タブの中身。
	const basicTab = (
		<>
			<FormiiSection
				icon="fa-solid fa-envelope"
				title={ __( 'Basic Settings', 'formii' ) }
				caption={ __(
					'Configure sender information and notification preferences.',
					'formii'
				) }
			>
				<FormiiRow
					label={ __( 'Sender Email Address', 'formii' ) }
					help={ __(
						'Sender email address for form submissions',
						'formii'
					) }
				>
					<FormiiInput
						type="email"
						id="formii-sender-email"
						aria-label={ __( 'Sender Email Address', 'formii' ) }
						value={ settings.sender_email }
						onChange={ ( e ) =>
							set( 'sender_email', e.target.value )
						}
					/>
				</FormiiRow>

				<FormiiRow label={ __( 'Sender Name', 'formii' ) }>
					<FormiiInput
						type="text"
						id="formii-sender-name"
						aria-label={ __( 'Sender Name', 'formii' ) }
						value={ settings.sender_name }
						onChange={ ( e ) =>
							set( 'sender_name', e.target.value )
						}
					/>
				</FormiiRow>

				<FormiiRow
					label={ __( 'Admin Email Address', 'formii' ) }
					help={ __(
						'Destination for inquiry notifications',
						'formii'
					) }
				>
					<FormiiInput
						type="email"
						id="formii-admin-email"
						aria-label={ __( 'Admin Email Address', 'formii' ) }
						value={ settings.admin_email }
						onChange={ ( e ) =>
							set( 'admin_email', e.target.value )
						}
					/>
				</FormiiRow>

				<FormiiRow
					className="formii-row--toggle"
					label={ __( 'Notifications', 'formii' ) }
					help={ __(
						'Send email notification to admin when inquiry is received',
						'formii'
					) }
				>
					<FormiiToggle
						checked={ settings.enable_notifications }
						onChange={ ( val ) =>
							set( 'enable_notifications', val )
						}
						aria-label={ __(
							'Enable email notifications',
							'formii'
						) }
					/>
				</FormiiRow>
			</FormiiSection>

			{ /* 送信者の IP・User-Agent の保存は全プランで利用者が選ぶ。既定はオフ（#102） */ }
			<FormiiSection
				icon="fa-solid fa-user-shield"
				title={ __( 'Privacy', 'formii' ) }
				caption={ __(
					'Choose what Formii stores about the people who submit your forms.',
					'formii'
				) }
			>
				<FormiiRow
					className="formii-row--toggle"
					label={ __( 'Sender technical information', 'formii' ) }
					help={ __(
						"Store the sender's IP address and browser user agent with each inquiry. If you turn this on, mention it in your privacy policy.",
						'formii'
					) }
				>
					<FormiiToggle
						checked={ settings.store_sender_technical_info }
						onChange={ ( val ) =>
							set( 'store_sender_technical_info', val )
						}
						aria-label={ __(
							'Store sender IP address and user agent',
							'formii'
						) }
					/>
				</FormiiRow>
			</FormiiSection>

			{ /* メールクレジット（Powered by Formii）は全プランで利用者が選ぶ。既定はオフ（WP.org ガイドライン 10） */ }
			<FormiiSection
				icon="fa-solid fa-tag"
				title={ __( 'Branding', 'formii' ) }
				caption={ __(
					'Control the "Powered by Formii" credit in auto-reply emails.',
					'formii'
				) }
			>
				<FormiiRow
					className="formii-row--toggle"
					label={ __( 'Email credit', 'formii' ) }
					help={ __(
						'Show "Powered by Formii" in auto-reply emails',
						'formii'
					) }
				>
					<FormiiToggle
						checked={ settings.email_show_branding }
						onChange={ ( val ) =>
							set( 'email_show_branding', val )
						}
						aria-label={ __(
							'Show "Powered by Formii" in emails',
							'formii'
						) }
					/>
				</FormiiRow>
			</FormiiSection>

			<FormiiSaveBar
				dirty={ dirty }
				saving={ saving }
				saved={ saved }
				onReset={ handleReset }
				onSave={ handleSave }
			/>
		</>
	);

	// 説明文はタブ構成に合わせて出し分ける。無料コア単体は基本設定タブのみ
	// なので送信者情報・通知の説明にし、Pro 有効時（スパム対策・ステータス
	// 管理タブが増える）は各種設定を含む汎用文にする。
	const heroDescription =
		proTabs.length === 0
			? __(
					'Configure sender information and notification preferences.',
					'formii'
				)
			: __(
					'Configure basic settings, spam protection, statuses, and more.',
					'formii'
				);

	const hero = (
		<FormiiPageHero
			breadcrumbs={ [
				{
					icon: 'fa-solid fa-puzzle-piece',
					label: __( 'Formii', 'formii' ),
				},
				{ label: __( 'Settings', 'formii' ) },
			] }
			title={ __( 'Settings', 'formii' ) }
			description={ heroDescription }
		/>
	);

	const errorNotice = error && (
		<div className="formii-notice formii-notice--error" role="alert">
			<i className="fa-solid fa-circle-exclamation" aria-hidden="true" />
			{ error }
		</div>
	);

	// 基本設定（+ Pro が注入したタブ）を左ナビ付きの 2 カラムで表示する。
	// 無料コア単体でも基本設定 1 項目のナビを出し、Pro とレイアウトを揃える。
	const navItems = [
		{
			id: 'basic',
			icon: 'fa-solid fa-envelope',
			label: __( 'Basic Settings', 'formii' ),
		},
		...proTabs.map( ( tab ) => ( {
			id: tab.key,
			icon: tab.icon || 'fa-solid fa-gear',
			label: tab.label,
		} ) ),
	];

	return (
		<div className="formii-admin">
			{ errorNotice }
			{ hero }

			<FormiiTwoColumnLayout
				nav={
					<FormiiSectionNav
						items={ navItems }
						activeId={ activeTab }
						onSelect={ setActiveTab }
					/>
				}
			>
				{ loading && <FormiiSkeleton variant="card" /> }
				{ ! loading && activeTab === 'basic' && basicTab }
				{ ! loading &&
					proTabs.map( ( tab ) => {
						if ( activeTab !== tab.key ) {
							return null;
						}
						const TabComponent = tab.Component;
						return <TabComponent key={ tab.key } />;
					} ) }
			</FormiiTwoColumnLayout>
		</div>
	);
};

export default SettingsPage;
