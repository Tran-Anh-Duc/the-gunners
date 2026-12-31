<script setup lang="ts">
import AppTable from '@/components/common/AppTable.vue'
import AppModal from '@/components/common/AppModal.vue'
import type { TableColumn } from '@/types/table.ts'
import type { Pagination } from '@/types/pagination.ts'
import type { UpdateUserPayload, User } from '@/types/user.ts'
import {
	deleteUserApi,
	getUserList,
	createUserApi,
	showUserApi,
	updateUserApi,
} from '@/api/user.api.ts'
import { ref, onMounted, onUnmounted, reactive, computed } from 'vue'
import { ElMessage } from 'element-plus'
import {
	Delete,
	Edit,
	Filter,
	List,
	Message,
	MoreFilled,
	Phone,
	Plus,
	Refresh,
	Search,
	Shop,
	User as UserIcon,
	View,
} from '@element-plus/icons-vue'
import { useAuthStore } from '@/stores/auth.store.ts'
import { runConfirmedAction } from '@/utils/actions.ts'
import { getApiErrorMessage } from '@/utils/notify.ts'

const columns: TableColumn[] = [
	{ prop: 'name', label: 'Tên tài khoản', minWidth: 145 },
	{ prop: 'phone', label: 'SĐT', minWidth: 100 },
	{ prop: 'business_name', label: 'Cửa hàng', minWidth: 120 },
	{ prop: 'role', label: 'Vai trò', minWidth: 80, align: 'center' },
	{ prop: 'business_status', label: 'Trạng thái cửa hàng', minWidth: 140, align: 'center' },
	{ prop: 'is_active', label: 'Trạng thái tài khoản', minWidth: 140, align: 'center' },
	{ key: 'actions', label: 'Thao tác', type: 'actions', width: 128, fixed: 'right' },
]

const loading = ref(false)
const users = ref<User[]>([])
const searchForm = reactive({
	name: '',
	business_name: '',
	business_status: null as string | null,
	phone: '',
})
const pagination = reactive<Pagination>({
	page: 1,
	pageSize: 10,
	total: 0,
})
let userSearchTimer: ReturnType<typeof setTimeout> | undefined
const userSearchDebounceMs = 300

const showCreateModal = ref(false)
const modalMode = ref<'create' | 'edit' | 'view'>('create')
const form = reactive({
	id: 0,
	business_id: null as number | null,
	business_name: '',
	name: '',
	email: '',
	password: '',
	phone: '',
	avatar: '',
	role: 'staff',
	membership_status: null as string | null,
	is_owner: false,
	is_active: true,
})

const authStore = useAuthStore()
const currentUserId = computed(() => authStore.user?.id)
const canEditPassword = computed(() => {
	return modalMode.value === 'create' || form.id === currentUserId.value
})

const resetCreateForm = () => {
	form.id = 0
	form.business_id = null
	form.business_name = ''
	form.business_status = null
	form.name = ''
	form.email = ''
	form.password = ''
	form.phone = ''
	form.avatar = ''
	form.role = 'staff'
	form.membership_status = null
	form.is_owner = false
	form.is_active = true
}

const handleCloseCreateModal = () => {
	showCreateModal.value = false
	resetCreateForm()
}

const handleOpenCreateModal = () => {
	modalMode.value = 'create'
	resetCreateForm()
	showCreateModal.value = true
}

const normalizeStatus = (value: unknown) => {
	if (value === true || value === 1) {
		return 'Hoạt động'
	}

	const normalizedValue = String(value ?? '').trim().toLowerCase()
	if (['1', 'true', 'active', 'enabled', 'hoạt động'].includes(normalizedValue)) {
		return 'Hoạt động'
	}

	return 'Ngừng hoạt động'
}

const isActiveStatus = (value: unknown) => normalizeStatus(value) === 'Hoạt động'

const displayValue = (value: unknown) => {
	if (value === null || value === undefined || String(value).trim() === '') {
		return '-'
	}

	return String(value)
}

const fetchUsers = async () => {
	try {
		loading.value = true
		const res = await getUserList({
			page: pagination.page,
			per_page: pagination.pageSize,
			name: searchForm.name,
			business_name: searchForm.business_name,
			phone: searchForm.phone,
		})
		const responseData = res.data.data
		users.value = (responseData.items ?? []).map((item: User) => ({
			...item,
			membership_status: normalizeStatus(item.membership_status),
			business_status: normalizeStatus(item.business_status),
			is_active: normalizeStatus(item.is_active),
		})) as User[]
		pagination.page = responseData.current_page ?? 1
		pagination.pageSize = responseData.per_page ?? 10
		pagination.total = responseData.total ?? 0
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải danh sách người dùng.'))
	} finally {
		loading.value = false
	}
}

const handleSearch = () => {
	clearUserSearchTimer()
	pagination.page = 1
	fetchUsers()
}

const handleReset = () => {
	clearUserSearchTimer()
	searchForm.name = ''
	searchForm.business_name = ''
	searchForm.phone = ''
	pagination.page = 1
	fetchUsers()
}

const clearUserSearchTimer = () => {
	if (userSearchTimer) {
		clearTimeout(userSearchTimer)
		userSearchTimer = undefined
	}
}

const scheduleUserSearch = () => {
	clearUserSearchTimer()
	userSearchTimer = setTimeout(() => {
		pagination.page = 1
		fetchUsers()
		userSearchTimer = undefined
	}, userSearchDebounceMs)
}

const handleUserFilterClear = () => {
	clearUserSearchTimer()
	pagination.page = 1
	fetchUsers()
}

const handlePageChange = (page: number) => {
	pagination.page = page
	fetchUsers()
}

const handlePageSizeChange = (pageSize: number) => {
	pagination.page = 1
	pagination.pageSize = pageSize
	fetchUsers()
}

const handleAction = async (payload: { key: string; row: Record<string, any> }) => {
	if (payload.key === 'edit') {
		modalMode.value = 'edit'
		await handleViewUser(payload.row.id)
	}

	if (payload.key === 'view') {
		modalMode.value = 'view'
		await handleViewUser(payload.row.id)
	}

	if (payload.key === 'delete') {
		const id = Number(payload.row.id)
		if (!Number.isInteger(id)) return
		if (
			await runConfirmedAction(
				`Xóa người dùng "${String(payload.row.name ?? '')}"?`,
				async () => {
					await deleteUserApi(id)
				},
				'Xóa người dùng thành công',
				'Không thể xóa người dùng.',
			)
		) {
			await fetchUsers()
		}
	}
}

const handleViewUser = async (id: number) => {
	try {
		const res = await showUserApi(id)
		const user = res.data.data
		form.id = user.id || 0
		form.name = user.name || ''
		form.email = user.email || ''
		form.password = ''
		form.phone = user.phone || ''
		form.role = user.role || ''
		form.business_name = user.business_name || ''
		form.business_status = user.business_status || ''
		form.membership_status = user.membership_status || ''
		form.is_active = Boolean(user.is_active)
		form.business_id = user.business_id
		form.avatar = user.avatar ?? ''
		form.is_owner = user.is_owner
		showCreateModal.value = true
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải thông tin người dùng.'))
	}
}

const handleSubmit = async () => {
	try {
		loading.value = true
		if (!form.id) {
			await createUserApi({
				name: form.name,
				email: form.email,
				password: form.password,
				phone: form.phone,
				avatar: form.avatar,
				is_active: form.is_active,
				role: form.role,
			})
			ElMessage.success('Tạo người dùng thành công')
		} else {
			const payload: UpdateUserPayload = {
				name: form.name,
				email: form.email,
				phone: form.phone,
				is_active: form.is_active,
			}
			if (form.avatar) {
				payload.avatar = form.avatar
			}
			if (canEditPassword.value && form.password.trim() !== '') {
				payload.password = form.password
			}
			await updateUserApi(form.id, payload)
			ElMessage.success('Cập nhật người dùng thành công')
		}
		handleCloseCreateModal()
		await fetchUsers()
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, form.id ? 'Cập nhật thất bại' : 'Tạo thất bại'))
	} finally {
		loading.value = false
	}
}

onMounted(fetchUsers)
onUnmounted(clearUserSearchTimer)
</script>

<template>
	<div class="user-list-view">
		<section class="user-page-header">
			<div class="user-page-header__content">
				<div class="user-page-header__icon" aria-hidden="true">
					<el-icon><UserIcon /></el-icon>
				</div>
				<div>
					<h1>Danh mục tài khoản</h1>
					<p>Quản lý danh sách tài khoản trong cửa hàng.</p>
				</div>
			</div>
			<el-button type="primary" class="user-page-header__create" :icon="Plus" @click="handleOpenCreateModal">
				Thêm mới
			</el-button>
		</section>

		<section class="user-filter-card">
			<div class="user-filter-card__header">
				<div class="user-filter-card__title">
					<el-icon><Filter /></el-icon>
					<span>Bộ lọc tìm kiếm</span>
				</div>
			</div>
			<el-form class="user-filter-form" label-position="top" @submit.prevent="handleSearch">
				<el-form-item class="user-filter-form__item">
					<template #label>
						<span class="user-filter-form__label"><el-icon><UserIcon /></el-icon>Tên</span>
					</template>
					<el-input
						v-model="searchForm.name"
						placeholder="Nhập tên"
						clearable
						@input="scheduleUserSearch"
						@clear="handleUserFilterClear"
					/>
				</el-form-item>
				<el-form-item class="user-filter-form__item">
					<template #label>
						<span class="user-filter-form__label"><el-icon><Shop /></el-icon>Cửa hàng</span>
					</template>
					<el-input
						v-model="searchForm.business_name"
						placeholder="Nhập tên cửa hàng"
						clearable
						@input="scheduleUserSearch"
						@clear="handleUserFilterClear"
					/>
				</el-form-item>
				<el-form-item class="user-filter-form__item">
					<template #label>
						<span class="user-filter-form__label"><el-icon><Phone /></el-icon>SĐT</span>
					</template>
					<el-input
						v-model="searchForm.phone"
						placeholder="Nhập số điện thoại"
						clearable
						@input="scheduleUserSearch"
						@clear="handleUserFilterClear"
					/>
				</el-form-item>
				<div class="user-filter-form__actions">
					<el-button type="primary" :icon="Search" native-type="submit">Tìm kiếm</el-button>
					<el-button :icon="Refresh" @click="handleReset">Đặt lại</el-button>
				</div>
			</el-form>
		</section>

		<section class="user-table-card">
			<div class="user-table-card__header">
				<div class="user-table-card__title">
					<el-icon><List /></el-icon>
					<span>Danh sách tài khoản</span>
					<span class="user-table-card__total">Tổng: {{ pagination.total }} tài khoản</span>
				</div>
				<div class="user-table-card__page-size">
					<span>Hiển thị</span>
					<el-select :model-value="pagination.pageSize" @update:model-value="handlePageSizeChange">
						<el-option :value="10" label="10 / trang" />
						<el-option :value="20" label="20 / trang" />
						<el-option :value="50" label="50 / trang" />
					</el-select>
				</div>
			</div>

			<AppTable
				:data="users"
				:columns="columns"
				:loading="loading"
				:pagination="pagination"
				@action="handleAction"
				@page-change="handlePageChange"
			>
				<template #cell-name="{ value }">
					<span class="user-table__name">
						<span class="user-table__name-icon"><el-icon><UserIcon /></el-icon></span>
						<span>{{ displayValue(value) }}</span>
					</span>
				</template>
				<template #cell-phone="{ value }">
					<span class="user-table__value"><el-icon><Phone /></el-icon>{{ displayValue(value) }}</span>
				</template>
				<template #cell-business_name="{ value }">
					<span class="user-table__value"><el-icon><Shop /></el-icon>{{ displayValue(value) }}</span>
				</template>
				<template #cell-business_status="{ value }">
					<span class="user-table__status" :class="isActiveStatus(value) ? 'is-active' : 'is-inactive'">
						<span class="user-table__status-dot" />
						{{ normalizeStatus(value) }}
					</span>
				</template>
				<template #cell-is_active="{ value }">
					<span class="user-table__status" :class="isActiveStatus(value) ? 'is-active' : 'is-inactive'">
						<span class="user-table__status-dot" />
						{{ normalizeStatus(value) }}
					</span>
				</template>
				<template #cell-actions="{ row }">
					<div class="user-table__actions">
						<el-button link type="primary" :icon="View" @click="handleAction({ key: 'view', row })">
							Xem
						</el-button>
						<el-dropdown trigger="click" @command="(command) => handleAction({ key: command, row })">
							<el-button :icon="MoreFilled" circle plain aria-label="Thao tác tài khoản" />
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

			<div class="user-table-card__footer">
				<span>
					Hiển thị
					{{ pagination.total ? (pagination.page - 1) * pagination.pageSize + 1 : 0 }}
					-
					{{ Math.min(pagination.page * pagination.pageSize, pagination.total) }}
					trong tổng số {{ pagination.total }} tài khoản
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
					? 'Tạo mới tài khoản'
					: modalMode === 'edit'
						? 'Cập nhật tài khoản'
						: 'Chi tiết tài khoản'
			"
			variant="metadata"
			subtitle="Quản lý thông tin tài khoản trong cửa hàng."
			@close="handleCloseCreateModal"
			@confirm="handleSubmit"
		>
			<template v-if="modalMode === 'view'">
				<el-form label-width="180px" label-position="left">
					<el-form-item label="Cửa hàng"><span class="form-text">{{ form.business_name }}</span></el-form-item>
					<el-form-item label="Tên"><span class="form-text">{{ form.name }}</span></el-form-item>
					<el-form-item label="Email"><span class="form-text">{{ form.email }}</span></el-form-item>
					<el-form-item label="SĐT"><span class="form-text">{{ form.phone || '-' }}</span></el-form-item>
					<el-form-item label="Vai trò"><span class="form-text">{{ form.role }}</span></el-form-item>
					<el-form-item label="Trạng thái tại cửa hàng">
						<el-tag :type="isActiveStatus(form.membership_status) ? 'success' : 'info'">
							{{ normalizeStatus(form.membership_status) }}
						</el-tag>
					</el-form-item>
					<el-form-item label="Trạng thái tài khoản">
						<el-tag :type="form.is_active ? 'success' : 'info'">
							{{ form.is_active ? 'Hoạt động' : 'Ngừng hoạt động' }}
						</el-tag>
					</el-form-item>
					<el-form-item label="Owner"><span class="form-text">{{ form.is_owner ? 'Có' : 'Không' }}</span></el-form-item>
				</el-form>
			</template>

			<template v-else>
				<el-form label-width="180px" label-position="left">
					<el-form-item label="Tên"><el-input v-model="form.name" autocomplete="off" /></el-form-item>
					<el-form-item label="Email"><el-input v-model="form.email" autocomplete="new-email" /></el-form-item>
					<el-form-item v-if="canEditPassword" label="Mật khẩu">
						<el-input v-model="form.password" type="password" autocomplete="new-password" show-password />
					</el-form-item>
					<el-form-item label="SĐT"><el-input v-model="form.phone" autocomplete="off" /></el-form-item>
					<el-form-item label="Vai trò">
						<el-select v-model="form.role" placeholder="Chọn vai trò" style="width: 100%">
							<el-option label="manager" value="manager" />
							<el-option label="staff" value="staff" />
						</el-select>
					</el-form-item>
					<el-form-item v-if="modalMode !== 'create'" label="Trạng thái tại cửa hàng">
						<el-input v-model="form.membership_status" autocomplete="off" disabled />
					</el-form-item>
					<el-form-item label="Trạng thái tài khoản">
						<el-select v-model="form.is_active" placeholder="Chọn trạng thái" style="width: 100%">
							<el-option label="Hoạt động" :value="true" />
							<el-option label="Ngừng hoạt động" :value="false" />
						</el-select>
					</el-form-item>
					<el-form-item label="Cửa hàng">
						<el-input v-model="form.business_name" autocomplete="off" :disabled="!form.is_owner" />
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
.user-list-view {
	display: flex;
	flex-direction: column;
	gap: var(--space-6);
}

.user-page-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--space-6);
}

.user-page-header__content {
	display: flex;
	align-items: center;
	gap: var(--space-4);
	min-width: 0;
}

.user-page-header__icon {
	display: grid;
	width: 64px;
	height: 64px;
	flex: 0 0 64px;
	place-items: center;
	border-radius: 16px;
	background: #dbeafe;
	color: var(--color-primary);
}

.user-page-header__icon :deep(.el-icon) {
	font-size: 34px;
}

.user-page-header h1 {
	margin: 0;
	color: var(--color-text-primary);
	font-size: var(--font-size-page-title);
	font-weight: var(--font-weight-bold);
	line-height: 1.25;
}

.user-page-header p {
	margin: var(--space-2) 0 0;
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
	line-height: 1.5;
}

.user-page-header__create {
	min-width: 132px;
	height: 44px;
	border-radius: var(--radius-button);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-semibold);
}

.user-filter-card,
.user-table-card {
	padding: var(--space-4);
	border: 1px solid var(--color-border);
	border-radius: var(--radius-card);
	background: var(--color-surface);
	box-shadow: var(--shadow-card);
}

.user-filter-card__header {
	margin-bottom: var(--space-4);
	padding: var(--space-3) var(--space-4);
	min-height: 48px;
	box-sizing: border-box;
	border-radius: var(--radius-input);
	background: #eff6ff;
}

.user-filter-card__title {
	display: inline-flex;
	align-items: center;
	gap: var(--space-3);
	color: var(--color-text-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-bold);
}

.user-filter-card__title :deep(.el-icon) {
	color: var(--color-primary);
	font-size: 20px;
}

.user-filter-form {
	display: grid;
	grid-template-columns: repeat(3, minmax(220px, 1fr)) minmax(240px, 0.8fr);
	gap: var(--space-4);
	align-items: end;
}

.user-filter-form__item {
	min-width: 0;
	margin-bottom: 0;
}

.user-filter-form__item :deep(.el-input) {
	width: 100%;
}

.user-filter-form__label {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	color: var(--color-text-primary);
	font-size: 14px;
	font-weight: var(--font-weight-semibold);
}

.user-filter-form__label :deep(.el-icon) {
	color: var(--color-text-primary);
	font-size: 16px;
}

.user-filter-form__item :deep(.el-form-item__label) {
	padding-bottom: 8px;
}

.user-filter-form__item :deep(.el-input__wrapper) {
	height: 40px;
	min-height: 40px;
	border-radius: 5px;
}

.user-filter-form__actions {
	display: flex;
	justify-content: flex-end;
	gap: var(--space-3);
}

.user-filter-form__actions :deep(.el-button) {
	min-width: 96px;
	height: 40px;
	border-radius: 5px;
	font-size: 12px;
}

.user-table-card__header,
.user-table-card__footer {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--space-4);
}

.user-table-card__header {
	margin-bottom: var(--space-4);
}

.user-table-card__title,
.user-table-card__page-size {
	display: inline-flex;
	align-items: center;
	gap: var(--space-3);
}

.user-table-card__title {
	color: var(--color-text-primary);
	font-size: var(--font-size-page-title);
	font-weight: var(--font-weight-bold);
}

.user-table-card__title > :deep(.el-icon) {
	color: var(--color-primary);
	font-size: 28px;
}

.user-table-card__total {
	padding: 8px 16px;
	border-radius: var(--radius-badge);
	background: var(--color-primary-subtle);
	color: var(--color-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-semibold);
	white-space: nowrap;
}

.user-table-card__page-size {
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
}

.user-table-card__page-size :deep(.el-select) {
	width: 144px;
}

.user-table-card__page-size :deep(.el-select__wrapper) {
	height: 40px;
	min-height: 40px;
	border-radius: var(--radius-input);
}

.user-table-card :deep(.app-table__scroll) {
	border: 1px solid var(--color-border);
	border-radius: var(--radius-input);
	overflow-x: hidden;
}

.user-table-card :deep(.app-table__pagination) {
	display: none;
}

.user-table-card :deep(.app-table__table) {
	min-width: 0;
	width: 100%;
	table-layout: fixed;
}

.user-table-card :deep(.app-table__table .el-table__header-wrapper th.el-table__cell) {
	height: 48px;
	padding: 12px 14px;
	background: var(--color-primary-subtle);
	color: var(--color-text-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-bold);
}

.user-table-card :deep(.app-table__table .el-table__body-wrapper td.el-table__cell) {
	height: 64px;
	padding: 12px 14px;
	font-size: var(--font-size-body);
	white-space: normal;
	overflow-wrap: anywhere;
}

.user-table-card :deep(.app-table__table .el-table__body tr:nth-child(even) > td.el-table__cell) {
	background: #f8fafc;
}

.user-table-card :deep(.app-table__table .el-table__body tr:hover > td.el-table__cell) {
	background: var(--color-primary-subtle);
}

.user-table__name,
.user-table__value {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	max-width: 100%;
}

.user-table__name > span:last-child,
.user-table__value {
	min-width: 0;
	overflow-wrap: anywhere;
}

.user-table__name-icon {
	display: inline-grid;
	width: 32px;
	height: 32px;
	flex: 0 0 32px;
	place-items: center;
	border-radius: var(--radius-input);
	background: var(--color-primary-subtle);
	color: var(--color-primary);
}

.user-table__value {
	color: var(--color-text-primary);
}

.user-table__value :deep(.el-icon) {
	color: var(--color-primary);
	font-size: 17px;
}

.user-table__status {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	padding: 8px 12px;
	border-radius: var(--radius-badge);
	font-weight: var(--font-weight-semibold);
	white-space: nowrap;
}

.user-table__status.is-active {
	background: #dcfce7;
	color: #15803d;
}

.user-table__status.is-inactive {
	background: var(--color-border-subtle);
	color: var(--color-text-secondary);
}

.user-table__status-dot {
	width: 9px;
	height: 9px;
	border-radius: 50%;
	background: currentColor;
}

.user-table__actions {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	gap: 4px;
	max-width: 100%;
	overflow: visible;
	white-space: nowrap;
}

.user-table__actions :deep(.el-button) {
	flex: 0 0 auto;
	margin-left: 0;
	padding: 4px;
	font-size: var(--font-size-caption);
	font-weight: var(--font-weight-semibold);
}

.user-table-card__footer {
	margin-top: var(--space-6);
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
}

.user-table-card__footer :deep(.el-pagination) {
	gap: var(--space-1);
}

.user-table-card__footer :deep(.el-pagination button),
.user-table-card__footer :deep(.el-pagination .el-pager li) {
	min-width: 40px;
	height: 40px;
	border: 1px solid var(--color-border);
	border-radius: var(--radius-input);
	background: var(--color-surface);
}

.user-table-card__footer :deep(.el-pagination .el-pager li.is-active) {
	border-color: var(--color-primary);
	background: var(--color-primary);
}

.form-text {
	font-weight: 500;
}

@media (max-width: 1100px) {
	.user-filter-form {
		grid-template-columns: repeat(2, minmax(220px, 1fr));
	}

	.user-filter-form__actions {
		justify-content: flex-start;
	}

	.user-table-card :deep(.app-table__table col:nth-child(2)),
	.user-table-card :deep(.app-table__table th:nth-child(2)),
	.user-table-card :deep(.app-table__table td:nth-child(2)),
	.user-table-card :deep(.app-table__table col:nth-child(3)),
	.user-table-card :deep(.app-table__table th:nth-child(3)),
	.user-table-card :deep(.app-table__table td:nth-child(3)) {
		display: none;
	}
}

@media (max-width: 768px) {
	.user-page-header {
		align-items: stretch;
		flex-direction: column;
		gap: var(--space-4);
	}

	.user-page-header__content {
		align-items: flex-start;
	}

	.user-page-header__create {
		width: 100%;
	}

	.user-filter-card,
	.user-table-card {
		padding: var(--space-3);
	}

	.user-filter-form {
		grid-template-columns: 1fr;
		gap: var(--space-3);
	}

	.user-filter-form__actions {
		justify-content: stretch;
	}

	.user-filter-form__actions :deep(.el-button) {
		flex: 1 1 0;
		min-width: 0;
	}

	.user-table-card__header,
	.user-table-card__footer {
		align-items: flex-start;
		flex-direction: column;
	}

	.user-table-card__page-size,
	.user-table-card__page-size :deep(.el-select) {
		width: 100%;
	}

	.user-table-card :deep(.app-table__table .el-table__header-wrapper th.el-table__cell),
	.user-table-card :deep(.app-table__table .el-table__body-wrapper td.el-table__cell) {
		padding: 8px 6px;
		font-size: 12px;
	}

	.user-table__name-icon {
		width: 26px;
		height: 26px;
		flex-basis: 26px;
	}

	.user-table__name,
	.user-table__value {
		gap: 4px;
	}

	.user-table__status {
		gap: 4px;
		padding: 5px 6px;
		font-size: 11px;
	}

	.user-table__status-dot {
		width: 6px;
		height: 6px;
	}

	.user-table__actions {
		gap: 0;
	}

	.user-table__actions :deep(.el-button) {
		padding: 3px;
	}
}

@media (max-width: 900px) {
	.user-table-card :deep(.app-table__table col:nth-child(3)),
	.user-table-card :deep(.app-table__table th:nth-child(3)),
	.user-table-card :deep(.app-table__table td:nth-child(3)),
	.user-table-card :deep(.app-table__table col:nth-child(4)),
	.user-table-card :deep(.app-table__table th:nth-child(4)),
	.user-table-card :deep(.app-table__table td:nth-child(4)),
	.user-table-card :deep(.app-table__table col:nth-child(5)),
	.user-table-card :deep(.app-table__table th:nth-child(5)),
	.user-table-card :deep(.app-table__table td:nth-child(5)) {
		display: none;
	}
}

@media (max-width: 600px) {
	.user-table-card :deep(.app-table__table col:nth-child(1)),
	.user-table-card :deep(.app-table__table col:nth-child(6)) {
		width: auto !important;
		min-width: 0 !important;
	}

	.user-table-card :deep(.app-table__table col:nth-child(7)) {
		width: 92px !important;
		min-width: 92px !important;
	}

	.user-table-card :deep(.app-table__table th:nth-child(6)),
	.user-table-card :deep(.app-table__table td:nth-child(6)) {
		width: 112px !important;
		min-width: 0 !important;
	}
}
</style>
