import { createApp } from 'vue'
import { createPinia } from 'pinia'
import ElementPlus from 'element-plus'

import App from './App.vue'
import router from './router'
//import pinia from './stores'
import 'element-plus/dist/index.css'
import './assets/styles/main.css'
import { useAuthStore } from './stores/auth.store.ts'

const app = createApp(App)
app.use(createPinia())
app.use(router)
app.use(ElementPlus)

const authStore = useAuthStore()
authStore.init()

if (authStore.token) {
  await authStore.refreshUser()
}

app.mount('#app')
