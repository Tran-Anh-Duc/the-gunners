import api from '@/utils/axios.ts'
import type {ApiResponse} from "@/types/api.ts";
import type  {Warehouse, WarehouseListData, WarehouseFormRequest, WarehouseListParams } from '@/types/warehouse.ts'

const DOMAIN = 'warehouses'

export const getWarehouseList = (params: WarehouseListParams) => {
  return  api.get<ApiResponse<WarehouseListData>>(`${DOMAIN}`, {
    params
  })
}
export const getWarehouseOptions = (params: Omit<WarehouseListParams, 'is_option'>) => {
  return api.get<ApiResponse<Pick<Warehouse, 'id' | 'code' | 'name'>[]>>(`${DOMAIN}`, {
    params: {
      ...params,
      is_option: 1,
    },
  })
}
export const showWarehouseApi = (id: number) => {
  return api.get<ApiResponse<Warehouse>>(`${DOMAIN}/${id}`)
}
export const updateWarehouseApi = (id:number,data:WarehouseFormRequest) => {
	return api.put<ApiResponse<Warehouse>>(`${DOMAIN}/${id}`,data)
}
export const createWarehouseApi = (data:WarehouseFormRequest) => {
	return api.post<ApiResponse<Warehouse>>(`${DOMAIN}`,data)
}
export const deleteWarehouseApi = (id: number) => {
	return api.delete<ApiResponse<null>>(`${DOMAIN}/${id}`)
}
