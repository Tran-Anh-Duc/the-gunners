import type { AuthUser } from './api'

export interface AuthMeResponse {
  user: Pick<AuthUser, 'id' | 'name' | 'email'>
  active_business: {
    id: number
    code: string | null
    name: string | null
    role: string
    is_owner: boolean
    status: string
  }
}
