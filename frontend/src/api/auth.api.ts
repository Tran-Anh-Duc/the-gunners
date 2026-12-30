import api from '@/utils/axios.ts'
import type {ApiResponse, LoginRequest, LoginResponse, LogoutResponse} from '@/types/api.ts'
import type {AuthMeResponse} from '@/types/authMe.ts'

const DOMAIN = 'auth'

export const loginApi = (data: LoginRequest) => {
	return api.post<ApiResponse<LoginResponse>>(`${DOMAIN}/login`, data)
}
export const logoutApi = () => {
	return api.post<LogoutResponse>(`${DOMAIN}/logout`)
}
export const meApi = () => {
	return api.get<AuthMeResponse>(`${DOMAIN}/me`)
}
