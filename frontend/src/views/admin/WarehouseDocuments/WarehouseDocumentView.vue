<script setup lang="ts">
import AppTable from '@/components/common/AppTable.vue'
import type { TableAction, TableColumn } from '@/types/table.ts'
import { ref, onMounted, reactive, computed, onUnmounted, nextTick } from 'vue'
import AppModal from '@/components/common/AppModal.vue'
import { ElMessage, ElDescriptions, ElDescriptionsItem } from 'element-plus'
import {
	ArrowDown,
	ArrowUp,
	Box,
	Close,
	Edit,
	MoreFilled,
	Plus,
	Refresh,
	Search,
	View,
	Filter,
} from '@element-plus/icons-vue'
import type {
	WarehouseDocument,
	WarehouseDocumentFormDetail,
	WarehouseDocumentFormRequest,
	WarehouseDocumentSearchForm,
} from '@/types/WarehouseDocument.ts'
import type { ProductOption } from '@/types/product.ts'
import type { Warehouse } from '@/types/warehouse.ts'
import type { Pagination } from '@/types/pagination.ts'
import {
	createWarehouseDocumentApi,
	cancelWarehouseDocumentApi,
	confirmWarehouseDocumentApi,
	deleteWarehouseDocumentApi,
	getWarehouseDocumentList,
	showWarehouseDocumentApi,
	updateWarehouseDocumentApi,
} from '@/api/warehouseDocument.api.ts'
import { getProductOptions } from '@/api/product.api.ts'
import dayjs from 'dayjs'
import { getWarehouseOptions } from '@/api/warehouse.api.ts'
import { getApiErrorMessage, normalizeApiError } from '@/utils/notify.ts'
import { runConfirmedAction } from '@/utils/actions.ts'

const isMobile = ref(false)
const mobileLoadingMore = ref(false)
const mobileDetailList = ref<HTMLElement | null>(null)
let filterSearchTimer: ReturnType<typeof setTimeout> | undefined

const checkMobile = () => {
	isMobile.value = window.innerWidth <= 768
}
//table
const documentActions: TableAction[] = [
	{ key: 'edit', label: 'Sửa', type: 'primary' },
	{ key: 'view', label: 'Xem chi tiết', type: 'info' },
	{ key: 'confirm', label: 'Duyệt', type: 'success' },
	{ key: 'cancel', label: 'Hủy', type: 'danger' },
	{ key: 'delete', label: 'Xóa', type: 'danger' },
]

const columns: TableColumn[] = [
	{
		key: 'document_code',
		prop: 'document_code',
		label: 'Mã chứng từ',
		minWidth: 145,
	},
	{
		key: 'document_type',
		prop: 'document_type',
		label: 'Loại chứng từ',
		minWidth: 130,
	},
	{
		key: 'document_date',
		prop: 'document_date',
		label: 'Ngày chứng từ',
		minWidth: 125,
	},
	{
		key: 'warehouse',
		label: 'Kho',
		minWidth: 150,
	},
	{
		key: 'status',
		prop: 'status',
		label: 'Trạng thái',
		minWidth: 135,
	},
	{
		key: 'total_amount',
		prop: 'total_amount',
		label: 'Tổng tiền',
		minWidth: 145,
		align: 'right',
	},
	{
		key: 'creator',
		label: 'Người tạo',
		minWidth: 135,
	},
	{
		key: 'created_at',
		prop: 'created_at',
		label: 'Ngày tạo',
		minWidth: 140,
	},
	{
		key: 'actions',
		label: 'Thao tác',
		type: 'actions',
		width: 190,
		fixed: 'right',
		actions: documentActions,
	},
]

const statusPresentation = {
	draft: { label: 'Nháp', type: 'warning' as const },
	confirmed: { label: 'Đã xác nhận', type: 'success' as const },
	cancelled: { label: 'Đã hủy', type: 'danger' as const },
}

const getStatusPresentation = (status: unknown) =>
	statusPresentation[String(status) as keyof typeof statusPresentation] ?? {
		label: 'Không xác định',
		type: 'info' as const,
	}

const getDocumentTypeLabel = (documentType: unknown) => {
	if (documentType === 'import') return 'Nhập kho'
	if (documentType === 'export') return 'Xuất kho'
	return 'Không xác định'
}

const formatTableMoney = (value: unknown) => {
	if (value === null || value === undefined || value === '') return '-'

	const number = Number(value)
	return Number.isFinite(number) ? formatMoney(number) : '-'
}

const formatTableValue = (value: unknown) => {
	if (value === null || value === undefined || value === '') return '-'
	return String(value)
}

const getRowActions = (row: Record<string, unknown>): TableAction[] => {
	const status = String(row.status ?? '')
	const allowedKeys =
		status === 'draft'
			? ['view', 'edit', 'confirm', 'delete']
			: status === 'confirmed'
				? ['view', 'edit', 'cancel']
				: ['view']

	return documentActions.filter((action) => allowedKeys.includes(action.key))
}
//form
let detailKeySequence = 0
const createDetailKey = () => `detail-${++detailKeySequence}`

const createDefaultWarehouseDocumentDetail = (): WarehouseDocumentFormDetail => ({
	clientKey: createDetailKey(),
	product_id: null,
	product_name: '',
	unit_id: null,
	unit_name: '',
	quantity: 1,
	unit_price: 0,
	subtotal: 0,
	tax_rate: 0,
	tax_price: 0,
	total_price: 0,
	note: null,
	product_options: [],
	product_loading: false,
	warehouse_options: [],
	warehouse_loading: false,
})
const createDefaultWarehouseDocumentForm = (): WarehouseDocumentFormRequest => ({
	id: null,
	business_id: 0,
	document_code: '',
	document_type: 'import',
	warehouse_id: null,
	document_date: '',
	status: 'draft',
	reference_code: null,
	note: null,
	approved_by: null,
	approved_at: null,

	warehouse_name: null,
	creator_name: null,
	approver_name: null,
	updater_name: null,
	created_at: null,
	updated_at: null,
	subtotal_amount: 0,
	tax_amount: 0,
	total_amount: 0,

	details: [createDefaultWarehouseDocumentDetail()],
})

const form = reactive<WarehouseDocumentFormRequest>(createDefaultWarehouseDocumentForm())
const warehouseDocuments = ref<WarehouseDocument[]>([])
const loading = ref(false)
const detailLoading = ref(false)
const submitLoading = ref(false)
const fieldErrors = reactive<Record<string, string[]>>({})
const detailFieldErrors = reactive<Record<string, Record<string, string[]>>>({})

const clearValidationErrors = () => {
	Object.keys(fieldErrors).forEach((field) => delete fieldErrors[field])
	Object.keys(detailFieldErrors).forEach((key) => delete detailFieldErrors[key])
}

const clearFieldError = (field: string) => {
	delete fieldErrors[field]
}

const clearDetailFieldError = (row: WarehouseDocumentFormDetail, field: string) => {
	const errors = detailFieldErrors[row.clientKey]
	if (!errors) return

	delete errors[field]
	if (Object.keys(errors).length === 0) {
		delete detailFieldErrors[row.clientKey]
	}
}

const fieldError = (field: string): string => {
	return fieldErrors[field]?.join(' | ') ?? ''
}

const detailFieldError = (row: WarehouseDocumentFormDetail, field: string): string => {
	return detailFieldErrors[row.clientKey]?.[field]?.join(' | ') ?? ''
}

const setValidationErrors = (error: unknown) => {
	const normalized = normalizeApiError(
		error,
		'Không thể lưu chứng từ. Vui lòng kiểm tra dữ liệu và thử lại.',
	)
	const documentFields = new Set([
		'document_type',
		'warehouse_id',
		'document_date',
		'reference_code',
		'note',
	])
	let hasUnmappedErrors = false

	Object.entries(normalized.fieldErrors).forEach(([path, messages]) => {
		const detailMatch = path.match(/^details\.(\d+)\.(.+)$/)
		if (detailMatch) {
			const row = form.details[Number(detailMatch[1])]
			const field = detailMatch[2]
			if (!field) {
				hasUnmappedErrors = true
				return
			}
			if (row) {
				const rowErrors = detailFieldErrors[row.clientKey] ?? {}
				rowErrors[field] = messages
				detailFieldErrors[row.clientKey] = rowErrors
			} else {
				hasUnmappedErrors = true
			}
			return
		}

		if (documentFields.has(path)) {
			fieldErrors[path] = messages
		} else {
			hasUnmappedErrors = true
		}
	})

	if (normalized.status !== 422 || hasUnmappedErrors || Object.keys(normalized.fieldErrors).length === 0) {
		ElMessage.error(normalized.message)
	}
}
const pagination = reactive<Pagination>({
	page: 1,
	pageSize: 10,
	total: 0,
})
const mobileHasMore = computed(
	() => isMobile.value && warehouseDocuments.value.length < pagination.total,
)
const searchForm = reactive<WarehouseDocumentSearchForm>({
	document_code: '',
	document_type: null,
	status: null,
	document_date_from: '',
	document_date_to: '',
})
const resetCreateForm = () => {
	Object.assign(form, createDefaultWarehouseDocumentForm())
	clearValidationErrors()
}

const normalizeDocumentDate = (value: string | null | undefined): string => {
	if (!value) return ''

	const dateValue = value.trim()
	const displayDateMatch = /^(\d{2})\/(\d{2})\/(\d{4})/.exec(dateValue)
	if (displayDateMatch) {
		return `${displayDateMatch[3]}-${displayDateMatch[2]}-${displayDateMatch[1]}`
	}

	const isoDateMatch = /^(\d{4})-(\d{2})-(\d{2})/.exec(dateValue)
	return isoDateMatch ? `${isoDateMatch[1]}-${isoDateMatch[2]}-${isoDateMatch[3]}` : ''
}

const formatDocumentDateForDisplay = (value: string | null | undefined): string => {
	const normalizedDate = normalizeDocumentDate(value)
	if (!normalizedDate) return '-'

	const [year, month, day] = normalizedDate.split('-')
	return `${day}/${month}/${year}`
}

const handlePageChange = (page: number) => {
	pagination.page = page
	fetchWarehouseDocuments()
}

const handleMobileLoadMore = async () => {
	if (mobileLoadingMore.value || !mobileHasMore.value) return

	const previousPage = pagination.page
	pagination.page = previousPage + 1
	const loaded = await fetchWarehouseDocuments(true)
	if (!loaded) {
		pagination.page = previousPage
	}
}

const handleAction = async (payload: { key: string; row: Record<string, unknown> }) => {
	if (payload.key === 'edit' || payload.key === 'view') {
		const id = payload.row.id
		if (typeof id !== 'number') {
			return
		}
		modalMode.value = payload.key
		showDrawer.value = false
		resetCreateForm()
		const loaded = await getWarehouseDocumentDetail(id)
		if (loaded) {
			showDrawer.value = true
		}
		return
	}

	if (payload.key === 'delete') {
		const id = Number(payload.row.id)
		if (!Number.isInteger(id)) return
		if (
			await runConfirmedAction(
				`Xóa chứng từ "${String(payload.row.document_code ?? '')}"?`,
				async () => {
					await deleteWarehouseDocumentApi(id)
				},
				'Xóa chứng từ thành công',
				'Không thể xóa chứng từ.',
			)
		) {
			await fetchWarehouseDocuments()
		}
		return
	}

	if (payload.key === 'confirm' || payload.key === 'cancel') {
		const id = Number(payload.row.id)
		const status = String(payload.row.status ?? '')
		if (!Number.isInteger(id)) return
		if (payload.key === 'confirm' && status !== 'draft') {
			ElMessage.warning('Chỉ chứng từ Draft mới được xác nhận.')
			return
		}
		if (payload.key === 'cancel' && status !== 'confirmed') {
			ElMessage.warning('Chỉ chứng từ Confirmed mới được hủy.')
			return
		}

		const action = payload.key === 'confirm'
			? confirmWarehouseDocumentApi
			: cancelWarehouseDocumentApi
		const successMessage = payload.key === 'confirm'
			? 'Xác nhận chứng từ thành công'
			: 'Hủy chứng từ thành công'
		if (
			await runConfirmedAction(
				`${payload.key === 'confirm' ? 'Xác nhận' : 'Hủy'} chứng từ "${String(payload.row.document_code ?? '')}"?`,
				async () => {
					await action(id)
				},
				successMessage,
				'Không thể thay đổi trạng thái chứng từ.',
			)
		) {
			await fetchWarehouseDocuments()
		}
	}

}

const handleRowAction = (key: string | number | object, row: Record<string, unknown>) => {
	handleAction({ key: String(key), row })
}

const handleReset = () => {
	if (filterSearchTimer) {
		clearTimeout(filterSearchTimer)
		filterSearchTimer = undefined
	}
	searchForm.document_code = ''
	searchForm.document_type = null
	searchForm.status = null
	searchForm.document_date_from = ''
	searchForm.document_date_to = ''
	pagination.page = 1
	fetchWarehouseDocuments()
}

const handleInstantFilterChange = () => {
	if (filterSearchTimer) {
		clearTimeout(filterSearchTimer)
		filterSearchTimer = undefined
	}
	pagination.page = 1
	fetchWarehouseDocuments()
}

const scheduleDocumentCodeSearch = () => {
	if (filterSearchTimer) {
		clearTimeout(filterSearchTimer)
	}

	filterSearchTimer = setTimeout(() => {
		handleInstantFilterChange()
		filterSearchTimer = undefined
	}, 300)
}

const handleSearch = () => {
	if (
		searchForm.document_date_from &&
		searchForm.document_date_to &&
		dayjs(searchForm.document_date_from).isAfter(dayjs(searchForm.document_date_to), 'day')
	) {
		ElMessage.warning('Từ ngày không được lớn hơn đến ngày.')
		return
	}

	pagination.page = 1
	fetchWarehouseDocuments()
}
//modal
const showDrawer = ref(false)
const modalMode = ref<'create' | 'edit' | 'view'>('create')
const handleOpenCreateModal = () => {
	modalMode.value = 'create'
	resetCreateForm()
	showDrawer.value = true
}
const handleCloseCreateModal = () => {
	showDrawer.value = false
	resetCreateForm()
}
const formatMoney = (value: number | string | null | undefined): string => {
	if (value === null || value === undefined || value === '') return '0'

	const number = Number(value)

	if (isNaN(number)) return '0'

	return new Intl.NumberFormat('vi-VN').format(number)
}
const handleAddDetailRow = async () => {
	form.details.push({ ...createDefaultWarehouseDocumentDetail() })

	if (isMobile.value) {
		await nextTick()
		const cards = mobileDetailList.value?.querySelectorAll<HTMLElement>(
			'.mobile-detail-card',
		)
		const newCard = cards?.[cards.length - 1]
		newCard?.scrollIntoView({ behavior: 'smooth', block: 'center' })
	}
}
const handleRemoveDetailRow = (index: number) => {
	const row = form.details[index]
	if (row) {
		delete detailFieldErrors[row.clientKey]
	}
	form.details.splice(index, 1)
}

//function
const fetchWarehouseDocuments = async (append = false): Promise<boolean> => {
	try {
		if (append) {
			mobileLoadingMore.value = true
		} else {
			loading.value = true
		}
		const res = await getWarehouseDocumentList({
			page: pagination.page,
			per_page: pagination.pageSize,
			document_code: searchForm.document_code.trim() || undefined,
			document_type: searchForm.document_type || undefined,
			status: searchForm.status || undefined,
			document_date_from: searchForm.document_date_from || undefined,
			document_date_to: searchForm.document_date_to || undefined,
		})
		const responseData = res.data.data
		warehouseDocuments.value = append
			? [...warehouseDocuments.value, ...responseData.items]
			: responseData.items
		pagination.page = responseData.current_page ?? 1
		pagination.pageSize = responseData.per_page ?? 10
		pagination.total = responseData.total ?? 0
		return true
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải danh sách chứng từ.'))
		return false
	} finally {
		if (append) {
			mobileLoadingMore.value = false
		} else {
			loading.value = false
		}
	}
}
const mapWarehouseDocumentToForm = (data: WarehouseDocument): WarehouseDocumentFormRequest => {
	return {
		id: data.id,
		business_id: data.business_id ?? null,
		document_code: data.document_code ?? '',
		document_type:
			data.document_type === 'import' || data.document_type === 'export'
				? data.document_type
				: 'import',

		warehouse_id: data.warehouse?.id ?? null,
		warehouse_name: data.warehouse?.name ?? null,
		document_date: normalizeDocumentDate(data.document_date),
		status:
			data.status === 'draft' || data.status === 'confirmed' || data.status === 'cancelled'
				? data.status
				: 'draft',
		reference_code: data.reference_code ?? null,
		note: data.note ?? null,
		approver_name: data.approver?.name ?? '',
		approved_by: data.approver?.id ?? null,
		approved_at: data.approved_at ?? null,
		creator_name: data.creator?.name ?? null,
		created_at: data.created_at ?? null,
		updated_at: data.updated_at ?? null,
		subtotal_amount: Number(data.subtotal_amount ?? 0),
		tax_amount: Number(data.tax_amount ?? 0),
		total_amount: Number(data.total_amount ?? 0),
		updater_name: data.updater?.name ?? null,
		details:
			data.details && data.details.length > 0
				? data.details.map((item) => ({
						product_id: item.product_id ?? null,
						clientKey: createDetailKey(),
						product_name: item.product_name ?? '',
						unit_id: item.unit_id ?? null,
						unit_name: item.unit_name ?? '',
						quantity: Number(item.quantity ?? 0),
						unit_price: Number(item.unit_price ?? 0),
						subtotal: Number(item.subtotal ?? 0),
						tax_rate: Number(item.tax_rate ?? 0),
						tax_price: Number(item.tax_price ?? 0),
						total_price: Number(item.total_price ?? 0),
						note: item.note ?? null,
						product_options: item.product
							? [
									{
										id: item.product.id,
										sku: item.product.sku,
										name: item.product.name,
										unit_id: item.unit_id,
										unit: item.unit
											? {
													id: item.unit.id,
													code: item.unit.code,
													name: item.unit.name,
												}
											: undefined,
									},
								]
							: [],
						product_loading: false,
						warehouse_options: [],
						warehouse_loading: false,
					}))
				: [createDefaultWarehouseDocumentDetail()],
	}
}
const getWarehouseDocumentDetail = async (id: number): Promise<boolean> => {
	detailLoading.value = true

	try {
		const res = await showWarehouseDocumentApi(id)
		const data = res.data.data
		const mappedData = mapWarehouseDocumentToForm(data)
		form.id = data.id
		if (data.warehouse) {
			warehouse_options.value = [
				{
					id: data.warehouse.id,
					code: data.warehouse.code,
					name: data.warehouse.name,
				},
			]
		}
		Object.assign(form, mappedData)
		return true
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải chi tiết chứng từ.'))
		resetCreateForm()
		return false
	} finally {
		detailLoading.value = false
	}
}

const handleSubmit = async () => {
	try {
		submitLoading.value = true

		const payload = {
			document_type: form.document_type,
			warehouse_id: form.warehouse_id,
			document_date: form.document_date,
			reference_code: form.reference_code,
			note: form.note,
			details: form.details.map((d) => ({
				product_id: d.product_id,
				product_name: d.product_name,
				unit_id: d.unit_id,
				unit_name: d.unit_name,
				quantity: d.quantity,
				unit_price: d.unit_price,
				subtotal: d.subtotal,
				tax_rate: d.tax_rate,
				tax_price: d.tax_price,
				total_price: d.total_price,
				note: d.note,
			})),
		}

		if (!form.id) {
			await createWarehouseDocumentApi(payload)
			if (form.document_type == 'import') {
				ElMessage.success('Tạo phiếu nhập thành công')
			} else {
				ElMessage.success('Tạo phiếu xuất thành công')
			}
		} else {
			await updateWarehouseDocumentApi(form.id, payload)
			if (form.document_type == 'import') {
				ElMessage.success('Cập nhật phiếu nhập thành công')
			} else {
				ElMessage.success('Cập nhật phiếu xuất thành công')
			}
		}
		handleCloseCreateModal()
		await fetchWarehouseDocuments()
		//await createWarehouseDocumentApi(payload)
	} catch (error) {
		setValidationErrors(error)
	} finally {
		submitLoading.value = false
	}
}

// product options
const handleSearchProduct = async (name: string, row: WarehouseDocumentFormDetail) => {
	if (!name || !name.trim()) {
		row.product_options = []
		return
	}
	try {
		row.product_loading = true
		const res = await getProductOptions({
			name,
		})
		row.product_options = res.data.data
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải danh sách sản phẩm.'))
	} finally {
		row.product_loading = false
	}
}
const handleSelectProduct = (productId: number | null, row: WarehouseDocumentFormDetail) => {
	const product = row.product_options.find((item: ProductOption) => item.id === productId)
	if (!product) {
		clearDetailFieldError(row, 'product_id')
		clearDetailFieldError(row, 'unit_id')
		return
	}
	row.product_id = product.id
	clearDetailFieldError(row, 'product_id')
	clearDetailFieldError(row, 'unit_id')
	row.product_name = product.name
	row.unit_id = product.unit?.id ?? product.unit_id
	row.unit_name = product.unit?.name ?? ''
	row.unit_price = Number(product.sale_price || 0)
}
const warehouse_loading = ref(false)
const warehouse_options = ref<Pick<Warehouse, 'id' | 'code' | 'name'>[]>([])
const handleSearchWarehouse = async (name: string) => {
	if (!name || !name.trim()) {
		warehouse_options.value = []
		return
	}
	try {
		warehouse_loading.value = true

		const res = await getWarehouseOptions({
			name,
		})
		warehouse_options.value = res.data.data
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải danh sách kho.'))
		warehouse_options.value = []
	} finally {
		warehouse_loading.value = false
	}
}

//tinh toan gia tien khi thay doi
const recalculateDetail = (row: WarehouseDocumentFormDetail) => {
	const quantity = Number(row.quantity) || 0
	const unitPrice = Number(row.unit_price) || 0
	const taxRate = Number(row.tax_rate) || 0

	row.subtotal = quantity * unitPrice
	row.tax_price = (row.subtotal * taxRate) / 100
	row.total_price = row.subtotal + row.tax_price
}
const handleQuantityChange = (row: WarehouseDocumentFormDetail) => {
	recalculateDetail(row)
}

const handleUnitPriceChange = (row: WarehouseDocumentFormDetail) => {
	recalculateDetail(row)
}

const handleTaxRateChange = (row: WarehouseDocumentFormDetail) => {
	recalculateDetail(row)
}

onMounted(async () => {
	try {
		// UI
		checkMobile()
		window.addEventListener('resize', checkMobile)

		// API
		await fetchWarehouseDocuments()
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể khởi tạo màn hình chứng từ.'))
	}
})

onUnmounted(() => {
	window.removeEventListener('resize', checkMobile)
	if (filterSearchTimer) {
		clearTimeout(filterSearchTimer)
	}
})
</script>
<template>
	<div class="unit-list-view">
		<div class="page-header">
			<div class="page-header__content">
				<div class="page-header__icon" aria-hidden="true">
					<el-icon :size="28"><Box /></el-icon>
				</div>
				<div>
					<h1 class="page-header__title">Chứng từ kho</h1>
					<p class="page-header__description">
						Quản lý phiếu nhập, xuất kho và theo dõi trạng thái xử lý chứng từ.
					</p>
				</div>
			</div>

			<el-button
				type="primary"
				class="page-header__action"
				:icon="Plus"
				@click="handleOpenCreateModal"
			>
				Tạo chứng từ
			</el-button>
		</div>

		<div class="filter-card">
			<div class="filter-card__header">
				<div class="filter-card__title">
					<el-icon><Filter /></el-icon>
					<span>Bộ lọc tìm kiếm</span>
				</div>
			</div>

			<el-form class="filter-form" label-position="top" @submit.prevent="handleSearch">
				<el-form-item label="Mã chứng từ" class="filter-form__item">
					<el-input
						v-model="searchForm.document_code"
						placeholder="Nhập mã chứng từ..."
						clearable
						@input="scheduleDocumentCodeSearch"
					/>
				</el-form-item>

				<el-form-item label="Loại chứng từ" class="filter-form__item">
					<el-select
						v-model="searchForm.document_type"
						placeholder="Tất cả"
						clearable
						@change="handleInstantFilterChange"
					>
						<el-option label="Nhập kho" value="import" />
						<el-option label="Xuất kho" value="export" />
					</el-select>
				</el-form-item>

				<el-form-item label="Trạng thái" class="filter-form__item">
					<el-select
						v-model="searchForm.status"
						placeholder="Tất cả"
						clearable
						@change="handleInstantFilterChange"
					>
						<el-option label="Nháp" value="draft" />
						<el-option label="Đã xác nhận" value="confirmed" />
						<el-option label="Đã hủy" value="cancelled" />
					</el-select>
				</el-form-item>

				<el-form-item label="Từ ngày" class="filter-form__item">
					<el-date-picker
						v-model="searchForm.document_date_from"
						type="date"
						placeholder="dd/mm/yyyy"
						format="DD/MM/YYYY"
						value-format="YYYY-MM-DD"
						clearable
					/>
				</el-form-item>

				<el-form-item label="Đến ngày" class="filter-form__item">
					<el-date-picker
						v-model="searchForm.document_date_to"
						type="date"
						placeholder="dd/mm/yyyy"
						format="DD/MM/YYYY"
						value-format="YYYY-MM-DD"
						clearable
					/>
				</el-form-item>

				<div class="filter-form__actions">
					<el-button type="primary" :icon="Search" native-type="submit">
						Tìm kiếm
					</el-button>
					<el-button :icon="Refresh" @click="handleReset">Đặt lại</el-button>
				</div>
			</el-form>
		</div>

		<AppTable
			v-if="!isMobile"
			:data="warehouseDocuments"
			:columns="columns"
			:loading="loading"
			:pagination="pagination"
			@action="handleAction"
			@page-change="handlePageChange"
		>
			<template #cell-document_code="{ row }">
				<span class="document-code-cell">{{ formatTableValue(row.document_code) }}</span>
			</template>

			<template #cell-document_type="{ row }">
				<span class="document-type-cell">
					<el-icon
						:class="
							row.document_type === 'import'
								? 'document-type-cell__icon--import'
								: 'document-type-cell__icon--export'
						"
					>
						<ArrowDown v-if="row.document_type === 'import'" />
						<ArrowUp v-else />
					</el-icon>
					<span>{{ getDocumentTypeLabel(row.document_type) }}</span>
				</span>
			</template>

			<template #cell-document_date="{ row }">
				{{ formatDocumentDateForDisplay(row.document_date) }}
			</template>

			<template #cell-warehouse="{ row }">
				{{ formatTableValue(row.warehouse?.name) }}
			</template>

			<template #cell-status="{ row }">
				<el-tag :type="getStatusPresentation(row.status).type" effect="light">
					{{ getStatusPresentation(row.status).label }}
				</el-tag>
			</template>



			<template #cell-total_amount="{ row }">
				<strong class="document-money-cell">{{ formatTableMoney(row.total_amount) }}</strong>
			</template>

			<template #cell-creator="{ row }">
				{{ formatTableValue(row.creator?.name) }}
			</template>

			<template #cell-created_at="{ row }">
				{{ formatDocumentDateForDisplay(row.created_at) }}
			</template>

			<template #cell-actions="{ row }">
				<div class="document-table__actions">
					<el-button
						link
						type="primary"
						:icon="View"
						@click="handleAction({ key: 'view', row })"
					>
						Xem
					</el-button>

					<el-dropdown
						v-if="getRowActions(row).some((action) => action.key !== 'view')"
						trigger="click"
						@command="(command) => handleRowAction(command, row)"
					>
						<el-button
							:icon="MoreFilled"
							circle
							plain
							aria-label="Thao tác chứng từ"
						/>
						<template #dropdown>
							<el-dropdown-menu>
								<template
									v-for="action in getRowActions(row)"
									:key="action.key"
								>
									<el-dropdown-item v-if="action.key !== 'view'" :command="action.key">
										{{ action.label }}
									</el-dropdown-item>
								</template>
							</el-dropdown-menu>
						</template>
					</el-dropdown>
				</div>
			</template>
		</AppTable>

		<div v-else class="mobile-document-list" v-loading="loading">
			<div v-if="warehouseDocuments.length" class="mobile-document-list__items">
				<article
					v-for="row in warehouseDocuments"
					:key="row.id"
					class="mobile-document-card"
				>
					<div class="mobile-document-card__header">
						<span class="document-code-cell">
							{{ formatTableValue(row.document_code) }}
						</span>
						<el-tag :type="getStatusPresentation(row.status).type" effect="light">
							{{ getStatusPresentation(row.status).label }}
						</el-tag>
					</div>

					<div class="mobile-document-card__meta">
						<div class="mobile-document-card__field">
							<span>Loại chứng từ</span>
							<strong class="document-type-cell">
								<el-icon
									:class="
										row.document_type === 'import'
											? 'document-type-cell__icon--import'
											: 'document-type-cell__icon--export'
									"
								>
									<ArrowDown v-if="row.document_type === 'import'" />
									<ArrowUp v-else />
								</el-icon>
								{{ getDocumentTypeLabel(row.document_type) }}
							</strong>
						</div>
						<div class="mobile-document-card__field">
							<span>Ngày chứng từ</span>
							<strong>{{ formatDocumentDateForDisplay(row.document_date) }}</strong>
						</div>
						<div class="mobile-document-card__field">
							<span>Kho</span>
							<strong>{{ formatTableValue(row.warehouse?.name) }}</strong>
						</div>
						<div class="mobile-document-card__field">
							<span>Tổng tiền</span>
							<strong class="mobile-document-card__amount">
								{{ formatTableMoney(row.total_amount) }}
							</strong>
						</div>
					</div>

					<div class="mobile-document-card__actions">
						<el-button
							type="primary"
							plain
							:icon="View"
							@click="handleAction({ key: 'view', row })"
						>
							Xem chi tiết
						</el-button>
						<el-dropdown
							v-if="getRowActions(row).some((action) => action.key !== 'view')"
							trigger="click"
							popper-class="mobile-document-actions-popper"
							@command="(command) => handleRowAction(command, row)"
						>
							<el-button
								:icon="MoreFilled"
								plain
								aria-label="Thao tác chứng từ"
							>
								Thao tác
							</el-button>
							<template #dropdown>
								<el-dropdown-menu>
									<template
										v-for="action in getRowActions(row)"
										:key="action.key"
									>
										<el-dropdown-item
											v-if="action.key !== 'view'"
											:command="action.key"
											:icon="action.key === 'edit' ? Edit : Close"
											:class="`mobile-document-action--${action.key}`"
										>
											{{ action.label }}
										</el-dropdown-item>
									</template>
								</el-dropdown-menu>
							</template>
						</el-dropdown>
					</div>
				</article>
			</div>
			<div v-else class="mobile-document-list__empty">Không có dữ liệu</div>
		</div>

		<div v-if="isMobile && pagination.total" class="mobile-document-pagination">
			<span class="mobile-document-pagination__summary">
				Đã hiển thị {{ warehouseDocuments.length }} / {{ pagination.total }} chứng từ
			</span>
			<el-button
				v-if="mobileHasMore"
				class="mobile-document-pagination__button"
				:loading="mobileLoadingMore"
				@click="handleMobileLoadMore"
			>
				Tải thêm
			</el-button>
			<span v-else class="mobile-document-pagination__complete">
				Đã hiển thị tất cả chứng từ
			</span>
		</div>

		<el-drawer
			v-model="showDrawer"
			class="warehouse-document-drawer"
			:size="isMobile ? '100%' : modalMode === 'view' ? '90%' : '90%'"
			:with-header="true"
			:destroy-on-close="false"
			@close="handleCloseCreateModal"
		>
			<template #header>
				<div class="drawer-title">
					{{
						modalMode === 'create'
							? 'Tạo chứng từ kho'
							: modalMode === 'edit'
								? 'Cập nhật chứng từ kho'
								: 'Chi tiết chứng từ'
					}}
				</div>
			</template>

			<div v-loading="detailLoading">
				<template v-if="modalMode === 'view'">
					<div class="document-overview">
						<el-row :gutter="0">
							<el-col :xs="24" :sm="24" :md="12">
								<el-card>
									<div class="overview-card__title">Thông tin chứng từ</div>

									<el-descriptions
										:column="isMobile ? 1 : 2"
										border
										:label-width="isMobile ? 105 : 140"
									>
										<el-descriptions-item label="Mã chứng từ">
											{{ form.document_code }}
										</el-descriptions-item>

										<el-descriptions-item label="Loại">
											{{
												form.document_type === 'export'
													? 'Xuất kho'
													: 'Nhập kho'
											}}
										</el-descriptions-item>

										<el-descriptions-item label="Ngày chứng từ">
											{{ formatDocumentDateForDisplay(form.document_date) }}
										</el-descriptions-item>

										<el-descriptions-item label="Trạng thái">
											<el-tag
												:type="
													getStatusPresentation(form.status).type
												"
											>
												{{ getStatusPresentation(form.status).label }}
											</el-tag>
										</el-descriptions-item>

										<el-descriptions-item label="Kho">
											{{ form.warehouse_name }}
										</el-descriptions-item>

										<el-descriptions-item label="Mã tham chiếu">
											{{ form.reference_code || '-' }}
										</el-descriptions-item>
									</el-descriptions>
								</el-card>
							</el-col>

							<el-col :xs="24" :sm="24" :md="12">
								<el-card>
									<div class="overview-card__title">Thông tin xử lý</div>

									<el-descriptions
										:column="isMobile ? 1 : 2"
										border
										:label-width="isMobile ? 105 : 140"
									>
										<el-descriptions-item label="Người tạo">
											{{ form.creator_name || '-' }}
										</el-descriptions-item>

										<el-descriptions-item label="Ngày tạo">
											{{ form.created_at }}
										</el-descriptions-item>

										<el-descriptions-item label="Người duyệt">
											{{ form.approver_name || '-' }}
										</el-descriptions-item>

										<el-descriptions-item label="Ngày duyệt">
											{{ form.approved_at || '-' }}
										</el-descriptions-item>

										<el-descriptions-item label="Người cập nhật">
											{{ form.updater_name || '-' }}
										</el-descriptions-item>

										<el-descriptions-item label="Ngày cập nhật">
											{{ form.updated_at || '-' }}
										</el-descriptions-item>
									</el-descriptions>
								</el-card>
							</el-col>
						</el-row>
					</div>
					<div>
						<el-card class="detail-table-card">
							<div class="drawer-table-scroll">
								<el-table :data="form?.details ?? []" border style="width: 100%">
								<el-table-column
									prop="product_name"
									label="Sản phẩm"
									align="left"
								/>
								<el-table-column
									prop="unit_name"
									label="Đơn vị"
									width="100"
									align="left"
								/>
								<el-table-column
									prop="quantity"
									label="SL"
									width="80"
									align="right"
								/>

								<el-table-column label="Đơn giá" align="right">
									<template #default="{ row }">
										{{ formatMoney(row.unit_price) }}
									</template>
								</el-table-column>

								<el-table-column label="Thành tiền" align="right">
									<template #default="{ row }">
										{{ formatMoney(row.subtotal) }}
									</template>
								</el-table-column>

								<el-table-column
									prop="tax_rate"
									label="Thuế (%)"
									width="100"
									align="right"
								/>

								<el-table-column label="Tiền thuế" align="right">
									<template #default="{ row }">
										{{ formatMoney(row.tax_price) }}
									</template>
								</el-table-column>

								<el-table-column label="Tổng tiền" align="right">
									<template #default="{ row }">
										{{ formatMoney(row.total_price) }}
									</template>
								</el-table-column>
								</el-table>
							</div>
						</el-card>
					</div>
					<div class="document-footer">
						<!-- LEFT: NOTE -->
						<div class="document-note">
							<div class="document-note__title">Ghi chú</div>
							<div class="document-note__content">
								{{ form?.note || 'Không có ghi chú' }}
							</div>
						</div>

						<!-- RIGHT: SUMMARY -->
						<div class="document-summary">
							<div class="document-summary__row">
								<span>Tổng tiền hàng</span>
								<strong>{{ formatMoney(form?.subtotal_amount) }}</strong>
							</div>
							<div class="document-summary__row">
								<span>Tổng thuế</span>
								<strong>{{ formatMoney(form?.tax_amount) }}</strong>
							</div>
							<div class="document-summary__row document-summary__row--total">
								<span>Thành tiền</span>
								<strong>{{ formatMoney(form?.total_amount) }}</strong>
							</div>
						</div>
					</div>
				</template>

				<template v-else>
					<div class="document-overview-form">
						<el-row :gutter="16" class="equal-row">
							<el-col :xs="24" :sm="24" :md="12" class="equal-col">
								<el-card class="equal-card">
									<div class="overview-card__title">Thông tin chứng từ</div>

									<el-form
										:model="form"
										label-position="top"
										class="document-form-section"
									>
										<el-row :gutter="16">
											<el-col :span="12">
												<el-form-item label="Mã chứng từ">
													<el-input
														v-model="form.document_code"
														:disabled="true"
													/>
												</el-form-item>
											</el-col>

											<el-col :span="12">
												<el-form-item
													label="Loại"
													prop="document_type"
													:error="fieldError('document_type')"
												>
													<el-select
														v-model="form.document_type"
														@change="clearFieldError('document_type')"
														placeholder="Chọn loại phiếu"
														style="width: 100%"
													>
														<el-option
															label="Xuất kho"
															value="export"
														/>
														<el-option
															label="Nhập kho"
															value="import"
														/>
													</el-select>
												</el-form-item>
											</el-col>

											<el-col :span="12">
												<el-form-item
													label="Ngày chứng từ"
													prop="document_date"
													:error="fieldError('document_date')"
												>
													<el-date-picker
														v-model="form.document_date"
														@change="clearFieldError('document_date')"
														type="date"
														placeholder="Chọn ngày chứng từ"
														style="width: 100%"
														value-format="YYYY-MM-DD"
														format="DD/MM/YYYY"
													/>
												</el-form-item>
											</el-col>

											<el-col :span="12">
												<el-form-item
													label="Kho"
													prop="warehouse_id"
													:error="fieldError('warehouse_id')"
												>
													<el-select
														v-model="form.warehouse_id"
														@change="clearFieldError('warehouse_id')"
														filterable
														remote
														remote-show-suffix
														:remote-method="handleSearchWarehouse"
														:loading="warehouse_loading"
														placeholder="Tìm kho"
														style="width: 100%"
													>
														<el-option
															v-for="item in warehouse_options"
															:key="item.id"
															:label="`${item.code} - ${item.name}`"
															:value="item.id"
														/>
													</el-select>
												</el-form-item>
											</el-col>

											<el-col :span="12">
												<el-form-item
													label="Mã tham chiếu"
													prop="reference_code"
													:error="fieldError('reference_code')"
												>
													<el-input
														v-model="form.reference_code"
														@input="clearFieldError('reference_code')"
														placeholder="Nhập mã tham chiếu"
													/>
												</el-form-item>
											</el-col>
										</el-row>
									</el-form>
								</el-card>
							</el-col>

							<el-col :xs="24" :sm="24" :md="12" class="equal-col">
								<el-card class="equal-card">
									<div class="overview-card__title">Thông tin xử lý</div>

									<el-form
										:model="form"
										label-position="top"
										class="document-form-section"
									>
										<el-row :gutter="16">
											<el-col :span="12" v-show="modalMode === 'edit'">
												<el-form-item label="Người tạo">
													<el-input
														v-model="form.creator_name"
														readonly
													/>
												</el-form-item>
											</el-col>

											<el-col :span="12" v-show="modalMode === 'edit'">
												<el-form-item label="Ngày tạo">
													<el-input v-model="form.created_at" readonly />
												</el-form-item>
											</el-col>

											<el-col :span="12" v-show="modalMode === 'edit'">
												<el-form-item label="Người duyệt">
													<el-input
														v-model="form.approver_name"
														readonly
													/>
												</el-form-item>
											</el-col>

											<el-col :span="12" v-show="modalMode === 'edit'">
												<el-form-item label="Ngày duyệt">
													<el-input v-model="form.approved_at" readonly />
												</el-form-item>
											</el-col>

											<el-col :span="12" v-show="modalMode === 'edit'">
												<el-form-item label="Người cập nhật">
													<el-input
														v-model="form.updater_name"
														readonly
													/>
												</el-form-item>
											</el-col>

											<el-col :span="12" v-show="modalMode === 'edit'">
												<el-form-item label="Ngày cập nhật">
													<el-input v-model="form.updated_at" readonly />
												</el-form-item>
											</el-col>
											<el-col :span="24">
												<el-form-item
													label="Ghi chú"
													prop="note"
													:error="fieldError('note')"
												>
													<el-input
														v-model="form.note"
														type="textarea"
														@input="clearFieldError('note')"
													/>
												</el-form-item>
											</el-col>
										</el-row>
									</el-form>
								</el-card>
							</el-col>
						</el-row>
					</div>
					<el-card class="detail-section">
						<div class="overview-card__title detail-section__header">
							<span>Chi tiết sản phẩm</span>
							<el-button
								v-if="!isMobile"
								type="primary"
								style="margin-left: 5px"
								plain
								@click="handleAddDetailRow"
							>
								+ Thêm dòng
							</el-button>
						</div>

						<el-form :model="form">
							<div
								v-if="isMobile"
								ref="mobileDetailList"
								class="mobile-detail-list"
							>
								<div
									v-for="(row, index) in form.details"
									:key="row.clientKey"
									class="mobile-detail-card"
								>
									<div class="mobile-detail-card__header">
										<strong>Dòng {{ index + 1 }}</strong>
										<el-button
											type="danger"
											link
											@click="handleRemoveDetailRow(index)"
										>
											Xóa dòng
										</el-button>
									</div>

									<el-form-item
										label="Sản phẩm"
										:prop="`details.${index}.product_id`"
										:error="detailFieldError(row, 'product_id')"
									>
										<el-select
											v-model="row.product_id"
											filterable
											remote
											clearable
											:remote-method="
												(query: string) => handleSearchProduct(query, row)
											"
											:loading="row.product_loading"
											@change="
												(value: number | null) =>
													handleSelectProduct(value, row)
											"
											placeholder="Chọn sản phẩm"
											style="width: 100%"
										>
											<el-option
												v-for="item in row.product_options"
												:key="item.id"
												:label="`${item.sku} - ${item.name}`"
												:value="item.id"
											/>
										</el-select>
									</el-form-item>

									<div class="mobile-detail-card__grid">
										<el-form-item
											label="Đơn vị"
											:prop="`details.${index}.unit_id`"
											:error="detailFieldError(row, 'unit_id')"
										>
											<el-input v-model="row.unit_name" readonly />
										</el-form-item>

										<el-form-item
											label="Số lượng"
											:prop="`details.${index}.quantity`"
											:error="detailFieldError(row, 'quantity')"
										>
											<el-input-number
												v-model="row.quantity"
												:min="1"
												style="width: 100%"
												@change="
													handleQuantityChange(row);
													clearDetailFieldError(row, 'quantity')
												"
											/>
										</el-form-item>

										<el-form-item
											label="Đơn giá"
											:prop="`details.${index}.unit_price`"
											:error="detailFieldError(row, 'unit_price')"
										>
											<el-input-number
												v-model="row.unit_price"
												:min="0"
												:precision="2"
												style="width: 100%"
												@change="
													handleUnitPriceChange(row);
													clearDetailFieldError(row, 'unit_price')
												"
											/>
										</el-form-item>

										<el-form-item
											label="Thuế (%)"
											:prop="`details.${index}.tax_rate`"
											:error="detailFieldError(row, 'tax_rate')"
										>
											<el-select
												v-model="row.tax_rate"
												placeholder="Chọn thuế"
												style="width: 100%"
												@change="
													handleTaxRateChange(row);
													clearDetailFieldError(row, 'tax_rate')
												"
											>
												<el-option label="8%" :value="8" />
												<el-option label="10%" :value="10" />
											</el-select>
										</el-form-item>

										<div class="mobile-detail-card__amount">
											<span>Thành tiền</span>
											<strong>{{ formatMoney(row.total_price) }}</strong>
										</div>
									</div>

									<el-form-item
										label="Ghi chú"
										:prop="`details.${index}.note`"
										:error="detailFieldError(row, 'note')"
									>
										<el-input
											v-model="row.note"
											placeholder="Nhập ghi chú"
											@input="clearDetailFieldError(row, 'note')"
										/>
									</el-form-item>
								</div>
							</div>

							<el-button
								v-if="isMobile"
								class="mobile-detail-list__add"
								type="primary"
								plain
								@click="handleAddDetailRow"
							>
								+ Thêm dòng
							</el-button>

							<div v-if="!isMobile" class="drawer-table-scroll">
								<el-table :data="form.details" border style="width: 100%">
							<el-table-column label="Sản phẩm" min-width="220">
								<template #default="{ row, $index }">
									<el-form-item
										:prop="`details.${$index}.product_id`"
										:error="detailFieldError(row, 'product_id')"
									>
										<el-select
											v-model="row.product_id"
											filterable
											remote
											clearable
											:remote-method="
												(query: string) => handleSearchProduct(query, row)
											"
											:loading="row.product_loading"
											@change="
												(value: number | null) =>
													handleSelectProduct(value, row)
											"
											placeholder="Chọn sản phẩm"
											style="width: 100%"
										>
											<el-option
												v-for="item in row.product_options"
												:key="item.id"
												:label="`${item.sku} - ${item.name}`"
												:value="item.id"
											/>
										</el-select>
									</el-form-item>
								</template>
							</el-table-column>

							<el-table-column label="Đơn vị" min-width="70">
								<template #default="{ row, $index }">
									<el-form-item
										:prop="`details.${$index}.unit_id`"
										:error="detailFieldError(row, 'unit_id')"
									>
										<el-input v-model="row.unit_name" readonly />
									</el-form-item>
								</template>
							</el-table-column>

							<el-table-column label="SL" width="140" align="left">
								<template #default="{ row, $index }">
									<el-form-item
										:prop="`details.${$index}.quantity`"
										:error="detailFieldError(row, 'quantity')"
									>
										<el-input-number
											v-model="row.quantity"
											:min="1"
											style="width: 100%"
											@change="
												handleQuantityChange(row);
												clearDetailFieldError(row, 'quantity')
											"
										/>
									</el-form-item>
								</template>
							</el-table-column>

							<el-table-column label="Đơn giá" width="200" align="left">
								<template #default="{ row, $index }">
									<el-form-item
										:prop="`details.${$index}.unit_price`"
										:error="detailFieldError(row, 'unit_price')"
									>
										<el-input-number
											v-model="row.unit_price"
											:min="0"
											:precision="2"
											style="width: 100%"
											@change="
												handleUnitPriceChange(row);
												clearDetailFieldError(row, 'unit_price')
											"
										/>
									</el-form-item>
								</template>
							</el-table-column>

							<el-table-column label="Thuế (%)" width="140" align="left">
								<template #default="{ row, $index }">
									<el-form-item
										:prop="`details.${$index}.tax_rate`"
										:error="detailFieldError(row, 'tax_rate')"
									>
										<el-select
											v-model="row.tax_rate"
											placeholder="Chọn thuế"
											style="width: 100%"
											@change="
												handleTaxRateChange(row);
												clearDetailFieldError(row, 'tax_rate')
											"
										>
											<el-option label="8%" :value="8" />
											<el-option label="10%" :value="10" />
										</el-select>
									</el-form-item>
								</template>
							</el-table-column>

							<el-table-column label="Thành tiền" width="160" label-align="left">
								<template #default="{ row, $index }">
									<div style="text-align: right">
										{{ formatMoney(row.total_price) }}
									</div>
								</template>
							</el-table-column>

							<el-table-column label="Ghi chú" min-width="180">
								<template #default="{ row, $index }">
									<el-form-item
										:prop="`details.${$index}.note`"
										:error="detailFieldError(row, 'note')"
									>
										<el-input
											v-model="row.note"
											placeholder="Nhập ghi chú"
											@input="clearDetailFieldError(row, 'note')"
										/>
									</el-form-item>
								</template>
							</el-table-column>

							<el-table-column
								label="Thao tác"
								width="90"
								fixed="right"
								align="center"
							>
								<template #default="{ $index }">
									<el-button
										type="danger"
										link
										@click="handleRemoveDetailRow($index)"
									>
										Xóa
									</el-button>
								</template>
							</el-table-column>
								</el-table>
							</div>
						</el-form>
					</el-card>
				</template>
			</div>

			<template #footer>
				<div class="drawer-footer">
					<el-button @click="handleCloseCreateModal">
						{{ modalMode === 'view' ? 'Đóng' : 'Hủy' }}
					</el-button>

					<el-button
						v-if="modalMode !== 'view'"
						type="primary"
						:loading="submitLoading"
						@click="handleSubmit"
					>
						{{ modalMode === 'create' ? 'Tạo chứng từ' : 'Lưu thay đổi' }}
					</el-button>
				</div>
			</template>
		</el-drawer>
	</div>
</template>
<style scoped>
.page-header {
	display: flex;
	align-items: flex-start;
	justify-content: space-between;
	gap: var(--space-6);
	margin-bottom: var(--space-6);
}

.page-header__content {
	display: flex;
	align-items: flex-start;
	gap: var(--space-4);
	min-width: 0;
}

.page-header__icon {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	flex: 0 0 52px;
	width: 52px;
	height: 52px;
	border-radius: var(--radius-card);
	background: var(--color-primary-subtle);
	color: var(--color-primary);
}

.page-header__title {
	margin: 0;
	color: var(--color-text-primary);
	font-size: var(--font-size-page-title);
	font-weight: var(--font-weight-bold);
	line-height: 1.25;
}

.page-header__description {
	max-width: 720px;
	margin: var(--space-2) 0 0;
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
	line-height: 1.5;
	overflow-wrap: anywhere;
}

.page-header__action {
	flex-shrink: 0;
	min-height: 40px;
}

.filter-card {
	margin-bottom: var(--space-6);
	padding: var(--space-6);
	border: 1px solid var(--color-border);
	border-radius: var(--radius-card);
	background: var(--color-surface);
	box-shadow: var(--shadow-card);
}

.filter-card__header {
	margin-bottom: var(--space-4);
}

.filter-card__title {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	color: var(--color-text-primary);
	font-size: var(--font-size-section-title);
	font-weight: var(--font-weight-semibold);
}

.filter-card__title .el-icon {
	color: var(--color-primary);
	font-size: 18px;
}

.filter-form {
	display: grid;
	grid-template-columns: repeat(5, minmax(0, 1fr)) auto;
	gap: var(--space-4);
	align-items: end;
}

.filter-form__item {
	min-width: 0;
	margin-bottom: 0;
}

.filter-form__item :deep(.el-input),
.filter-form__item :deep(.el-select),
.filter-form__item :deep(.el-date-editor) {
	width: 100%;
}

.filter-form__item :deep(.el-form-item__label) {
	padding-bottom: var(--space-2);
	color: var(--color-text-primary);
	font-size: var(--font-size-caption);
	font-weight: var(--font-weight-medium);
	line-height: 1.2;
}

.filter-form__actions {
	display: flex;
	gap: var(--space-2);
	padding-bottom: 1px;
}

.filter-form__actions .el-button {
	min-width: 104px;
}

@media (max-width: 1199px) {
	.filter-form {
		grid-template-columns: repeat(3, minmax(0, 1fr));
	}

	.filter-form__actions {
		grid-column: 1 / -1;
		justify-content: flex-end;
	}
}

@media (max-width: 768px) {
	.page-header {
		flex-direction: column;
		gap: var(--space-4);
	}

	.page-header__content {
		width: 100%;
	}

	.page-header__action {
		width: 100%;
	}

	.filter-card {
		padding: var(--space-4);
	}

	.filter-form {
		grid-template-columns: minmax(0, 1fr);
		gap: var(--space-3);
	}

	.filter-form__actions {
		display: grid;
		grid-column: auto;
		grid-template-columns: repeat(2, minmax(0, 1fr));
		padding-top: var(--space-2);
	}

	.filter-form__actions .el-button {
		min-width: 0;
		margin-left: 0;
	}
}

@media (max-width: 380px) {
	.page-header__icon {
		flex-basis: 44px;
		width: 44px;
		height: 44px;
	}

	.page-header__title {
		font-size: 20px;
	}

	.filter-form__actions {
		grid-template-columns: minmax(0, 1fr);
	}
}

.document-code-cell {
	color: var(--color-primary);
	font-weight: var(--font-weight-semibold);
}

.document-type-cell {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	white-space: nowrap;
}

.document-type-cell__icon--import {
	color: var(--color-success);
}

.document-type-cell__icon--export {
	color: var(--color-warning);
}

.document-money-cell {
	display: inline-block;
	min-width: 100%;
	text-align: right;
	white-space: nowrap;
}

.document-table__actions {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	gap: var(--space-2);
	white-space: nowrap;
}

.document-table__actions :deep(.el-button) {
	margin-left: 0;
}

.mobile-document-list,
.mobile-document-pagination {
	display: none;
}

:deep(.app-table__table .el-table__fixed-right .cell) {
	overflow: visible;
	text-overflow: clip;
}

.document-overview {
	width: 100%;
	max-width: 100%;
	overflow-x: hidden;
	box-sizing: border-box;
}

:deep(.document-overview .el-col) {
	padding-right: var(--space-2);
	padding-left: var(--space-2);
	margin-bottom: var(--space-4);
	box-sizing: border-box;
}

.overview-card__title {
	margin-bottom: var(--space-2);
	color: var(--color-text-primary);
	font-weight: var(--font-weight-semibold);
}

:deep(.detail-table-card) {
	margin: var(--space-4) var(--space-3) 0;
}

.drawer-table-scroll {
	width: 100%;
	overflow-x: auto;
	overscroll-behavior-x: contain;
}

.drawer-table-scroll :deep(.el-table) {
	min-width: 860px;
}

.mobile-detail-list {
	display: none;
}

.mobile-detail-card__amount {
	display: grid;
	align-content: center;
	gap: 4px;
	min-height: 40px;
	padding-top: 2px;
}

.mobile-detail-card__amount span {
	color: var(--color-text-secondary);
	font-size: var(--font-size-caption);
}

.mobile-detail-card__amount strong {
	color: var(--color-primary);
	font-size: var(--font-size-body);
}

.document-footer {
	display: flex;
	gap: 16px;
	margin-top: var(--space-4);
}

.document-note {
	flex: 1;
	min-width: 0;
	background: var(--color-surface);
	border: 1px solid var(--color-border);
	border-radius: var(--radius-card);
	padding: var(--space-3) var(--space-4);
	margin-left: var(--space-3);
}

.document-note__title {
	color: var(--color-text-primary);
	font-weight: var(--font-weight-semibold);
	margin-bottom: var(--space-2);
}

.document-note__content {
	color: var(--color-text-secondary);
	overflow-wrap: anywhere;
}

.document-summary {
	width: 320px;
	max-width: 100%;
	background: var(--color-surface);
	border: 1px solid var(--color-border);
	border-radius: var(--radius-card);
	padding: var(--space-3) var(--space-4);
	margin-right: var(--space-3);
}

@media (max-width: 768px) {
	.mobile-document-list {
		display: block;
		min-height: 160px;
	}

	.mobile-document-list__items {
		display: grid;
		gap: var(--space-3);
	}

	.mobile-document-card {
		display: grid;
		gap: var(--space-4);
		padding: var(--space-4);
		border: 1px solid var(--color-border);
		border-radius: var(--radius-card);
		background: var(--color-surface);
		box-shadow: var(--shadow-card);
	}

	.mobile-document-card__header,
	.mobile-document-card__actions {
		display: flex;
		align-items: center;
		justify-content: space-between;
		gap: var(--space-3);
	}

	.mobile-document-card__header {
		padding-bottom: var(--space-3);
		border-bottom: 1px solid var(--color-border);
	}

	.mobile-document-card__meta {
		display: grid;
		grid-template-columns: repeat(2, minmax(0, 1fr));
		gap: var(--space-3);
	}

	.mobile-document-card__field {
		display: grid;
		gap: 4px;
		min-width: 0;
	}

	.mobile-document-card__field > span {
		color: var(--color-text-secondary);
		font-size: var(--font-size-caption);
	}

	.mobile-document-card__field > strong {
		min-width: 0;
		color: var(--color-text-primary);
		font-size: var(--font-size-body);
		overflow-wrap: anywhere;
	}

	.mobile-document-card__field .document-type-cell {
		display: inline-flex;
	}

	.mobile-document-card__amount {
		color: var(--color-primary) !important;
	}

	.mobile-document-card__actions {
		justify-content: stretch;
		padding-top: var(--space-3);
		border-top: 1px solid var(--color-border-subtle);
	}

	.mobile-document-card__actions > .el-dropdown {
		flex: 0 0 108px;
	}

	.mobile-document-card__actions > .el-button,
	.mobile-document-card__actions :deep(.el-dropdown > .el-button) {
		min-height: 40px;
	}

	.mobile-document-card__actions > .el-button {
		flex: 1 1 auto;
	}

	.mobile-document-card__actions :deep(.el-dropdown > .el-button) {
		width: 100%;
		margin-left: 0;
	}

	.mobile-document-list__empty {
		padding: var(--space-8) var(--space-4);
		border: 1px dashed var(--color-border);
		border-radius: var(--radius-card);
		color: var(--color-text-secondary);
		text-align: center;
		background: var(--color-surface);
	}

	:deep(.mobile-document-actions-popper) {
		min-width: 144px;
		padding: var(--space-2) 0;
		border-radius: var(--radius-button);
	}

	:deep(.mobile-document-actions-popper .el-dropdown-menu__item) {
		min-height: 44px;
		gap: var(--space-2);
		padding: 0 var(--space-4);
		font-size: var(--font-size-body);
	}

	:deep(.mobile-document-actions-popper .mobile-document-action--edit) {
		color: var(--color-primary);
	}

	:deep(.mobile-document-actions-popper .mobile-document-action--cancel) {
		color: var(--color-danger);
	}

	:deep(.mobile-document-actions-popper .mobile-document-action--edit:hover) {
		background: var(--color-primary-subtle);
		color: var(--color-primary-hover);
	}

	:deep(.mobile-document-actions-popper .mobile-document-action--cancel:hover) {
		background: color-mix(in srgb, var(--color-danger) 10%, transparent);
		color: var(--color-danger);
	}

	.mobile-document-pagination {
		display: grid;
		justify-items: center;
		gap: var(--space-2);
		margin-top: var(--space-4);
	}

	.mobile-document-pagination__summary,
	.mobile-document-pagination__complete {
		color: var(--color-text-secondary);
		font-size: var(--font-size-caption);
		text-align: center;
	}

	.mobile-document-pagination__button {
		width: 100%;
		max-width: 240px;
	}
}

@media (max-width: 380px) {
	.mobile-document-card {
		padding: var(--space-3);
	}

	.mobile-document-card__meta {
		grid-template-columns: minmax(0, 1fr);
	}
}

.document-summary__row {
	display: flex;
	justify-content: space-between;
	gap: var(--space-4);
	padding: var(--space-2) 0;
}

.document-summary__row--total {
	color: var(--color-text-primary);
	font-size: var(--font-size-section-title);
	font-weight: var(--font-weight-bold);
	border-top: 1px solid var(--color-border);
	margin-top: var(--space-2);
	padding-top: var(--space-3);
}

.drawer-title {
	color: var(--color-text-primary);
	font-size: var(--font-size-section-title);
	font-weight: var(--font-weight-semibold);
}

.document-overview-form {
	min-width: 0;
	overflow-x: hidden;
	padding: 0 var(--space-6);
	box-sizing: border-box;
}

.document-form-section :deep(.el-form-item__label) {
	color: var(--color-text-primary);
	font-weight: var(--font-weight-medium);
}

.document-form-section :deep(.el-form-item) {
	margin-bottom: var(--space-4);
}

.document-form-section :deep(.el-input.is-disabled .el-input__wrapper),
.document-form-section :deep(.el-input__wrapper) {
	box-sizing: border-box;
}

.document-form-section :deep(input[readonly]) {
	color: var(--color-text-secondary);
}

.detail-section__header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--space-3);
	flex-wrap: wrap;
}

.detail-section__header :deep(.el-button) {
	margin-left: 0 !important;
}

.drawer-footer {
	display: flex;
	justify-content: flex-end;
	gap: var(--space-2);
	width: 100%;
}

.warehouse-document-drawer :deep(.el-drawer__header) {
	margin-bottom: 0;
	padding: var(--space-4) var(--space-6);
	border-bottom: 1px solid var(--color-border-subtle);
}

.warehouse-document-drawer :deep(.el-drawer__body) {
	min-width: 0;
	padding: var(--space-4) 0;
	overflow-x: hidden;
}

.warehouse-document-drawer :deep(.el-drawer__footer) {
	padding: var(--space-3) var(--space-6);
	border-top: 1px solid var(--color-border-subtle);
}

@media (max-width: 768px) {
	.warehouse-document-drawer :deep(.el-drawer__header) {
		padding: var(--space-4);
	}

	.warehouse-document-drawer :deep(.el-drawer__footer) {
		padding: var(--space-3) var(--space-4);
	}

	.document-footer {
		flex-direction: column;
		gap: var(--space-3);
	}

	.document-note,
	.document-summary {
		width: auto;
		margin-right: var(--space-3);
		margin-left: var(--space-3);
	}

	.document-overview-form {
		padding: 0 var(--space-4);
	}

	.mobile-detail-list {
		display: grid;
		gap: var(--space-3);
	}

	.mobile-detail-card {
		display: grid;
		gap: var(--space-3);
		padding: var(--space-4);
		border: 1px solid var(--color-border);
		border-radius: var(--radius-card);
		background: var(--color-surface);
	}

	.mobile-detail-card__header {
		display: flex;
		align-items: center;
		justify-content: space-between;
		gap: var(--space-3);
		padding-bottom: var(--space-2);
		border-bottom: 1px solid var(--color-border-subtle);
		color: var(--color-text-primary);
	}

	.mobile-detail-card__grid {
		display: grid;
		grid-template-columns: repeat(2, minmax(0, 1fr));
		gap: 0 var(--space-3);
	}

	.mobile-detail-list__add {
		width: 100%;
		margin-top: var(--space-3);
		margin-left: 0;
	}

	.mobile-detail-card :deep(.el-form-item) {
		margin-bottom: var(--space-3);
	}

	.drawer-footer .el-button {
		min-width: 0;
	}
}

@media (max-width: 480px) {
	.document-form-section :deep(.el-col-12) {
		width: 100%;
		max-width: 100%;
		flex: 0 0 100%;
	}

	.detail-section__header {
		align-items: stretch;
	}

	.detail-section__header > span,
	.detail-section__header :deep(.el-button) {
		width: 100%;
	}

	.mobile-detail-card {
		padding: var(--space-3);
	}

	.mobile-detail-card__grid {
		grid-template-columns: minmax(0, 1fr);
	}

	.drawer-footer {
		display: grid;
		grid-template-columns: repeat(2, minmax(0, 1fr));
	}

	.drawer-footer .el-button {
		width: 100%;
		margin-left: 0;
	}
}

@media (max-width: 380px) {
	.document-note,
	.document-summary {
		margin-right: var(--space-2);
		margin-left: var(--space-2);
	}

	.warehouse-document-drawer :deep(.el-drawer__body) {
		padding-top: var(--space-3);
	}
}
</style>
