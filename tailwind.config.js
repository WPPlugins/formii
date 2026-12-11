/**
 * Tailwind CSS設定
 *
 * @package
 */

module.exports = {
	content: [ './src/**/*.{js,jsx,ts,tsx}', './admin/partials/**/*.php' ],
	theme: {
		extend: {
			fontFamily: {
				serif: [ 'Fraunces', 'Georgia', 'Noto Serif JP', 'serif' ],
				sans: [ 'Sora', 'system-ui', 'Noto Sans JP', 'sans-serif' ],
				mono: [
					'JetBrains Mono',
					'ui-monospace',
					'SFMono-Regular',
					'Menlo',
					'monospace',
				],
			},
			colors: {
				formii: {
					bg: '#f6f7fa',
					surface: '#ffffff',
					'surface-2': '#fafbfc',
					border: '#e7e8ee',
					'border-strong': '#d7d9e2',
					text: '#0f1115',
					'text-sub': '#555863',
					muted: '#8a8d99',
					accent: '#4f46e5',
					'accent-2': '#6366f1',
					'accent-soft': '#eef0ff',
					success: '#0f9d58',
					'success-soft': '#e8f6ee',
					warn: '#c77700',
					'warn-soft': '#fdf3e0',
					danger: '#b42318',
					'danger-soft': '#fde8e8',
				},
			},
			borderRadius: {
				'formii-xs': '6px',
				'formii-sm': '8px',
				'formii-md': '9px',
				'formii-lg': '10px',
				'formii-xl': '14px',
			},
		},
	},
	plugins: [],
	prefix: '',
	important: false,
	corePlugins: {
		preflight: false,
	},
};
