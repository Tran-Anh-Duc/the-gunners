<script setup lang="ts">
import { ref, onMounted, reactive, computed, onUnmounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Box, Filter, Plus, Refresh, Search } from '@element-plus/icons-vue'
import type { FormInstance } from 'element-plus'
import dayjs from 'dayjs'
import type {
	InventoryOpeningGroup,
	InventoryOpening,
	InventoryOpeningTableRow,
	InventoryOpeningForm
} from '@/types/inventoryOpening.ts'
import type { InventoryOpeningListParams } from '@/types/inventoryOpening.ts'
import type { Pagination } from '@/types/pagination.ts'
import {
	getInventoryOpeningsList,
	createInventoryOpeningApi,
	showInventoryOpeningApi,
	updateInventoryOpeningApi
} from '@/api/inventoryOpening.api.ts'
import type { ProductOption } from '@/types/product.ts'
import type { Warehouse } from '@/types/warehouse.ts'
import { getProductOptions } from '@/api/product.api.ts'
import { getWarehouseOptions } from '@/api/warehouse.api.ts'
import { normalizeApiError } from '@/utils/notify.ts'

type WarehouseOption = Pick<Warehouse, 'id' | 'code' | 'name'>

const isMobile = ref(false)
const drawerSize = computed(() => (isMobile.value ? '100%' : '90%'))

const loading = ref(false)
const inventoryOpeningGroups = ref<InventoryOpeningGroup[]>([])

const pagination = reactive<Pagination>({
	page: 1,
	pageSize: 10,
	total: 0,
})

const searchForm = reactive({
	warehouse_id: undefined as number | undefined,
	product_id: undefined as number | undefined,

	opening_date_from: '',
	opening_date_to: '',
})

const filterWarehouseOptions = ref<WarehouseOption[]>([])
const filterProductOptions = ref<ProductOption[]>([])
const filterWarehouseLoading = ref(false)
const filterProductLoading = ref(false)

const buildListParams = (): InventoryOpeningListParams => {
	const params: InventoryOpeningListParams = {
		page: pagination.page,
		per_page: pagination.pageSize,
	}

	if (searchForm.warehouse_id !== undefined) {
		params.warehouse_id = searchForm.warehouse_id
	}

	if (searchForm.product_id !== undefined) {
		params.product_id = searchForm.product_id
	}

	if (searchForm.opening_date_from) {
		params.opening_date_from = searchForm.opening_date_from
	}

	if (searchForm.opening_date_to) {
		params.opening_date_to = searchForm.opening_date_to
	}

	return params
}

const toProductRow = (
	group: InventoryOpeningGroup,
	detail: InventoryOpening,
	index: number,
): InventoryOpeningTableRow => ({
	row_type: 'product',
	row_key: `product-${group.warehouse_id}-${detail.id}`,
	warehouse_id: group.warehouse_id,
	index: index + 1,
	opening_id: detail.id,
	product_id: detail.product_id,
	product_name: detail.product_name,
	unit_id: detail.unit_id,
	unit_name: detail.unit_name,
	quantity: detail.quantity,
	unit_cost: detail.unit_cost,
	total_cost: detail.total_cost,
	note: detail.note,
})

const tableRows = computed<InventoryOpeningTableRow[]>(() => {
	const rows: InventoryOpeningTableRow[] = []

	inventoryOpeningGroups.value.forEach((group) => {
		rows.push({
			row_type: 'warehouse_summary',
			row_key: `warehouse-${group.warehouse_id}`,
			warehouse_id: group.warehouse_id,
			warehouse_code: group.warehouse?.code ?? '',
			warehouse_name: group.warehouse?.name ?? '',
			opening_date: group.opening_date ?? undefined,
			total_quantity: group.total_quantity,
			warehouse_total_cost: group.total_cost,
		})

		rows.push({
			row_type: 'product_header',
			row_key: `product-header-${group.warehouse_id}`,
			warehouse_id: group.warehouse_id,
		})

		group.details.forEach((detail, index) => {
			rows.push(toProductRow(group, detail, index))
		})
	})

	return rows
})

const getTableRowClassName = ({ row }: { row: InventoryOpeningTableRow }): string => {
	if (row.row_type === 'warehouse_summary') {
		return 'inventory-opening-table__warehouse-row'
	}

	if (row.row_type === 'product_header') {
		return 'inventory-opening-table__header-row'
	}

	return 'inventory-opening-table__product-row'
}

const formatNumber = (value: number | string | null | undefined): string => {
	if (value === null || value === undefined || value === '') {
		return '--'
	}

	const number = Number(value)
	return Number.isFinite(number) ? number.toLocaleString('vi-VN') : '--'
}

const formatText = (value: string | null | undefined): string => {
	return value?.trim() ? value : '--'
}

const fetchInventoryOpenings = async () => {
	loading.value = true
	inventoryOpeningGroups.value = []

	try {
		const res = await getInventoryOpeningsList(buildListParams())
		const data = res.data.data
		inventoryOpeningGroups.value = data.items || []
		pagination.page = data.current_page || 1
		pagination.pageSize = data.per_page || pagination.pageSize
		pagination.total = data.total || 0
	} catch (error) {
		ElMessage.error('Không thể tải danh sách tồn đầu kỳ.')
	} finally {
		loading.value = false
	}
}

const validateDateRange = (): boolean => {
	if (
		searchForm.opening_date_from &&
		searchForm.opening_date_to &&
		searchForm.opening_date_from > searchForm.opening_date_to
	) {
		ElMessage.warning('Từ ngày không được lớn hơn đến ngày.')
		return false
	}

	return true
}

const handleSearch = () => {
	if (!validateDateRange()) {
		return
	}

	pagination.page = 1
	void fetchInventoryOpenings()
}

const handleReset = () => {
	searchForm.warehouse_id = undefined
	searchForm.product_id = undefined
	searchForm.opening_date_from = ''
	searchForm.opening_date_to = ''
	pagination.page = 1
	void fetchInventoryOpenings()
}

const handlePageChange = (page: number) => {
	pagination.page = page
	void fetchInventoryOpenings()
}

const loadFilterOptions = async () => {
	filterWarehouseLoading.value = true
	filterProductLoading.value = true

	const [warehouseResult, productResult] = await Promise.allSettled([
		getWarehouseOptions({ name: '' }),
		getProductOptions({ name: '' }),
	])

	if (warehouseResult.status === 'fulfilled') {
		filterWarehouseOptions.value = warehouseResult.value.data.data
	} else {
		ElMessage.error('Không thể tải danh sách kho để lọc.')
	}

	if (productResult.status === 'fulfilled') {
		filterProductOptions.value = productResult.value.data.data
	} else {
		ElMessage.error('Không thể tải danh sách sản phẩm để lọc.')
	}

	filterWarehouseLoading.value = false
	filterProductLoading.value = false
}

// submit form

const drawerVisible = ref(false)
const drawerMode = ref<'create' | 'edit'>('create')
const submitLoading = ref(false)
const formRef = ref<FormInstance>()
const fieldErrors = reactive<Record<string, string[]>>({})
const detailLoading = ref(false)
let detailRequestToken = 0

const clearFieldErrors = () => {
	Object.keys(fieldErrors).forEach((field) => delete fieldErrors[field])
	formRef.value?.clearValidate()
}

const clearFieldError = (field: string) => {
	delete fieldErrors[field]
	formRef.value?.clearValidate(field)
}

const fieldError = (field: string): string => {
	return fieldErrors[field]?.join(' | ') ?? ''
}

const setValidationErrors = (error: unknown): boolean => {
	const normalized = normalizeApiError(
		error,
		'Không thể lưu tồn đầu kỳ. Vui lòng kiểm tra dữ liệu và thử lại.',
	)
	const knownFields = new Set(['warehouse_id', 'product_id', 'opening_date', 'quantity', 'unit_cost', 'note'])
	let hasUnmappedErrors = false

	Object.entries(normalized.fieldErrors).forEach(([field, messages]) => {
		if (knownFields.has(field)) {
			fieldErrors[field] = messages
		} else {
			hasUnmappedErrors = true
		}
	})

	if (normalized.status !== 422 || hasUnmappedErrors || Object.keys(normalized.fieldErrors).length === 0) {
		ElMessage.error(normalized.message)
	}

	return Object.keys(normalized.fieldErrors).length > 0
}

const defaultForm = (): InventoryOpeningForm => ({
	warehouse_id: undefined,
	product_id: undefined,
	opening_date: dayjs().format('YYYY-MM-DD'),
	quantity: undefined,
	unit_cost: undefined,
	note: null,
})
const form = reactive<InventoryOpeningForm>(defaultForm())
const resetForm = () => {
	Object.assign(form, defaultForm())
	clearFieldErrors()
	displayedProductName.value = ''
	displayedUnitName.value = ''
}

const formRules = {
	warehouse_id: [
		{ required: true, message: 'Vui lòng chọn kho.', trigger: 'change' },
		{
			validator: (_rule: unknown, value: number | undefined, callback: (error?: Error) => void) => {
				if (
					value !== undefined &&
					!warehouse_options.value.some((warehouse) => warehouse.id === value)
				) {
					callback(new Error('Vui lòng chọn kho từ danh sách hợp lệ.'))
					return
				}
				callback()
			},
			trigger: 'change',
		},
	],
	opening_date: [
		{ required: true, message: 'Vui lòng chọn ngày tồn đầu kỳ.', trigger: 'change' },
		{
			validator: (_rule: unknown, value: string | undefined, callback: (error?: Error) => void) => {
				if (value && !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
					callback(new Error('Ngày tồn đầu kỳ không đúng định dạng.'))
					return
				}
				callback()
			},
			trigger: 'change',
		},
	],
	product_id: [
		{ required: true, message: 'Vui lòng chọn sản phẩm.', trigger: 'change' },
		{
			validator: (_rule: unknown, value: number | undefined, callback: (error?: Error) => void) => {
				if (
					value !== undefined &&
					!product_options.value.some((product) => product.id === value)
				) {
					callback(new Error('Vui lòng chọn sản phẩm từ danh sách hợp lệ.'))
					return
				}
				callback()
			},
			trigger: 'change',
		},
	],
	quantity: [
		{
			required: true,
			message: 'Vui lòng nhập số lượng tồn.',
			trigger: ['change', 'blur'],
		},
		{
			validator: (_rule: unknown, value: number | undefined, callback: (error?: Error) => void) => {
				if (value === undefined || value === null || value === '') {
					callback(new Error('Vui lòng nhập số lượng tồn.'))
					return
				}

				if (!Number.isFinite(Number(value)) || Number(value) < 0) {
					callback(new Error('Số lượng tồn phải là số lớn hơn hoặc bằng 0.'))
					return
				}
				callback()
			},
			trigger: ['change', 'blur'],
		},
	],
	unit_cost: [
		{
			validator: (_rule: unknown, value: number | undefined | null, callback: (error?: Error) => void) => {
				if (value === undefined || value === null || value === '') {
					callback()
					return
				}

				if (!Number.isFinite(Number(value)) || Number(value) < 0) {
					callback(new Error('Giá vốn phải là số lớn hơn hoặc bằng 0.'))
					return
				}
				callback()
			},
			trigger: ['change', 'blur'],
		},
	],
}

const handleCreate = () => {
	detailRequestToken += 1
	detailLoading.value = false
	drawerMode.value = 'create'
	editingId.value = null
	resetForm()
	drawerVisible.value = true
}

const warehouse_options = ref<WarehouseOption[]>([])
const warehouse_loading = ref(false)

const product_options = ref<ProductOption[]>([])
const product_loading = ref(false)
const displayedProductName = ref('')
const displayedUnitName = ref('')

const formatMoney = (value: number | string | null | undefined): string => {
	if (value === null || value === undefined || value === '') return '0'

	const number = Number(value)

	if (isNaN(number)) return '0'

	return new Intl.NumberFormat('vi-VN').format(number)
}

const handleSearchWarehouse = async (query: string) => {
	warehouse_loading.value = true

	try {
		const res = await getWarehouseOptions({
			name: query,
		})

		warehouse_options.value = res.data.data
	} catch (error) {
		ElMessage.error('Không thể tải danh sách kho.')
	} finally {
		warehouse_loading.value = false
	}
}

const handleSearchProduct = async (query: string) => {
	product_loading.value = true

	try {
		const res = await getProductOptions({
			name: query,
		})

		product_options.value = res.data.data
	} catch (error) {
		ElMessage.error('Không thể tải danh sách sản phẩm.')
	} finally {
		product_loading.value = false
	}
}

const handleSelectProduct = (productId: number | null) => {
	const product = product_options.value.find((item) => item.id === productId)

	if (!product) {
		form.product_id = undefined
		clearFieldError('product_id')
		displayedProductName.value = ''
		displayedUnitName.value = ''
		return
	}

	form.product_id = product.id
	clearFieldError('product_id')
	displayedProductName.value = product.name
	displayedUnitName.value = product.unit?.name || ''
}

const handleSubmit = async () => {
	try {
		await formRef.value?.validate()
	} catch {
		return
	}

	submitLoading.value = true

	try {
		const payload = {
			warehouse_id: form.warehouse_id,
			product_id: form.product_id,
			opening_date: form.opening_date,
			quantity: form.quantity,
			unit_cost: form.unit_cost ?? null,
			note: form.note,
		}

		if (drawerMode.value === 'edit' && editingId.value) {
			await updateInventoryOpeningApi(editingId.value, payload)
			ElMessage.success('Cập nhật tồn đầu kỳ thành công')
		} else {
			await createInventoryOpeningApi(payload)
			ElMessage.success('Thêm mới tồn đầu kỳ thành công')
		}

		drawerVisible.value = false
		resetForm()
		await fetchInventoryOpenings()
	} catch (error) {
		setValidationErrors(error)
	} finally {
		submitLoading.value = false
	}
}

const editingId = ref<number | null>(null)

const handleEdit = async (row: InventoryOpeningTableRow) => {
	if (row.opening_id === undefined) {
		return
	}

	const id = row.opening_id
	const requestToken = ++detailRequestToken
	drawerMode.value = 'edit'
	editingId.value = id
	resetForm()
	detailLoading.value = true

	try {
		const res = await showInventoryOpeningApi(id)
		const data = res.data.data
		if (requestToken !== detailRequestToken) {
			return
		}
		if (!data || data.id !== id || !data.warehouse_id || !data.product_id || !data.opening_date) {
			throw new Error('Dữ liệu tồn đầu kỳ không hợp lệ.')
		}

		Object.assign(form, {
			warehouse_id: data.warehouse_id ?? undefined,
			product_id: data.product_id,
			opening_date: data.opening_date ?? '',
			quantity: data.quantity === null || data.quantity === undefined
				? undefined
				: Number(data.quantity),
			unit_cost: data.unit_cost === null || data.unit_cost === undefined
				? undefined
				: Number(data.unit_cost),
			note: data.note ?? null,
		})
		displayedProductName.value = data.product_name ?? data.product?.name ?? ''
		displayedUnitName.value = data.unit_name ?? ''

		if (data.warehouse) {
			warehouse_options.value = [data.warehouse]
		}

		if (data.product) {
			product_options.value = [
				{
					id: data.product.id,
					name: data.product.name,
					sku: data.product.code,
					unit_id: data.unit_id,
				},
			]
		}
		if (requestToken === detailRequestToken) {
			drawerVisible.value = true
		}
	} catch (error) {
		if (requestToken === detailRequestToken) {
			resetForm()
			editingId.value = null
			drawerVisible.value = false
			const normalized = normalizeApiError(
				error,
				'Không thể tải chi tiết tồn đầu kỳ. Vui lòng thử lại.',
			)
			ElMessage.error(normalized.message)
		}
	} finally {
		if (requestToken === detailRequestToken) {
			detailLoading.value = false
		}
	}
}

const handleCloseDrawer = () => {
	detailRequestToken += 1
	detailLoading.value = false
	drawerVisible.value = false
	editingId.value = null
	resetForm()
}

const checkMobile = () => {
	isMobile.value = window.innerWidth <= 768
}

onMounted(() => {
	checkMobile()
	window.addEventListener('resize', checkMobile)
	void loadFilterOptions()
	void fetchInventoryOpenings()
})

onUnmounted(() => {
	window.removeEventListener('resize', checkMobile)
})
</script>
<template>
	<el-drawer
		v-model="drawerVisible"
		class="inventory-opening-drawer-shell"
		:size="drawerSize"
		:with-header="true"
		destroy-on-close
		@close="handleCloseDrawer"
	>
		<template #header>
			<div class="drawer-title">
				{{ drawerMode === 'create' ? 'Tạo tồn kho đầu kỳ' : 'Cập nhật tồn kho đầu kỳ' }}
			</div>
		</template>

		<div v-loading="detailLoading" class="inventory-opening-drawer">
			<el-scrollbar class="drawer-scroll">
				<div class="drawer-content">
					<div class="drawer-main-layout">
						<div class="drawer-form-panel">
							<el-card shadow="never" class="drawer-form-card">
								<template #header>
									<span>Thông tin tồn đầu kỳ</span>
								</template>
								<el-form
									ref="formRef"
									:model="form"
									:rules="formRules"
									status-icon
									class="inventory-opening-form"
									label-position="top"
								>
									<el-form-item
										label="Kho"
										prop="warehouse_id"
										required
										:error="fieldError('warehouse_id')"
									>
										<el-select
											v-model="form.warehouse_id"
											:disabled="detailLoading || submitLoading"
											@change="clearFieldError('warehouse_id')"
											filterable
											remote
											clearable
											remote-show-suffix
											:remote-method="handleSearchWarehouse"
											:loading="warehouse_loading"
											placeholder="Tìm kho"
										>
											<el-option
												v-for="item in warehouse_options"
												:key="item.id"
												:label="`${item.code} - ${item.name}`"
												:value="item.id"
											/>
										</el-select>
									</el-form-item>
									<el-form-item
										label="Ngày tồn đầu kỳ"
										prop="opening_date"
										required
										:error="fieldError('opening_date')"
									>
										<el-date-picker
											v-model="form.opening_date"
											:disabled="detailLoading || submitLoading"
											@change="clearFieldError('opening_date')"
											type="date"
											value-format="YYYY-MM-DD"
											placeholder="Chọn ngày"
										/>
									</el-form-item>
									<el-form-item
										label="Sản phẩm"
										prop="product_id"
										required
										:error="fieldError('product_id')"
									>
										<el-select
											v-model="form.product_id"
											:disabled="detailLoading || submitLoading"
											filterable
											remote
											clearable
											remote-show-suffix
											:remote-method="handleSearchProduct"
											:loading="product_loading"
											@change="handleSelectProduct"
											placeholder="Tìm sản phẩm"
										>
											<el-option
												v-for="item in product_options"
												:key="item.id"
												:label="`${item.sku} - ${item.name}`"
												:value="item.id"
											/>
										</el-select>
									</el-form-item>
									<el-form-item label="Đơn vị tính">
										<el-input
											:model-value="displayedUnitName"
											disabled
											placeholder="Tự động theo sản phẩm"
										/>
									</el-form-item>
									<el-form-item
										label="Số lượng tồn"
										prop="quantity"
										required
										:error="fieldError('quantity')"
									>
										<el-input-number
											v-model="form.quantity"
											:disabled="detailLoading || submitLoading"
											@change="clearFieldError('quantity')"
											:min="0"
										/>
									</el-form-item>
									<el-form-item label="Giá vốn / đơn vị" prop="unit_cost" :error="fieldError('unit_cost')">
										<el-input-number
											v-model="form.unit_cost"
											:disabled="detailLoading || submitLoading"
											@change="clearFieldError('unit_cost')"
											:min="0"
										/>
									</el-form-item>
									<el-form-item label="Ghi chú" prop="note" :error="fieldError('note')">
										<el-input
											v-model="form.note"
											:disabled="detailLoading || submitLoading"
											@input="clearFieldError('note')"
											type="textarea"
											:rows="3"
											placeholder="Nhập ghi chú"
										/>
									</el-form-item>
								</el-form>
							</el-card>
						</div>

						<div class="drawer-summary-panel">
							<el-card shadow="never" class="summary-card">
								<template #header>
									<span>Tóm tắt</span>
								</template>

								<div class="summary-list">
									<div class="summary-item">
										<span class="summary-label">Kho</span>
										<span class="summary-value">
											{{
												warehouse_options.find(
													(item) => item.id === form.warehouse_id,
												)?.name || '--'
											}}
										</span>
									</div>

									<div class="summary-item">
										<span class="summary-label">Sản phẩm</span>
										<span class="summary-value">
											{{ displayedProductName || '--' }}
										</span>
									</div>

									<div class="summary-item">
										<span class="summary-label">Đơn vị</span>
										<span class="summary-value">
											{{ displayedUnitName || '--' }}
										</span>
									</div>

									<div class="summary-item">
										<span class="summary-label">Số lượng</span>
										<span class="summary-value">
											{{ form.quantity || 0 }}
										</span>
									</div>

									<div class="summary-item">
										<span class="summary-label">Giá vốn</span>
										<span class="summary-value">
											{{ formatMoney(form.unit_cost || 0) }}
										</span>
									</div>

									<div class="summary-total">
										<div class="summary-total-label">Tổng giá trị tồn</div>

										<div class="summary-total-value">
											{{
												formatMoney(
													(form.quantity || 0) * (form.unit_cost || 0),
												)
											}}
										</div>
									</div>
								</div>
							</el-card>
						</div>
					</div>
				</div>
			</el-scrollbar>

			<div class="drawer-footer">
				<el-button :disabled="submitLoading" @click="handleCloseDrawer">Hủy</el-button>

				<el-button
					type="primary"
					:loading="submitLoading"
					:disabled="detailLoading"
					@click="handleSubmit"
				>
					{{ drawerMode === 'create' ? 'Tạo mới' : 'Lưu thay đổi' }}
				</el-button>
			</div>
		</div>
	</el-drawer>

	<div class="inventory-opening-page-header">
		<div class="inventory-opening-page-header__content">
			<div class="inventory-opening-page-header__icon" aria-hidden="true">
				<el-icon><Box /></el-icon>
			</div>
			<div>
				<h1 class="inventory-opening-page-header__title">Tồn kho đầu kỳ</h1>
				<p class="inventory-opening-page-header__description">
					Thiết lập số lượng và giá trị tồn kho ban đầu theo kho và sản phẩm.
				</p>
			</div>
		</div>

		<el-button
			type="primary"
			:icon="Plus"
			class="inventory-opening-page-header__action"
			@click="handleCreate"
		>
			Thêm mới
		</el-button>
	</div>

	<div class="inventory-opening-filter-card">
		<div class="inventory-opening-filter-card__header">
			<div class="inventory-opening-filter-card__title">
				<el-icon><Filter /></el-icon>
				<span>Bộ lọc tìm kiếm</span>
			</div>
		</div>

		<el-form class="inventory-opening-filter-form" label-position="top" @submit.prevent="handleSearch">
			<el-form-item label="Kho" class="inventory-opening-filter-form__item">
				<el-select
					v-model="searchForm.warehouse_id"
					clearable
					filterable
					:loading="filterWarehouseLoading"
					placeholder="Tất cả kho"
					no-data-text="Không có kho"
				>
					<el-option
						v-for="warehouse in filterWarehouseOptions"
						:key="warehouse.id"
						:label="`${warehouse.code} - ${warehouse.name}`"
						:value="warehouse.id"
					/>
				</el-select>
			</el-form-item>

			<el-form-item label="Sản phẩm" class="inventory-opening-filter-form__item">
				<el-select
					v-model="searchForm.product_id"
					clearable
					filterable
					:loading="filterProductLoading"
					placeholder="Tất cả sản phẩm"
					no-data-text="Không có sản phẩm"
				>
					<el-option
						v-for="product in filterProductOptions"
						:key="product.id"
						:label="`${product.sku} - ${product.name}`"
						:value="product.id"
					/>
				</el-select>
			</el-form-item>

			<el-form-item label="Từ ngày" class="inventory-opening-filter-form__item">
				<el-date-picker
					v-model="searchForm.opening_date_from"
					type="date"
					value-format="YYYY-MM-DD"
					placeholder="dd/mm/yyyy"
					format="DD/MM/YYYY"
					clearable
				/>
			</el-form-item>

			<el-form-item label="Đến ngày" class="inventory-opening-filter-form__item">
				<el-date-picker
					v-model="searchForm.opening_date_to"
					type="date"
					value-format="YYYY-MM-DD"
					placeholder="dd/mm/yyyy"
					format="DD/MM/YYYY"
					clearable
				/>
			</el-form-item>

			<div class="inventory-opening-filter-form__actions">
				<el-button
					type="primary"
					:icon="Search"
					native-type="submit"
					class="inventory-opening-filter-form__search"
				>
					Tìm kiếm
				</el-button>
				<el-button
					:icon="Refresh"
					class="inventory-opening-filter-form__reset"
					@click="handleReset"
				>
					Đặt lại
				</el-button>
			</div>
		</el-form>
	</div>

	<div v-if="!isMobile" class="inventory-opening-table-shell">
		<el-table
			:data="tableRows"
			:loading="loading"
			border
			:show-header="false"
			row-key="row_key"
			:row-class-name="getTableRowClassName"
			empty-text="Không có dữ liệu tồn đầu kỳ"
			class="inventory-opening-table"
		>
		<el-table-column width="64">
			<template #default="{ row }">
				<template v-if="row.row_type === 'product_header'"> # </template>

				<template v-else-if="row.row_type === 'product'">
					{{ row.index }}
				</template>
			</template>
		</el-table-column>

		<el-table-column min-width="360">
			<template #default="{ row }">
				<template v-if="row.row_type === 'warehouse_summary'">
					<strong>{{ formatText(row.warehouse_name) }}</strong>
					<span> - {{ formatText(row.warehouse_code) }}</span>
				</template>

				<template v-else-if="row.row_type === 'product_header'"> Sản phẩm </template>

				<template v-else>
					{{ formatText(row.product_name) }}
				</template>
			</template>
		</el-table-column>

		<el-table-column width="150">
			<template #default="{ row }">
				<template v-if="row.row_type === 'warehouse_summary'">
					Tồn đầu kỳ: {{ formatText(row.opening_date) }}
				</template>

				<template v-else-if="row.row_type === 'product_header'"> Đơn vị </template>

				<template v-else>
					{{ formatText(row.unit_name) }}
				</template>
			</template>
		</el-table-column>

		<el-table-column width="140" align="right">
			<template #default="{ row }">
				<template v-if="row.row_type === 'warehouse_summary'">
					Tổng SL: {{ formatNumber(row.total_quantity) }}
				</template>

				<template v-else-if="row.row_type === 'product_header'"> Số lượng </template>

				<template v-else>
					{{ formatNumber(row.quantity) }}
				</template>
			</template>
		</el-table-column>

		<el-table-column width="150" align="right">
			<template #default="{ row }">
				<template v-if="row.row_type === 'product_header'"> Đơn giá </template>

				<template v-else-if="row.row_type === 'product'">
					{{ formatNumber(row.unit_cost) }}
				</template>
			</template>
		</el-table-column>

		<el-table-column width="180" align="right">
			<template #default="{ row }">
				<template v-if="row.row_type === 'warehouse_summary'">
					Tổng giá trị: {{ formatNumber(row.warehouse_total_cost) }}
				</template>

				<template v-else-if="row.row_type === 'product_header'"> Thành tiền </template>

				<template v-else>
					{{ formatNumber(row.total_cost) }}
				</template>
			</template>
		</el-table-column>

		<el-table-column label="Thao tác" width="120" fixed="right" align="center">
			<template #default="{ row }">
				<template v-if="row.row_type === 'product'">
					<el-button size="small" type="primary" @click="handleEdit(row)">
						Sửa
					</el-button>
				</template>
			</template>
		</el-table-column>
		</el-table>
	</div>
	<div v-else v-loading="loading" class="inventory-opening-mobile">
		<el-empty v-if="!inventoryOpeningGroups.length" description="Không có dữ liệu tồn đầu kỳ" />

		<el-card
			v-for="group in inventoryOpeningGroups"
			:key="group.warehouse_id"
			class="inventory-opening-mobile-card"
		>
			<div class="mobile-warehouse-name">
				{{ formatText(group.warehouse?.name) }}
			</div>

			<div class="mobile-warehouse-code">
				{{ formatText(group.warehouse?.code) }} · {{ formatText(group.opening_date) }}
			</div>

			<div class="mobile-summary">
				<div>Tổng SL: {{ formatNumber(group.total_quantity) }}</div>
				<div>Tổng giá trị: {{ formatNumber(group.total_cost) }}</div>
			</div>

			<div
				v-for="(detail, index) in group.details"
				:key="detail.id"
				class="mobile-product-item"
			>
				<div class="mobile-product-name">
					{{ formatText(detail.product_name) }}
				</div>

				<div class="mobile-product-meta">
					{{ formatText(detail.unit_name) }} · SL: {{ formatNumber(detail.quantity) }}
				</div>

				<div class="mobile-product-meta">
					Giá vốn: {{ formatNumber(detail.unit_cost) }}
				</div>

				<div class="mobile-product-amount">
					Thành tiền: {{ formatNumber(detail.total_cost) }}
				</div>

				<div class="mobile-product-actions">
					<el-button
						size="small"
						type="primary"
						@click="handleEdit(toProductRow(group, detail, index))"
					>
						Sửa
					</el-button>
				</div>
			</div>
		</el-card>
	</div>

	<div v-if="pagination.total > 0" class="inventory-opening-pagination">
		<el-pagination
			background
			layout="prev, pager, next"
			:total="pagination.total"
			:current-page="pagination.page"
			:page-size="pagination.pageSize"
			@current-change="handlePageChange"
		/>
	</div>
</template>
<style scoped>
.inventory-opening-mobile-card {
	margin-bottom: var(--space-3);
	border: 1px solid var(--color-border);
	border-radius: var(--radius-card);
	box-shadow: var(--shadow-card);
}

.mobile-warehouse-name,
.mobile-product-name {
	font-weight: 600;
	color: var(--color-text-primary);
}

.mobile-warehouse-code,
.mobile-product-meta {
	margin-top: 4px;
	color: var(--el-text-color-secondary);
}

.mobile-summary,
.mobile-product-item {
	margin-top: 12px;
	padding-top: 12px;
	border-top: 1px solid var(--el-border-color-lighter);
}

.mobile-summary {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: var(--space-2);
	color: var(--color-text-secondary);
	font-size: var(--font-size-caption);
}

.mobile-product-item {
	padding-bottom: var(--space-1);
}

.mobile-product-amount {
	margin-top: 4px;
	color: var(--color-primary);
	font-weight: 600;
}

.mobile-product-actions {
	display: flex;
	justify-content: stretch;
	margin-top: var(--space-3);
}

.mobile-product-actions :deep(.el-button) {
	width: 100%;
	min-height: 40px;
}

.inventory-opening-table-shell {
	width: 100%;
	overflow-x: auto;
	border-radius: var(--radius-card);
	border: 1px solid var(--color-border);
	background: var(--color-surface);
	box-shadow: var(--shadow-card);
}

.inventory-opening-table {
	min-width: 1164px;
	--el-table-border-color: var(--color-border);
	--el-table-row-hover-bg-color: var(--color-primary-subtle);
}

.inventory-opening-table :deep(.el-table__body .cell) {
	display: flex;
	align-items: center;
	min-height: 44px;
	white-space: normal;
	word-break: break-word;
	line-height: 1.4;
}

.inventory-opening-table :deep(.el-table__body td.el-table__cell) {
	padding: 0 var(--space-3);
	vertical-align: middle;
}

.inventory-opening-table :deep(.el-table__body tr > td.el-table__cell) {
	background: var(--color-surface);
	border-bottom-color: var(--color-border-subtle);
}

.inventory-opening-table :deep(.inventory-opening-table__warehouse-row > td.el-table__cell) {
	background: var(--color-primary-subtle);
	border-bottom-color: var(--color-border);
	border-top: 2px solid var(--color-primary);
}

.inventory-opening-table :deep(.inventory-opening-table__warehouse-row .cell) {
	min-height: 56px;
	color: var(--color-text-primary);
	font-weight: var(--font-weight-semibold);
}

.inventory-opening-table :deep(.inventory-opening-table__header-row > td.el-table__cell) {
	background: var(--el-fill-color-light);
	border-bottom-color: var(--color-border);
	color: var(--color-text-secondary);
	font-size: var(--font-size-caption);
	font-weight: var(--font-weight-semibold);
	text-transform: uppercase;
	letter-spacing: 0.02em;
}

.inventory-opening-table :deep(.inventory-opening-table__header-row .cell) {
	min-height: 40px;
}

.inventory-opening-table :deep(.inventory-opening-table__product-row .cell) {
	min-height: 52px;
	color: var(--color-text-primary);
}

.inventory-opening-table :deep(.inventory-opening-table__product-row:hover > td.el-table__cell) {
	background: var(--color-primary-subtle);
}

.inventory-opening-table :deep(.el-table__fixed-right) {
	box-shadow: -6px 0 12px rgb(15 23 42 / 0.04);
}

.inventory-opening-table :deep(.inventory-opening-table__product-row .el-button) {
	min-width: 58px;
	height: 32px;
	padding: 0 var(--space-3);
	border-radius: var(--radius-button);
	font-weight: var(--font-weight-semibold);
}

.inventory-opening-pagination {
	display: flex;
	align-items: center;
	justify-content: flex-end;
	gap: var(--space-4);
	flex-wrap: wrap;
	margin-top: var(--space-4);
}

.inventory-opening-pagination :deep(.el-pagination) {
	gap: var(--space-1);
	font-size: var(--font-size-caption);
}

.inventory-opening-pagination :deep(.el-pagination button),
.inventory-opening-pagination :deep(.el-pagination .el-pager li) {
	border-radius: var(--radius-input);
}

.inventory-opening-page-header {
	display: flex;
	align-items: flex-start;
	justify-content: space-between;
	gap: var(--space-6);
	margin-bottom: var(--space-6);
}

.inventory-opening-page-header__content {
	display: flex;
	align-items: flex-start;
	gap: var(--space-4);
	min-width: 0;
}

.inventory-opening-page-header__icon {
	display: inline-flex;
	flex: 0 0 52px;
	align-items: center;
	justify-content: center;
	width: 52px;
	height: 52px;
	border-radius: var(--radius-card);
	background: var(--color-primary-subtle);
	color: var(--color-primary);
	font-size: 26px;
}

.inventory-opening-page-header__title {
	margin: 0;
	color: var(--color-text-primary);
	font-size: var(--font-size-page-title);
	font-weight: var(--font-weight-bold);
	line-height: 1.25;
}

.inventory-opening-page-header__description {
	max-width: 680px;
	margin: var(--space-2) 0 0;
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
	line-height: 1.5;
}

.inventory-opening-page-header__action {
	flex: 0 0 auto;
	min-width: 112px;
}

.inventory-opening-filter-card {
	margin-bottom: var(--space-6);
	padding: var(--space-6);
	border: 1px solid var(--color-border);
	border-radius: var(--radius-card);
	background: var(--color-surface);
	box-shadow: var(--shadow-card);
}

.inventory-opening-filter-card__header {
	margin-bottom: var(--space-4);
}

.inventory-opening-filter-card__title {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	color: var(--color-text-primary);
	font-size: var(--font-size-section-title);
	font-weight: var(--font-weight-semibold);
}

.inventory-opening-filter-card__title :deep(.el-icon) {
	color: var(--color-primary);
	font-size: 18px;
}

.inventory-opening-filter-form {
	display: grid;
	grid-template-columns: repeat(4, minmax(0, 1fr)) auto;
	gap: var(--space-4);
	align-items: end;
}

.inventory-opening-filter-form__item {
	min-width: 0;
	margin-bottom: 0;
}

.inventory-opening-filter-form__item :deep(.el-input),
.inventory-opening-filter-form__item :deep(.el-select),
.inventory-opening-filter-form__item :deep(.el-date-editor) {
	width: 100%;
}

.inventory-opening-filter-form__item :deep(.el-form-item__label) {
	padding-bottom: var(--space-2);
	color: var(--color-text-primary);
	font-size: var(--font-size-caption);
	line-height: 1.2;
}

.inventory-opening-filter-form__actions {
	display: flex;
	gap: var(--space-2);
	padding-bottom: 1px;
}

.inventory-opening-filter-form__actions :deep(.el-button) {
	min-width: 104px;
}

@media (max-width: 1199px) {
	.inventory-opening-filter-form {
		grid-template-columns: repeat(3, minmax(0, 1fr));
	}

	.inventory-opening-filter-form__actions {
		grid-column: 1 / -1;
		justify-content: flex-end;
	}
}

@media (max-width: 768px) {
	.inventory-opening-page-header {
		flex-direction: column;
		align-items: stretch;
		gap: var(--space-4);
	}

	.inventory-opening-page-header__action {
		width: 100%;
	}

	.inventory-opening-filter-card {
		padding: var(--space-4);
	}

	.inventory-opening-filter-card__header {
		margin-bottom: var(--space-4);
	}

	.inventory-opening-filter-form {
		grid-template-columns: 1fr;
		gap: var(--space-3);
	}

	.inventory-opening-filter-form__actions {
		display: grid;
		grid-column: auto;
		grid-template-columns: repeat(2, minmax(0, 1fr));
		padding-top: var(--space-2);
	}

	.inventory-opening-filter-form__actions :deep(.el-button) {
		min-width: 0;
		margin-left: 0;
	}

	.inventory-opening-pagination {
		justify-content: center;
	}
}

.inventory-opening-drawer {
	height: 100%;
	display: flex;
	flex-direction: column;
}

.inventory-opening-drawer-shell :deep(.el-drawer__header) {
	margin-bottom: 0;
	padding: var(--space-4) var(--space-6);
	border-bottom: 1px solid var(--color-border-subtle);
}

.inventory-opening-drawer-shell :deep(.el-drawer__body) {
	min-width: 0;
	padding: var(--space-4) 0;
	overflow-x: hidden;
}

.drawer-title {
	color: var(--color-text-primary);
	font-size: var(--font-size-section-title);
	font-weight: var(--font-weight-semibold);
}

.drawer-scroll {
	flex: 1;
	min-height: 0;
}

.drawer-content {
	padding: var(--space-4);
}

.drawer-main-layout {
	display: grid;
	grid-template-columns: minmax(0, 1fr) 320px;
	gap: var(--space-4);
	align-items: start;
}

.drawer-form-panel,
.drawer-summary-panel {
	min-width: 0;
}

.drawer-form-card,
.summary-card {
	border-color: var(--color-border);
	border-radius: var(--radius-card);
}

.drawer-form-panel :deep(.el-card__body) {
	padding: var(--space-5);
}

.inventory-opening-form {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	column-gap: var(--space-5);
}

.inventory-opening-form :deep(.el-form-item:last-child) {
	grid-column: 1 / -1;
}

.drawer-form-panel :deep(.el-form-item) {
	margin-bottom: var(--space-4);
}

.drawer-form-panel :deep(.el-form-item__label) {
	padding-bottom: var(--space-2);
	font-size: var(--font-size-caption);
	font-weight: var(--font-weight-semibold);
	color: var(--color-text-secondary);
	line-height: 1.3;
}

.drawer-form-panel :deep(.el-form-item__content) {
	min-width: 0;
}

.drawer-form-panel :deep(.el-select),
.drawer-form-panel :deep(.el-date-editor),
.drawer-form-panel :deep(.el-input-number),
.drawer-form-panel :deep(.el-input),
.drawer-form-panel :deep(.el-textarea) {
	width: 100%;
}

.drawer-footer {
	padding: var(--space-3) var(--space-4);
	border-top: 1px solid var(--color-border-subtle);
	display: flex;
	justify-content: flex-end;
	gap: var(--space-2);
	background: var(--color-surface);
}

@media (max-width: 900px) {
	.drawer-main-layout {
		grid-template-columns: 1fr;
	}

	.drawer-summary-panel {
		order: 2;
	}
}

@media (max-width: 768px) {
	.inventory-opening-drawer-shell :deep(.el-drawer__header) {
		padding: var(--space-4);
	}

	.inventory-opening-drawer-shell :deep(.el-drawer__footer) {
		padding: var(--space-3) var(--space-4);
	}

	.drawer-content {
		padding: var(--space-3);
	}

	.drawer-form-panel :deep(.el-card__body) {
		padding: var(--space-4);
	}

	.drawer-form-panel :deep(.el-form-item) {
		display: block;
		margin-bottom: var(--space-4);
	}

	.drawer-form-panel :deep(.el-form-item__label) {
		width: auto !important;
		margin-bottom: 6px;
		line-height: 1.4;
	}

	.drawer-form-panel :deep(.el-form-item__content) {
		margin-left: 0 !important;
	}

	.inventory-opening-form {
		grid-template-columns: 1fr;
	}

	.inventory-opening-form :deep(.el-form-item:last-child) {
		grid-column: auto;
	}

	.drawer-footer {
		position: sticky;
		bottom: 0;
	}
}

@media (max-width: 480px) {
	.inventory-opening-page-header__content {
		gap: var(--space-3);
	}

	.inventory-opening-page-header__icon {
		flex-basis: 44px;
		width: 44px;
		height: 44px;
		font-size: 22px;
	}

	.inventory-opening-page-header__title {
		font-size: var(--font-size-section-title);
	}

	.inventory-opening-page-header__description {
		font-size: var(--font-size-caption);
	}

	.inventory-opening-filter-card {
		padding: var(--space-3);
	}

	.drawer-footer {
		justify-content: stretch;
	}

	.drawer-footer :deep(.el-button) {
		flex: 1 1 0;
		min-width: 0;
	}
}

.summary-card {
	position: sticky;
	top: 0;
}

.summary-list {
	display: flex;
	flex-direction: column;
	gap: var(--space-4);
}

.summary-item {
	display: flex;
	flex-direction: column;
	gap: var(--space-1);
	padding-bottom: var(--space-3);
	border-bottom: 1px solid var(--color-border-subtle);
}

.summary-label {
	font-size: var(--font-size-caption);
	color: var(--color-text-secondary);
}

.summary-value {
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-medium);
	color: var(--color-text-primary);
	word-break: break-word;
}

.summary-total {
	margin-top: var(--space-2);
	padding: var(--space-4);
	border-radius: var(--radius-input);
	background: var(--color-background);
}

.summary-total-label {
	font-size: var(--font-size-caption);
	color: var(--color-text-secondary);
	margin-bottom: var(--space-2);
}

.summary-total-value {
	font-size: var(--font-size-section-title);
	font-weight: var(--font-weight-bold);
	color: var(--color-primary);
}
</style>
