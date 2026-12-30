<script setup lang="ts">
import AppTable from '@/components/common/AppTable.vue'
import type { TableColumn } from '@/types/table.ts'
import { ref, onMounted, reactive, computed, onUnmounted } from 'vue'
import AppModal from '@/components/common/AppModal.vue'
import { ElMessage, ElDescriptions, ElDescriptionsItem } from 'element-plus'
import type {
	WarehouseDocument,
	WarehouseDocumentFormDetail,
	WarehouseDocumentFormRequest,
	WarehouseDocumentListParams,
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

const checkMobile = () => {
	isMobile.value = window.innerWidth <= 768
}
//table
const columns: TableColumn[] = [
	{ prop: 'document_code', label: 'Mã chứng từ' },
	{ prop: 'document_type', label: 'Loại chứng từ' },
	{ prop: 'document_date', label: 'Ngày chứng từ' },
	{ prop: 'status', label: 'Trạng thái' },
	{ prop: 'reference_code', label: 'Mã tham chiếu' },
	{ prop: 'tax_amount', label: 'Tổng tiền thuế' },
	{ prop: 'total_amount', label: 'Tổng tiền(Bao gồm thuế)' },
	{ prop: 'created_at', label: 'Ngày tạo' },
	{
		label: 'Thao tác',
		type: 'actions',
		actions: [
			{ key: 'edit', label: 'Sửa', type: 'primary' },
			{ key: 'view', label: 'chi tiết', type: 'warning' },
			{ key: 'confirm', label: 'Duyệt', type: 'success' },
			{ key: 'cancel', label: 'Hủy', type: 'danger' },
			{ key: 'delete', label: 'Xóa', type: 'danger' },
		],
	},
]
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
const searchForm = reactive<WarehouseDocumentSearchForm>({
	document_code: '',
	document_type: null,
})
const resetCreateForm = () => {
	Object.assign(form, createDefaultWarehouseDocumentForm())
	clearValidationErrors()
}
const handlePageChange = (page: number) => {
	pagination.page = page
	fetchWarehouseDocuments()
}

const handleAction = async (payload: { key: string; row: Record<string, unknown> }) => {
	if (payload.key === 'edit' || payload.key === 'view') {
		const id = payload.row.id
		if (typeof id !== 'number') {
			return
		}
		modalMode.value = payload.key
		await getWarehouseDocumentDetail(id)
		showDrawer.value = true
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

const handleReset = () => {
	searchForm.document_code = ''
	searchForm.document_type = null
	pagination.page = 1
	fetchWarehouseDocuments()
}

const handleSearch = () => {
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
const handleAddDetailRow = () => {
	form.details.push({ ...createDefaultWarehouseDocumentDetail() })
}
const handleRemoveDetailRow = (index: number) => {
	const row = form.details[index]
	if (row) {
		delete detailFieldErrors[row.clientKey]
	}
	form.details.splice(index, 1)
}

//function
const fetchWarehouseDocuments = async () => {
	try {
		loading.value = true
		const res = await getWarehouseDocumentList({
			page: pagination.page,
			per_page: pagination.pageSize,
			document_code: searchForm.document_code.trim() || undefined,
			document_type: searchForm.document_type || undefined,
		})
		const responseData = res.data.data
		warehouseDocuments.value = responseData.items
		pagination.page = responseData.current_page ?? 1
		pagination.pageSize = responseData.per_page ?? 10
		pagination.total = responseData.total ?? 0
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải danh sách chứng từ.'))
	} finally {
		loading.value = false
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
		document_date: dayjs(data.document_date, 'DD/MM/YYYY HH:mm').format('YYYY-MM-DD HH:mm:ss'),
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
const getWarehouseDocumentDetail = async (id: number) => {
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
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải chi tiết chứng từ.'))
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
})
</script>
<template>
	<div class="unit-list-view">
		<div class="search-box">
			<div class="search-box__header">
				<div class="search-box__left">
					<el-form class="search-form" label-position="top">
						<el-form-item label="Mã phiếu" class="search-form__item">
							<el-input
								v-model="searchForm.document_code"
								placeholder="Nhập mã phiếu"
								clearable
							/>
						</el-form-item>

						<el-form-item
							label="Loại phiếu"
							class="search-form__item search-form__item--status"
						>
							<el-select
								v-model="searchForm.document_type"
								placeholder="Chọn loại phiếu"
								clearable
							>
								<el-option label="Phiếu nhập" value="import" />
								<el-option label="Phiếu xuất" value="export" />
							</el-select>
						</el-form-item>
					</el-form>
				</div>

				<div class="search-box__right">
					<div class="search-box__actions">
						<el-button type="primary" @click="handleSearch">Tìm kiếm</el-button>
						<el-button @click="handleReset">Đặt lại</el-button>
					</div>

					<el-button
						type="success"
						@click="handleOpenCreateModal"
						class="search-box__create"
					>
						+ Thêm mới
					</el-button>
				</div>
			</div>
		</div>

		<AppTable
			:data="warehouseDocuments"
			:columns="columns"
			:loading="loading"
			:pagination="pagination"
			@action="handleAction"
			@page-change="handlePageChange"
		/>

		<el-drawer
			v-model="showDrawer"
			:size="isMobile ? '100%' : modalMode === 'view' ? '90%' : '90%'"
			:with-header="true"
			:destroy-on-close="false"
			@close="handleCloseCreateModal"
		>
			<template #header>
				<div class="drawer-title">
					{{
						modalMode === 'create'
							? 'Tạo mới phiếu kho'
							: modalMode === 'edit'
								? 'Cập nhật phiếu kho'
								: 'Chi tiết phiếu kho'
					}}
				</div>
			</template>

			<div v-loading="loading">
				<template v-if="modalMode === 'view'">
					<div class="document-overview">
						<el-row :gutter="0">
							<el-col :xs="36" :sm="36" :md="12">
								<el-card>
									<div class="overview-card__title">Thông tin chứng từ</div>

									<el-descriptions :column="2" border label-width="140px">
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
											{{ form.document_date }}
										</el-descriptions-item>

										<el-descriptions-item label="Trạng thái">
											<el-tag
												:type="
													form.status === 'confirmed' ? 'success' : 'info'
												"
											>
												{{
													form.status === 'confirmed'
														? 'Đã xác nhận'
														: form.status
												}}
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

							<el-col :xs="36" :sm="36" :md="12">
								<el-card>
									<div class="overview-card__title">Thông tin xử lý</div>

									<el-descriptions :column="2" border label-width="140px">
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
											{{ form.approver_name || '-' }}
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
											<el-col :span="12">
												<el-form-item label="Trạng thái">
													<el-select
														v-model="form.status"
														style="width: 100%"
													>
														<el-option label="Nháp" value="draft" />
														<el-option
															label="Đã xác nhận"
															value="confirmed"
														/>
														<el-option
															label="Đã hủy"
															value="cancelled"
														/>
													</el-select>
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
								type="primary"
								style="margin-left: 5px"
								plain
								@click="handleAddDetailRow"
							>
								+ Thêm dòng
							</el-button>
						</div>

						<el-form :model="form">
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
						</el-form>
					</el-card>
				</template>
			</div>

			<template #footer>
				<div class="drawer-footer">
					<el-button @click="handleCloseCreateModal">Đóng</el-button>

					<el-button
						v-if="modalMode !== 'view'"
						type="primary"
						:loading="submitLoading"
						@click="handleSubmit"
					>
						{{ modalMode === 'create' ? 'Tạo mới' : 'Cập nhật' }}
					</el-button>
				</div>
			</template>
		</el-drawer>
	</div>
</template>
<style scoped>
.search-box__header {
	display: flex;
	justify-content: space-between;
	align-items: flex-start;
	gap: 16px;
}

.search-box__left {
	flex: 1;
	min-width: 0;
}

.search-form {
	display: flex;
	flex-wrap: wrap;
	gap: 12px 16px;
}

.search-form__item {
	width: 220px;
	margin-bottom: 0;
}

.search-form__item--status {
	width: 220px;
}

.search-form__item :deep(.el-input),
.search-form__item :deep(.el-select) {
	width: 100%;
}

:deep(.search-form__item .el-form-item__label) {
	padding-bottom: 6px;
	line-height: 1.2;
	font-weight: 500;
}

.search-box__right {
	display: flex;
	align-items: flex-start;
	gap: 12px;
	flex-shrink: 0;
}

.search-box__actions {
	display: flex;
	gap: 8px;
}

:deep(.search-box__actions .el-button) {
	min-width: 110px;
}

.search-box__create {
	white-space: nowrap;
}

.search-box {
	margin-bottom: 15px;
}

@media (max-width: 768px) {
	.search-box__header {
		flex-direction: column;
		align-items: stretch;
	}

	.search-box__right {
		flex-direction: column;
		width: 100%;
	}

	.search-form {
		width: 100%;
		gap: 12px;
	}

	.search-form__item,
	.search-form__item--status {
		width: 100%;
	}

	.search-box__actions {
		width: 100%;
	}

	:deep(.search-box__actions .el-button) {
		flex: 1;
		min-width: 0;
	}

	.search-box__create {
		width: 100%;
	}
}

.document-overview {
	width: 100%;
	max-width: 100%;
	overflow-x: hidden;
	box-sizing: border-box;
}

:deep(.document-overview .el-col) {
	padding-right: 8px;
	padding-left: 8px;
	margin-bottom: 16px;
	box-sizing: border-box;
}

.overview-card__title {
	margin-bottom: 5px;
	font-weight: 600;
}

:deep(.detail-table-card) {
	margin: 16px 10px 0;
}

.document-footer {
	display: flex;
	gap: 16px;
	margin-top: 16px;
}

/* LEFT */
.document-note {
	flex: 1;
	background: #fff;
	border: 1px solid #ebeef5;
	border-radius: 8px;
	padding: 12px 16px;
	margin-left: 10px;
}

.document-note__title {
	font-weight: 600;
	margin-bottom: 8px;
}

.document-note__content {
	color: #606266;
}

/* RIGHT */
.document-summary {
	width: 320px;
	background: #fff;
	border: 1px solid #ebeef5;
	border-radius: 8px;
	padding: 12px 16px;
	margin-right: 10px;
}

.document-summary__row {
	display: flex;
	justify-content: space-between;
	padding: 6px 0;
}

.document-summary__row--total {
	font-size: 16px;
	font-weight: 700;
	border-top: 1px solid #ebeef5;
	margin-top: 8px;
	padding-top: 10px;
}

.drawer-title {
	font-size: 20px;
	font-weight: 600;
	color: #1f2d3d; /* đậm hơn 1 chút */
}

.document-overview-form {
	overflow-x: hidden;
	padding: 0 20px;
	box-sizing: border-box;
}

.document-form-section :deep(.el-form-item__label) {
	font-weight: 500;
	color: #303133;
}

.document-form-section :deep(.el-form-item) {
	margin-bottom: 16px;
}

.document-form-section :deep(.el-form-item__label) {
	font-weight: 500;
	color: #303133;
}

.document-form-section :deep(.el-form-item) {
	margin-bottom: 16px;
}

.document-form-section :deep(.el-input.is-disabled .el-input__wrapper),
.document-form-section :deep(.el-input__wrapper) {
	box-sizing: border-box;
}

.document-form-section :deep(input[readonly]) {
	color: #606266;
}
</style>
