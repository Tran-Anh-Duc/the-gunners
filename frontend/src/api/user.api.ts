import api from '@/utils/axios.ts'
import type {
  DataSearch,
  User,
  UserListData,
  CreateUserResponse,
  CreateUserRequest,
  UpdateUserPayload
} from '@/types/user.ts'
import type {ApiResponse} from "@/types/api.ts";

const DOMAIN = 'users'

export const getUserList = (params: DataSearch) => {
  return api.get<ApiResponse<UserListData>>(`${DOMAIN}`, {
    params,
  })
}
export const createUserApi = (data: CreateUserRequest) => {
  return api.post<ApiResponse<CreateUserResponse>>(`${DOMAIN}`, data)
}
export const showUserApi = (id:number) => {
  return api.get<ApiResponse<User>>(`${DOMAIN}/${id}`,)
}

export const  updateUserApi  = (id: number, data:UpdateUserPayload) => {
  return api.put<ApiResponse<User>>(`${DOMAIN}/${id}`,data)
}
export const deleteUserApi = (id: number) => {
  return api.delete<ApiResponse<null>>(`${DOMAIN}/${id}`)
}


