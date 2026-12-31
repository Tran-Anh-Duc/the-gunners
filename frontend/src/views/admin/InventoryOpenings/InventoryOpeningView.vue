<script setup lang="ts">
import { ref, onMounted, reactive, computed, onUnmounted } from 'vue'
import { ElMessage } from 'element-plus'
import {
	ArrowLeft,
	ArrowDown,
	Box,
	Calendar,
	Coin,
	DataAnalysis,
	Edit,
	Filter,
	House,
	Memo,
	MoreFilled,
	Plus,
	Refresh,
	ScaleToOriginal,
	Search,
	View,
} from '@element-plus/icons-vue'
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
const drawerSize = '100%'
let sidebarResizeObserver: ResizeObserver | undefined

const loading = ref(false)
const inventoryOpeningGroups = ref<InventoryOpeningGroup[]>([])
let inventoryOpeningsRequestId = 0

const pagination = reactive<Pagination>({
	page: 1,
	pageSize: 10,
	total: 0,
})

const searchForm = reactive({
	warehouse_id: undefined as number | undefined,
	product_id: undefined as number | undefined,
	keyword: '',

	opening_date_from: '',
	opening_date_to: '',
})

const selectedFilterProductId = ref<number | undefined>(undefined)
const filterWarehouseOptions = ref<WarehouseOption[]>([])
const filterProductOptions = ref<ProductOption[]>([])
const filterWarehouseLoading = ref(false)
const filterProductLoading = ref(false)
let filterWarehouseSearchTimer: ReturnType<typeof setTimeout> | undefined
let filterProductSearchTimer: ReturnType<typeof setTimeout> | undefined
let filterRecordsSearchTimer: ReturnType<typeof setTimeout> | undefined
const filterSearchDebounceMs = 300

const buildListParams = (): InventoryOpeningListParams => {
	const params: InventoryOpeningListParams = {
		page: pagination.page,
		per_page: pagination.pageSize,
	}

	if (searchForm.warehouse_id !== undefined) {
		params.warehouse_id = searchForm.warehouse_id
	}

	if (searchForm.product_id !== undefined) {
		const productId = Number(searchForm.product_id)
		if (Number.isInteger(productId) && productId > 0) {
			params.product_id = productId
		}
	}

	if (searchForm.keyword.trim()) {
		params.keyword = searchForm.keyword.trim()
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
const expandedWarehouseIds = ref<Set<number>>(new Set())
const isWarehouseExpanded = (warehouseId: number) => !expandedWarehouseIds.value.has(warehouseId)
const toggleWarehouse = (warehouseId: number) => {
	const next = new Set(expandedWarehouseIds.value)
	if (next.has(warehouseId)) {
		next.delete(warehouseId)
	} else {
		next.add(warehouseId)
	}
	expandedWarehouseIds.value = next
}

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
	const requestId = ++inventoryOpeningsRequestId
	loading.value = true
	inventoryOpeningGroups.value = []

	try {
		const res = await getInventoryOpeningsList(buildListParams())
		const data = res.data.data
		if (requestId === inventoryOpeningsRequestId) {
			inventoryOpeningGroups.value = data.items || []
			pagination.page = data.current_page || 1
			pagination.pageSize = data.per_page || pagination.pageSize
			pagination.total = data.total || 0
		}
	} catch (error) {
		if (requestId === inventoryOpeningsRequestId) {
			ElMessage.error('Không thể tải danh sách tồn đầu kỳ.')
		}
	} finally {
		if (requestId === inventoryOpeningsRequestId) {
			loading.value = false
		}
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

	if (filterRecordsSearchTimer) {
		clearTimeout(filterRecordsSearchTimer)
	}
	pagination.page = 1
	void fetchInventoryOpenings()
}

const scheduleFilterRecordsSearch = () => {
	if (filterRecordsSearchTimer) {
		clearTimeout(filterRecordsSearchTimer)
	}

	filterRecordsSearchTimer = setTimeout(() => {
		if (!validateDateRange()) {
			return
		}

		pagination.page = 1
		void fetchInventoryOpenings()
	}, filterSearchDebounceMs)
}

const handleReset = () => {
	searchForm.warehouse_id = undefined
	searchForm.product_id = undefined
	searchForm.keyword = ''
	selectedFilterProductId.value = undefined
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
		filterProductOptions.value = normalizeProductOptions(productResult.value.data.data)
	} else {
		ElMessage.error('Không thể tải danh sách sản phẩm để lọc.')
	}

	filterWarehouseLoading.value = false
	filterProductLoading.value = false
}

// submit form

const drawerVisible = ref(false)
const drawerMode = ref<'create' | 'edit' | 'view'>('create')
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
let warehouseSearchRequestId = 0
let productSearchRequestId = 0
let filterProductSearchRequestId = 0

const formatMoney = (value: number | string | null | undefined): string => {
	if (value === null || value === undefined || value === '') return '0'

	const number = Number(value)

	if (isNaN(number)) return '0'

	return new Intl.NumberFormat('vi-VN').format(number)
}

const loadProductOptions = async (query: string): Promise<ProductOption[]> => {
	const normalizedQuery = query.trim()
	let primaryOptions: ProductOption[] = []
	let primaryError: unknown

	try {
		const primaryResult = await getProductOptions({ search: normalizedQuery })
		primaryOptions = normalizeProductOptions(primaryResult.data.data)
		if (!normalizedQuery || primaryOptions.length > 0) {
			return primaryOptions
		}
	} catch (error) {
		primaryError = error
	}

	try {
		const fallbackResults = await Promise.all([
			getProductOptions({ name: normalizedQuery }),
			getProductOptions({ sku: normalizedQuery }),
			getProductOptions({ barcode: normalizedQuery }),
		])
		const optionsById = new Map<number, ProductOption>()

		for (const result of fallbackResults) {
			for (const option of normalizeProductOptions(result.data.data)) {
				optionsById.set(option.id, option)
			}
		}

		return Array.from(optionsById.values())
	} catch (fallbackError) {
		throw primaryError ?? fallbackError
	}
}

const normalizeProductOptions = (options: ProductOption[]): ProductOption[] => {
	return options
		.map((option) => ({
			...option,
			id: Number(option.id),
			unit_id: Number(option.unit_id),
			category_id: option.category_id === undefined ? undefined : Number(option.category_id),
		}))
		.filter((option) => Number.isInteger(option.id) && option.id > 0)
}

const handleSearchWarehouse = async (query: string) => {
	const requestId = ++warehouseSearchRequestId
	warehouse_loading.value = true

	try {
		const res = await getWarehouseOptions({
			search: query.trim(),
		})

		if (requestId === warehouseSearchRequestId) {
			warehouse_options.value = res.data.data
		}
	} catch (error) {
		if (requestId === warehouseSearchRequestId) {
			ElMessage.error('Không thể tải danh sách kho.')
		}
	} finally {
		if (requestId === warehouseSearchRequestId) {
			warehouse_loading.value = false
		}
	}
}

const searchFilterWarehouses = async (query: string) => {
	filterWarehouseLoading.value = true

	try {
		const res = await getWarehouseOptions({ search: query })
		filterWarehouseOptions.value = res.data.data
	} catch (error) {
		ElMessage.error('Không thể tải danh sách kho để lọc.')
	} finally {
		filterWarehouseLoading.value = false
	}
}

const searchFilterProducts = async (query: string) => {
	const requestId = ++filterProductSearchRequestId
	filterProductLoading.value = true
	searchForm.keyword = query.trim()
	searchForm.product_id = undefined
	selectedFilterProductId.value = undefined
	scheduleFilterRecordsSearch()

	try {
		const options = await loadProductOptions(query)
		if (requestId === filterProductSearchRequestId) {
			filterProductOptions.value = options
		}
	} catch (error) {
		if (requestId === filterProductSearchRequestId) {
			ElMessage.error('Không thể tải danh sách sản phẩm để lọc.')
		}
	} finally {
		if (requestId === filterProductSearchRequestId) {
			filterProductLoading.value = false
		}
	}
}

const handleFilterProductChange = (value: number | string | null | undefined) => {
	const product = filterProductOptions.value.find((option) => option.id === Number(value))
	selectedFilterProductId.value = value === null || value === undefined || value === ''
		? undefined
		: Number(value)
	searchForm.product_id = undefined
	searchForm.keyword = product?.name || product?.sku || searchForm.keyword
	scheduleFilterRecordsSearch()
}

const handleFilterProductClear = () => {
	if (filterProductSearchTimer) {
		clearTimeout(filterProductSearchTimer)
	}
	if (filterRecordsSearchTimer) {
		clearTimeout(filterRecordsSearchTimer)
	}

	filterProductSearchRequestId += 1
	selectedFilterProductId.value = undefined
	searchForm.product_id = undefined
	searchForm.keyword = ''
	pagination.page = 1
	void fetchInventoryOpenings()

	filterProductLoading.value = true
	void getProductOptions({ name: '' })
		.then((res) => {
			filterProductOptions.value = normalizeProductOptions(res.data.data)
		})
		.catch(() => {
			ElMessage.error('Không thể tải lại danh sách sản phẩm.')
		})
		.finally(() => {
			filterProductLoading.value = false
		})
}

const handleFilterWarehouseSearch = (query: string) => {
	if (filterWarehouseSearchTimer) {
		clearTimeout(filterWarehouseSearchTimer)
	}

	filterWarehouseSearchTimer = setTimeout(() => {
		void searchFilterWarehouses(query.trim())
	}, filterSearchDebounceMs)
}

const handleFilterProductSearch = (query: string) => {
	if (filterProductSearchTimer) {
		clearTimeout(filterProductSearchTimer)
	}

	filterProductSearchTimer = setTimeout(() => {
		void searchFilterProducts(query.trim())
	}, filterSearchDebounceMs)
}

const handleSearchProduct = async (query: string) => {
	const requestId = ++productSearchRequestId
	product_loading.value = true

	try {
		const options = await loadProductOptions(query)

		if (requestId === productSearchRequestId) {
			product_options.value = options
		}
	} catch (error) {
		if (requestId === productSearchRequestId) {
			ElMessage.error('Không thể tải danh sách sản phẩm.')
		}
	} finally {
		if (requestId === productSearchRequestId) {
			product_loading.value = false
		}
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

const handleEdit = async (row: InventoryOpeningTableRow, mode: 'edit' | 'view' = 'edit') => {
	if (row.opening_id === undefined) {
		return
	}

	const id = row.opening_id
	const requestToken = ++detailRequestToken
	drawerMode.value = mode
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

	const handleTableAction = (command: string, row: InventoryOpeningTableRow) => {
		if (command === 'view') {
			void handleEdit(row, 'view')
			return
		}

		if (command === 'edit') {
			void handleEdit(row)
		}
	}
}

const handleTableAction = (command: string, row: InventoryOpeningTableRow) => {
	if (command === 'view') {
		void handleEdit(row, 'view')
		return
	}

	if (command === 'edit') {
		void handleEdit(row)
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

const updateDrawerOffset = () => {
	const sidebar = document.querySelector<HTMLElement>('.layout-aside')
	const offset = !isMobile.value && sidebar ? `${sidebar.getBoundingClientRect().width}px` : '0px'

	document.documentElement.style.setProperty('--inventory-drawer-sidebar-offset', offset)
}

onMounted(() => {
	checkMobile()
	window.addEventListener('resize', checkMobile)
	window.addEventListener('resize', updateDrawerOffset)

	const sidebar = document.querySelector<HTMLElement>('.layout-aside')
	if (sidebar) {
		sidebarResizeObserver = new ResizeObserver(updateDrawerOffset)
		sidebarResizeObserver.observe(sidebar)
	}

	updateDrawerOffset()
	window.requestAnimationFrame(updateDrawerOffset)
	void loadFilterOptions()
	void fetchInventoryOpenings()
})

onUnmounted(() => {
	window.removeEventListener('resize', checkMobile)
	window.removeEventListener('resize', updateDrawerOffset)
	sidebarResizeObserver?.disconnect()
	if (filterWarehouseSearchTimer) {
		clearTimeout(filterWarehouseSearchTimer)
	}
	if (filterProductSearchTimer) {
		clearTimeout(filterProductSearchTimer)
	}
	if (filterRecordsSearchTimer) {
		clearTimeout(filterRecordsSearchTimer)
	}
	document.documentElement.style.removeProperty('--inventory-drawer-sidebar-offset')
})
</script>
<template>
	<el-drawer
		v-model="drawerVisible"
		class="inventory-opening-drawer-shell"
		modal-class="inventory-opening-drawer-overlay"
		:size="drawerSize"
		:with-header="true"
		destroy-on-close
		@close="handleCloseDrawer"
	>
		<template #header>
			<div class="drawer-title">
				<el-button
					class="drawer-back-button"
					text
					aria-label="Đóng cửa sổ"
					@click="handleCloseDrawer"
				>
					<el-icon><ArrowLeft /></el-icon>
				</el-button>
				<h2>
					{{
						drawerMode === 'create'
							? 'Tạo tồn kho đầu kỳ'
							: drawerMode === 'view'
								? 'Chi tiết tồn kho đầu kỳ'
								: 'Cập nhật tồn kho đầu kỳ'
					}}
				</h2>
			</div>
		</template>

		<div v-loading="detailLoading" class="inventory-opening-drawer">
			<el-scrollbar class="drawer-scroll">
				<div class="drawer-content">
					<div class="drawer-main-layout">
						<div class="drawer-form-panel">
							<div class="drawer-form-card">
								<div class="drawer-card-header">
									<div class="drawer-section-title">
										<el-icon class="drawer-section-title__icon" aria-hidden="true">
											<Box />
										</el-icon>
										<span>Thông tin tồn đầu kỳ</span>
									</div>
								</div>
								<div class="drawer-card-body">
								<el-form
									ref="formRef"
									:model="form"
									:rules="formRules"
									:disabled="drawerMode === 'view'"
									status-icon
									class="inventory-opening-form"
									label-position="top"
								>
									<el-form-item
										prop="warehouse_id"
										required
										:error="fieldError('warehouse_id')"
									>
										<template #label>
											<span>Kho</span>
										</template>
										<div class="drawer-input-with-icon">
											<el-icon aria-hidden="true"><House /></el-icon>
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
												placeholder="Chọn kho"
											>
												<el-option
													v-for="item in warehouse_options"
													:key="item.id"
													:label="`${item.code} - ${item.name}`"
													:value="item.id"
												/>
											</el-select>
										</div>
									</el-form-item>
									<el-form-item
										prop="opening_date"
										required
										:error="fieldError('opening_date')"
									>
										<template #label>
											<span>Ngày tồn đầu kỳ</span>
										</template>
										<el-date-picker
											v-model="form.opening_date"
											:disabled="detailLoading || submitLoading"
											@change="clearFieldError('opening_date')"
											type="date"
											:prefix-icon="Calendar"
											value-format="YYYY-MM-DD"
											placeholder="Chọn ngày"
										/>
									</el-form-item>
									<el-form-item
										prop="product_id"
										required
										:error="fieldError('product_id')"
									>
										<template #label>
											<span>Sản phẩm</span>
										</template>
										<div class="drawer-input-with-icon">
											<el-icon aria-hidden="true"><Box /></el-icon>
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
										</div>
									</el-form-item>
									<el-form-item>
										<template #label>
											<span>Đơn vị tính</span>
										</template>
										<div class="drawer-input-with-icon">
											<el-icon aria-hidden="true"><ScaleToOriginal /></el-icon>
											<el-input
												:model-value="displayedUnitName"
												disabled
												placeholder="Tự động theo sản phẩm"
											/>
										</div>
									</el-form-item>
									<el-form-item
										prop="quantity"
										required
										:error="fieldError('quantity')"
									>
										<template #label>
											<span>Số lượng tồn</span>
										</template>
										<el-input-number
											v-model="form.quantity"
											:disabled="detailLoading || submitLoading"
											@change="clearFieldError('quantity')"
											:min="0"
										>
											<template #prefix>
												<el-icon><Memo /></el-icon>
											</template>
										</el-input-number>
									</el-form-item>
									<el-form-item prop="unit_cost" :error="fieldError('unit_cost')">
										<template #label>
											<span>Giá vốn / đơn vị</span>
										</template>
										<el-input-number
											v-model="form.unit_cost"
											:disabled="detailLoading || submitLoading"
											@change="clearFieldError('unit_cost')"
											:min="0"
										>
											<template #prefix>
												<el-icon><Coin /></el-icon>
											</template>
										</el-input-number>
									</el-form-item>
									<el-form-item prop="note" :error="fieldError('note')">
										<template #label>
											<span class="drawer-field-label">
												<el-icon><Memo /></el-icon>
												<span>Ghi chú</span>
											</span>
										</template>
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
								</div>
							</div>
						</div>

						<div class="drawer-summary-panel">
							<div class="summary-card">
								<div class="drawer-card-header">
									<div class="drawer-section-title">
										<el-icon class="drawer-section-title__icon" aria-hidden="true">
											<DataAnalysis />
										</el-icon>
										<span>Tóm tắt</span>
									</div>
								</div>

								<div class="drawer-card-body summary-card-body">
									<div class="summary-list">
									<div class="summary-item">
										<el-icon class="summary-item__icon"><House /></el-icon>
										<span class="summary-label">Kho</span>
										<span class="summary-value">
											{{ warehouse_options.find((item) => item.id === form.warehouse_id)?.name || '--' }}
										</span>
									</div>

									<div class="summary-item">
										<el-icon class="summary-item__icon"><Box /></el-icon>
										<span class="summary-label">Sản phẩm</span>
										<span class="summary-value">
											{{ displayedProductName || '--' }}
										</span>
									</div>

									<div class="summary-item">
										<el-icon class="summary-item__icon"><ScaleToOriginal /></el-icon>
										<span class="summary-label">Đơn vị</span>
										<span class="summary-value">
											{{ displayedUnitName || '--' }}
										</span>
									</div>

									<div class="summary-item">
										<el-icon class="summary-item__icon"><Memo /></el-icon>
										<span class="summary-label">Số lượng</span>
										<span class="summary-value">
											{{ form.quantity || 0 }}
										</span>
									</div>

									<div class="summary-item">
										<el-icon class="summary-item__icon"><Coin /></el-icon>
										<span class="summary-label">Giá vốn</span>
										<span class="summary-value">
											{{ formatMoney(form.unit_cost || 0) }}
										</span>
									</div>

									<div class="summary-total">
										<el-icon class="summary-total__icon"><ScaleToOriginal /></el-icon>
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
								</div>
							</div>
						</div>
					</div>
				</div>
			</el-scrollbar>

			<div class="drawer-footer">
				<el-button :disabled="submitLoading" @click="handleCloseDrawer">
					{{ drawerMode === 'view' ? 'Đóng' : 'Hủy' }}
				</el-button>

				<el-button
					v-if="drawerMode !== 'view'"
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
			<el-form-item class="inventory-opening-filter-form__item">
				<template #label>
					<span class="inventory-opening-filter-form__label">
						<el-icon><House /></el-icon>
						Kho
					</span>
				</template>
				<el-select
					v-model="searchForm.warehouse_id"
					clearable
					filterable
					remote
					remote-show-suffix
					:loading="filterWarehouseLoading"
					:remote-method="handleFilterWarehouseSearch"
					@change="scheduleFilterRecordsSearch"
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

			<el-form-item class="inventory-opening-filter-form__item">
				<template #label>
					<span class="inventory-opening-filter-form__label">
						<el-icon><Box /></el-icon>
						Sản phẩm
					</span>
				</template>
				<el-select
					v-model="selectedFilterProductId"
					clearable
					filterable
					remote
					remote-show-suffix
					:loading="filterProductLoading"
					:remote-method="handleFilterProductSearch"
					@change="handleFilterProductChange"
					@clear="handleFilterProductClear"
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

			<el-form-item class="inventory-opening-filter-form__item">
				<template #label>
					<span class="inventory-opening-filter-form__label">
						<el-icon><Calendar /></el-icon>
						Từ ngày
					</span>
				</template>
				<el-date-picker
					v-model="searchForm.opening_date_from"
					type="date"
					value-format="YYYY-MM-DD"
					placeholder="dd/mm/yyyy"
					format="DD/MM/YYYY"
					clearable
				/>
			</el-form-item>

			<el-form-item class="inventory-opening-filter-form__item">
				<template #label>
					<span class="inventory-opening-filter-form__label">
						<el-icon><Calendar /></el-icon>
						Đến ngày
					</span>
				</template>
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

	<section v-if="!isMobile" class="inventory-opening-list-card" v-loading="loading">
		<div class="inventory-opening-list-header">
			<div class="inventory-opening-list-title">
				<el-icon><ScaleToOriginal /></el-icon>
				<span>Danh sách tồn đầu kỳ</span>
				<span class="inventory-opening-list-count">
					Tổng: {{ inventoryOpeningGroups.length }} kho
				</span>
			</div>
		</div>

		<el-empty
			v-if="!inventoryOpeningGroups.length && !loading"
			description="Không có dữ liệu tồn đầu kỳ"
		/>

		<section
			v-for="group in inventoryOpeningGroups"
			:key="group.warehouse_id"
			class="inventory-opening-warehouse-card"
		>
			<button
				type="button"
				class="inventory-opening-warehouse-header"
				@click="toggleWarehouse(group.warehouse_id)"
			>
				<span class="inventory-opening-warehouse-heading">
					<el-icon
						class="inventory-opening-warehouse-toggle"
						:class="{ 'is-collapsed': !isWarehouseExpanded(group.warehouse_id) }"
					>
						<ArrowDown />
					</el-icon>
					<el-icon class="inventory-opening-warehouse-icon"><House /></el-icon>
					<strong>{{ formatText(group.warehouse?.name) }}</strong>
					<span>- {{ formatText(group.warehouse?.code) }}</span>
				</span>
				<span class="inventory-opening-warehouse-summary">
					<span><el-icon><Calendar /></el-icon>Tồn đầu: <strong>{{ formatText(group.opening_date) }}</strong></span>
					<span><el-icon><ScaleToOriginal /></el-icon>Tổng SL: <strong>{{ formatNumber(group.total_quantity) }}</strong></span>
					<span><el-icon><Coin /></el-icon>Tổng giá trị: <strong>{{ formatNumber(group.total_cost) }}</strong></span>
				</span>
			</button>

			<div v-show="isWarehouseExpanded(group.warehouse_id)" class="inventory-opening-products">
				<el-table
					:data="group.details"
					border
					row-key="id"
					class="inventory-opening-product-table"
				>
					<el-table-column type="index" label="#" width="64" align="center" />
					<el-table-column label="Sản phẩm" min-width="360">
						<template #default="{ row }">
							<span class="inventory-opening-product-name">
								<span class="inventory-opening-product-icon"><el-icon><Box /></el-icon></span>
								{{ formatText(row.product_name) }}
							</span>
						</template>
					</el-table-column>
					<el-table-column label="Đơn vị" min-width="150">
						<template #default="{ row }">
							<span class="inventory-opening-unit-badge">{{ formatText(row.unit_name) }}</span>
						</template>
					</el-table-column>
					<el-table-column label="Số lượng" min-width="140" align="right">
						<template #default="{ row }">{{ formatNumber(row.quantity) }}</template>
					</el-table-column>
					<el-table-column label="Đơn giá" min-width="150" align="right">
						<template #default="{ row }"><strong>{{ formatNumber(row.unit_cost) }}</strong></template>
					</el-table-column>
					<el-table-column label="Thành tiền" min-width="180" align="right">
						<template #default="{ row }"><strong>{{ formatNumber(row.total_cost) }}</strong></template>
					</el-table-column>
					<el-table-column label="Thao tác" width="160" fixed="right" align="center">
						<template #default="{ row, $index }">
							<div class="inventory-opening-table__actions">
								<el-button
									link
									type="primary"
									:icon="View"
									@click="handleTableAction('view', toProductRow(group, row, $index))"
								>
									Xem
								</el-button>
								<el-dropdown
									trigger="click"
									@command="(command) => handleTableAction(command, toProductRow(group, row, $index))"
								>
									<el-button
										:icon="MoreFilled"
										circle
										plain
										aria-label="Thao tác tồn đầu kỳ"
									/>
									<template #dropdown>
										<el-dropdown-menu>
											<el-dropdown-item command="edit">
												<el-icon><Edit /></el-icon>
												Sửa
											</el-dropdown-item>
										</el-dropdown-menu>
									</template>
								</el-dropdown>
							</div>
						</template>
					</el-table-column>
				</el-table>
			</div>
		</section>
	</section>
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
				<div>Tổng giá trị: <strong>{{ formatNumber(group.total_cost) }}</strong></div>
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
					Giá vốn: <strong>{{ formatNumber(detail.unit_cost) }}</strong>
				</div>

				<div class="mobile-product-amount">
					Thành tiền: <strong>{{ formatNumber(detail.total_cost) }}</strong>
				</div>

				<div class="mobile-product-actions">
					<el-button
						link
						type="primary"
						:icon="View"
						@click="handleTableAction('view', toProductRow(group, detail, index))"
					>
						Xem
					</el-button>
					<el-dropdown
						trigger="click"
						@command="(command) => handleTableAction(command, toProductRow(group, detail, index))"
					>
						<el-button
							:icon="MoreFilled"
							circle
							plain
							aria-label="Thao tác tồn đầu kỳ"
						/>
						<template #dropdown>
							<el-dropdown-menu>
								<el-dropdown-item command="edit">
									<el-icon><Edit /></el-icon>
									Sửa
								</el-dropdown-item>
							</el-dropdown-menu>
						</template>
					</el-dropdown>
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

.inventory-opening-table__actions {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	white-space: nowrap;
}

.inventory-opening-table__actions :deep(.el-button) {
	margin-left: 0;
	padding: 4px;
	font-size: var(--font-size-caption);
}

.inventory-opening-list-card {
	width: 100%;
	padding: var(--space-4);
	border: 1px solid var(--color-border);
	border-radius: var(--radius-card);
	background: var(--color-surface);
	box-shadow: var(--shadow-card);
}

.inventory-opening-list-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	margin-bottom: var(--space-4);
}

.inventory-opening-list-title {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	color: var(--color-text-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-semibold);
}

.inventory-opening-list-title > .el-icon {
	color: var(--color-primary);
	font-size: 20px;
}

.inventory-opening-list-count {
	padding: 4px 10px;
	border-radius: 999px;
	background: var(--color-primary-subtle);
	color: var(--color-primary);
	font-size: var(--font-size-caption);
	font-weight: var(--font-weight-semibold);
}

.inventory-opening-warehouse-card {
	overflow: hidden;
	margin-top: var(--space-4);
	border: 1px solid var(--color-border);
	border-radius: var(--radius-card);
	background: var(--color-surface);
}

.inventory-opening-warehouse-card:first-of-type {
	margin-top: 0;
}

.inventory-opening-warehouse-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	width: 100%;
	gap: var(--space-4);
	padding: var(--space-4);
	border: 0;
	border-bottom: 1px solid var(--color-border);
	background: var(--color-primary-subtle);
	color: var(--color-text-primary);
	text-align: left;
	cursor: pointer;
}

.inventory-opening-warehouse-heading,
.inventory-opening-warehouse-summary,
.inventory-opening-warehouse-summary span {
	display: inline-flex;
	align-items: center;
}

.inventory-opening-warehouse-heading {
	min-width: 280px;
	gap: var(--space-2);
}

.inventory-opening-warehouse-heading > span {
	color: var(--color-text-secondary);
}

.inventory-opening-warehouse-toggle {
	color: var(--color-primary);
	transition: transform 0.2s ease;
}

.inventory-opening-warehouse-toggle.is-collapsed {
	transform: rotate(-90deg);
}

.inventory-opening-warehouse-icon {
	color: var(--color-primary);
	font-size: 18px;
}

.inventory-opening-warehouse-summary {
	justify-content: flex-end;
	flex-wrap: wrap;
	gap: var(--space-5);
	color: var(--color-text-secondary);
	font-size: var(--font-size-caption);
}

.inventory-opening-warehouse-summary span {
	gap: 6px;
	white-space: nowrap;
}

.inventory-opening-warehouse-summary .el-icon {
	color: var(--color-primary);
}

.inventory-opening-warehouse-summary strong {
	color: var(--color-text-primary);
}

.inventory-opening-products {
	overflow-x: auto;
}

.inventory-opening-product-table {
	min-width: 1080px;
	--el-table-border-color: var(--color-border);
	--el-table-header-bg-color: var(--color-primary-subtle);
	--el-table-row-hover-bg-color: var(--color-primary-subtle);
}

.inventory-opening-product-table :deep(.el-table__header th.el-table__cell) {
	height: 46px;
	text-align: center;
	color: var(--color-text-primary);
	font-size: calc(var(--font-size-caption) + 2px);
	font-weight: var(--font-weight-semibold);
}

.inventory-opening-product-table :deep(.el-table__body td.el-table__cell) {
	height: 56px;
	padding: 0 var(--space-3);
	color: var(--color-text-primary);
}

.inventory-opening-product-name {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	font-weight: var(--font-weight-medium);
}

.inventory-opening-product-icon {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 28px;
	height: 28px;
	border-radius: var(--radius-input);
	background: var(--color-primary-subtle);
	color: var(--color-primary);
}

.inventory-opening-unit-badge {
	display: inline-flex;
	padding: 4px 10px;
	border-radius: 999px;
	background: var(--el-fill-color-light);
	color: var(--color-text-secondary);
	font-size: var(--font-size-caption);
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
	margin-bottom: 18px;
	padding: 18px;
	border: 1px solid var(--color-border);
	border-radius: 8px;
	background: var(--color-surface);
	box-shadow: var(--shadow-card);
}

.inventory-opening-filter-card__header {
	margin-bottom: 14px;
}

.inventory-opening-filter-card__title {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	color: var(--color-text-primary);
	font-size: 13px;
	font-weight: var(--font-weight-semibold);
}

.inventory-opening-filter-card__title :deep(.el-icon) {
	color: var(--color-primary);
	font-size: 15px;
}

.inventory-opening-filter-form {
	display: grid;
	grid-template-columns: repeat(4, minmax(0, 1fr)) auto;
	gap: 12px;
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
	padding-bottom: 6px;
	color: var(--color-text-primary);
	font-size: 14px;
	font-weight: var(--font-weight-semibold);
	line-height: 1.2;
}

.inventory-opening-filter-form__label {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
}

.inventory-opening-filter-form__label :deep(.el-icon) {
	color: var(--color-text-primary);
	font-size: 16px;
}

.inventory-opening-filter-form__item :deep(.el-select__wrapper),
.inventory-opening-filter-form__item :deep(.el-input__wrapper),
.inventory-opening-filter-form__item :deep(.el-date-editor) {
	height: 40px;
	min-height: 40px;
	border-radius: 5px;
}

.inventory-opening-filter-form__actions {
	display: flex;
	gap: var(--space-2);
	padding-bottom: 1px;
}

.inventory-opening-filter-form__actions :deep(.el-button) {
	height: 40px;
	min-width: 96px;
	border-radius: 5px;
	font-size: 12px;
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
		padding: 14px;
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

:global(.inventory-opening-drawer-overlay) {
	position: fixed !important;
	top: 0 !important;
	right: 0 !important;
	bottom: 0 !important;
	left: var(--inventory-drawer-sidebar-offset, 240px) !important;
	width: calc(100% - var(--inventory-drawer-sidebar-offset, 240px)) !important;
}

.inventory-opening-drawer-shell :deep(.el-drawer__header) {
	margin-bottom: 0;
	min-height: 84px;
	box-sizing: border-box;
	padding: 20px 36px;
	border-bottom: 1px solid var(--color-border);
	background: var(--color-surface);
}

.inventory-opening-drawer-shell :deep(.el-drawer__body) {
	min-width: 0;
	padding: 0;
	overflow-x: hidden;
	background: var(--color-background);
}

.drawer-title {
	display: flex;
	align-items: center;
	gap: var(--space-2);
	color: var(--color-text-primary);
}

.drawer-title h2 {
	margin: 0;
	font-size: 28px;
	font-weight: var(--font-weight-bold);
	line-height: 1.2;
}

.drawer-back-button {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 40px;
	height: 40px;
	padding: 0;
	color: var(--color-text-primary);
	font-size: 28px;
}

.drawer-scroll {
	flex: 1;
	min-height: 0;
}

.drawer-content {
	padding: 0 22px 22px;
}

.drawer-main-layout {
	display: grid;
	grid-template-columns: minmax(0, 2.55fr) minmax(300px, 1fr);
	gap: var(--space-6);
	align-items: start;
}

.drawer-form-panel,
.drawer-summary-panel {
	min-width: 0;
}

.drawer-form-card,
.summary-card {
	min-height: 640px;
	border-color: var(--color-border);
	border-radius: 18px;
	box-shadow: 0 4px 16px rgb(15 23 42 / 0.06);
	overflow: hidden;
}

.drawer-card-header {
	display: flex;
	align-items: center;
	min-height: 67px;
	box-sizing: border-box;
	margin: 18px 18px 0;
	padding: 0 20px;
	border: 0;
	border-radius: 12px;
	background: var(--color-primary-subtle);
}

.drawer-section-title {
	display: flex;
	align-items: center;
	gap: var(--space-3);
	color: var(--color-text-primary);
	font-size: 22px;
	font-weight: var(--font-weight-semibold);
}

.drawer-section-title__icon {
	width: 32px;
	height: 32px;
	flex: 0 0 32px;
	color: var(--color-primary);
	font-size: 30px;
}

.drawer-card-body {
	padding: 20px 30px 22px;
}

.summary-card-body {
	padding: 14px 28px 24px;
}

.inventory-opening-form {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	column-gap: 36px;
}

.inventory-opening-form :deep(.el-form-item:last-child) {
	grid-column: 1 / -1;
}

.drawer-form-panel :deep(.el-form-item) {
	margin-bottom: 20px;
}

.drawer-form-panel :deep(.el-form-item__label) {
	padding-bottom: var(--space-2);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-semibold);
	color: var(--color-text-primary);
	line-height: 1.3;
}

.drawer-field-label {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
}

.drawer-field-label .el-icon {
	color: var(--color-text-secondary);
	font-size: 18px;
}

.drawer-input-with-icon {
	display: flex;
	align-items: center;
	gap: var(--space-3);
	width: 100%;
	min-width: 0;
}

.drawer-input-with-icon > .el-icon {
	flex: 0 0 24px;
	color: var(--color-text-secondary);
	font-size: 22px;
}

.drawer-input-with-icon :deep(.el-select),
.drawer-input-with-icon :deep(.el-input) {
	width: auto !important;
	flex: 1 1 auto;
	min-width: 0;
}

.drawer-form-panel :deep(.el-form-item__content) {
	min-width: 0;
}

.drawer-form-panel :deep(.el-select),
.drawer-form-panel :deep(.el-date-editor),
.drawer-form-panel :deep(.el-input-number),
.drawer-form-panel :deep(.el-input),
.drawer-form-panel :deep(.el-textarea) {
	width: 100% !important;
}

.drawer-form-panel :deep(.el-input__wrapper),
.drawer-form-panel :deep(.el-select__wrapper),
.drawer-form-panel :deep(.el-input-number),
.drawer-form-panel :deep(.el-textarea__inner) {
	height: 52px !important;
	min-height: 52px !important;
	border-radius: var(--radius-input);
}

.drawer-form-panel :deep(.el-input-number .el-input__wrapper) {
	height: 52px !important;
	min-height: 52px !important;
}

.drawer-form-panel :deep(.el-input-number) {
	display: inline-flex;
}

.drawer-form-panel :deep(.el-input-number .el-input__inner) {
	height: 50px;
	font-size: 16px;
}

.drawer-form-panel :deep(.el-input-number .el-input__prefix) {
	color: var(--color-text-secondary);
	font-size: 22px;
}

.drawer-form-panel :deep(.el-input__inner),
.drawer-form-panel :deep(.el-select__selected-item) {
	font-size: 16px;
}

.drawer-form-panel :deep(.el-textarea__inner) {
	height: 122px !important;
	min-height: 122px !important;
	padding: var(--space-3) var(--space-4);
	font-size: 16px;
}

.drawer-footer {
	min-height: 90px;
	box-sizing: border-box;
	padding: 18px 16px;
	border-top: 1px solid var(--color-border);
	display: flex;
	justify-content: flex-end;
	gap: var(--space-2);
	background: var(--color-surface);
}

.drawer-footer :deep(.el-button) {
	height: 52px;
	min-width: 108px;
	border-radius: 10px;
	font-size: 16px;
	font-weight: var(--font-weight-semibold);
}

.drawer-footer :deep(.el-button--primary) {
	min-width: 158px;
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
	:global(.inventory-opening-drawer-overlay) {
		left: 0 !important;
		width: 100% !important;
	}

	.inventory-opening-drawer-shell :deep(.el-drawer__header) {
		min-height: 68px;
		padding: 16px 20px;
	}

	.inventory-opening-drawer-shell :deep(.el-drawer__footer) {
		padding: var(--space-3) var(--space-4);
	}

	.drawer-content {
		padding: 0 16px 16px;
	}

	.drawer-card-body {
		padding: 16px;
	}

	.drawer-form-card,
	.summary-card {
		min-height: 0;
	}

	.drawer-card-header {
		min-height: 56px;
		margin: 12px 12px 0;
		padding: 0 16px;
	}

	.drawer-main-layout {
		gap: var(--space-4);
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
		min-height: 76px;
		padding: 12px 16px;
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

	.drawer-title h2 {
		font-size: 20px;
	}

	.drawer-section-title {
		font-size: 17px;
	}

	.summary-item {
		min-height: 56px;
	}

	.summary-value {
		max-width: 140px;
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
	gap: 0;
}

.summary-item {
	display: grid;
	grid-template-columns: 28px minmax(0, 1fr) auto;
	align-items: center;
	column-gap: var(--space-3);
	min-height: 64px;
	padding: var(--space-2) 0;
	border-bottom: 1px solid var(--color-border-subtle);
}

.summary-item__icon {
	color: var(--color-text-secondary);
	font-size: 23px;
}

.summary-label {
	font-size: 16px;
	font-weight: var(--font-weight-medium);
	color: var(--color-text-secondary);
}

.summary-value {
	max-width: 180px;
	font-size: 16px;
	font-weight: var(--font-weight-semibold);
	color: var(--color-text-primary);
	word-break: break-word;
	text-align: right;
}

.summary-total {
	display: grid;
	grid-template-columns: 40px minmax(0, 1fr);
	column-gap: var(--space-3);
	align-items: center;
	margin-top: var(--space-5);
	padding: var(--space-4);
	border-radius: var(--radius-card);
	background: var(--color-primary-subtle);
}

.summary-total__icon {
	grid-row: span 2;
	color: var(--color-primary);
	font-size: 32px;
}

.summary-total-label {
	font-size: 16px;
	font-weight: var(--font-weight-medium);
	color: var(--color-text-secondary);
}

.summary-total-value {
	font-size: 28px;
	font-weight: var(--font-weight-bold);
	color: var(--color-primary);
}
</style>
