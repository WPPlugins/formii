/**
 * 同意確認のポリシーリンクを設定する案内
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import { forwardRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { FormiiButton } from '../ui';

/**
 * ref は閉じるボタンに付ける。畳んだ状態から開いたとき、ここへフォーカスを戻すため。
 */
const ConsentPolicyNotice = forwardRef( function ConsentPolicyNoticeInner(
	{
		sitePolicyUrl,
		privacySettingsUrl,
		onUseSitePolicy,
		onEditField,
		onDismiss,
	},
	ref
) {
	let guidance;
	if ( sitePolicyUrl ) {
		guidance = __(
			"Link to this site's Privacy Policy page, or review the consent field.",
			'formii'
		);
	} else if ( privacySettingsUrl ) {
		guidance = __(
			'Set and publish a Privacy Policy page, then reload this screen, or review the consent field.',
			'formii'
		);
	} else {
		guidance = __(
			'Enter a privacy policy URL in the consent field, or change its consent text.',
			'formii'
		);
	}
	return (
		<div
			className="formii-notice formii-notice--warning formii-consent-policy-notice"
			role="note"
		>
			<i
				className="fa-solid fa-triangle-exclamation"
				aria-hidden="true"
			/>
			<div className="formii-notice__message">
				<p>
					{ __(
						'The consent field has no link to a privacy policy, so visitors cannot read it before agreeing.',
						'formii'
					) }
				</p>
				<p>{ guidance }</p>
				<div className="formii-notice__actions">
					{ sitePolicyUrl && (
						<FormiiButton
							variant="secondary"
							type="button"
							onClick={ onUseSitePolicy }
							icon="fa-solid fa-link"
						>
							{ __(
								"Use this site's Privacy Policy page",
								'formii'
							) }
						</FormiiButton>
					) }
					{ ! sitePolicyUrl && privacySettingsUrl && (
						<a
							className="formii-btn formii-btn--secondary"
							href={ privacySettingsUrl }
							target="_blank"
							rel="noopener noreferrer"
						>
							<i
								className="fa-solid fa-arrow-up-right-from-square"
								aria-hidden="true"
							/>
							{ __( 'Open Privacy Settings', 'formii' ) }
						</a>
					) }
					<FormiiButton
						variant="secondary"
						type="button"
						onClick={ onEditField }
						icon="fa-solid fa-pen-to-square"
					>
						{ __( 'Edit consent field', 'formii' ) }
					</FormiiButton>
				</div>
			</div>
			{ onDismiss && (
				<button
					type="button"
					ref={ ref }
					className="formii-notice__dismiss"
					onClick={ onDismiss }
					aria-label={ __( 'Collapse this notice', 'formii' ) }
				>
					<i className="fa-solid fa-xmark" aria-hidden="true" />
				</button>
			) }
		</div>
	);
} );

export default ConsentPolicyNotice;
