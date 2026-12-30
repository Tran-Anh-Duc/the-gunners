<script setup lang="ts">
import AppTable from '@/components/common/AppTable.vue'
import type { TableColumn } from '@/types/table.ts'
import { ref, onMounted, onUnmounted, reactive } from 'vue'
import AppModal from '@/components/common/AppModal.vue'
import { ElMessage } from 'element-plus'
import {
	Calendar,
	Delete,
	Edit,
	Files,
	Filter,
	House,
	List,
	MoreFilled,
	Plus,
	Refresh,
	Search,
	View,
} from '@element-plus/icons-vue'
import type { Warehouse, WarehouseFormRequest,WarehouseFormState } from '@/types/warehouse.ts'
import {
	createWarehouseApi,
	deleteWarehouseApi,
	getWarehouseList,
	showWarehouseApi,
	updateWarehouseApi,
} from '@/api/warehouse.api.ts'
import type { Pagination } from '@/types/pagination.ts'
import { runConfirmedAction } from '@/utils/actions.ts'
import { getApiErrorMessage } from '@/utils/notify.ts'

const columns: TableColumn[] = [
	{ prop: 'code', label: 'Mã kho', minWidth: 150 },
	{ prop: 'name', label: 'Tên kho', minWidth: 210 },
	{ prop: 'address', label: 'Địa chỉ kho', minWidth: 240 },
	{ prop: 'is_active', label: 'Trạng thái', minWidth: 180, align: 'center' },
	{ prop: 'created_at', label: 'Ngày tạo', minWidth: 130 },
	{ key: 'actions', label: 'Thao tác', type: 'actions', width: 220 },
]
const createDefaultForm = (): WarehouseFormState => ({
	id: 0,
	business_id: null,
	name: '',
	code: '',
	address: null,
	is_active: true,
})
const form = reactive<WarehouseFormState>(createDefaultForm())

const warehouses = ref<Warehouse[]>([])
const loading = ref(false)
const pagination = reactive<Pagination>({
	page: 1,
	pageSize: 10,
	total: 0,
})

const searchForm = reactive({
	name: '',
	code: '',
	is_active: null,
})
let warehouseSearchTimer: ReturnType<typeof setTimeout> | undefined
const warehouseSearchDebounceMs = 300
const resetCreateForm = () => {
	Object.assign(form, createDefaultForm())
}

const handlePageChange = (page: number) => {
	pagination.page = page
	fetchWarehouses()
}
const handlePageSizeChange = (pageSize: number) => {
	pagination.page = 1
	pagination.pageSize = pageSize
	fetchWarehouses()
}

const handleAction = async (payload: { key: string; row: Record<string, any> }) => {
	if (payload.key === 'edit') {
		modalMode.value = 'edit'
		await handleViewWarehouse(payload.row.id)
	}

	if (payload.key === 'view') {
		modalMode.value = 'view'
		await handleViewWarehouse(payload.row.id)
	}

	if (payload.key === 'delete') {
		const id = Number(payload.row.id)
		if (!Number.isInteger(id)) return
		if (
			await runConfirmedAction(
				`Xóa kho "${String(payload.row.name ?? '')}"?`,
				async () => {
					await deleteWarehouseApi(id)
				},
				'Xóa kho thành công',
				'Không thể xóa kho.',
			)
		) {
			await fetchWarehouses()
		}
	}
}
const handleSearch = () => {
	clearWarehouseSearchTimer()
	pagination.page = 1
	fetchWarehouses()
}
const handleReset = () => {
	clearWarehouseSearchTimer()
	searchForm.name = ''
	searchForm.code = ''
	searchForm.is_active = null
	pagination.page = 1
	fetchWarehouses()
}
const clearWarehouseSearchTimer = () => {
	if (warehouseSearchTimer) {
		clearTimeout(warehouseSearchTimer)
		warehouseSearchTimer = undefined
	}
}
const scheduleWarehouseSearch = () => {
	clearWarehouseSearchTimer()
	warehouseSearchTimer = setTimeout(() => {
		pagination.page = 1
		fetchWarehouses()
		warehouseSearchTimer = undefined
	}, warehouseSearchDebounceMs)
}
const handleWarehouseFilterClear = () => {
	clearWarehouseSearchTimer()
	pagination.page = 1
	fetchWarehouses()
}

//Modal
const showCreateModal = ref(false)
const modalMode = ref<'create' | 'edit' | 'view'>('create')
const handleCloseCreateModal = () => {
	showCreateModal.value = false
	resetCreateForm()
}
const handleOpenCreateModal = () => {
	modalMode.value = 'create'
	resetCreateForm()
	showCreateModal.value = true
}
//lấy thông tin user đang đăng nhập => lấy hàm useAuthUser từ auth.ts để dùng

//list funtion
const fetchWarehouses = async () => {
	try {
		loading.value = true
		const res = await getWarehouseList({
			page: pagination.page,
			per_page: pagination.pageSize,
			name: searchForm.name,
			code: searchForm.code,
			is_active:
				searchForm.is_active === '' ||
				searchForm.is_active === null ||
				searchForm.is_active === undefined
					? undefined
					: Number(searchForm.is_active),
		})
		const responseData = res.data.data
		warehouses.value = responseData.items.map((item: any) => ({
			...item,
			is_active: item.is_active ? 'hoạt động' : 'Ngừng hoạt động',
		}))
		pagination.page = responseData.current_page ?? 1
		pagination.pageSize = responseData.per_page ?? 10
		pagination.total = responseData.total ?? 0
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải danh sách kho.'))
	} finally {
		loading.value = false
	}
}

const handleViewWarehouse = async (id: number) => {
	try {
		const res = await showWarehouseApi(id)
		const warehouse = res.data.data
		form.id = warehouse.id || 0
		form.name = warehouse.name ?? ''
		form.code = warehouse.code ?? ''
		form.address = warehouse.address ?? null
		form.is_active = Boolean(warehouse.is_active)
		showCreateModal.value = true
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải dữ liệu kho.'))
	}
}
const displayValue = (value: unknown) => {
	if (value === null || value === undefined || String(value).trim() === '') {
		return '-'
	}

	return String(value)
}
const formatCreatedDate = (value: unknown) => {
	const text = displayValue(value)
	if (text === '-') return text

	const isoMatch = /^(\d{4})-(\d{2})-(\d{2})/.exec(text)
	if (isoMatch) return `${isoMatch[3]}/${isoMatch[2]}/${isoMatch[1]}`

	const displayMatch = /^(\d{2})\/(\d{2})\/(\d{4})/.exec(text)
	return displayMatch ? text.slice(0, 10) : text
}

const handleSubmit = async () => {
	try {
		loading.value = true
		const payload: WarehouseFormRequest = {
			name: form.name,
			address: form.address ?? undefined,
			is_active: form.is_active,
		}
		if (!form.id) {
			//create
			await createWarehouseApi(payload)
			ElMessage.success('Tạo kho thành công')
		} else {
			//edit
			await updateWarehouseApi(form.id, payload)
			ElMessage.success('Cập nhật kho thành công')
		}
		handleCloseCreateModal()
		await fetchWarehouses()
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể lưu kho.'))
	} finally {
		loading.value = false
	}
}

onMounted(() => {
	fetchWarehouses()
})

onUnmounted(clearWarehouseSearchTimer)
</script>
<template>
	<div class="unit-list-view">
		<section class="warehouse-page-header">
			<div class="warehouse-page-header__content">
				<div class="warehouse-page-header__icon" aria-hidden="true">
					<el-icon><House /></el-icon>
				</div>
				<div>
					<h1>Danh mục kho</h1>
					<p>Quản lý danh sách kho hàng trong hệ thống.</p>
				</div>
			</div>
			<el-button
				type="primary"
				class="warehouse-page-header__create"
				:icon="Plus"
				@click="handleOpenCreateModal"
			>
				Thêm mới
			</el-button>
		</section>

		<section class="warehouse-filter-card">
			<div class="warehouse-filter-card__header">
				<div class="warehouse-filter-card__title">
					<el-icon><Filter /></el-icon>
					<span>Bộ lọc tìm kiếm</span>
				</div>
			</div>
			<el-form class="warehouse-filter-form" label-position="top" @submit.prevent="handleSearch">
				<el-form-item class="warehouse-filter-form__item">
					<template #label>
						<span class="warehouse-filter-form__label"><el-icon><House /></el-icon>Tên</span>
					</template>
					<el-input
						v-model="searchForm.name"
						placeholder="Nhập tên"
						clearable
						@input="scheduleWarehouseSearch"
						@clear="handleWarehouseFilterClear"
					/>
				</el-form-item>
				<el-form-item class="warehouse-filter-form__item">
					<template #label>
						<span class="warehouse-filter-form__label"><el-icon><List /></el-icon>Mã</span>
					</template>
					<el-input
						v-model="searchForm.code"
						placeholder="Nhập mã"
						clearable
						@input="scheduleWarehouseSearch"
						@clear="handleWarehouseFilterClear"
					/>
				</el-form-item>
				<el-form-item class="warehouse-filter-form__item">
					<template #label>
						<span class="warehouse-filter-form__label"><el-icon><Files /></el-icon>Trạng thái</span>
					</template>
					<el-select
						v-model="searchForm.is_active"
						placeholder="Chọn trạng thái"
						clearable
						@change="scheduleWarehouseSearch"
						@clear="handleWarehouseFilterClear"
					>
						<el-option label="Hoạt động" :value="true" />
						<el-option label="Ngừng hoạt động" :value="false" />
					</el-select>
				</el-form-item>
				<div class="warehouse-filter-form__actions">
					<el-button type="primary" :icon="Search" native-type="submit">Tìm kiếm</el-button>
					<el-button :icon="Refresh" @click="handleReset">Đặt lại</el-button>
				</div>
			</el-form>
		</section>

		<section class="warehouse-table-card">
			<div class="warehouse-table-card__header">
				<div class="warehouse-table-card__title">
					<el-icon><List /></el-icon>
					<span>Danh sách kho</span>
					<span class="warehouse-table-card__total">Tổng: {{ pagination.total }} kho</span>
				</div>
				<div class="warehouse-table-card__page-size">
					<span>Hiển thị</span>
					<el-select
						:model-value="pagination.pageSize"
						@update:model-value="handlePageSizeChange"
					>
						<el-option :value="10" label="10 / trang" />
						<el-option :value="20" label="20 / trang" />
						<el-option :value="50" label="50 / trang" />
					</el-select>
				</div>
			</div>
			<AppTable
				:data="warehouses"
				:columns="columns"
				:loading="loading"
				:pagination="pagination"
				@action="handleAction"
				@page-change="handlePageChange"
			>
				<template #cell-code="{ value }">{{ displayValue(value) }}</template>
				<template #cell-name="{ value }">
					<span class="warehouse-table__name">
						<span class="warehouse-table__name-icon"><el-icon><House /></el-icon></span>
						<span>{{ displayValue(value) }}</span>
					</span>
				</template>
				<template #cell-address="{ value }">{{ displayValue(value) }}</template>
				<template #cell-is_active="{ value }">
					<span
						class="warehouse-table__status"
						:class="String(value).toLowerCase() === 'hoạt động' ? 'is-active' : 'is-inactive'"
					>
						<span class="warehouse-table__status-dot" />
						{{ String(value).toLowerCase() === 'hoạt động' ? 'Hoạt động' : 'Không hoạt động' }}
					</span>
				</template>
				<template #cell-created_at="{ value }">
					<span class="warehouse-table__date">
						<el-icon><Calendar /></el-icon>{{ formatCreatedDate(value) }}
					</span>
				</template>
				<template #cell-actions="{ row }">
					<div class="warehouse-table__actions">
						<el-button link type="primary" :icon="View" @click="handleAction({ key: 'view', row })">
							Xem
						</el-button>
						<el-dropdown trigger="click" @command="(command) => handleAction({ key: command, row })">
							<el-button :icon="MoreFilled" circle plain aria-label="Thao tác kho" />
							<template #dropdown>
								<el-dropdown-menu>
									<el-dropdown-item command="edit">
										<el-icon><Edit /></el-icon>
										Sửa
									</el-dropdown-item>
									<el-dropdown-item command="delete">
										<el-icon><Delete /></el-icon>
										Xóa
									</el-dropdown-item>
								</el-dropdown-menu>
							</template>
						</el-dropdown>
					</div>
				</template>
				<template #empty>Không có dữ liệu</template>
			</AppTable>
			<div class="warehouse-table-card__footer">
				<span>
					Hiển thị
					{{ pagination.total ? (pagination.page - 1) * pagination.pageSize + 1 : 0 }}
					-
					{{ Math.min(pagination.page * pagination.pageSize, pagination.total) }}
					trong tổng số {{ pagination.total }} kho
				</span>
				<el-pagination
					background
					layout="prev, pager, next"
					:total="pagination.total"
					:current-page="pagination.page"
					:page-size="pagination.pageSize"
					@current-change="handlePageChange"
				/>
			</div>
		</section>
		<AppModal
			v-model="showCreateModal"
			:title="
				modalMode === 'create'
					? 'Tạo mới kho'
					: modalMode === 'edit'
						? 'Cập nhật kho'
						: 'Chi tiết kho'
			"
			variant="metadata"
			subtitle="Tạo và quản lý kho hàng trong hệ thống."
			@close="handleCloseCreateModal"
			@confirm="handleSubmit"
		>
			<template v-if="modalMode === 'view'">
				<el-form label-width="140px" label-position="left">
					<el-form-item label="Tên">
						<span class="unit-text">{{ form?.name }}</span>
					</el-form-item>

					<el-form-item label="Mã">
						<span class="unit-text">{{ form?.code }}</span>
					</el-form-item>

					<el-form-item label="Địa chỉ">
						<span class="unit-text">{{ form?.address }}</span>
					</el-form-item>

					<el-form-item label="Trạng thái">
						<el-tag :type="form.is_active ? 'success' : 'info'">
							{{ form.is_active ? 'Đang hoạt động' : 'Ngừng hoạt động' }}
						</el-tag>
					</el-form-item>
				</el-form>
			</template>

			<template v-else>
				<el-form label-width="140px" label-position="left">
					<el-form-item v-show="false" label="ID">
						<el-input v-model="form.id" autocomplete="off" />
					</el-form-item>

					<el-form-item label="Tên">
						<el-input v-model="form.name" autocomplete="off" />
					</el-form-item>

					<el-form-item label="Mã" v-show="modalMode === 'edit'">
						<el-input
							v-model="form.code"
							autocomplete="off"
							:disabled="modalMode !== 'create'"
						/>
					</el-form-item>

					<el-form-item label="Địa chỉ">
						<el-input v-model="form.address" autocomplete="off" />
					</el-form-item>

					<el-form-item label="Trạng thái">
						<el-select
							v-model="form.is_active"
							placeholder="Chọn trạng thái"
							style="width: 100%"
						>
							<el-option label="Hoạt động" :value="true" />
							<el-option label="Ngừng hoạt động" :value="false" />
						</el-select>
					</el-form-item>

					<el-form-item label="Business ID" v-show="false">
						<el-input v-model="form.business_id" />
					</el-form-item>
				</el-form>
			</template>

			<template v-if="modalMode === 'view'" #footer>
				<el-button @click="handleCloseCreateModal">Đóng</el-button>
			</template>
		</AppModal>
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
	width: 160px;
}

.search-form__item :deep(.el-input),
.search-form__item :deep(.el-select) {
	width: 100%;
}

.search-form__item :deep(.el-form-item__label) {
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

.search-box__actions .el-button {
	min-width: 110px;
}

.search-box__create {
	white-space: nowrap;
}

.search-box {
	margin-bottom: 15px;
}

.warehouse-page-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--space-6);
	margin-bottom: var(--space-6);
}

.warehouse-page-header__content {
	display: flex;
	align-items: center;
	gap: var(--space-4);
	min-width: 0;
}

.warehouse-page-header__icon {
	display: grid;
	width: 64px;
	height: 64px;
	flex: 0 0 64px;
	place-items: center;
	border-radius: 16px;
	background: #dbeafe;
	color: var(--color-primary);
}

.warehouse-page-header__icon :deep(.el-icon) {
	font-size: 34px;
}

.warehouse-page-header h1 {
	margin: 0;
	color: var(--color-text-primary);
	font-size: var(--font-size-page-title);
	font-weight: var(--font-weight-bold);
	line-height: 1.25;
}

.warehouse-page-header p {
	margin: var(--space-2) 0 0;
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
	line-height: 1.5;
}

.warehouse-page-header__create {
	min-width: 132px;
	height: 44px;
	border-radius: var(--radius-button);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-semibold);
}

.warehouse-filter-card,
.warehouse-table-card {
	padding: var(--space-4);
	border: 1px solid var(--color-border);
	border-radius: var(--radius-card);
	background: var(--color-surface);
	box-shadow: var(--shadow-card);
}

.warehouse-filter-card {
	margin-bottom: var(--space-6);
}

.warehouse-filter-card__header {
	margin-bottom: var(--space-4);
	padding: var(--space-3) var(--space-4);
	min-height: 48px;
	box-sizing: border-box;
	border-radius: var(--radius-input);
	background: #eff6ff;
}

.warehouse-filter-card__title {
	display: inline-flex;
	align-items: center;
	gap: var(--space-3);
	color: var(--color-text-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-bold);
}

.warehouse-filter-card__title :deep(.el-icon) {
	color: var(--color-primary);
	font-size: 20px;
}

.warehouse-filter-form {
	display: grid;
	grid-template-columns: repeat(3, minmax(0, 1fr)) minmax(240px, 0.78fr);
	gap: var(--space-4);
	align-items: end;
}

.warehouse-filter-form__item {
	min-width: 0;
	margin-bottom: 0;
}

.warehouse-filter-form__item :deep(.el-input),
.warehouse-filter-form__item :deep(.el-select) {
	width: 100%;
}

.warehouse-filter-form__label {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	color: var(--color-text-primary);
	font-size: 14px;
	font-weight: var(--font-weight-semibold);
}

.warehouse-filter-form__label :deep(.el-icon) {
	color: var(--color-text-primary);
	font-size: 16px;
}

.warehouse-filter-form__item :deep(.el-form-item__label) {
	padding-bottom: 8px;
}

.warehouse-filter-form__item :deep(.el-input__wrapper),
.warehouse-filter-form__item :deep(.el-select__wrapper) {
	height: 40px;
	min-height: 40px;
	border-radius: 5px;
}

.warehouse-filter-form__actions {
	display: flex;
	justify-content: flex-end;
	gap: var(--space-3);
}

.warehouse-filter-form__actions :deep(.el-button) {
	min-width: 96px;
	height: 40px;
	border-radius: 5px;
	font-size: 12px;
}

.warehouse-table-card {
	margin-top: var(--space-6);
}

.warehouse-table-card__header,
.warehouse-table-card__footer {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--space-4);
}

.warehouse-table-card__header {
	margin-bottom: var(--space-4);
}

.warehouse-table-card__title,
.warehouse-table-card__page-size {
	display: inline-flex;
	align-items: center;
	gap: var(--space-3);
}

.warehouse-table-card__title {
	color: var(--color-text-primary);
	font-size: var(--font-size-page-title);
	font-weight: var(--font-weight-bold);
}

.warehouse-table-card__title > :deep(.el-icon) {
	color: var(--color-primary);
	font-size: 28px;
}

.warehouse-table-card__total {
	padding: 8px 16px;
	border-radius: var(--radius-badge);
	background: var(--color-primary-subtle);
	color: var(--color-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-semibold);
}

.warehouse-table-card__page-size {
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
}

.warehouse-table-card__page-size :deep(.el-select) {
	width: 144px;
}

.warehouse-table-card__page-size :deep(.el-select__wrapper) {
	height: 40px;
	min-height: 40px;
	border-radius: var(--radius-input);
}

.warehouse-table-card :deep(.app-table__scroll) {
	border: 1px solid var(--color-border);
	border-radius: var(--radius-input);
}

.warehouse-table-card :deep(.app-table__pagination) {
	display: none;
}

.warehouse-table-card :deep(.app-table__table) {
	min-width: 0;
}

.warehouse-table-card :deep(.app-table__table .el-table__header-wrapper th.el-table__cell) {
	height: 48px;
	padding: 12px 14px;
	background: var(--color-primary-subtle);
	color: var(--color-text-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-bold);
}

.warehouse-table-card :deep(.app-table__table .el-table__body-wrapper td.el-table__cell) {
	height: 64px;
	padding: 12px 14px;
	font-size: var(--font-size-body);
	white-space: normal;
	overflow-wrap: anywhere;
}

.warehouse-table-card :deep(.app-table__table .el-table__body tr:nth-child(even) > td.el-table__cell) {
	background: #f8fafc;
}

.warehouse-table-card :deep(.app-table__table .el-table__body tr:hover > td.el-table__cell) {
	background: var(--color-primary-subtle);
}

.warehouse-table__name,
.warehouse-table__date {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
}

.warehouse-table__name-icon {
	display: inline-grid;
	width: 32px;
	height: 32px;
	flex: 0 0 32px;
	place-items: center;
	border-radius: var(--radius-input);
	background: var(--color-primary-subtle);
	color: var(--color-primary);
}

.warehouse-table__status {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	padding: 8px 14px;
	border-radius: var(--radius-badge);
	font-weight: var(--font-weight-semibold);
	white-space: nowrap;
}

.warehouse-table__status.is-active {
	background: #dcfce7;
	color: #15803d;
}

.warehouse-table__status.is-inactive {
	background: var(--color-border-subtle);
	color: var(--color-text-secondary);
}

.warehouse-table__status-dot {
	width: 10px;
	height: 10px;
	border-radius: 50%;
	background: currentColor;
}

.warehouse-table__date {
	white-space: nowrap;
}

.warehouse-table__date :deep(.el-icon) {
	color: var(--color-text-primary);
	font-size: 20px;
}

.warehouse-table__actions {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	white-space: nowrap;
}

.warehouse-table__actions :deep(.el-button) {
	margin-left: 0;
	padding: 4px;
	font-size: var(--font-size-caption);
	font-weight: var(--font-weight-semibold);
}

.warehouse-table-card__footer {
	margin-top: var(--space-6);
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
}

.warehouse-table-card__footer :deep(.el-pagination) {
	gap: var(--space-1);
}

.warehouse-table-card__footer :deep(.el-pagination button),
.warehouse-table-card__footer :deep(.el-pagination .el-pager li) {
	min-width: 40px;
	height: 40px;
	border: 1px solid var(--color-border);
	border-radius: var(--radius-input);
	background: var(--color-surface);
}

.warehouse-table-card__footer :deep(.el-pagination .el-pager li.is-active) {
	border-color: var(--color-primary);
	background: var(--color-primary);
}

@media (max-width: 768px) {
	.warehouse-page-header {
		align-items: stretch;
		flex-direction: column;
		gap: var(--space-4);
	}

	.warehouse-page-header__content {
		align-items: flex-start;
	}

	.warehouse-page-header__create {
		width: 100%;
	}

	.warehouse-filter-card,
	.warehouse-table-card {
		padding: var(--space-3);
	}

	.warehouse-filter-form {
		grid-template-columns: 1fr;
		gap: var(--space-3);
	}

	.warehouse-filter-form__actions {
		justify-content: stretch;
	}

	.warehouse-filter-form__actions :deep(.el-button) {
		flex: 1 1 0;
		min-width: 0;
	}

	.warehouse-table-card__header,
	.warehouse-table-card__footer {
		align-items: flex-start;
		flex-direction: column;
	}

	.warehouse-table-card__page-size,
	.warehouse-table-card__page-size :deep(.el-select) {
		width: 100%;
	}

	.warehouse-table-card__footer :deep(.el-pagination) {
		align-self: center;
	}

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

	.search-box__actions .el-button {
		flex: 1;
		min-width: 0;
	}

	.search-box__create {
		width: 100%;
	}
}
</style>
