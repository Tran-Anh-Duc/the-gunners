import axios from 'axios'

const apiBaseUrl = import.meta.env.VITE_API_URL?.trim()

if (!apiBaseUrl) {
  throw new Error('VITE_API_URL must be configured before starting the frontend.')
}

const api = axios.create({
  baseURL: apiBaseUrl,
  timeout: 10000,
})

// 🔑 Request interceptor (gắn token)
api.interceptors.request.use(
  (config) => {
    const token: string | null = localStorage.getItem('token')

    if (token) {
      config.headers.Authorization = `Bearer ${token}`
    }

    return config
  },
  (error) => Promise.reject(error),
)

// ❌ Response interceptor (handle lỗi)
api.interceptors.response.use(
  (response) => {
    return response
  },
  (error) => {
    if (error.response?.status === 401 && error.config?.url !== 'auth/logout') {
      // token hết hạn / chưa login
      localStorage.removeItem('token')
      localStorage.removeItem('token_expired_at')
      // redirect login
      if (window.location.pathname !== '/login') {
        window.location.href = '/login'
      }
    }

    return Promise.reject(error)
  },
)

export default api
