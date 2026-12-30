import type { AuthUser } from '../types/api.ts'
import type { AuthMeResponse } from '../types/authMe.ts'

export const mapAuthMeResponse = (response: AuthMeResponse): AuthUser => ({
  ...response.user,
  business_id: response.active_business.id,
  business_name: response.active_business.name,
})
