<script setup lang="ts">
import AppTable from '@/components/common/AppTable.vue'
import type { TableColumn } from '@/types/table.ts'
import { ref, onMounted, reactive, computed } from 'vue'
import AppModal from '@/components/common/AppModal.vue'
import { ElMessage } from 'element-plus'
import {
	Filter,
	Message,
	Phone,
	Plus,
	Refresh,
	Search,
	UserFilled,
} from '@element-plus/icons-vue'
import type { Customer,CustomerFormState } from '@/types/customer.ts'
import {
	getCustomerList,
	showCustomerApi,
	createCustomerApi,
	deleteCustomerApi,
	updateCustomerApi,
} from '@/api/customer.api.ts'
import type { Pagination } from '@/types/pagination.ts'
import { runConfirmedAction } from '@/utils/actions.ts'
import { getApiErrorMessage } from '@/utils/notify.ts'
//table
const columns: TableColumn[] = [
	{ prop: 'name', label: 'Tên khách hàng' },
	{ prop: 'phone', label: 'Số điện thoại' },
	{ prop: 'email', label: 'Email' },
	{ prop: 'address', label: 'Địa chỉ' },
	{ prop: 'note', label: 'Ghi chú' },
	{ prop: 'is_active', label: 'Trạng thái' },
	{ prop: 'created_at', label: 'Ngày tạo' },
	{
		label: 'Thao tác',
		type: 'actions',
		actions: [
			{ key: 'edit', label: 'Sửa', type: 'primary' },
			{ key: 'view', label: 'chi tiết', type: 'warning' },
			{ key: 'delete', label: 'Xóa', type: 'danger' },
		],
	},
]
//form
const customers = ref<Customer[]>([])
const loading = ref(false)
const pagination = reactive<Pagination>({
	page: 1,
	pageSize: 10,
	total: 0,
})
const form = reactive<CustomerFormState>({
	id: 0,
	business_id: null,
	name: '',
	description: null,
	phone: null,
	email: null,
	address: null,
	note: null,
	is_active: true,
})
const searchForm = reactive({
	name: '',
	phone: '',
	email: '',
	is_active: null,
})
const resetCreateForm = () => {
	form.id = 0
	form.business_id = 0
	form.name = ''
	form.phone = ''
	form.email = ''
	form.address = ''
	form.note = ''
	form.is_active = true
}
//even
const handlePageChange = (page: number) => {
	pagination.page = page
	fetchCustomers()
}
const handleAction = async (payload: { key: string; row: Record<string, any> }) => {
	if (payload.key === 'edit') {
		modalMode.value = 'edit'
		await handleViewCustomer(payload.row.id)
	}

	if (payload.key === 'view') {
		modalMode.value = 'view'
		await handleViewCustomer(payload.row.id)
	}

	if (payload.key === 'delete') {
		const id = Number(payload.row.id)
		if (!Number.isInteger(id)) return
		if (
			await runConfirmedAction(
				`Xóa khách hàng "${String(payload.row.name ?? '')}"?`,
				async () => {
					await deleteCustomerApi(id)
				},
				'Xóa khách hàng thành công',
				'Không thể xóa khách hàng.',
			)
		) {
			await fetchCustomers()
		}
	}
}
const handleSearch = () => {
	pagination.page = 1
	fetchCustomers()
}
const handleReset = () => {
	pagination.page = 1
	searchForm.name = ''
	searchForm.email = ''
	searchForm.phone = ''
	searchForm.is_active = null
	fetchCustomers()
}
//modal
const showCreateModal = ref(false)
const modalMode = ref<'create' | 'edit' | 'view'>('create')
const handleOpenCreateModal = () => {
	modalMode.value = 'create'
	resetCreateForm()
	showCreateModal.value = true
}
const handleCloseCreateModal = () => {
	showCreateModal.value = false
	resetCreateForm()
}

//function
const fetchCustomers = async () => {
	try {
		loading.value = true
		const res = await getCustomerList({
			page: pagination.page,
			per_page: pagination.pageSize,
			name: searchForm.name,
			phone: searchForm.phone,
			email: searchForm.email,
			is_active:
				searchForm.is_active === '' ||
				searchForm.is_active === null ||
				searchForm.is_active === undefined
					? undefined
					: Number(searchForm.is_active),
		})
		const responseData = res.data.data
		customers.value = responseData.items.map((item: any) => ({
			...item,
			is_active: item.is_active ? 'hoạt động' : 'Ngừng hoạt động',
		}))
		pagination.page = responseData.current_page ?? 1
		pagination.pageSize = responseData.per_page ?? 10
		pagination.total = responseData.total ?? 0
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải danh sách khách hàng.'))
	} finally {
		loading.value = false
	}
}
const handleViewCustomer = async (id: number) => {
	try {
		const res = await showCustomerApi(id)
		const customer = res.data.data
		form.id = customer.id
		form.name = customer.name
		form.phone = customer.phone ?? null
		form.email = customer.email ?? null
		form.address = customer.address ?? null
		form.note = customer.note ?? null
		form.is_active = Boolean(customer.is_active)
		showCreateModal.value = true
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải dữ liệu khách hàng.'))
	}
}
const handleSubmit = async () => {
	try {
		loading.value = true
		const payload = {
			name: form.name,
			is_active: form.is_active,
			email: form.email ?? undefined,
			phone: form.phone ?? undefined,
			note: form.note ?? undefined,
			address: form.address ?? undefined,
		}
		if (!form.id) {
			//create
			await createCustomerApi(payload)
			ElMessage.success('Tạo khách hàng thành công')
		} else {
			//edit
			await updateCustomerApi(form.id, payload)
			ElMessage.success('Cập khách hàng thành công')
		}
		handleCloseCreateModal()
		await fetchCustomers()
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể lưu khách hàng.'))
	} finally {
		loading.value = false
	}
}

onMounted(async () => {
	try {
		loading.value = true
		await Promise.all([fetchCustomers()])
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể lưu khách hàng.'))
	} finally {
		loading.value = false
	}
})
</script>
<template>
	<div class="unit-list-view">
		<section class="customer-page-header">
			<div class="customer-page-header__content">
				<div class="customer-page-header__icon" aria-hidden="true">
					<el-icon><UserFilled /></el-icon>
				</div>
				<div>
					<h1>Danh mục khách hàng (nhập)</h1>
					<p>Quản lý danh sách khách hàng nhập hàng (nhà cung cấp, đối tác đầu vào).</p>
				</div>
			</div>
			<el-button
				type="primary"
				class="customer-page-header__create"
				:icon="Plus"
				@click="handleOpenCreateModal"
			>
				Thêm mới
			</el-button>
		</section>

		<section class="customer-filter-card">
			<div class="customer-filter-card__header">
				<div class="customer-filter-card__title">
					<el-icon><Filter /></el-icon>
					<span>Bộ lọc tìm kiếm</span>
				</div>
			</div>

			<el-form
				class="customer-filter-form"
				label-position="top"
				@submit.prevent="handleSearch"
			>
				<el-form-item class="customer-filter-form__item">
					<template #label>
						<span class="customer-filter-form__label"><el-icon><UserFilled /></el-icon>Tên</span>
					</template>
					<el-input v-model="searchForm.name" placeholder="Nhập tên" clearable />
				</el-form-item>
				<el-form-item class="customer-filter-form__item">
					<template #label>
						<span class="customer-filter-form__label"><el-icon><Phone /></el-icon>Số điện thoại</span>
					</template>
					<el-input
						v-model="searchForm.phone"
						placeholder="Nhập số điện thoại"
						clearable
					/>
				</el-form-item>
				<el-form-item class="customer-filter-form__item">
					<template #label>
						<span class="customer-filter-form__label"><el-icon><Message /></el-icon>Email</span>
					</template>
					<el-input v-model="searchForm.email" placeholder="Nhập email" clearable />
				</el-form-item>
				<el-form-item class="customer-filter-form__item">
					<template #label>
						<span class="customer-filter-form__label"><el-icon><UserFilled /></el-icon>Trạng thái</span>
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

				<div class="customer-filter-form__actions">
					<el-button type="primary" :icon="Search" native-type="submit">Tìm kiếm</el-button>
					<el-button :icon="Refresh" @click="handleReset">Đặt lại</el-button>
				</div>
			</el-form>
		</section>
		<AppTable
			:data="customers"
			:columns="columns"
			:loading="loading"
			:pagination="pagination"
			@action="handleAction"
			@page-change="handlePageChange"
		/>
		<AppModal
			v-model="showCreateModal"
			:title="
				modalMode === 'create'
					? 'Tạo mới khách hàng'
					: modalMode === 'edit'
						? 'Cập nhật khách hàng'
						: 'Chi tiết khách hàng'
			"
			@close="handleCloseCreateModal"
			@confirm="handleSubmit"
		>
			<template v-if="modalMode === 'view'">
				<el-form label-width="140px" label-position="left">
					<el-form-item label="Tên">
						<span class="unit-text">{{ form?.name }}</span>
					</el-form-item>

					<el-form-item label="Mô tả">
						<span class="unit-text">{{ form?.phone }}</span>
					</el-form-item>
					<el-form-item label="Mô tả">
						<span class="unit-text">{{ form?.email }}</span>
					</el-form-item>
					<el-form-item label="Mô tả">
						<span class="unit-text">{{ form?.address }}</span>
					</el-form-item>
					<el-form-item label="Mô tả">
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
.customer-page-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--space-6);
	margin-bottom: var(--space-6);
}

.customer-page-header__content {
	display: flex;
	align-items: center;
	gap: var(--space-4);
	min-width: 0;
}

.customer-page-header__icon {
	display: grid;
	width: 94px;
	height: 92px;
	flex: 0 0 94px;
	place-items: center;
	border-radius: 16px;
	background: #dbeafe;
	color: var(--color-primary);
}

.customer-page-header__icon :deep(.el-icon) {
	font-size: 46px;
}

.customer-page-header h1 {
	margin: 0;
	color: var(--color-text-primary);
	font-size: clamp(28px, 2vw, 36px);
	font-weight: var(--font-weight-bold);
	line-height: 1.2;
}

.customer-page-header p {
	margin: var(--space-2) 0 0;
	color: var(--color-text-secondary);
	font-size: 22px;
	line-height: 1.5;
}

.customer-page-header__create {
	min-width: 132px;
	height: 44px;
	border-radius: var(--radius-button);
	font-size: 15px;
	font-weight: var(--font-weight-semibold);
}

.customer-filter-card {
	margin-bottom: var(--space-6);
	padding: var(--space-4);
	border: 1px solid var(--color-border);
	border-radius: var(--radius-card);
	background: var(--color-surface);
	box-shadow: var(--shadow-card);
}

.customer-filter-card__header {
	margin-bottom: var(--space-6);
	padding: var(--space-4);
	min-height: 66px;
	box-sizing: border-box;
	border-radius: var(--radius-input);
	background: #eff6ff;
}

.customer-filter-card__title {
	display: inline-flex;
	align-items: center;
	gap: var(--space-3);
	color: var(--color-text-primary);
	font-size: 24px;
	font-weight: var(--font-weight-bold);
}

.customer-filter-card__title :deep(.el-icon) {
	color: var(--color-primary);
	font-size: 28px;
}

.customer-filter-form {
	display: grid;
	grid-template-columns:
		repeat(4, minmax(0, 1fr))
		minmax(140px, 0.8fr)
		minmax(132px, 0.62fr)
		minmax(112px, 0.52fr);
	gap: var(--space-3);
	align-items: end;
}

.customer-filter-form__item {
	min-width: 0;
	margin-bottom: 0;
}

.customer-filter-form__item :deep(.el-input),
.customer-filter-form__item :deep(.el-select) {
	width: 100%;
}

.customer-filter-form__label {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	color: var(--color-text-primary);
	font-size: 14px;
	font-weight: var(--font-weight-semibold);
	line-height: 1.2;
}

.customer-filter-form__label :deep(.el-icon) {
	color: var(--color-text-primary);
	font-size: 20px;
}

.customer-filter-form__item :deep(.el-form-item__label) {
	padding-bottom: 8px;
}

.customer-filter-form__item :deep(.el-input__wrapper),
.customer-filter-form__item :deep(.el-select__wrapper) {
	min-height: 42px;
	border-radius: var(--radius-input);
}

.customer-filter-form__actions {
	display: contents;
}

.customer-filter-form__actions :deep(.el-button) {
	width: 100%;
	min-width: 0;
	height: 42px;
	border-radius: var(--radius-button);
	font-size: 14px;
	font-weight: var(--font-weight-semibold);
}

@media (max-width: 1199px) {
	.customer-filter-form {
		grid-template-columns: repeat(3, minmax(0, 1fr));
	}

	.customer-filter-form__actions {
		display: flex;
		grid-column: 1 / -1;
		gap: var(--space-3);
	}

	.customer-filter-form__actions :deep(.el-button) {
		flex: 1 1 0;
	}
}

@media (max-width: 768px) {
	.customer-page-header {
		align-items: stretch;
		flex-direction: column;
		gap: var(--space-4);
	}

	.customer-page-header__content {
		align-items: flex-start;
	}

	.customer-page-header p {
		font-size: 14px;
	}

	.customer-page-header__create {
		width: 100%;
	}

	.customer-filter-card {
		padding: var(--space-3);
	}

	.customer-filter-card__header {
		margin-bottom: var(--space-4);
	}

	.customer-filter-form {
		grid-template-columns: 1fr;
		gap: var(--space-3);
	}

	.customer-filter-form__actions {
		display: grid;
		grid-column: auto;
		grid-template-columns: repeat(2, minmax(0, 1fr));
		gap: var(--space-2);
	}
}
</style>
