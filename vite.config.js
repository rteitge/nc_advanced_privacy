import { createAppConfig } from '@nextcloud/vite-config'

export default createAppConfig({
	'admin-settings': 'src/admin-settings.js',
}, {
	inlineCSS: true,
})
