<?php
/**
 * Formii Pro 案内ページ（管理画面パーシャル）
 *
 * 無料版に置く唯一の Pro 導線。Pro の機能を「各プランのターゲット層」に沿って
 * 紹介し formii.net へ誘導する。ライセンスキー入力・プランロック表現・ナグは
 * 含めない（WP.org ガイドライン準拠）。
 *
 * @package Formii
 * @since   1.3.0
 */

// このファイルへの直接アクセスを防ぐ.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$formii_sales_url = defined( 'FORMII_SALES_URL' ) ? FORMII_SALES_URL : 'https://formii.net/';

/*
 * プランのティア構成。上位プランは下位を内包する。各ティアは「ターゲット層
 * （audience）」「訴求ヘッドライン（headline）」「解放される機能（features）」を持つ。
 * features は [ アイコン, 機能名, 説明 ]。自動返信メールは無料の標準機能のため、
 * Pro 案内には含めない。
 */
$formii_pro_tiers = array(
	array(
		'key'      => 'personal',
		'name'     => __( 'Personal', 'formii' ),
		'audience' => __( 'For individuals & freelancers', 'formii' ),
		'headline' => __( 'Less typing for visitors, less spam for you.', 'formii' ),
		'includes' => '',
		'featured' => false,
		'ribbon'   => '',
		'features' => array(
			array(
				'fa-solid fa-location-dot',
				__( 'Postal code auto-fill', 'formii' ),
				__( 'Fills in the address from the postal code, using Japan Post data bundled with Formii Pro.', 'formii' ),
			),
			array(
				'fa-solid fa-keyboard',
				__( 'Furigana auto-fill', 'formii' ),
				__( 'Fills in furigana as visitors type their name.', 'formii' ),
			),
			array(
				'fa-solid fa-file',
				__( 'Add to Page', 'formii' ),
				__( 'Add forms to pages and posts straight from the form editor.', 'formii' ),
			),
			array(
				'fa-solid fa-shield-halved',
				__( 'Spam protection', 'formii' ),
				__( 'Honeypot and rate limiting block spam bots.', 'formii' ),
			),
			array(
				'fa-solid fa-shapes',
				__( 'Advanced field types', 'formii' ),
				__( 'Date & time, number, rating, confirmation, file upload, section, and hidden fields.', 'formii' ),
			),
			array(
				'fa-solid fa-star',
				__( 'Star important inquiries', 'formii' ),
				__( 'Flag key inquiries and filter your list by starred items.', 'formii' ),
			),
		),
	),
	array(
		'key'      => 'small_business',
		'name'     => __( 'Small Business', 'formii' ),
		'audience' => __( 'For small teams & growing businesses', 'formii' ),
		'headline' => __( 'Handle inquiries as a team.', 'formii' ),
		'includes' => __( 'Everything in Personal, plus:', 'formii' ),
		// Pro の販売開始前は利用実績を示す強調（「人気No.1」等）を付けない.
		'featured' => false,
		'ribbon'   => '',
		'features' => array(
			array(
				'fa-solid fa-tags',
				__( 'Status management', 'formii' ),
				__( 'Track and filter inquiries by their status.', 'formii' ),
			),
			array(
				'fa-solid fa-note-sticky',
				__( 'Internal memos', 'formii' ),
				__( 'Share private notes on inquiries across your team.', 'formii' ),
			),
			array(
				'fa-solid fa-layer-group',
				__( 'Bulk operations', 'formii' ),
				__( 'Update or delete up to 1,000 inquiries at once.', 'formii' ),
			),
			array(
				'fa-solid fa-shield-halved',
				__( 'reCAPTCHA v3', 'formii' ),
				__( 'Adds Google reCAPTCHA v3 on top of the Personal spam protection.', 'formii' ),
			),
			array(
				'fa-solid fa-calendar-check',
				__( 'Submission period & capacity', 'formii' ),
				__( 'Close forms automatically by date or once a set number of entries arrive.', 'formii' ),
			),
		),
	),
	array(
		'key'      => 'business',
		'name'     => __( 'Business', 'formii' ),
		'audience' => __( 'For established teams with advanced needs', 'formii' ),
		'headline' => __( 'Build complex forms and workflows, your way.', 'formii' ),
		'includes' => __( 'Everything in Small Business, plus:', 'formii' ),
		'featured' => false,
		'ribbon'   => '',
		'features' => array(
			array(
				'fa-solid fa-code-branch',
				__( 'Conditional logic', 'formii' ),
				__( 'Show or hide fields based on what the user enters.', 'formii' ),
			),
			array(
				'fa-solid fa-list-check',
				__( 'Custom statuses', 'formii' ),
				__( 'Design your own inquiry workflow with custom statuses.', 'formii' ),
			),
			array(
				'fa-solid fa-file-csv',
				__( 'CSV export', 'formii' ),
				__( 'Download your inquiries as a spreadsheet for analysis.', 'formii' ),
			),
			array(
				'fa-solid fa-trash-can',
				__( 'Inquiry retention', 'formii' ),
				__( 'Automatically delete old inquiries with their attachments and memos, after an advance email notice.', 'formii' ),
			),
		),
	),
);
?>
<div class="wrap formii-admin formii-pro-page">

	<?php
	/*
	 * WordPress は管理通知（他プラグインの admin_notices。例: Action Scheduler の
	 * past-due 通知）を、.wrap 内の最初の見出し、または .wp-header-end マーカーの
	 * 直前へ JavaScript で集約する。ヒーローの装飾内に通知が紛れ込まないよう、
	 * 先頭にスクリーンリーダー用見出しと wp-header-end を置き、通知をヒーローの
	 * 外（この位置）へ確実に追い出す。
	 */
	?>
	<h1 class="screen-reader-text"><?php esc_html_e( 'Formii Pro – Contact Form Builder Add-on', 'formii' ); ?></h1>
	<hr class="wp-header-end">

	<div class="formii-pro-hero">
		<span class="formii-pro-hero__badge">
			<i class="fa-solid fa-crown" aria-hidden="true"></i>
			<?php esc_html_e( 'PRO', 'formii' ); ?>
		</span>
		<div class="formii-pro-hero__title"><?php esc_html_e( 'Formii Pro – Contact Form Builder Add-on', 'formii' ); ?></div>
		<p class="formii-pro-hero__intro">
			<?php esc_html_e( 'An optional add-on that extends Formii with advanced capabilities for growing teams.', 'formii' ); ?><br>
			<span class="formii-pro-hero__intro-line"><?php esc_html_e( 'The free plugin works fully on its own — Pro is only needed when you want more.', 'formii' ); ?></span><br>
			<span class="formii-pro-hero__intro-line"><?php esc_html_e( 'Formii Pro is coming soon.', 'formii' ); ?></span>
		</p>
		<a
			class="formii-pro-hero__cta"
			href="<?php echo esc_url( $formii_sales_url ); ?>"
			target="_blank"
			rel="noopener noreferrer"
		>
			<?php esc_html_e( 'Learn more about Formii Pro', 'formii' ); ?>
			<i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
		</a>
	</div>

	<div class="formii-pro-tiers-intro">
		<h2 class="formii-pro-tiers-intro__title">
			<?php esc_html_e( 'A plan for every stage of growth', 'formii' ); ?>
		</h2>
		<p class="formii-pro-tiers-intro__lead">
			<?php esc_html_e( 'Every Pro plan builds on the one before it. Choose where your team is today — you can always move up as you grow.', 'formii' ); ?>
		</p>
	</div>

	<div class="formii-pro-tiers">
		<?php
		foreach ( $formii_pro_tiers as $formii_tier ) :
			$formii_tier_classes = 'formii-pro-tier';
			if ( ! empty( $formii_tier['featured'] ) ) {
				$formii_tier_classes .= ' formii-pro-tier--featured';
			}
			?>
			<article class="<?php echo esc_attr( $formii_tier_classes ); ?>">
				<?php if ( ! empty( $formii_tier['ribbon'] ) ) : ?>
					<span class="formii-pro-tier__ribbon">
						<i class="fa-solid fa-fire" aria-hidden="true"></i>
						<?php echo esc_html( $formii_tier['ribbon'] ); ?>
					</span>
				<?php endif; ?>

				<header class="formii-pro-tier__header">
					<span class="formii-pro-tier__name"><?php echo esc_html( $formii_tier['name'] ); ?></span>
					<span class="formii-pro-tier__audience"><?php echo esc_html( $formii_tier['audience'] ); ?></span>
				</header>

				<p class="formii-pro-tier__headline"><?php echo esc_html( $formii_tier['headline'] ); ?></p>

				<?php if ( ! empty( $formii_tier['includes'] ) ) : ?>
					<p class="formii-pro-tier__includes">
						<i class="fa-solid fa-circle-plus" aria-hidden="true"></i>
						<?php echo esc_html( $formii_tier['includes'] ); ?>
					</p>
				<?php endif; ?>

				<ul class="formii-pro-tier__features">
					<?php foreach ( $formii_tier['features'] as $formii_feature ) : ?>
						<li class="formii-pro-tier__feature">
							<span class="formii-pro-tier__feature-icon">
								<i class="<?php echo esc_attr( $formii_feature[0] ); ?>" aria-hidden="true"></i>
							</span>
							<span class="formii-pro-tier__feature-text">
								<span class="formii-pro-tier__feature-title"><?php echo esc_html( $formii_feature[1] ); ?></span>
								<span class="formii-pro-tier__feature-desc"><?php echo esc_html( $formii_feature[2] ); ?></span>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			</article>
		<?php endforeach; ?>
	</div>

	<div class="formii-pro-page__footer-cta">
		<a
			class="formii-pro-hero__cta formii-pro-hero__cta--ghost"
			href="<?php echo esc_url( $formii_sales_url ); ?>"
			target="_blank"
			rel="noopener noreferrer"
		>
			<?php esc_html_e( 'Get notified when Formii Pro launches', 'formii' ); ?>
			<i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
		</a>
	</div>
</div>
