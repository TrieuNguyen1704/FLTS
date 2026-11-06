import { createApp } from 'vue'
import '@fontsource/be-vietnam-pro/400.css'
import '@fontsource/be-vietnam-pro/500.css'
import '@fontsource/be-vietnam-pro/600.css'
import '@fontsource/be-vietnam-pro/700.css'
import App from './App.vue'
import router from './router'
import { initTheme } from './utils/theme'
import './assets/main.css'

initTheme()
createApp(App).use(router).mount('#app')
