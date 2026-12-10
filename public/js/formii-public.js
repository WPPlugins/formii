/**
 * フロントエンドJavaScript（Formii/public/js）
 *
 * @param {jQuery} $ jQueryオブジェクト
 * @package
 * @since   1.0.0
 */

( function ( $ ) {
	'use strict';

	// Pro 拡張用: 送信前フック。Formii Pro が reCAPTCHA トークン付与等のために
	// FormData を（非同期に）加工する登録ポイントを公開する。無料コアはスパム対策を
	// 持たないため、既定ではフックは登録されない。
	window.formii = window.formii || {};
	window.formii._beforeSubmitHooks = window.formii._beforeSubmitHooks || [];
	window.formii.registerBeforeSubmit = function ( fn ) {
		if ( typeof fn === 'function' ) {
			window.formii._beforeSubmitHooks.push( fn );
		}
	};

	/**
	 * 登録済みの送信前フックを順に適用し、最終的な FormData を解決する。
	 *
	 * @param {FormData} formData 送信データ
	 * @param {jQuery}   form     フォーム要素
	 * @return {Promise<FormData>} 加工後の FormData
	 */
	function applyBeforeSubmit( formData, form ) {
		const hooks =
			( window.formii && window.formii._beforeSubmitHooks ) || [];
		return hooks.reduce( function ( promise, hook ) {
			return promise.then( function ( fd ) {
				return Promise.resolve( hook( fd, form ) ).then(
					function ( result ) {
						return result || fd;
					}
				);
			} );
		}, Promise.resolve( formData ) );
	}

	/**
	 * ページ読み込み時の初期化処理
	 */
	$( document ).ready( function () {
		// エラーモーダルを初期化
		initializeErrorModal();

		// 確認画面を初期化
		initializeConfirmationScreen();

		// フォーム送信処理の初期化
		initializeFormSubmission();

		// 生年月日の日ドロップダウン動的調整（うるう年対応）
		initializeBirthdate();

		// 郵便番号のハイフン自動補完（純粋な入力整形。外部通信は行わない）
		initializePostalCodeFormat();

		// 高度なフィールド（rating/hidden/confirmation）のフロント挙動は
		// Formii Pro の公開バンドルが担当する（無料コアは高度型を持たない）。
	} );

	/**
	 * 郵便番号入力のハイフンを自動補完する。
	 *
	 * 「1234567」のように数字だけ入力されても「123-4567」に整形する。
	 * 住所オートフィル（Pro）とは独立した、外部通信を伴わない入力整形。
	 * 全角数字は半角に直してから整形する。IME で変換中は値を書き換えず、
	 * 確定（compositionend）した時点で整形する。
	 */
	function initializePostalCodeFormat() {
		$( document ).on(
			'input compositionend',
			'.formii-postal-code-input',
			function ( e ) {
				if ( e.originalEvent && e.originalEvent.isComposing ) {
					return;
				}
				formatPostalCode( this );
			}
		);
	}

	/**
	 * 郵便番号の入力欄の値を「123-4567」形式に整形する。
	 *
	 * @param {HTMLInputElement} el 郵便番号の入力欄
	 */
	function formatPostalCode( el ) {
		// 全角数字を半角に直し、数字以外を除去して最大7桁に制限
		const digits = ( el.value || '' )
			.replace( /[０-９]/g, function ( s ) {
				return String.fromCharCode( s.charCodeAt( 0 ) - 0xfee0 );
			} )
			.replace( /[^0-9]/g, '' )
			.slice( 0, 7 );
		// 3桁を超えたら「123-4567」形式にする
		const formatted =
			digits.length > 3
				? digits.slice( 0, 3 ) + '-' + digits.slice( 3 )
				: digits;
		if ( formatted !== el.value ) {
			el.value = formatted;
		}
	}

	/**
	 * 生年月日フィールドの日ドロップダウンを、選択された年・月に応じて
	 * うるう年対応で動的に生成する（不正日を選択不可にする）。
	 */
	function initializeBirthdate() {
		$( '.formii-birthdate-group' ).each( function () {
			const group = $( this );
			const daySel = group.find( '[data-formii-date-part="day"]' );
			if ( ! daySel.length ) {
				return;
			}

			const yearSel = group.find( '[data-formii-date-part="year"]' );
			const monthSel = group.find( '[data-formii-date-part="month"]' );

			const adjustDays = function () {
				const y = parseInt( yearSel.val(), 10 );
				const m = parseInt( monthSel.val(), 10 );
				let maxDay = 31;
				if ( m >= 1 && m <= 12 ) {
					const daysInMonth = [
						31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31,
					];
					maxDay = daysInMonth[ m - 1 ];
					// うるう年判定（年が選択済みのときのみ 2 月を 29 日に）
					if (
						m === 2 &&
						y &&
						( ( y % 4 === 0 && y % 100 !== 0 ) || y % 400 === 0 )
					) {
						maxDay = 29;
					}
				}
				const current = parseInt( daySel.val(), 10 );
				// 先頭の空オプションを保持して日オプションを再構築
				let html = '<option value="">--</option>';
				for ( let d = 1; d <= maxDay; d++ ) {
					html += '<option value="' + d + '">' + d + '</option>';
				}
				daySel.html( html );
				// もとの選択が有効範囲内なら維持
				if ( current && current <= maxDay ) {
					daySel.val( String( current ) );
				}
			};

			yearSel.on( 'change', adjustDays );
			monthSel.on( 'change', adjustDays );
		} );
	}

	/**
	 * エラーモーダルを初期化
	 */
	function initializeErrorModal() {
		// モーダルHTMLが存在しない場合は作成
		if ( $( '#formii-error-modal' ).length === 0 ) {
			const modalHtml = `
				<div id="formii-error-modal" class="formii-error-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="formii-error-modal-title">
					<div class="formii-error-modal">
						<div class="formii-error-modal-header">
							<span class="formii-error-modal-icon" aria-hidden="true">⚠️</span>
							<h2 id="formii-error-modal-title" class="formii-error-modal-title">${ i18nMsg(
								'errorTitle',
								'Error'
							) }</h2>
						</div>
						<div class="formii-error-modal-body" id="formii-error-modal-message">
						</div>
						<div class="formii-error-modal-footer">
							<button type="button" class="formii-error-modal-button" id="formii-error-modal-close">
								OK
							</button>
						</div>
					</div>
				</div>
			`;
			$( 'body' ).append( modalHtml );

			// 閉じるボタンのイベント
			$( '#formii-error-modal-close' ).on( 'click', function () {
				closeErrorModal();
			} );

			// オーバーレイクリックで閉じる
			$( '#formii-error-modal' ).on( 'click', function ( e ) {
				if ( e.target === this ) {
					closeErrorModal();
				}
			} );

			// Esc キーで閉じる。表示中は Tab・Shift+Tab を小窓の中に留める
			// （aria-modal="true" のため、背後のページへフォーカスを出さない）。
			$( document ).on( 'keydown', function ( e ) {
				if (
					! $( '#formii-error-modal' ).hasClass(
						'formii-modal-active'
					)
				) {
					return;
				}
				if ( e.key === 'Escape' ) {
					closeErrorModal();
					return;
				}
				if ( e.key === 'Tab' ) {
					// 小窓の中で操作できる要素は OK ボタンだけのため、そこに留める。
					e.preventDefault();
					const closeButton = document.getElementById(
						'formii-error-modal-close'
					);
					if ( closeButton ) {
						closeButton.focus();
					}
				}
			} );
		}
	}

	/**
	 * エラーモーダルを開く前にフォーカスがあった要素（閉じたときの戻し先）
	 *
	 * @type {HTMLElement|null}
	 */
	let errorModalReturnFocus = null;

	/**
	 * エラーモーダルを表示
	 *
	 * @param {string} message エラーメッセージ
	 */
	function showErrorModal( message ) {
		const modalEl = document.getElementById( 'formii-error-modal' );
		const active = modalEl ? modalEl.ownerDocument.activeElement : null;
		errorModalReturnFocus =
			active &&
			active !== document.body &&
			! $( active ).closest( '#formii-error-modal' ).length
				? active
				: null;

		$( '#formii-error-modal-message' ).text( message );
		$( '#formii-error-modal' ).addClass( 'formii-modal-active' );

		// フォーカスを閉じるボタンに移動（アクセシビリティ）
		setTimeout( function () {
			const closeButton = document.getElementById(
				'formii-error-modal-close'
			);
			if ( closeButton ) {
				closeButton.focus();
			}
		}, 100 );
	}

	/**
	 * エラーモーダルを閉じる
	 *
	 * 閉じたら、開く前の位置へフォーカスを戻す。その要素が非表示になっている
	 * 場合（確認画面から入力画面へ戻った場合など）は、表示中のフォームの
	 * 最初の不正な欄、なければ送信ボタンへ戻す。
	 */
	function closeErrorModal() {
		$( '#formii-error-modal' ).removeClass( 'formii-modal-active' );

		let target = errorModalReturnFocus;
		errorModalReturnFocus = null;
		if (
			! target ||
			! document.contains( target ) ||
			! $( target ).is( ':visible' )
		) {
			const form = $( '.formii-form:visible' ).first();
			target =
				form.find( '[aria-invalid="true"]:visible' ).get( 0 ) ||
				form.find( '.formii-form-submit:visible' ).get( 0 ) ||
				null;
		}
		if ( target ) {
			target.focus( { preventScroll: true } );
		}
	}

	/**
	 * 確認画面を初期化
	 */
	function initializeConfirmationScreen() {
		// 確認画面の「戻る」ボタン
		$( document ).on( 'click', '.formii-confirmation-back', function () {
			const container = $( this ).closest( '.formii-form-container' );
			hideConfirmationScreen( container );
		} );

		// 確認画面の「送信する」ボタン
		$( document ).on( 'click', '.formii-confirmation-submit', function () {
			const container = $( this ).closest( '.formii-form-container' );
			submitFormFromConfirmation( container );
		} );
	}

	/**
	 * 確認画面を表示
	 *
	 * フォーム入力画面から確認画面へ遷移します。
	 * 入力内容を確認用HTMLに変換して表示し、画面をスムーズにスクロールします。
	 *
	 * @since 1.0.0
	 * @param {jQuery} container - フォームコンテナ要素（.formii-form-containerセレクタ）
	 * @return {void}
	 *
	 * @example
	 * // フォーム送信時に確認画面を表示
	 * const container = $( this ).closest( '.formii-form-container' );
	 * showConfirmationScreen( container );
	 */
	function showConfirmationScreen( container ) {
		const form = container.find( '.formii-form' );
		const confirmationScreen = container.find(
			'.formii-confirmation-screen'
		);
		const confirmationBody = confirmationScreen.find(
			'.formii-confirmation-body'
		);

		// 入力内容を確認画面に表示
		const confirmationHtml = buildConfirmationHtml( form );
		confirmationBody.html( confirmationHtml );

		// 入力画面を非表示、確認画面を表示
		form.hide();
		confirmationScreen.show();

		// フォームコンテナ（#formii-form-{id}）の上辺をビューポート上端に合わせる。
		// 確認画面はコンテナ内にあるため、コンテナ先頭へスクロールすることで
		// 確認画面ヘッダが画面最上部に来る（長いフォームでも位置が安定する）。
		const scrollTarget = container.get( 0 );
		if ( scrollTarget ) {
			scrollTarget.scrollIntoView( {
				behavior: scrollBehavior(),
				block: 'start',
			} );
		}

		// 送信ボタンが非表示になりフォーカスが body に落ちるため、確認画面の見出しへ移す
		const title = confirmationScreen.find( '.formii-confirmation-title' );
		if ( title.length ) {
			title.attr( 'tabindex', '-1' );
			title.get( 0 ).focus( { preventScroll: true } );
		}
	}

	/**
	 * 確認画面を非表示にして入力画面に戻る
	 *
	 * 確認画面から入力画面へ遷移します。
	 * 入力済みデータは保持され、ユーザーは修正可能な状態に戻ります。
	 *
	 * @since 1.0.0
	 * @param {jQuery} container - フォームコンテナ要素（.formii-form-containerセレクタ）
	 * @return {void}
	 *
	 * @example
	 * // 「戻る」ボタンクリック時に入力画面へ戻る
	 * const container = $( this ).closest( '.formii-form-container' );
	 * hideConfirmationScreen( container );
	 */
	function hideConfirmationScreen( container ) {
		const form = container.find( '.formii-form' );
		const confirmationScreen = container.find(
			'.formii-confirmation-screen'
		);

		// 確認画面を非表示、入力画面を表示
		confirmationScreen.hide();
		form.show();

		// 入力画面の先頭にスクロール
		form.get( 0 ).scrollIntoView( {
			behavior: scrollBehavior(),
			block: 'start',
		} );

		// 「戻る」ボタンが非表示になりフォーカスが body に落ちるため、送信ボタンへ戻す
		const submitButton = form.find( '.formii-form-submit' );
		if ( submitButton.length ) {
			submitButton.get( 0 ).focus( { preventScroll: true } );
		}
	}

	/**
	 * 入力内容から確認画面用のHTMLを生成
	 *
	 * フォーム内のinput、textarea、selectフィールドから入力値を取得し、
	 * 確認画面用のHTMLテーブルを生成します。
	 * hidden、button、submitフィールドはスキップされます。
	 *
	 * @since 1.0.0
	 * @param {jQuery} form - フォーム要素（.formii-formセレクタ）
	 * @return {string} 確認画面用HTMLテーブル文字列
	 *
	 * @example
	 * // 入力内容を確認画面HTMLに変換
	 * const form = container.find( '.formii-form' );
	 * const confirmationHtml = buildConfirmationHtml( form );
	 * confirmationBody.html( confirmationHtml );
	 */
	function buildConfirmationHtml( form ) {
		let html = '<table class="formii-confirmation-table">';

		// 姓・名 / フリガナ等の複合フィールドは 1 行にまとめるため、処理済みラッパーを記録。
		const processedComposites = [];

		// 項目名を HTML に入れる前にエスケープする。.text() は実体参照を文字に戻すため、
		// 保存値の「&lt;img …&gt;」がそのままつなぐとタグになる（点検報告 低-1）。
		const labelHtml = ( $label ) =>
			$( '<div>' ).text( $label.text().trim() ).html();

		form.find( 'input, textarea, select' ).each( function () {
			const field = $( this );

			// hidden、button、submitフィールドはスキップ
			if (
				field.is( ':hidden' ) ||
				field.attr( 'type' ) === 'hidden' ||
				field.attr( 'type' ) === 'button' ||
				field.attr( 'type' ) === 'submit'
			) {
				return;
			}

			// 入力確認付きメールの「確認用再入力」欄は確認画面に出さない
			// （本入力欄のみ表示する）。
			if ( field.is( '.formii-email-confirm__retype' ) ) {
				return;
			}

			// 住所（郵便番号〜建物名の 5 入力）は 1 行の住所表記にまとめる。
			// 各入力の親ラベルは「住所」ひとつしかないため、まとめないと
			// 同じラベルの行が 5 つ並んでしまう。
			const addrGroup = field.closest(
				'[data-formii-field-type="address"]'
			)[ 0 ];
			if ( addrGroup ) {
				if ( processedComposites.indexOf( addrGroup ) !== -1 ) {
					return;
				}
				processedComposites.push( addrGroup );
				const $a = $( addrGroup );
				const addrPartVal = ( part ) =>
					(
						$a
							.find( '[data-formii-address-part="' + part + '"]' )
							.val() || ''
					).trim();
				// 都道府県〜町名・番地は続けて表記し、郵便番号と建物名だけを
				// 空白で区切る（日本の住所表記に合わせる）。
				const postal = addrPartVal( 'postal_code' );
				const mainAddr =
					addrPartVal( 'prefecture' ) +
					addrPartVal( 'city' ) +
					addrPartVal( 'town' );
				const building = addrPartVal( 'building' );
				const addrParts = [];
				if ( postal ) {
					addrParts.push( '〒' + postal );
				}
				if ( mainAddr ) {
					addrParts.push( mainAddr );
				}
				if ( building ) {
					addrParts.push( building );
				}
				if ( addrParts.length === 0 ) {
					return;
				}
				const addrLabel = $a
					.closest( '.formii-form-field' )
					.find( '.formii-form-label' )
					.clone();
				addrLabel.find( '.formii-required' ).remove();
				html += '<tr>';
				html +=
					'<th class="formii-confirmation-label">' +
					labelHtml( addrLabel ) +
					'</th>';
				html +=
					'<td class="formii-confirmation-value">' +
					$( '<div>' ).text( addrParts.join( ' ' ) ).html() +
					'</td>';
				html += '</tr>';
				return;
			}

			// 生年月日（3 セレクト）は 1 行の日付表示にまとめる。
			const bdGroup = field.closest(
				'[data-formii-field-type="birthdate"]'
			)[ 0 ];
			if ( bdGroup ) {
				if ( processedComposites.indexOf( bdGroup ) !== -1 ) {
					return;
				}
				processedComposites.push( bdGroup );
				const $g = $( bdGroup );
				const y = $g.find( '[data-formii-date-part="year"]' ).val();
				const mo = $g.find( '[data-formii-date-part="month"]' ).val();
				const d = $g.find( '[data-formii-date-part="day"]' ).val();
				if ( ! y && ! mo && ! d ) {
					return;
				}
				const fmt =
					( window.formiiPublic &&
						formiiPublic.i18n &&
						formiiPublic.i18n.birthdateFormat ) ||
					'%y-%m-%d';
				// サーバ保存値（%04d-%02d-%02d のゼロ埋め）と表示を一致させる。
				const pad = ( v, len ) => String( v ).padStart( len, '0' );
				const dateStr = fmt
					.replace( '%y', y ? pad( y, 4 ) : '' )
					.replace( '%m', mo ? pad( mo, 2 ) : '' )
					.replace( '%d', d ? pad( d, 2 ) : '' );
				const bdLabel = $g
					.closest( '.formii-form-field' )
					.find( '.formii-form-label' )
					.clone();
				bdLabel.find( '.formii-required' ).remove();
				html += '<tr>';
				html +=
					'<th class="formii-confirmation-label">' +
					labelHtml( bdLabel ) +
					'</th>';
				html +=
					'<td class="formii-confirmation-value">' +
					$( '<div>' ).text( dateStr ).html() +
					'</td>';
				html += '</tr>';
				return;
			}

			// 姓・名 / フリガナ（複合フィールド）は 2 入力を空白連結で 1 行にまとめる。
			if ( field.is( '.formii-composite-part' ) ) {
				const wrapper = field.closest( '.formii-form-field' )[ 0 ];
				if (
					! wrapper ||
					processedComposites.indexOf( wrapper ) !== -1
				) {
					return;
				}
				processedComposites.push( wrapper );
				const parts = $( wrapper )
					.find( '.formii-composite-part' )
					.map( function () {
						return ( $( this ).val() || '' ).trim();
					} )
					.get()
					.filter( Boolean );
				const joined = parts.join( ' ' );
				if ( joined === '' ) {
					return;
				}
				const compLabel = $( wrapper )
					.find( '.formii-form-label' )
					.clone();
				compLabel.find( '.formii-required' ).remove();
				const safeVal = $( '<div>' ).text( joined ).html();
				html += '<tr>';
				html +=
					'<th class="formii-confirmation-label">' +
					labelHtml( compLabel ) +
					'</th>';
				html +=
					'<td class="formii-confirmation-value">' +
					safeVal +
					'</td>';
				html += '</tr>';
				return;
			}

			// チェックボックスグループ（複数選択）は選択済みラベルを 1 行にまとめる。
			// name="{field}[]" の複数選択のみ対象（単一の同意チェックは従来どおり）。
			const cbGroup = field.closest( '.formii-checkbox-group' )[ 0 ];
			if (
				cbGroup &&
				field.attr( 'type' ) === 'checkbox' &&
				/\[\]$/.test( field.attr( 'name' ) || '' )
			) {
				if ( processedComposites.indexOf( cbGroup ) !== -1 ) {
					return;
				}
				processedComposites.push( cbGroup );
				const checkedLabels = $( cbGroup )
					.find( 'input[type="checkbox"]:checked' )
					.map( function () {
						return $( this )
							.closest( '.formii-checkbox-label' )
							.find( 'span' )
							.text()
							.trim();
					} )
					.get()
					.filter( Boolean );
				if ( checkedLabels.length === 0 ) {
					return;
				}
				const cbLabel = $( cbGroup )
					.closest( '.formii-form-field' )
					.find( '.formii-form-label' )
					.clone();
				cbLabel.find( '.formii-required' ).remove();
				const cbVal = $( '<div>' )
					.text( checkedLabels.join( ', ' ) )
					.html();
				html += '<tr>';
				html +=
					'<th class="formii-confirmation-label">' +
					labelHtml( cbLabel ) +
					'</th>';
				html +=
					'<td class="formii-confirmation-value">' + cbVal + '</td>';
				html += '</tr>';
				return;
			}

			const fieldLabel = field
				.closest( '.formii-form-field' )
				.find( '.formii-form-label' )
				.clone();
			// 必須マーク(*)を削除
			fieldLabel.find( '.formii-required' ).remove();
			let value = '';

			// フィールドタイプ別に値を取得
			const fieldType =
				field.attr( 'type' ) || field.prop( 'tagName' ).toLowerCase();

			if ( fieldType === 'checkbox' ) {
				// 同意チェック（consent）は、メール・問い合わせ詳細と同じ翻訳文言
				// （msgid "Agreed"）で表示し、未同意は行を出さない（メールでも非表示）。
				if ( field.is( '.formii-consent-checkbox' ) ) {
					if ( ! field.is( ':checked' ) ) {
						return;
					}
					value = i18nMsg( 'agreed', 'Agreed' );
				} else {
					value = field.is( ':checked' ) ? 'Yes' : 'No';
				}
			} else if ( fieldType === 'radio' ) {
				// ラジオボタンは選択されているもののみ処理
				if ( ! field.is( ':checked' ) ) {
					return;
				}
				// 内部 value ではなく表示ラベル（隣接 span）を用いる。
				// サーバは radio/gender を value→label 変換して保存するため、
				// 確認画面もラベルに揃えないと value≠label のとき表示が食い違う。
				value =
					field
						.closest( '.formii-radio-label' )
						.find( 'span' )
						.text()
						.trim() || field.val();
			} else if ( fieldType === 'select' ) {
				// option テキストにはテンプレートのインデント由来の空白・改行が
				// 含まれるため trim する（確認画面で値が下方にずれるのを防ぐ）。
				value = field.find( 'option:selected' ).text().trim();
			} else if ( fieldType === 'file' ) {
				// ファイル入力の value はブラウザが C:\fakepath\ を前に付けるため、
				// File オブジェクトのファイル名を使う（メール本文の表示とも一致させる）。
				const files = field[ 0 ].files;
				value =
					files && files.length > 0
						? Array.prototype.map
								.call( files, ( f ) => f.name )
								.join( ', ' )
						: ( field.val() || '' ).replace( /^.*[\\/]/, '' );
			} else if ( fieldType === 'datetime-local' ) {
				// 入力値は「2026-10-15T15:00」の形。サーバの保存値と同じく
				// 日付と時刻の間の「T」を空白にして表示する。
				value = ( field.val() || '' ).replace( 'T', ' ' );
			} else {
				value = field.val();
			}

			// 値が空の場合はスキップ
			if ( ! value || value.trim() === '' ) {
				return;
			}

			// 改行をHTMLの<br>に変換
			value = $( '<div>' ).text( value ).html().replace( /\n/g, '<br>' );

			html += '<tr>';
			html +=
				'<th class="formii-confirmation-label">' +
				labelHtml( fieldLabel ) +
				'</th>';
			html += '<td class="formii-confirmation-value">' + value + '</td>';
			html += '</tr>';
		} );

		html += '</table>';

		return html;
	}

	/**
	 * 確認画面から送信処理を実行
	 *
	 * 確認画面の「送信する」ボタンクリック時に実行される関数です。
	 * FormDataを生成してAJAX送信し、サンクスページ設定に応じて
	 * リダイレクトまたはメッセージ表示を行います。
	 *
	 * @since 1.0.0
	 * @param {jQuery} container - フォームコンテナ要素（.formii-form-containerセレクタ）
	 * @return {void}
	 *
	 * AJAX POST を formiiPublic.ajaxUrl へ送信する。
	 * - 成功時: サンクスページ設定に応じてリダイレクトまたはメッセージ表示
	 * - 失敗時: 入力画面に戻りエラーメッセージを表示
	 *
	 * @example
	 * // 確認画面の「送信する」ボタンクリック時
	 * const container = $( this ).closest( '.formii-form-container' );
	 * submitFormFromConfirmation( container );
	 */
	function submitFormFromConfirmation( container ) {
		const form = container.find( '.formii-form' );
		const submitButton = container.find( '.formii-confirmation-submit' );

		sendForm( container, form, submitButton );
	}

	/**
	 * 送信ボタンをローディング表示にしてフォームを送信する
	 *
	 * @param {jQuery} container    フォームコンテナ
	 * @param {jQuery} form         フォーム要素
	 * @param {jQuery} submitButton 押された送信ボタン
	 */
	function sendForm( container, form, submitButton ) {
		// 送信ボタンを無効化してローディング表示
		submitButton.prop( 'disabled', true );
		submitButton.find( '.formii-submit-text' ).hide();
		submitButton.find( '.formii-submit-loading' ).show();

		// 送信前フック（Formii Pro の reCAPTCHA 等）を適用してから AJAX 送信する。
		const formData = new FormData( form[ 0 ] );
		applyBeforeSubmit( formData, form ).then( function ( finalData ) {
			submitFormData( container, form, submitButton, finalData );
		} );
	}

	/**
	 * FormDataをAJAX送信
	 *
	 * @param {jQuery}   container    フォームコンテナ
	 * @param {jQuery}   form         フォーム要素
	 * @param {jQuery}   submitButton 送信ボタン
	 * @param {FormData} formData     送信データ
	 */
	function submitFormData( container, form, submitButton, formData ) {
		$.ajax( {
			url: formiiPublic.ajaxUrl,
			type: 'POST',
			data: formData,
			processData: false,
			contentType: false,
			dataType: 'json',
			headers: {
				'X-WP-Nonce': formiiPublic.nonce,
			},
			success( response ) {
				if ( response.success ) {
					// サンクスページ設定を取得。
					// サーバは wp_send_json_success({ message, data:{...thanks_page} })
					// を返すため実体は response.data.data.thanks_page にある。
					// 構造変更に備え response.data.thanks_page もフォールバックで見る。
					const respData = response.data || {};
					const thanksPage = ( respData.data &&
						respData.data.thanks_page ) ||
						respData.thanks_page || { type: 'message', url: '' };

					// 自動返信を上限のために送らなかったときのお知らせ。サンクスページへ遷移するときは
					// 遷移先に formii_notice を付け、遷移先の [formii_notice] で同じお知らせを出す。
					const autoReplyNotice =
						( respData.data && respData.data.auto_reply_notice ) ||
						'';

					// リダイレクト処理
					if (
						thanksPage.type === 'redirect' &&
						thanksPage.url &&
						thanksPage.url.trim() !== ''
					) {
						// URLの妥当性を確認
						try {
							// URLオブジェクトで検証（無効なURLはエラーをスロー）
							new URL( thanksPage.url );

							// 危険なプロトコルをチェック
							const dangerousProtocols = [
								'javascript:',
								'data:',
								'file:',
								'vbscript:',
							];
							const urlLower = thanksPage.url.toLowerCase();
							let isSafe = true;

							for (
								let i = 0;
								i < dangerousProtocols.length;
								i++
							) {
								if (
									urlLower.startsWith(
										dangerousProtocols[ i ]
									)
								) {
									isSafe = false;
									break;
								}
							}

							if ( isSafe ) {
								// 安全なURLへリダイレクト
								const target = new URL( thanksPage.url );
								if ( autoReplyNotice ) {
									target.searchParams.set(
										'formii_notice',
										'auto_reply_limited'
									);
								}
								window.location.href = target.toString();
								return; // リダイレクト後は処理を中断
							}
							// サンクスページ URL の設定ミス（javascript: 等）を
							// 管理者が気づけるようにする。利用者にはメッセージ表示へ
							// フォールバックするため画面上の異常は見えない。
							// eslint-disable-next-line no-console -- 設定ミスの検知に必要。
							console.warn(
								'Unsafe URL protocol detected, falling back to message display:',
								thanksPage.url
							);
						} catch ( e ) {
							// 無効なURLの場合はメッセージ表示にフォールバック
							// 同上。URL として解釈できない設定値を検知する。
							// eslint-disable-next-line no-console -- 設定ミスの検知に必要。
							console.warn(
								'Invalid redirect URL, falling back to message display:',
								thanksPage.url,
								e
							);
						}
					}

					// type='message'または無効URLの場合の処理（フォールバック含む）
					// 確認画面を非表示。確認画面が無効のフォームでは入力画面が残っているため、それも隠す。
					container.find( '.formii-confirmation-screen' ).hide();
					form.hide();

					// サンクスページの「完了メッセージ」が設定されていれば、それを
					// 成功メッセージとして表示に反映する（HTML可・サーバで wp_kses_post 済み）。
					const successEl = container.find( '.formii-form-success' );
					if (
						thanksPage.message &&
						thanksPage.message.trim() !== ''
					) {
						const msgTarget = successEl.find( 'p' ).length
							? successEl.find( 'p' )
							: successEl;
						// 改行を <br> に変換（HTML は既にサーバで許可・サニタイズ済み）。
						msgTarget.html(
							thanksPage.message.replace( /\n/g, '<br>' )
						);
					}

					// 自動返信を止めたときのお知らせを、完了パネルにテキストとして添える。
					successEl.find( '.formii-form-notice' ).remove();
					if ( autoReplyNotice ) {
						$( '<div class="formii-form-notice"></div>' )
							.text( autoReplyNotice )
							.appendTo( successEl );
					}

					// 成功メッセージを表示
					successEl.show().get( 0 ).scrollIntoView( {
						behavior: scrollBehavior(),
						block: 'center',
					} );

					// フォームをリセット
					form[ 0 ].reset();
				} else {
					// エラーの場合は入力画面に戻る
					hideConfirmationScreen( container );
					handleSubmissionError( form, response.data );
				}
			},
			error( xhr, status, error ) {
				const errorData =
					xhr.responseJSON && xhr.responseJSON.data
						? xhr.responseJSON.data
						: null;

				// 受付期間の終了・定員到達は、フォームを締め切りの文言に差し替える。
				// 混雑（busy）は少し待てば送れるため、入力を残して通常のエラー表示にする。
				if (
					errorData &&
					errorData.code === 'form_closed' &&
					errorData.reason !== 'busy'
				) {
					replaceWithClosedMessage( container, errorData );
					return;
				}

				// XHRレスポンスからエラーメッセージを取得
				let errorMessage = i18nMsg(
					'genericError',
					'An error occurred. Please try again.'
				);

				if (
					xhr.responseJSON &&
					xhr.responseJSON.data &&
					xhr.responseJSON.data.message
				) {
					errorMessage = xhr.responseJSON.data.message;
				}

				// サーバ検証エラー（400）の欄ごとのエラー（field_id => 文言）も渡し、
				// どの欄が原因かを表示する。
				const fieldErrors =
					xhr.responseJSON &&
					xhr.responseJSON.data &&
					xhr.responseJSON.data.errors &&
					typeof xhr.responseJSON.data.errors === 'object'
						? xhr.responseJSON.data.errors
						: null;

				// エラーの場合は入力画面に戻る
				hideConfirmationScreen( container );
				handleSubmissionError( form, {
					message: errorMessage,
					errors: fieldErrors,
				} );
				// 利用者にはエラーメッセージを表示済み。ここは問い合わせを受けた
				// ときに原因を追跡するための開発者向けログ。
				// eslint-disable-next-line no-console -- 障害調査に必要。
				console.error(
					'Form submission error:',
					error,
					xhr.responseJSON
				);
			},
			complete() {
				// 送信ボタンを有効化
				submitButton.prop( 'disabled', false );
				submitButton.find( '.formii-submit-text' ).show();
				submitButton.find( '.formii-submit-loading' ).hide();
			},
		} );
	}

	/**
	 * 受付を締め切ったフォームを、締め切りの文言に差し替える
	 *
	 * サーバの描画（Formii_Form_Availability::render_closed_html）と同じ構造にする。
	 * 文言は文字列として入れ（HTML は無効）、改行だけ <br> にする。
	 * フォーカス移動のため tabindex="-1" だけをこちらで加える。
	 *
	 * @param {jQuery} container フォームコンテナ（.formii-form-container）
	 * @param {Object} data      応答の data（reason・message）
	 */
	function replaceWithClosedMessage( container, data ) {
		const reason = /^[a-z0-9_-]+$/.test( data.reason || '' )
			? data.reason
			: 'closed';
		const message =
			typeof data.message === 'string' && data.message !== ''
				? data.message
				: i18nMsg(
						'formClosed',
						'This form is not accepting submissions right now.'
					);

		const closed = $( '<div role="status" tabindex="-1"></div>' ).addClass(
			'formii-form-closed formii-form-closed--' + reason
		);
		message.split( /\r?\n/ ).forEach( function ( line, index ) {
			if ( index > 0 ) {
				closed.append( document.createElement( 'br' ) );
			}
			closed.append( document.createTextNode( line ) );
		} );

		const note = $( '<p class="formii-form-closed__note"></p>' ).text(
			i18nMsg( 'notSent', 'Your entry has not been sent.' )
		);

		container.empty().append( closed, note );
		// 確認画面にあったフォーカスを、差し替えた文言へ移す。
		closed.get( 0 ).focus();
	}

	/**
	 * scrollIntoView に渡すスクロールの動きを返す
	 *
	 * JS で明示した smooth は CSS の scroll-behavior では打ち消せないため、
	 * prefers-reduced-motion: reduce のときは 'auto' を返す。
	 *
	 * @return {string} 'auto' または 'smooth'
	 */
	function scrollBehavior() {
		const reduced =
			typeof window.matchMedia === 'function' &&
			window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		return reduced ? 'auto' : 'smooth';
	}

	/**
	 * 最初の不正フィールドへフォーカスを移す
	 *
	 * バリデーション失敗時、エラーバナーへのスムーススクロール着地後に
	 * DOM 順で最初の [aria-invalid="true"] な入力へフォーカスを移動する。
	 * 着地判定は scrollend（once）と 500ms のフォールバックタイマーを併用し、
	 * 先に発火した方だけが実行されるようフラグでガードする。
	 * prefers-reduced-motion: reduce の場合は待たずに即座にフォーカスする。
	 *
	 * @since 1.4.0
	 * @param {HTMLFormElement} formEl フォーム要素（DOM）
	 * @return {void}
	 */
	function focusFirstInvalid( formEl ) {
		if ( ! formEl ) {
			return;
		}

		const target = formEl.querySelector( '[aria-invalid="true"]' );
		if ( ! target ) {
			return;
		}

		// アニメーションを抑制する設定では、スクロール着地を待たず即座に移動する。
		const reduced =
			typeof window.matchMedia === 'function' &&
			window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		if ( reduced ) {
			target.focus( { preventScroll: true } );
			return;
		}

		let done = false;
		const land = function () {
			if ( done ) {
				return;
			}
			done = true;
			// スクロール位置を再度動かさないため preventScroll を指定する。
			target.focus( { preventScroll: true } );
		};

		document.addEventListener( 'scrollend', land, { once: true } );
		// scrollend 非対応環境（未対応ブラウザ）向けのフォールバック。
		setTimeout( land, 500 );
	}

	/**
	 * フォーム送信処理の初期化
	 */
	function initializeFormSubmission() {
		// 既存のイベントリスナーを削除してから登録
		$( '.formii-form' )
			.off( 'submit' )
			.on( 'submit', function ( e ) {
				e.preventDefault();

				const form = $( this );
				const formError = form.find( '.formii-form-validation-error' );

				// 前回のフォーム全体エラー表示をリセット
				formError.hide();

				// バリデーション
				if ( ! validateForm( form ) ) {
					// フォーム最上部にエラーメッセージを表示し、先頭までスクロールする
					// （バナーは flex レイアウトのため display を明示指定する）
					formError.css( 'display', 'flex' );
					// バナー上端の 10px 手前に着地させる。上端の余白は CSS の
					// scroll-margin-top で確保する（スクロールコンテナに依存しない）。
					const scrollTarget = formError.get( 0 ) || form.get( 0 );
					if ( scrollTarget ) {
						scrollTarget.scrollIntoView( {
							behavior: scrollBehavior(),
							block: 'start',
						} );
					}
					// スクロール着地後、最初の不正フィールドへフォーカスを移す。
					focusFirstInvalid( form.get( 0 ) );
					return false;
				}

				const container = form.closest( '.formii-form-container' );

				// 確認画面が無効のフォームは、そのまま送信する
				if ( form.attr( 'data-confirmation' ) === 'disabled' ) {
					sendForm(
						container,
						form,
						form.find( '.formii-form-submit' )
					);
					return false;
				}

				// 確認画面を表示
				showConfirmationScreen( container );
			} );

		// 欄を離れたとき、指定された文字種へかなを変換する。
		$( '.formii-form' ).on(
			'blur',
			'input[data-formii-kana-type]',
			function () {
				const field = $( this );
				const kanaType = field.attr( 'data-formii-kana-type' );
				const value = field.val() || '';
				field.val( convertKana( value, kanaType ) );
			}
		);

		// リアルタイムバリデーション
		$( '.formii-form' ).on( 'blur', 'input, textarea, select', function () {
			validateField( $( this ) );
		} );

		$( '.formii-form' ).on( 'input', 'input, textarea', function () {
			const field = $( this );
			if ( field.attr( 'aria-invalid' ) === 'true' ) {
				validateField( field );
			}
		} );

		// 単独のセレクト（種別・住所の都道府県など）は input では拾えないため、
		// 選び直した時点（change）でエラー表示中なら検証し直す。
		// 生年月日のセレクトは下のグループ処理が担うため除外する。
		$( '.formii-form' ).on( 'change', 'select', function () {
			const field = $( this );
			if ( field.closest( '.formii-birthdate-group' ).length ) {
				return;
			}
			if ( field.attr( 'aria-invalid' ) === 'true' ) {
				validateField( field );
			}
		} );

		// グループ型（ラジオ・チェックボックス群・生年月日・姓名など）は個別検証を
		// 通らないため、エラー表示中のグループを入力し直したら、そのグループだけを
		// 検証し直してエラー表示を消す（送信し直すまで残らないようにする）。
		$( '.formii-form' ).on(
			'input change',
			'.formii-checkbox-group input, .formii-radio-group input, .formii-rating-group input, .formii-birthdate-group select, .formii-name-group input',
			function () {
				const wrapper = $( this ).closest( '.formii-form-field' );
				if ( ! wrapper.find( '[aria-invalid="true"]' ).length ) {
					return;
				}
				if ( validateGroups( wrapper ) ) {
					// 送信時にサーバが返したエラー（グループ本体の赤枠・aria-invalid と
					// エラー文）も、正しく入力し直した時点で外す。
					const groupEl = wrapper.find(
						'.formii-checkbox-group, .formii-radio-group, .formii-rating-group, .formii-birthdate-group, .formii-name-group'
					);
					groupEl.removeClass( 'formii-field-invalid' );
					const fieldId = wrapper.attr( 'data-field-id' );
					setGroupError(
						groupEl,
						fieldId ? fieldId + '-error' : '',
						false
					);
					if ( fieldId ) {
						$( '#' + fieldId + '-error' ).hide();
					}
				}
			}
		);
	}

	/**
	 * 指定された文字種へかなを変換する。
	 *
	 * @param {string} value    入力値。
	 * @param {string} kanaType かなの文字種。
	 * @return {string} 変換後の入力値。
	 */
	function convertKana( value, kanaType ) {
		if ( kanaType === 'katakana' ) {
			return value.replace( /[ぁ-ゖ]/g, ( char ) =>
				String.fromCharCode( char.charCodeAt( 0 ) + 0x60 )
			);
		}
		if ( kanaType === 'hiragana' ) {
			return value.replace( /[ァ-ヶ]/g, ( char ) =>
				String.fromCharCode( char.charCodeAt( 0 ) - 0x60 )
			);
		}
		return value;
	}

	/**
	 * フォームバリデーション
	 *
	 * @param {jQuery} form フォーム要素
	 * @return {boolean} バリデーション結果
	 */
	function validateForm( form ) {
		let isValid = true;

		// すべてのフィールドをバリデーション
		form.find( 'input, textarea, select' ).each( function () {
			const field = $( this );
			if ( ! validateField( field ) ) {
				isValid = false;
			}
		} );

		// 複数の入力をまとめたグループ型は、個別検証ではなくグループ単位で検証する。
		if ( ! validateGroups( form ) ) {
			isValid = false;
		}

		return isValid;
	}

	/**
	 * グループ型フィールドの検証
	 *
	 * チェックボックス群・ラジオ／性別・星評価・生年月日・姓名／フリガナを
	 * グループ単位で検証する。エラー時は入力欄に aria-invalid を付け、送信時の
	 * フォーカス移動（focusFirstInvalid）の対象にする。送信時はフォーム全体、
	 * 入力し直したときはそのフィールドのラッパーを scope に渡す。
	 *
	 * @param {jQuery} scope 検証範囲（フォーム、またはフィールドのラッパー）
	 * @return {boolean} バリデーション結果
	 */
	function validateGroups( scope ) {
		const form = scope;
		let isValid = true;

		// チェックボックスグループ（複数選択）の必須チェック。
		// 個々のチェックボックスは required 属性を持たないため、グループ単位で検証する。
		form.find( '.formii-checkbox-group' ).each( function () {
			const group = $( this );
			const requiredBoxes = group.find(
				'input[type="checkbox"][data-formii-required-group]'
			);
			if ( requiredBoxes.length === 0 ) {
				return;
			}
			const wrapper = group.closest( '.formii-form-field' );
			const fieldId = wrapper.attr( 'data-field-id' );
			const errorEl = fieldId ? $( '#' + fieldId + '-error' ) : $();
			if ( requiredBoxes.filter( ':checked' ).length === 0 ) {
				// 必須未選択は標準の定型メッセージを使う（カスタム文言はパターン専用）。
				const msg = i18nMsg( 'required', 'This field is required' );
				if ( errorEl.length ) {
					errorEl.text( msg ).show();
				}
				setGroupError( requiredBoxes, groupErrorId( errorEl ), true );
				isValid = false;
			} else {
				if ( errorEl.length ) {
					errorEl.hide();
				}
				setGroupError( requiredBoxes, groupErrorId( errorEl ), false );
			}
		} );

		// ラジオ／性別グループと、星評価（Formii Pro の rating）の必須チェック。
		// 個々のラジオは required 属性を持つが、選択状態はグループ単位で判定する。
		form.find( '.formii-radio-group, .formii-rating-group' ).each(
			function () {
				const group = $( this );
				const radios = group.find( 'input[type="radio"]' );
				// 必須（いずれかの radio に required、または group に aria-required）でなければスキップ。
				const isGroupRequired =
					radios.filter( '[required]' ).length > 0 ||
					group.attr( 'aria-required' ) === 'true';
				if ( ! isGroupRequired ) {
					return;
				}
				const wrapper = group.closest( '.formii-form-field' );
				const fieldId = wrapper.attr( 'data-field-id' );
				const errorEl = fieldId ? $( '#' + fieldId + '-error' ) : $();
				if ( radios.filter( ':checked' ).length === 0 ) {
					const msg = i18nMsg( 'required', 'This field is required' );
					if ( errorEl.length ) {
						errorEl.text( msg ).show();
					}
					setGroupError( radios, groupErrorId( errorEl ), true );
					isValid = false;
				} else {
					if ( errorEl.length ) {
						errorEl.hide();
					}
					setGroupError( radios, groupErrorId( errorEl ), false );
				}
			}
		);

		// 生年月日（年/月/日の複合）の必須チェック。3セレクトを1要素とみなし、
		// エラーはラッパーの単一エラー要素に統合表示する（3件重複表示を防ぐ）。
		form.find( '.formii-birthdate-group' ).each( function () {
			const group = $( this );
			const parts = group.find( '[data-formii-date-part]' );
			const isGroupRequired = parts.filter( '[required]' ).length > 0;
			const wrapper = group.closest( '.formii-form-field' );
			const fieldId = wrapper.attr( 'data-field-id' );
			const errorEl = fieldId ? $( '#' + fieldId + '-error' ) : $();
			const y = group.find( '[data-formii-date-part="year"]' ).val();
			const mo = group.find( '[data-formii-date-part="month"]' ).val();
			const d = group.find( '[data-formii-date-part="day"]' ).val();
			const allFilled = !! ( y && mo && d );
			const anyFilled = !! ( y || mo || d );
			// 必須なら年・月・日すべての選択を要求する。任意でも一部だけの選択は
			// 不完全な日付（例:「1985年月日」）になるため、すべて選ぶか空にするよう求める。
			let msg = '';
			if ( isGroupRequired && ! allFilled ) {
				msg = i18nMsg( 'required', 'This field is required' );
			} else if ( anyFilled && ! allFilled ) {
				msg = i18nMsg(
					'incompleteDate',
					'Please select the year, month, and day.'
				);
			}
			if ( msg ) {
				if ( errorEl.length ) {
					errorEl.text( msg ).show();
				}
				// 他の必須欄と同じく、3つの select に赤線と aria-invalid を付ける。
				parts.addClass( 'formii-field-invalid' );
				setGroupError( parts, groupErrorId( errorEl ), true );
				isValid = false;
			} else {
				if ( errorEl.length ) {
					errorEl.hide();
				}
				parts.removeClass( 'formii-field-invalid' );
				setGroupError( parts, groupErrorId( errorEl ), false );
			}
		} );

		// フリガナ（姓・名 2 入力の複合）のグループ検証。
		// 個々の入力は data-formii-kana を持ち validateField ではスキップされるため、
		// ここで必須・文字種をまとめて検証し、単一のエラー要素に表示する。
		// 判定はサーバ（Formii_Validator）と同じ許容集合に合わせる。
		const formiiKatakana = /^[\u30A0-\u30FF\u3000\s]+$/;
		const formiiHiragana = /^[ぁ-ゖゝゞー\s]+$/; // \s は全角空白（U+3000）も含む。
		form.find( '.formii-name-group' ).each( function () {
			const group = $( this );
			// 姓名・フリガナ共通。姓/名の 2 入力を 1 グループとして検証し、単一の
			// エラー要素に表示し、両入力へ赤線（.formii-field-invalid）を付与する。
			const parts = group.find(
				'.formii-composite-part[data-formii-name-part]'
			);
			if ( parts.length === 0 ) {
				return;
			}
			// 旧属性のみの欄は従来どおりカタカナとして検証する。
			const isKana = parts.filter( '[data-formii-kana="1"]' ).length > 0;
			const kanaType =
				parts.first().attr( 'data-formii-kana-type' ) || 'katakana';
			const kanaPattern =
				kanaType === 'hiragana' ? formiiHiragana : formiiKatakana;
			const wrapper = group.closest( '.formii-form-field' );
			const fieldId = wrapper.attr( 'data-field-id' );
			const errorEl = fieldId ? $( '#' + fieldId + '-error' ) : $();
			const isGroupRequired = parts.filter( '[required]' ).length > 0;
			// サーバ（class-formii-form-handler.php）に合わせ、必須のときは姓・名の
			// 両方の入力を要求する（片方だけ入力・片方空も必須エラーにする）。
			// 文字種の検証はフリガナの非空パートに対して行う。
			let anyEmpty = false;
			let hasInvalidKana = false;
			parts.each( function () {
				const part = $( this );
				if ( part.is( '[data-formii-kana-type]' ) ) {
					part.val(
						convertKana(
							part.val() || '',
							part.attr( 'data-formii-kana-type' )
						)
					);
				}
				const v = ( $( this ).val() || '' ).trim();
				if ( v === '' ) {
					anyEmpty = true;
				} else if ( isKana && ! kanaPattern.test( v ) ) {
					hasInvalidKana = true;
				}
			} );

			let msg = '';
			if ( isGroupRequired && anyEmpty ) {
				msg = i18nMsg( 'required', 'This field is required' );
			} else if ( hasInvalidKana ) {
				msg = i18nMsg(
					kanaType === 'hiragana'
						? 'invalidHiragana'
						: 'invalidKatakana',
					kanaType === 'hiragana'
						? 'Please enter in full-width hiragana.'
						: 'Please enter in full-width katakana.'
				);
			}

			if ( msg ) {
				if ( errorEl.length ) {
					errorEl.text( msg ).show();
				}
				// 他フィールドと挙動を統一し、姓・名の両入力に赤線を付与する。
				// 支援技術・フォーカス移動のため aria-invalid も同時に付与する。
				parts.addClass( 'formii-field-invalid' );
				setGroupError( parts, groupErrorId( errorEl ), true );
				isValid = false;
			} else {
				if ( errorEl.length ) {
					errorEl.hide();
				}
				parts.removeClass( 'formii-field-invalid' );
				setGroupError( parts, groupErrorId( errorEl ), false );
			}
		} );

		return isValid;
	}

	/**
	 * グループのエラー文要素から、関連付けに使う ID を返す（要素が無ければ空文字）。
	 *
	 * @param {jQuery} errorEl エラー文の要素
	 * @return {string} エラー文の ID
	 */
	function groupErrorId( errorEl ) {
		return errorEl.length ? errorEl.attr( 'id' ) : '';
	}

	/**
	 * グループ型の内側の入力に、エラー状態（aria-invalid）とエラー文への
	 * 関連付け（aria-describedby）を付け外しする。通常欄の showError と同じく
	 * フォーカスした入力からエラー文に到達できるようにする。既存の参照
	 * （説明文の -description など）は残し、エラー文の ID だけを足し引きする。
	 *
	 * @param {jQuery}  parts   対象の入力（または要素）
	 * @param {string}  errorId エラー文の ID（空なら関連付けは扱わない）
	 * @param {boolean} on      true でエラー状態にする、false で解除する
	 */
	function setGroupError( parts, errorId, on ) {
		parts.each( function () {
			const el = $( this );
			if ( on ) {
				el.attr( 'aria-invalid', 'true' );
			} else {
				el.removeAttr( 'aria-invalid' );
			}
			if ( ! errorId ) {
				return;
			}
			const ids = ( el.attr( 'aria-describedby' ) || '' )
				.split( /\s+/ )
				.filter( ( id ) => id && id !== errorId );
			if ( on ) {
				ids.push( errorId );
			}
			if ( ids.length ) {
				el.attr( 'aria-describedby', ids.join( ' ' ) );
			} else {
				el.removeAttr( 'aria-describedby' );
			}
		} );
	}

	/**
	 * ローカライズされた検証メッセージを取得する。
	 *
	 * @param {string} key      formiiPublic.i18n のキー
	 * @param {string} fallback 未定義時の英語フォールバック
	 * @return {string} メッセージ文字列
	 */
	function i18nMsg( key, fallback ) {
		return (
			( window.formiiPublic &&
				formiiPublic.i18n &&
				formiiPublic.i18n[ key ] ) ||
			fallback
		);
	}

	/**
	 * フィールドに設定されたカスタムエラーメッセージを取得する。
	 * ラッパー（.formii-form-field）の data-formii-error-message を参照する。
	 *
	 * @param {jQuery} field フィールド要素
	 * @return {string} カスタムメッセージ（未設定時は空文字）
	 */
	function fieldCustomMessage( field ) {
		return (
			field
				.closest( '.formii-form-field' )
				.attr( 'data-formii-error-message' ) || ''
		);
	}

	/**
	 * 個別フィールドのバリデーション
	 *
	 * @param {jQuery} field フィールド要素
	 * @return {boolean} バリデーション結果
	 */
	function validateField( field ) {
		// hidden、button、submitフィールドはスキップ
		if (
			field.is( ':hidden' ) ||
			field.attr( 'type' ) === 'hidden' ||
			field.attr( 'type' ) === 'button' ||
			field.attr( 'type' ) === 'submit'
		) {
			return true;
		}

		// ラジオ（性別含む）と生年月日（年/月/日の複合）は、選択状態を
		// グループ単位で判定する必要があるため個別検証はスキップし、
		// validateForm 内のグループ検証に委ねる。
		// （個々の radio は val() が選択有無に関わらず value 属性を返すため、
		//   ここで検証すると未選択でも常に「有効」と誤判定してしまう。）
		if ( field.attr( 'type' ) === 'radio' ) {
			return true;
		}
		if ( field.attr( 'data-formii-date-part' ) ) {
			return true;
		}
		// 姓名・フリガナ（姓/名 2 入力の複合フィールド）は、2 入力を 1 要素と
		// みなして validateForm 内でグループ検証するため個別検証をスキップする。
		// （data-formii-name-part は姓名・フリガナ双方の各入力に付与される。
		//   個別検証すると姓・名それぞれにエラーが出て必須メッセージが 2 個に
		//   なってしまうため、ここでスキップして 1 個に統一する。）
		if ( field.attr( 'data-formii-name-part' ) ) {
			return true;
		}

		const type = field.attr( 'type' ) || 'text';

		// チェックボックスの必須は :checked で判定する。val() はチェック状態に
		// 関わらず value 属性（例: "on"）を返すため、値ベースの必須チェックでは
		// 未チェックでも通過してしまい、同意確認（consent）フィールドの必須が
		// 効かず送信確認画面へ進めてしまう不具合があった。
		if ( type === 'checkbox' ) {
			// 複数選択チェックボックス（.formii-checkbox-group）は validateForm が
			// data-formii-required-group でグループ単位に必須検証するためスキップ。
			if ( field.closest( '.formii-checkbox-group' ).length ) {
				return true;
			}
			// 単一チェックボックス（同意確認など）は :checked で必須を判定する。
			const isCheckboxRequired = field.prop( 'required' );
			if ( isCheckboxRequired && ! field.is( ':checked' ) ) {
				showError(
					field,
					i18nMsg( 'required', 'This field is required' )
				);
				return false;
			}
			clearError( field );
			return true;
		}

		// 入力確認付きメールの確認欄は、本入力が空のあいだは本入力の「必須」エラーに
		// まとめ、確認欄では出さない（同じ「この項目は必須です」が2つ並ぶのを防ぐ）。
		if ( field.is( '.formii-email-confirm__retype' ) ) {
			const retypeMainId = field.attr( 'data-formii-confirm-for' );
			const retypeMainVal = retypeMainId
				? $( '#' + retypeMainId ).val() || ''
				: '';
			if ( retypeMainVal.trim() === '' ) {
				clearError( field );
				return true;
			}
		}

		const value = field.val();
		const isRequired = field.prop( 'required' );

		// 必須チェック
		if ( isRequired && ( ! value || value.trim() === '' ) ) {
			showError( field, i18nMsg( 'required', 'This field is required' ) );
			return false;
		}

		// 入力確認付きメールの確認欄: 本入力との一致を検証（サーバでも検証）。
		// 空値の早期リターンより前に判定することで、本入力だけ入力され確認欄が
		// 未入力（空）のケースも不一致として検出する。空欄時にこの検証をスキップ
		// すると、サーバ側（class-formii-form-handler.php）の一致検証と食い違い、
		// クライアントを通過したデータが確認画面からの送信時に 400 で弾かれてしまう。
		if ( field.is( '.formii-email-confirm__retype' ) ) {
			const mainId = field.attr( 'data-formii-confirm-for' );
			const mainVal = mainId ? $( '#' + mainId ).val() : '';
			// 本入力が入力済みで確認欄と一致しない（空を含む）ならエラー。
			// 本入力も空の場合は任意項目として下の空値チェックに委ねる。
			if ( mainVal && mainVal.trim() !== '' && value !== mainVal ) {
				const msg =
					( window.formiiPublic &&
						formiiPublic.i18n &&
						formiiPublic.i18n.emailMismatch ) ||
					'Email addresses do not match.';
				showError( field, msg );
				return false;
			}
		}

		// 確認入力（Formii Pro の confirmation）: 対象フィールドとの一致を検証する（サーバでも検証）。
		// 入力確認付きメールと同じく、対象が入力済みで確認欄が空の場合も不一致として止める。
		const confirmTarget = field.attr( 'data-formii-confirm-target' );
		if ( confirmTarget ) {
			const targetVal = $( '#' + confirmTarget ).val() || '';
			if ( ( value || '' ) !== targetVal ) {
				showError(
					field,
					i18nMsg(
						'confirmMismatch',
						'The values do not match. Please re-enter.'
					)
				);
				return false;
			}
		}

		// 値が空の場合、必須でなければOK
		if ( ! value || value.trim() === '' ) {
			clearError( field );
			return true;
		}

		// タイプ別バリデーション
		switch ( type ) {
			case 'email':
				if ( ! validateEmail( value ) ) {
					showError(
						field,
						i18nMsg(
							'invalidEmail',
							'Invalid email address format'
						)
					);
					return false;
				}
				break;

			case 'url':
				if ( ! validateURL( value ) ) {
					showError(
						field,
						i18nMsg( 'invalidUrl', 'Invalid URL format' )
					);
					return false;
				}
				break;

			case 'tel':
				if ( ! validateTel( value ) ) {
					showError(
						field,
						i18nMsg( 'invalidTel', 'Invalid phone number format' )
					);
					return false;
				}
				break;

			case 'number': {
				if ( ! validateNumber( value ) ) {
					showError(
						field,
						i18nMsg( 'invalidNumber', 'Please enter a number' )
					);
					return false;
				}
				// 最小値・最大値（Formii Pro の数値フィールドが出力する属性。サーバでも検証）。
				const numMin = field.attr( 'min' );
				const numMax = field.attr( 'max' );
				if ( numMin && Number( value ) < Number( numMin ) ) {
					showError(
						field,
						i18nMsg(
							'numberMin',
							'Please enter a number greater than or equal to %s'
						).replace( '%s', numMin )
					);
					return false;
				}
				if ( numMax && Number( value ) > Number( numMax ) ) {
					showError(
						field,
						i18nMsg(
							'numberMax',
							'Please enter a number less than or equal to %s'
						).replace( '%s', numMax )
					);
					return false;
				}
				break;
			}

			case 'date': {
				// 選べる期間（Formii Pro の日付フィールドが出力する min / max 属性。サーバでも検証）。
				// YYYY-MM-DD 形式は文字列の大小で日付の前後を比べられる。
				const dateMin = field.attr( 'min' );
				const dateMax = field.attr( 'max' );
				if ( dateMin && value < dateMin ) {
					showError(
						field,
						i18nMsg(
							'dateMin',
							'Please enter a date on or after %s'
						).replace( '%s', dateMin )
					);
					return false;
				}
				if ( dateMax && value > dateMax ) {
					showError(
						field,
						i18nMsg(
							'dateMax',
							'Please enter a date on or before %s'
						).replace( '%s', dateMax )
					);
					return false;
				}
				break;
			}

			case 'file':
				// ファイルフィールドの場合は特別処理
				const fileInput = field[ 0 ];
				if (
					fileInput &&
					fileInput.files &&
					fileInput.files.length > 0
				) {
					const file = fileInput.files[ 0 ];

					// ファイルサイズチェック（管理画面の最大サイズ。未設定なら 2MB。サーバでも検証）
					const maxSizeAttr = parseFloat(
						field.attr( 'data-formii-max-size' )
					);
					const maxSizeMB = maxSizeAttr > 0 ? maxSizeAttr : 2;
					const maxSizeBytes = maxSizeMB * 1024 * 1024;
					if ( file.size > maxSizeBytes ) {
						showError(
							field,
							i18nMsg(
								'fileTooLarge',
								'File size must be less than %dMB'
							).replace( '%d', maxSizeMB )
						);
						return false;
					}

					// ファイル形式チェック。管理画面で許可する形式（accept 属性の拡張子）が
					// 設定されていれば拡張子で判定し、未設定なら既定の種類（MIME）で判定する。
					const acceptedExtensions = ( field.attr( 'accept' ) || '' )
						.split( ',' )
						.map( ( ext ) =>
							ext.trim().replace( /^\./, '' ).toLowerCase()
						)
						.filter( Boolean );
					const extension = (
						file.name.split( '.' ).pop() || ''
					).toLowerCase();
					const allowedTypes = [
						'image/jpeg',
						'image/png',
						'image/gif',
						'application/pdf',
						'application/msword',
						'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
					];
					const isTypeAllowed = acceptedExtensions.length
						? acceptedExtensions.includes( extension )
						: allowedTypes.includes( file.type );

					if ( ! isTypeAllowed ) {
						showError(
							field,
							i18nMsg(
								'fileTypeNotAllowed',
								'This file type is not allowed'
							)
						);
						return false;
					}
				} else if ( isRequired ) {
					// 必須フィールドでファイルが選択されていない場合
					showError(
						field,
						i18nMsg( 'required', 'This field is required' )
					);
					return false;
				}
				break;
		}

		// 文字数チェック
		const minLength = field.attr( 'minlength' );

		if ( minLength && value.length < parseInt( minLength ) ) {
			showError(
				field,
				i18nMsg(
					'minLength',
					'Please enter at least %d characters'
				).replace( '%d', minLength )
			);
			return false;
		}

		const maxLength = field.attr( 'maxlength' );

		if ( maxLength && value.length > parseInt( maxLength ) ) {
			showError(
				field,
				i18nMsg(
					'maxLength',
					'Please enter no more than %d characters'
				).replace( '%d', maxLength )
			);
			return false;
		}

		// パターンマッチング（唯一カスタムエラー文言を使う検証）。
		const pattern = field.attr( 'pattern' );
		if ( pattern ) {
			// カスタムエラー文言は「正規表現パターン不一致時のみ」に使用する。
			// 必須・文字数・型（メール等）のエラーには標準の定型メッセージを用いる。
			const customMsg = fieldCustomMessage( field );
			// HTML の pattern 属性は暗黙的に完全一致（^…$）で評価される。
			// new RegExp( pattern ) は部分一致になり、アンカー無しパターン
			// （例 [0-9]{3}）で "abc123def" 等が通過してしまうため、明示的に
			// 前後をアンカーしてネイティブ挙動に揃える。
			const regex = new RegExp( '^(?:' + pattern + ')$' );
			if ( ! regex.test( value ) ) {
				showError(
					field,
					customMsg ||
						i18nMsg( 'invalidFormat', 'Invalid input format' )
				);
				return false;
			}
		}

		clearError( field );
		return true;
	}

	/**
	 * メールアドレスのバリデーション
	 *
	 * @param {string} email メールアドレス
	 * @return {boolean} バリデーション結果
	 */
	function validateEmail( email ) {
		const regex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
		return regex.test( email );
	}

	/**
	 * URLのバリデーション
	 *
	 * @param {string} url URL
	 * @return {boolean} バリデーション結果
	 */
	function validateURL( url ) {
		try {
			new URL( url );
			return true;
		} catch {
			return false;
		}
	}

	/**
	 * 電話番号のバリデーション
	 *
	 * @param {string} tel 電話番号
	 * @return {boolean} バリデーション結果
	 */
	function validateTel( tel ) {
		const regex = /^[0-9\-\+\(\)\s]+$/;
		return regex.test( tel );
	}

	/**
	 * 数値のバリデーション
	 *
	 * @param {string} num 数値
	 * @return {boolean} バリデーション結果
	 */
	function validateNumber( num ) {
		return ! isNaN( num ) && isFinite( num );
	}

	/**
	 * 送信エラーを処理
	 *
	 * @param {jQuery} form      フォーム要素
	 * @param {Object} errorData エラーデータ
	 */
	function handleSubmissionError( form, errorData ) {
		// 全体のエラーメッセージを表示
		if ( errorData.message ) {
			showErrorModal( errorData.message );
		}

		// フィールド個別のエラーを表示
		if ( errorData.errors ) {
			$.each( errorData.errors, function ( fieldId, message ) {
				const field = form.find( '#' + fieldId );
				if ( field.length ) {
					showError( field, message );
				}
				// グループ型（生年月日・姓名は外枠に id があり、ラジオ・チェックボックス群は
				// id が無い）は、フォーカスを受ける内側の入力にもエラー状態と
				// エラー文への関連付けを付ける。
				const group = form
					.find(
						'.formii-form-field[data-field-id="' + fieldId + '"]'
					)
					.find(
						'.formii-checkbox-group, .formii-radio-group, .formii-rating-group, .formii-birthdate-group, .formii-name-group'
					);
				if ( group.length ) {
					const errorEl = $( '#' + fieldId + '-error' );
					if ( errorEl.length ) {
						errorEl.text( message ).show();
					}
					setGroupError(
						group.find( 'input, select' ),
						groupErrorId( errorEl ),
						true
					);
				}
			} );
		}
	}

	/**
	 * エラーメッセージを表示
	 *
	 * @param {jQuery} field   フィールド要素
	 * @param {string} message エラーメッセージ
	 */
	function showError( field, message ) {
		const errorId = field.attr( 'id' ) + '-error';
		let errorElement = $( '#' + errorId );

		if ( errorElement.length === 0 ) {
			errorElement = $( '<div>' )
				.attr( 'id', errorId )
				.attr( 'role', 'alert' )
				.addClass( 'formii-form-error' );
			// 住所のようにサブフィールドを複数持つ型は、フィールド末尾にまとめると
			// どの欄のエラーか分からなくなる。該当する入力欄の直下に出す。
			const addressRow = field.closest( '.formii-address-row' );
			if ( addressRow.length ) {
				addressRow.append( errorElement );
			} else {
				field.closest( '.formii-form-field' ).append( errorElement );
			}
		}

		errorElement.text( message ).show();
		field.attr( 'aria-invalid', 'true' );
		field.attr( 'aria-describedby', errorId );
		field.addClass( 'formii-field-invalid' );
	}

	/**
	 * エラーメッセージをクリア
	 *
	 * @param {jQuery} field フィールド要素
	 */
	function clearError( field ) {
		const errorId = field.attr( 'id' ) + '-error';
		$( '#' + errorId ).hide();
		field.removeAttr( 'aria-invalid' );
		field.removeAttr( 'aria-describedby' );
		field.removeClass( 'formii-field-invalid' );
	}
} )( jQuery );
