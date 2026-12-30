import api from '@/utils/axios.ts'
import type { ApiResponse } from '@/types/api.ts'
import type {
	Product,
	ProductOption,
	ProductListParams,
	ProductFormRequest,
	ProductListData,
} from '@/types/product.ts'

const DOMAIN = 'products'

export const getProductList = (params: ProductListParams) => {
	return api.get<ApiResponse<ProductListData>>(`${DOMAIN}`, {
		params,
	})
}
export const getProductOptions = (params: Omit<ProductListParams, 'is_option'>) => {
	return api.get<ApiResponse<ProductOption[]>>(`${DOMAIN}`, {
		params: {
			...params,
			is_option: 1,
		},
	})
}
export const showProductApi = (id: number) => {
	return api.get<ApiResponse<Product>>(`${DOMAIN}/${id}`)
}
export const createProductApi = (data:ProductFormRequest) => {
	return api.post<ApiResponse<Product>>(`${DOMAIN}`,data)
}
export const updateProductApi = (id:number,data:ProductFormRequest) => {
	return api.put<ApiResponse<Product>>(`${DOMAIN}/${id}`,data)
}
export const deleteProductApi = (id: number) => {
	return api.delete<ApiResponse<null>>(`${DOMAIN}/${id}`)
}

