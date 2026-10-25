/**
 * FormiiSaveBar — Phase 15 スティッキー保存バー
 *
 * @package
 * @license   https://www.gnu.org/licenses/gpl-2.0.html GPL v2 or later
 */

import React from 'react';
import { __ } from '@wordpress/i18n';
import FormiiButton from './Button';

/**
 * @param {Object}   props
 * @param {boolean}  props.dirty    未保存の変更がある場合 true
 * @param {boolean}  [props.saving] 保存中の場合 true
 * @param {boolean}  [props.saved]  保存直後の場合 true（完了メッセージを表示する）
 * @param {Function} props.onReset  元に戻す
 * @param {Function} props.onSave   保存実行
 */
export default function FormiiSaveBar( {
	dirty,
	saving,
	saved,
	onReset,
	onSave,
} ) {
	// 保存直後は同じ位置に完了メッセージを出す。再編集したら未保存表示を優先する。
	if ( saved && ! dirty && ! saving ) {
		return (
			<div
				className="formii-save-bar formii-save-bar--saved"
				role="status"
			>
				<div className="formii-save-bar__indicator">
					<i
						className="fa-solid fa-circle-check"
						aria-hidden="true"
					/>
					{ __( 'Settings saved', 'formii' ) }
				</div>
			</div>
		);
	}

	if ( ! dirty && ! saving ) {
		return null;
	}

	return (
		<div className="formii-save-bar" role="status">
			<div className="formii-save-bar__indicator">
				<i
					className="fa-solid fa-circle-exclamation"
					aria-hidden="true"
				/>
				{ formiiAdmin?.i18n?.unsavedChanges ??
					__( 'You have unsaved changes', 'formii' ) }
			</div>
			<div className="formii-save-bar__actions">
				<FormiiButton
					variant="ghost"
					icon="fa-solid fa-rotate-left"
					onClick={ onReset }
					disabled={ saving }
				>
					{ formiiAdmin?.i18n?.revert ?? __( 'Revert', 'formii' ) }
				</FormiiButton>
				<FormiiButton
					variant="primary"
					icon={
						saving
							? 'fa-solid fa-spinner fa-spin'
							: 'fa-solid fa-floppy-disk'
					}
					onClick={ onSave }
					disabled={ saving }
				>
					{ saving
						? ( formiiAdmin?.i18n?.saving ??
							__( 'Saving…', 'formii' ) )
						: ( formiiAdmin?.i18n?.saveChanges ??
							__( 'Save changes', 'formii' ) ) }
				</FormiiButton>
			</div>
		</div>
	);
}
