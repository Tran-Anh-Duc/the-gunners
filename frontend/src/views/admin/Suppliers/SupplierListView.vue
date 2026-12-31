<script setup lang="ts">
import AppTable from '@/components/common/AppTable.vue'
import type { TableColumn } from '@/types/table.ts'
import { ref, onMounted, reactive, computed } from 'vue'
import AppModal from '@/components/common/AppModal.vue'
import { ElMessage } from 'element-plus'
import {
	Files,
	Delete,
	Edit,
	MoreFilled,
	Filter,
	List,
	Message,
	Phone,
	Plus,
	Refresh,
	Search,
	Shop,
	UserFilled,
	View,
} from '@element-plus/icons-vue'
import type { Supplier, SupplierFormState   } from '@/types/supplier.ts'
import {
	getSuppliersList,
	showSupplierApi,
	createSupplierApi,
	deleteSupplierApi,
	updateSupplierApi,
} from '@/api/supplier.api.ts'
import type { Pagination } from '@/types/pagination.ts'
import { runConfirmedAction } from '@/utils/actions.ts'
import { getApiErrorMessage } from '@/utils/notify.ts'
//table
const columns: TableColumn[] = [
	{ prop: 'name', label: 'Tên danh mục', minWidth: 190 },
	{ prop: 'contact_name', label: 'Tên người đại diện', minWidth: 150 },
	{ prop: 'phone', label: 'Số điện thoại', minWidth: 150 },
	{ prop: 'email', label: 'Email', minWidth: 180 },
	{ prop: 'address', label: 'Địa chỉ', minWidth: 120 },
	{ prop: 'is_active', label: 'Trạng thái', minWidth: 140, align: 'center' },
	{
		key: 'actions',
		label: 'Thao tác',
		type: 'actions',
		width: 220,
	},
]
//form
const createDefaultForm = (): SupplierFormState => ({
	id: 0,
	business_id: null,
	name: '',
	contact_name: null,
	phone: null,
	email: null,
	address: null,
	note: null,
	description: null,
	is_active: true,
})
const form = reactive<SupplierFormState>(createDefaultForm())

const suppliers = ref<Supplier[]>([])
const loading = ref(false)
const pagination = reactive<Pagination>({
	page: 1,
	pageSize: 10,
	total: 0,
})
const searchForm = reactive({
	name: '',
	contact_name: '',
	phone: '',
	email: '',
	address: '',
	note: '',
	is_active: null,
})
const resetCreateForm = () => {
	Object.assign(form, createDefaultForm())
}
//modal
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
//even
const handlePageChange = (page: number) => {
	pagination.page = page
	fetchSuppliers()
}
const handlePageSizeChange = (pageSize: number) => {
	pagination.page = 1
	pagination.pageSize = pageSize
	fetchSuppliers()
}
const handleAction = async (payload: { key: string; row: Record<string, any> }) => {
	if (payload.key === 'edit') {
		modalMode.value = 'edit'
		await handleViewSupplier(payload.row.id)
	}

	if (payload.key === 'view') {
		modalMode.value = 'view'
		await handleViewSupplier(payload.row.id)
	}

	if (payload.key === 'delete') {
		const id = Number(payload.row.id)
		if (!Number.isInteger(id)) return
		if (
			await runConfirmedAction(
				`Xóa nhà cung cấp "${String(payload.row.name ?? '')}"?`,
				async () => {
					await deleteSupplierApi(id)
				},
				'Xóa nhà cung cấp thành công',
				'Không thể xóa nhà cung cấp.',
			)
		) {
			await fetchSuppliers()
		}
	}
}
const handleReset = () => {
	searchForm.name = ''
	searchForm.contact_name = ''
	searchForm.phone = ''
	searchForm.email = ''
	searchForm.address = ''
	searchForm.note = ''
	searchForm.is_active = null
	pagination.page = 1
	fetchSuppliers()
}
const handleSearch = () => {
	pagination.page = 1
	fetchSuppliers()
}

//function
const fetchSuppliers = async () => {
	try {
		loading.value = true
		const res = await getSuppliersList({
			page: pagination.page,
			per_page: pagination.pageSize,
			name: searchForm.name,
			contact_name: searchForm.contact_name,
			phone: searchForm.phone,
			email: searchForm.email,
			address: searchForm.address,
			note: searchForm.note,
			is_active:
				searchForm.is_active === '' ||
				searchForm.is_active === null ||
				searchForm.is_active === undefined
					? undefined
					: Number(searchForm.is_active),
		})
		const responseData = res.data.data
		suppliers.value = responseData.items.map((item: any) => ({
			...item,
			is_active: item.is_active ? 'hoạt động' : 'Ngừng hoạt động',
		}))
		pagination.page = responseData.current_page ?? 1
		pagination.pageSize = responseData.per_page ?? 10
		pagination.total = responseData.total ?? 0
	} catch (error) {
		console.log(error)
	} finally {
		loading.value = false
	}
}
const handleViewSupplier = async (id: number) => {
	try {
		const res = await showSupplierApi(id)
		const suppllier = res.data.data
		form.id = suppllier.id
		form.name = suppllier.name
		form.contact_name = suppllier.contact_name ?? null
		form.phone = suppllier.phone ?? null
		form.email = suppllier.email ?? null
		form.address = suppllier.address ?? null
		form.note = suppllier.note ?? null
		form.is_active = Boolean(suppllier.is_active)
		showCreateModal.value = true
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải danh sách nhà cung cấp.'))
	}
}
const displayValue = (value: unknown) => {
	if (value === null || value === undefined || String(value).trim() === '') {
		return '-'
	}

	return String(value)
}
const handleSubmit = async () => {
	try {
		loading.value = true
		const payload = {
			name: form.name,
			contact_name: form.contact_name ?? undefined,
			phone: form.phone ?? undefined,
			email: form.email ?? undefined,
			address: form.address ?? undefined,
			note: form.note ?? undefined,
			is_active: form.is_active,
		}
		if (!form.id) {
			//create
			await createSupplierApi(payload)
			ElMessage.success('Tạo nguồn hàng thành công')
		} else {
			//edit
			await updateSupplierApi(form.id, payload)
			ElMessage.success('Cập nhật hàng thành công')
		}
		handleCloseCreateModal()
		await fetchSuppliers()
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải dữ liệu nhà cung cấp.'))
	} finally {
		loading.value = false
	}
}

onMounted(async () => {
	try {
		loading.value = true
		await Promise.all([
			fetchSuppliers()
		])
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể lưu nhà cung cấp.'))
	} finally {
		loading.value = false
	}
})
</script>
<template>
	<div class="unit-list-view">
		<section class="supplier-page-header">
			<div class="supplier-page-header__content">
				<div class="supplier-page-header__icon" aria-hidden="true">
					<el-icon><UserFilled /></el-icon>
				</div>
				<div>
					<h1>Danh mục khách hàng (nhập)</h1>
					<p>Quản lý danh sách khách hàng nhập hàng (nhà cung cấp, đối tác đầu vào).</p>
				</div>
			</div>
			<el-button
				type="primary"
				class="supplier-page-header__create"
				:icon="Plus"
				@click="handleOpenCreateModal"
			>
				Thêm mới
			</el-button>
		</section>

		<div class="supplier-filter-card">
			<div class="supplier-filter-card__header">
				<div class="supplier-filter-card__title">
					<el-icon><Filter /></el-icon>
					<span>Bộ lọc tìm kiếm</span>
				</div>
			</div>

			<el-form
				class="supplier-filter-form"
				label-position="top"
				@submit.prevent="handleSearch"
			>
				<el-form-item class="supplier-filter-form__item">
					<template #label>
						<span class="supplier-filter-form__label"><el-icon><UserFilled /></el-icon>Tên</span>
					</template>
					<el-input v-model="searchForm.name" placeholder="Nhập tên" clearable />
				</el-form-item>
				<el-form-item class="supplier-filter-form__item">
					<template #label>
						<span class="supplier-filter-form__label"><el-icon><UserFilled /></el-icon>Tên người đại diện</span>
					</template>
					<el-input
						v-model="searchForm.contact_name"
						placeholder="Nhập tên người đại diện"
						clearable
					/>
				</el-form-item>
				<el-form-item class="supplier-filter-form__item">
					<template #label>
						<span class="supplier-filter-form__label"><el-icon><Phone /></el-icon>Số điện thoại</span>
					</template>
					<el-input
						v-model="searchForm.phone"
						placeholder="Nhập số điện thoại"
						clearable
					/>
				</el-form-item>
				<el-form-item class="supplier-filter-form__item">
					<template #label>
						<span class="supplier-filter-form__label"><el-icon><Message /></el-icon>Email</span>
					</template>
					<el-input v-model="searchForm.email" placeholder="Nhập email" clearable />
				</el-form-item>
				<el-form-item class="supplier-filter-form__item">
					<template #label>
						<span class="supplier-filter-form__label"><el-icon><Files /></el-icon>Trạng thái</span>
					</template>
					<el-select
						v-model="searchForm.is_active"
						placeholder="Chọn trạng thái"
						clearable
					>
						<el-option label="Hoạt động" :value="true" />
						<el-option label="Ngừng hoạt động" :value="false" />
					</el-select>
				</el-form-item>

				<div class="supplier-filter-form__actions">
					<el-button
						type="primary"
						:icon="Search"
						native-type="submit"
						class="supplier-filter-form__search"
					>
						Tìm kiếm
					</el-button>
					<el-button
						:icon="Refresh"
						class="supplier-filter-form__reset"
						@click="handleReset"
					>
						Đặt lại
					</el-button>
				</div>
			</el-form>
		</div>
		<section class="supplier-table-card">
			<div class="supplier-table-card__header">
				<div class="supplier-table-card__title">
					<el-icon><List /></el-icon>
					<span>Danh sách khách hàng (nhập)</span>
					<span class="supplier-table-card__total">Tổng: {{ pagination.total }}</span>
				</div>
				<div class="supplier-table-card__page-size">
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
				:data="suppliers"
				:columns="columns"
				:loading="loading"
				:pagination="pagination"
				@action="handleAction"
				@page-change="handlePageChange"
			>
				<template #cell-name="{ value }">
					<span class="supplier-table__name">
						<span class="supplier-table__name-icon"><el-icon><Shop /></el-icon></span>
						<span>{{ displayValue(value) }}</span>
					</span>
				</template>
				<template #cell-contact_name="{ value }">{{ displayValue(value) }}</template>
				<template #cell-phone="{ value }">
					<span class="supplier-table__with-icon">
						<el-icon><Phone /></el-icon>{{ displayValue(value) }}
					</span>
				</template>
				<template #cell-email="{ value }">
					<span class="supplier-table__with-icon">
						<el-icon><Message /></el-icon>{{ displayValue(value) }}
					</span>
				</template>
				<template #cell-address="{ value }">{{ displayValue(value) }}</template>
				<template #cell-is_active="{ value }">
					<span
						class="supplier-table__status"
						:class="String(value).toLowerCase() === 'hoạt động' ? 'is-active' : 'is-inactive'"
					>
						<span class="supplier-table__status-dot" />
						{{ String(value).toLowerCase() === 'hoạt động' ? 'Hoạt động' : 'Không hoạt động' }}
					</span>
				</template>
				<template #cell-actions="{ row }">
					<div class="supplier-table__actions">
						<el-button
							link
							type="primary"
							:icon="View"
							@click="handleAction({ key: 'view', row })"
						>
							Xem
						</el-button>
						<el-dropdown trigger="click" @command="(command) => handleAction({ key: command, row })">
							<el-button
								:icon="MoreFilled"
								circle
								plain
								aria-label="Thao tác nhà cung cấp"
							/>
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

			<div class="supplier-table-card__footer">
				<span>
					Hiển thị
					{{ pagination.total ? (pagination.page - 1) * pagination.pageSize + 1 : 0 }}
					-
					{{ Math.min(pagination.page * pagination.pageSize, pagination.total) }}
					trong tổng số {{ pagination.total }} bản ghi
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
			subtitle="Quản lý thông tin nhà cung cấp."
			@close="handleCloseCreateModal"
			@confirm="handleSubmit"
		>
			<template v-if="modalMode === 'view'">
				<el-form label-width="140px" label-position="left">
					<el-form-item label="Tên">
						<span class="unit-text">{{ form?.name }}</span>
					</el-form-item>

					<el-form-item label="Người đại diện">
						<span class="unit-text">{{ form?.contact_name }}</span>
					</el-form-item>
					<el-form-item label="Số điện thoại">
						<span class="unit-text">{{ form?.phone }}</span>
					</el-form-item>
					<el-form-item label="Email">
						<span class="unit-text">{{ form?.email }}</span>
					</el-form-item>
					<el-form-item label="Địa chỉ">
						<span class="unit-text">{{ form?.address }}</span>
					</el-form-item>
					<el-form-item label="Ghi chú">
						<span class="unit-text">{{ form?.note }}</span>
					</el-form-item>
					<el-form-item label="Trạng thái">
						<el-tag :type="form?.is_active == true ? 'success' : 'info'">
							{{ form?.is_active == true ? 'Đang hoạt động' : 'Ngừng hoạt động' }}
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

					<el-form-item label="Người đại diện">
						<el-input v-model="form.contact_name" autocomplete="off" />
					</el-form-item>
					<el-form-item label="Số điện thoại">
						<el-input v-model="form.phone" autocomplete="off" />
					</el-form-item>
					<el-form-item label="Email">
						<el-input v-model="form.email" autocomplete="off" />
					</el-form-item>
					<el-form-item label="Địa chỉ">
						<el-input v-model="form.address" autocomplete="off" />
					</el-form-item>
					<el-form-item label="Ghi chú">
						<el-input v-model="form.note" autocomplete="off" />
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
.supplier-page-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--space-6);
	margin-bottom: var(--space-6);
}

.supplier-page-header__content {
	display: flex;
	align-items: center;
	gap: var(--space-4);
	min-width: 0;
}

.supplier-page-header__icon {
	display: grid;
	width: 94px;
	height: 92px;
	flex: 0 0 94px;
	place-items: center;
	border-radius: 16px;
	background: #dbeafe;
	color: var(--color-primary);
}

.supplier-page-header__icon :deep(.el-icon) {
	font-size: 46px;
}

.supplier-page-header h1 {
	margin: 0;
	color: var(--color-text-primary);
	font-size: var(--font-size-page-title);
	font-weight: var(--font-weight-bold);
	line-height: 1.25;
}

.supplier-page-header p {
	margin: var(--space-2) 0 0;
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
	line-height: 1.5;
}

.supplier-page-header__create {
	min-width: 132px;
	height: 44px;
	border-radius: var(--radius-button);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-semibold);
}

.supplier-filter-card {
	margin-bottom: var(--space-6);
	padding: var(--space-4);
	border: 1px solid var(--color-border);
	border-radius: var(--radius-card);
	background: var(--color-surface);
	box-shadow: var(--shadow-card);
}

.supplier-filter-card__header {
	margin-bottom: var(--space-6);
	padding: var(--space-4);
	min-height: 66px;
	box-sizing: border-box;
	border-radius: var(--radius-input);
	background: #eff6ff;
}

.supplier-filter-card__title {
	display: inline-flex;
	align-items: center;
	gap: var(--space-3);
	color: var(--color-text-primary);
	font-size: 13px;
	font-weight: var(--font-weight-semibold);
}

.supplier-filter-card__title :deep(.el-icon) {
	color: var(--color-primary);
	font-size: 15px;
}

.supplier-filter-form {
	display: grid;
	grid-template-columns:
		repeat(4, minmax(0, 1fr))
		minmax(140px, 0.8fr)
		minmax(132px, 0.62fr)
		minmax(112px, 0.52fr);
	gap: var(--space-3);
	align-items: end;
}

.supplier-filter-form__item {
	min-width: 0;
	margin-bottom: 0;
}

.supplier-filter-form__item :deep(.el-input),
.supplier-filter-form__item :deep(.el-select) {
	width: 100%;
}

.supplier-filter-form__label {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	color: var(--color-text-primary);
	font-size: 14px;
	font-weight: var(--font-weight-semibold);
	line-height: 1.2;
}

.supplier-filter-form__label :deep(.el-icon) {
	color: var(--color-text-primary);
	font-size: 16px;
}

.supplier-filter-form__item :deep(.el-form-item__label) {
	padding-bottom: 8px;
}

.supplier-filter-form__item :deep(.el-input__wrapper),
.supplier-filter-form__item :deep(.el-select__wrapper) {
	height: 40px;
	min-height: 40px;
	border-radius: 5px;
}

.supplier-filter-form__actions {
	display: contents;
}

.supplier-filter-form__actions :deep(.el-button) {
	width: 100%;
	min-width: 96px;
	height: 40px;
	border-radius: 5px;
	font-size: 12px;
}

.supplier-table-card {
	margin-top: var(--space-6);
	padding: var(--space-4);
	border: 1px solid var(--color-border);
	border-radius: var(--radius-card);
	background: var(--color-surface);
	box-shadow: var(--shadow-card);
}

.supplier-table-card__header,
.supplier-table-card__footer {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--space-4);
}

.supplier-table-card__header {
	margin-bottom: var(--space-4);
}

.supplier-table-card__title,
.supplier-table-card__page-size {
	display: inline-flex;
	align-items: center;
	gap: var(--space-3);
}

.supplier-table-card__title {
	color: var(--color-text-primary);
	font-size: var(--font-size-page-title);
	font-weight: var(--font-weight-bold);
}

.supplier-table-card__title > :deep(.el-icon) {
	color: var(--color-primary);
	font-size: 28px;
}

.supplier-table-card__total {
	padding: 8px 16px;
	border-radius: var(--radius-badge);
	background: var(--color-primary-subtle);
	color: var(--color-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-semibold);
}

.supplier-table-card__page-size {
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
}

.supplier-table-card__page-size :deep(.el-select) {
	width: 144px;
}

.supplier-table-card__page-size :deep(.el-select__wrapper) {
	height: 40px;
	min-height: 40px;
	border-radius: var(--radius-input);
}

.supplier-table-card :deep(.app-table__scroll) {
	border: 1px solid var(--color-border);
	border-radius: var(--radius-input);
}

.supplier-table-card :deep(.app-table__pagination) {
	display: none;
}

.supplier-table-card :deep(.app-table__table .el-table__header-wrapper th.el-table__cell) {
	height: 60px;
	padding: 12px 16px;
	background: var(--color-primary-subtle);
	color: var(--color-text-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-bold);
	line-height: 1.25;
}

.supplier-table-card :deep(.app-table__table .el-table__body-wrapper td.el-table__cell) {
	height: 64px;
	padding: 12px 16px;
	font-size: var(--font-size-body);
	white-space: normal;
	overflow-wrap: anywhere;
}

.supplier-table-card :deep(.app-table__table .el-table__body tr:nth-child(even) > td.el-table__cell) {
	background: #f8fafc;
}

.supplier-table-card :deep(.app-table__table .el-table__body tr:hover > td.el-table__cell) {
	background: var(--color-primary-subtle);
}

.supplier-table__name,
.supplier-table__with-icon {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
}

.supplier-table__name {
	align-items: flex-start;
}

.supplier-table__name-icon {
	display: inline-grid;
	width: 40px;
	height: 40px;
	flex: 0 0 40px;
	place-items: center;
	border-radius: var(--radius-input);
	background: var(--color-primary-subtle);
	color: var(--color-primary);
}

.supplier-table__with-icon :deep(.el-icon) {
	flex: 0 0 auto;
	color: var(--color-primary);
	font-size: 20px;
}

.supplier-table__status {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	padding: 8px 14px;
	border-radius: var(--radius-badge);
	font-weight: var(--font-weight-semibold);
	white-space: nowrap;
}

.supplier-table__status.is-active {
	background: #dcfce7;
	color: #15803d;
}

.supplier-table__status.is-inactive {
	background: var(--color-border-subtle);
	color: var(--color-text-secondary);
}

.supplier-table__status-dot {
	width: 10px;
	height: 10px;
	border-radius: 50%;
	background: currentColor;
}

.supplier-table__actions {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	white-space: nowrap;
}

.supplier-table__actions :deep(.el-button) {
	margin-left: 0;
	padding: 4px;
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-semibold);
}

.supplier-table-card__footer {
	margin-top: var(--space-6);
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
}

.supplier-table-card__footer :deep(.el-pagination) {
	gap: var(--space-1);
}

.supplier-table-card__footer :deep(.el-pagination button),
.supplier-table-card__footer :deep(.el-pagination .el-pager li) {
	min-width: 40px;
	height: 40px;
	border: 1px solid var(--color-border);
	border-radius: var(--radius-input);
	background: var(--color-surface);
}

.supplier-table-card__footer :deep(.el-pagination .el-pager li.is-active) {
	border-color: var(--color-primary);
	background: var(--color-primary);
}

@media (max-width: 1199px) {
	.supplier-filter-form {
		grid-template-columns: repeat(3, minmax(0, 1fr));
	}

	.supplier-filter-form__actions {
		display: flex;
		grid-column: 1 / -1;
		gap: var(--space-3);
	}

	.supplier-filter-form__actions :deep(.el-button) {
		flex: 1 1 0;
	}
}

@media (max-width: 768px) {
	.supplier-page-header {
		align-items: stretch;
		flex-direction: column;
		gap: var(--space-4);
	}

	.supplier-page-header__content {
		align-items: flex-start;
	}

	.supplier-page-header p {
		font-size: 14px;
	}

	.supplier-page-header__create {
		width: 100%;
	}

	.supplier-filter-card {
		padding: 14px;
	}

	.supplier-filter-card__header {
		margin-bottom: var(--space-4);
	}

	.supplier-filter-form {
		grid-template-columns: 1fr;
		gap: var(--space-3);
	}

	.supplier-filter-form__actions {
		display: grid;
		grid-column: auto;
		grid-template-columns: repeat(2, minmax(0, 1fr));
		gap: var(--space-2);
		padding-top: var(--space-2);
	}

	.supplier-filter-form__actions :deep(.el-button) {
		min-width: 0;
		margin-left: 0;
	}

	.supplier-table-card {
		padding: var(--space-3);
	}

	.supplier-table-card__header,
	.supplier-table-card__footer {
		align-items: flex-start;
		flex-direction: column;
	}

	.supplier-table-card__page-size,
	.supplier-table-card__page-size :deep(.el-select) {
		width: 100%;
	}

	.supplier-table-card__footer :deep(.el-pagination) {
		align-self: center;
	}
}
</style>
