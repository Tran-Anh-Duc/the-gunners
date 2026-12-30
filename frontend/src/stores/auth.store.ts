import { defineStore } from 'pinia'
import { loginApi, logoutApi, meApi } from '@/api/auth.api'
import type { AuthUser, LoginRequest, LoginResponse } from '@/types/api'
import type { AuthMeResponse } from '@/types/authMe'
import { jwtDecode } from 'jwt-decode'
import { mapAuthMeResponse } from '@/utils/authSession'

export const useAuthStore = defineStore('auth', {
  state: () => ({
    user: null as AuthUser | null,
    activeBusiness: null as AuthMeResponse['active_business'] | null,
    token: '' as string,
    loading: false,
    isLoggingOut: false,
    expires_in: 0 as number,
  }),

  actions: {
    async login(data: LoginRequest) {
      try {
        this.loading = true
        const res = await loginApi(data)
        this.token = res.data.data.access_token
        this.expires_in = res.data.data.expires_in
        this.activeBusiness = null
        const decoded: any = jwtDecode(this.token)
        this.user = decoded.data
        localStorage.setItem('token', this.token)
        localStorage.setItem(
          'token_expired_at',
          String(Date.now() + Number(this.expires_in) * 1000),
        )
        return true
      } catch (e) {
        console.log('login error', e)
        return false
      } finally {
        this.loading = false
      }
    },
    clearSession() {
      this.user = null
      this.activeBusiness = null
      this.token = ''
      this.loading = false
      this.isLoggingOut = false
      localStorage.removeItem('token')
      localStorage.removeItem('token_expired_at')
    },

    async logout() {
      if (this.isLoggingOut) return false

      this.isLoggingOut = true

      try {
        if (this.token || localStorage.getItem('token')) {
          await logoutApi()
        }
      } catch (error) {
        console.warn('Logout request failed; clearing the local session.', error)
      } finally {
        this.clearSession()
        window.location.href = '/login'
      }

      return true
    },

    init() {
      const token = localStorage.getItem('token')
      const expired = localStorage.getItem('token_expired_at')

      if (!token || !expired) return

      if (Date.now() > Number(expired)) {
        this.clearSession()
        window.location.href = '/login'
        return
      }

      this.token = token
      this.activeBusiness = null

      try {
        const decoded: any = jwtDecode(token)
        this.user = decoded.data
      } catch (e) {
        this.clearSession()
        window.location.href = '/login'
      }
    },
    async refreshUser() {
      try {
        const response = await meApi()
        this.activeBusiness = response.data.active_business
        this.user = mapAuthMeResponse(response.data)
        return true
      } catch {
        this.clearSession()
        return false
      }
    },
  },
})
