<?php
/**
 * 47都道府県の静的リスト
 *
 * @package Formii
 * @since   1.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 47都道府県の配列を返す。
 *
 * @return string[] 都道府県名の配列（key = value）
 */
function formii_get_prefectures() {
	return array(
		__( 'Hokkaido', 'formii' ),
		__( 'Aomori', 'formii' ),
		__( 'Iwate', 'formii' ),
		__( 'Miyagi', 'formii' ),
		__( 'Akita', 'formii' ),
		__( 'Yamagata', 'formii' ),
		__( 'Fukushima', 'formii' ),
		__( 'Ibaraki', 'formii' ),
		__( 'Tochigi', 'formii' ),
		__( 'Gunma', 'formii' ),
		__( 'Saitama', 'formii' ),
		__( 'Chiba', 'formii' ),
		__( 'Tokyo', 'formii' ),
		__( 'Kanagawa', 'formii' ),
		__( 'Niigata', 'formii' ),
		__( 'Toyama', 'formii' ),
		__( 'Ishikawa', 'formii' ),
		__( 'Fukui', 'formii' ),
		__( 'Yamanashi', 'formii' ),
		__( 'Nagano', 'formii' ),
		__( 'Gifu', 'formii' ),
		__( 'Shizuoka', 'formii' ),
		__( 'Aichi', 'formii' ),
		__( 'Mie', 'formii' ),
		__( 'Shiga', 'formii' ),
		__( 'Kyoto', 'formii' ),
		__( 'Osaka', 'formii' ),
		__( 'Hyogo', 'formii' ),
		__( 'Nara', 'formii' ),
		__( 'Wakayama', 'formii' ),
		__( 'Tottori', 'formii' ),
		__( 'Shimane', 'formii' ),
		__( 'Okayama', 'formii' ),
		__( 'Hiroshima', 'formii' ),
		__( 'Yamaguchi', 'formii' ),
		__( 'Tokushima', 'formii' ),
		__( 'Kagawa', 'formii' ),
		__( 'Ehime', 'formii' ),
		__( 'Kochi', 'formii' ),
		__( 'Fukuoka', 'formii' ),
		__( 'Saga', 'formii' ),
		__( 'Nagasaki', 'formii' ),
		__( 'Kumamoto', 'formii' ),
		__( 'Oita', 'formii' ),
		__( 'Miyazaki', 'formii' ),
		__( 'Kagoshima', 'formii' ),
		__( 'Okinawa', 'formii' ),
	);
}

/**
 * 47都道府県の日本語名リスト（住所フィールドの静的セレクト用・オフライン）。
 *
 * WordPress の言語設定に関わらず、日本語名を返す。
 *
 * @return string[] 都道府県の日本語名配列
 */
function formii_get_prefectures_ja() {
	return array(
		'北海道',
		'青森県',
		'岩手県',
		'宮城県',
		'秋田県',
		'山形県',
		'福島県',
		'茨城県',
		'栃木県',
		'群馬県',
		'埼玉県',
		'千葉県',
		'東京都',
		'神奈川県',
		'新潟県',
		'富山県',
		'石川県',
		'福井県',
		'山梨県',
		'長野県',
		'岐阜県',
		'静岡県',
		'愛知県',
		'三重県',
		'滋賀県',
		'京都府',
		'大阪府',
		'兵庫県',
		'奈良県',
		'和歌山県',
		'鳥取県',
		'島根県',
		'岡山県',
		'広島県',
		'山口県',
		'徳島県',
		'香川県',
		'愛媛県',
		'高知県',
		'福岡県',
		'佐賀県',
		'長崎県',
		'熊本県',
		'大分県',
		'宮崎県',
		'鹿児島県',
		'沖縄県',
	);
}
