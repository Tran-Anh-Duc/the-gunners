import api from '@/utils/axios.ts'
import type { ApiResponse } from '@/types/api.ts'
import type {
	WarehouseDocumentListData,
	WarehouseDocumentListParams,
	WarehouseDocument,
	WarehouseDocumentPayload
} from '@/types/WarehouseDocument.ts'
import { warehouseDocumentActionPath } from '@/utils/warehouseDocumentActions'

const DOMAIN = 'warehouse-documents'

export const getWarehouseDocumentList = (params: WarehouseDocumentListParams) => {
	return api.get<ApiResponse<WarehouseDocumentListData>>(`${DOMAIN}`,{
		params
	})
}
export const showWarehouseDocumentApi = (id:number) => {
	return api.get<ApiResponse<WarehouseDocument>>(`${DOMAIN}/${id}`)
}
export const createWarehouseDocumentApi = (data: WarehouseDocumentPayload) => {
	return api.post<ApiResponse<WarehouseDocument>>(`${DOMAIN}`,data)
}
export const updateWarehouseDocumentApi = (id:number,data:WarehouseDocumentPayload) => {
	return api.put<ApiResponse<WarehouseDocument>>(`${DOMAIN}/${id}`,data)
}
export const confirmWarehouseDocumentApi = (id: number) => {
	return api.post<ApiResponse<WarehouseDocument>>(warehouseDocumentActionPath(id, 'confirm'))
}
export const cancelWarehouseDocumentApi = (id: number) => {
	return api.post<ApiResponse<WarehouseDocument>>(warehouseDocumentActionPath(id, 'cancel'))
}
export const deleteWarehouseDocumentApi = (id: number) => {
	return api.delete<ApiResponse<null>>(`${DOMAIN}/${id}`)
}

