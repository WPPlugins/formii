/**
 * Webpack設定
 *
 * @wordpress/scriptsのデフォルト設定を拡張して、
 * 複数のエントリーポイントをビルドできるようにします。
 *
 * @package
 */

const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const path = require( 'path' );

module.exports = {
	...defaultConfig,
	entry: {
		// 管理画面の各ページ
		'admin/inquiry-list': path.resolve(
			process.cwd(),
			'src/admin/inquiry-list.js'
		),
		'admin/form-builder': path.resolve(
			process.cwd(),
			'src/admin/form-builder.js'
		),
		'admin/settings': path.resolve(
			process.cwd(),
			'src/admin/settings.js'
		),
		// ライセンス・プラン画面は Formii Pro が提供するため無料コアではビルドしない.
		// スタイルシート
		'admin/form-builder-style': path.resolve(
			process.cwd(),
			'src/admin/styles/form-builder.css'
		),
		// フロントエンド（将来実装）
		// 'public/form-display': path.resolve(process.cwd(), 'src/public/form-display.js'),
	},
	output: {
		path: path.resolve( process.cwd(), 'build' ),
		filename: '[name].js',
	},
};
