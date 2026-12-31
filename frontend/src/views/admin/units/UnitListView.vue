<script setup lang="ts">
import AppTable from '@/components/common/AppTable.vue'
import type { TableColumn } from '@/types/table.ts'
import { ref, onMounted, onUnmounted, reactive } from 'vue'
import { ElMessage } from 'element-plus'
import {
	Calendar,
	Check,
	Close,
	Delete,
	Document,
	Edit,
	Files,
	Filter,
	List,
	MoreFilled,
	Plus,
	Refresh,
	Search,
	View,
} from '@element-plus/icons-vue'
import type { Unit, UnitFormRequest, UnitFormState } from '@/types/unit.ts'
import { createUnitApi, deleteUnitApi, getUnitList, showUnitApi, updateUnitApi } from '@/api/unit.api.ts'
import { runConfirmedAction } from '@/utils/actions.ts'
import { getApiErrorMessage } from '@/utils/notify.ts'

const columns: TableColumn[] = [
	{ prop: 'code', label: 'Mã đơn vị', minWidth: 150 },
	{ prop: 'name', label: 'Tên đơn vị', minWidth: 210 },
	{ prop: 'business_name', label: 'Cửa hàng', minWidth: 180 },
	{ prop: 'is_active', label: 'Trạng thái', minWidth: 180, align: 'center' },
	{ prop: 'created_at', label: 'Ngày tạo', minWidth: 130 },
	{ key: 'actions', label: 'Thao tác', type: 'actions', width: 220 },
]
const createDefaultForm = (): UnitFormState => ({
	id: 0,
	business_id: null,
	name: '',
	description: null,
	is_active: true,
	code: ''
})
const form = reactive<UnitFormState>(createDefaultForm())

const units = ref<Unit[]>([])
const loading = ref(false)
const pagination = reactive({
	page: 1,
	pageSize: 10,
	total: 50,
})
const searchForm = reactive({
	name: '',
	code: '',
	is_active: null,
})
let unitSearchTimer: ReturnType<typeof setTimeout> | undefined
const unitSearchDebounceMs = 300
const handlePageChange = (page: number) => {
	pagination.page = page
	fetchUnits()
}
const handlePageSizeChange = (pageSize: number) => {
	pagination.page = 1
	pagination.pageSize = pageSize
	fetchUnits()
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
				`Xóa đơn vị "${String(payload.row.name ?? '')}"?`,
				async () => {
					await deleteUnitApi(id)
				},
				'Xóa đơn vị thành công',
				'Không thể xóa đơn vị.',
			)
		) {
			await fetchUnits()
		}
	}
}

const handleSearch = () => {
	clearUnitSearchTimer()
	pagination.page = 1
	fetchUnits()
}

const handleReset = () => {
	clearUnitSearchTimer()
	searchForm.name = ''
	searchForm.code = ''
	searchForm.is_active = null
	pagination.page = 1
	fetchUnits()
}
const clearUnitSearchTimer = () => {
	if (unitSearchTimer) {
		clearTimeout(unitSearchTimer)
		unitSearchTimer = undefined
	}
}
const scheduleUnitSearch = () => {
	clearUnitSearchTimer()
	unitSearchTimer = setTimeout(() => {
		pagination.page = 1
		fetchUnits()
		unitSearchTimer = undefined
	}, unitSearchDebounceMs)
}
const handleUnitFilterClear = () => {
	clearUnitSearchTimer()
	pagination.page = 1
	fetchUnits()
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
const resetCreateForm = () => {
	Object.assign(form, createDefaultForm())
}

//lấy thông tin user đang đăng nhập


const fetchUnits = async () => {
	try {
		loading.value = true
		const res = await getUnitList({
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
		units.value = responseData.items.map((item: any) => ({
			...item,
			is_active: item.is_active ? 'hoạt động' : 'Ngừng hoạt động',
		}))
		pagination.page = responseData.current_page ?? 1
		pagination.pageSize = responseData.per_page ?? 10
		pagination.total = responseData.total ?? 0
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải danh sách đơn vị.'))
	} finally {
		loading.value = false
	}
}

const handleSubmit = async () => {
	try {
		loading.value = true
		const payload: UnitFormRequest = {
			name: form.name,
			description: form.description,
			is_active: form.is_active,
		}
		if (!form.id) {
			await createUnitApi(payload)
			ElMessage.success('Tạo đơn vị tính thành công')
		} else {
			await updateUnitApi(form.id, payload)
			ElMessage.success('Cập nhật đơn vị tính thành công')
		}
		handleCloseCreateModal()
		await fetchUnits()
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải danh sách đơn vị.'))
	}
}

const handleViewUser = async (id: number) => {
	try {
		const res = await showUnitApi(id)
		const unit = res.data.data
		form.id = unit.id || 0
		form.code = unit.code ?? ''
		form.name = unit.name ?? ''
		form.description = unit.description ?? null
		form.is_active = Boolean(unit.is_active)
		form.business_id = unit.business_id
		showCreateModal.value = true
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể lưu đơn vị.'))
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

onMounted(() => {
	fetchUnits()
})

onUnmounted(clearUnitSearchTimer)
</script>
<template>
	<div class="unit-list-view">
		<section class="unit-page-header">
			<div class="unit-page-header__content">
				<div class="unit-page-header__icon" aria-hidden="true">
					<el-icon><List /></el-icon>
				</div>
				<div>
					<h1>Danh mục đơn vị</h1>
					<p>Quản lý các đơn vị tính trong kho hàng.</p>
				</div>
			</div>
			<el-button
				type="primary"
				class="unit-page-header__create"
				:icon="Plus"
				@click="handleOpenCreateModal"
			>
				Thêm mới
			</el-button>
		</section>

		<section class="unit-filter-card">
			<div class="unit-filter-card__header">
				<div class="unit-filter-card__title">
					<el-icon><Filter /></el-icon>
					<span>Bộ lọc tìm kiếm</span>
				</div>
			</div>
			<el-form class="unit-filter-form" label-position="top" @submit.prevent="handleSearch">
				<el-form-item class="unit-filter-form__item">
					<template #label>
						<span class="unit-filter-form__label"><el-icon><List /></el-icon>Tên</span>
					</template>
					<el-input
						v-model="searchForm.name"
						placeholder="Nhập tên"
						clearable
						@input="scheduleUnitSearch"
						@clear="handleUnitFilterClear"
					/>
				</el-form-item>
				<el-form-item class="unit-filter-form__item">
					<template #label>
						<span class="unit-filter-form__label"><el-icon><Files /></el-icon>Mã</span>
					</template>
					<el-input
						v-model="searchForm.code"
						placeholder="Nhập mã"
						clearable
						@input="scheduleUnitSearch"
						@clear="handleUnitFilterClear"
					/>
				</el-form-item>
				<el-form-item class="unit-filter-form__item">
					<template #label>
						<span class="unit-filter-form__label"><el-icon><Files /></el-icon>Trạng thái</span>
					</template>
					<el-select
						v-model="searchForm.is_active"
						placeholder="Chọn trạng thái"
						clearable
						@change="scheduleUnitSearch"
						@clear="handleUnitFilterClear"
					>
						<el-option label="Tất cả" value="" />
						<el-option label="Hoạt động" :value="true" />
						<el-option label="Ngừng hoạt động" :value="false" />
					</el-select>
				</el-form-item>
				<div class="unit-filter-form__actions">
					<el-button type="primary" :icon="Search" native-type="submit">Tìm kiếm</el-button>
					<el-button :icon="Refresh" @click="handleReset">Đặt lại</el-button>
				</div>
			</el-form>
		</section>

		<section class="unit-table-card">
			<div class="unit-table-card__header">
				<div class="unit-table-card__title">
					<el-icon><List /></el-icon>
					<span>Danh sách đơn vị</span>
					<span class="unit-table-card__total">Tổng: {{ pagination.total }} đơn vị</span>
				</div>
				<div class="unit-table-card__page-size">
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
				:data="units"
				:columns="columns"
				:loading="loading"
				:pagination="pagination"
				@action="handleAction"
				@page-change="handlePageChange"
			>
				<template #cell-code="{ value }">{{ displayValue(value) }}</template>
				<template #cell-name="{ value }">
					<span class="unit-table__name">
						<span class="unit-table__name-icon"><el-icon><List /></el-icon></span>
						<span>{{ displayValue(value) }}</span>
					</span>
				</template>
				<template #cell-business_name="{ value }">{{ displayValue(value) }}</template>
				<template #cell-is_active="{ value }">
					<span
						class="unit-table__status"
						:class="String(value).toLowerCase() === 'hoạt động' ? 'is-active' : 'is-inactive'"
					>
						<span class="unit-table__status-dot" />
						{{ String(value).toLowerCase() === 'hoạt động' ? 'Hoạt động' : 'Không hoạt động' }}
					</span>
				</template>
				<template #cell-created_at="{ value }">
					<span class="unit-table__date">
						<el-icon><Calendar /></el-icon>{{ formatCreatedDate(value) }}
					</span>
				</template>
				<template #cell-actions="{ row }">
					<div class="unit-table__actions">
						<el-button link type="primary" :icon="View" @click="handleAction({ key: 'view', row })">
							Xem
						</el-button>
						<el-dropdown trigger="click" @command="(command) => handleAction({ key: command, row })">
							<el-button :icon="MoreFilled" circle plain aria-label="Thao tác đơn vị" />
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
			<div class="unit-table-card__footer">
				<span>
					Hiển thị
					{{ pagination.total ? (pagination.page - 1) * pagination.pageSize + 1 : 0 }}
					-
					{{ Math.min(pagination.page * pagination.pageSize, pagination.total) }}
					trong tổng số {{ pagination.total }} đơn vị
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

		<el-dialog
			v-model="showCreateModal"
			class="unit-create-modal"
			width="850px"
			:show-close="false"
			:close-on-click-modal="false"
			:destroy-on-close="false"
			@close="handleCloseCreateModal"
		>
			<template #header>
				<div class="unit-modal__header">
					<div class="unit-modal__header-icon">
						<el-icon><Document /></el-icon>
					</div>
					<div class="unit-modal__header-copy">
						<h2>
							{{
								modalMode === 'create'
									? 'Thêm mới đơn vị'
									: modalMode === 'edit'
										? 'Cập nhật đơn vị'
										: 'Chi tiết đơn vị'
							}}
						</h2>
						<p>
							{{
								modalMode === 'create'
									? 'Tạo mới đơn vị tính cho sản phẩm.'
									: modalMode === 'edit'
										? 'Cập nhật thông tin đơn vị tính cho sản phẩm.'
										: 'Xem thông tin đơn vị tính.'
							}}
						</p>
					</div>
					<el-button
						class="unit-modal__close"
						link
						:icon="Close"
						aria-label="Đóng"
						@click="handleCloseCreateModal"
					/>
				</div>
			</template>

			<template v-if="modalMode === 'view'">
				<div class="unit-modal__form">
					<div class="unit-modal__field">
						<label>Tên đơn vị</label>
						<div class="unit-modal__value">{{ displayValue(form.name) }}</div>
					</div>
					<div class="unit-modal__field">
						<label>Mã đơn vị</label>
						<div class="unit-modal__value">{{ displayValue(form.code) }}</div>
					</div>
					<div class="unit-modal__field">
						<label>Mô tả</label>
						<div class="unit-modal__value unit-modal__value--multiline">
							{{ displayValue(form.description) }}
						</div>
					</div>
					<div class="unit-modal__field">
						<label>Trạng thái</label>
						<div class="unit-modal__value">
							<el-tag :type="form.is_active ? 'success' : 'info'">
								{{ form.is_active ? 'Hoạt động' : 'Ngừng hoạt động' }}
							</el-tag>
						</div>
					</div>
				</div>
			</template>

			<template v-else>
				<el-form class="unit-modal__form" label-position="top">
					<el-form-item class="unit-modal__field">
						<template #label>
							<span class="unit-modal__label">Tên đơn vị <b>*</b></span>
						</template>
						<el-input v-model="form.name" placeholder="Nhập tên đơn vị" autocomplete="off">
							<template #prefix><el-icon><Document /></el-icon></template>
						</el-input>
					</el-form-item>

					<el-form-item v-if="modalMode === 'edit'" class="unit-modal__field">
						<template #label>
							<span class="unit-modal__label">Mã đơn vị</span>
						</template>
						<el-input
							v-model="form.code"
							placeholder="Mã tự động tạo"
							autocomplete="off"
							disabled
						>
							<template #prefix><el-icon><Document /></el-icon></template>
						</el-input>
					</el-form-item>

					<el-form-item class="unit-modal__field">
						<template #label>
							<span class="unit-modal__label">Mô tả</span>
						</template>
						<el-input
							v-model="form.description"
							class="unit-modal__textarea"
							type="textarea"
							maxlength="300"
							show-word-limit
							placeholder="Nhập mô tả đơn vị"
							autocomplete="off"
						>
							<template #prefix><el-icon><Files /></el-icon></template>
						</el-input>
					</el-form-item>

					<el-form-item class="unit-modal__field">
						<template #label>
							<span class="unit-modal__label">Trạng thái <b>*</b></span>
						</template>
						<el-select v-model="form.is_active" placeholder="Chọn trạng thái">
							<template #prefix><el-icon><Files /></el-icon></template>
							<el-option label="Hoạt động" :value="true" />
							<el-option label="Ngừng hoạt động" :value="false" />
						</el-select>
					</el-form-item>
				</el-form>
			</template>

			<template #footer>
				<div class="unit-modal__footer">
					<el-button @click="handleCloseCreateModal">
						{{ modalMode === 'view' ? 'Đóng' : 'Hủy' }}
					</el-button>
					<el-button
						v-if="modalMode !== 'view'"
						type="primary"
						:loading="loading"
						@click="handleSubmit"
					>
						<el-icon><Check /></el-icon>
						Xác nhận
					</el-button>
				</div>
			</template>
		</el-dialog>
	</div>
</template>

<style scoped>
.unit-list-view {
	display: flex;
	flex-direction: column;
	gap: 16px;
}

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

.search-form__item :deep(.el-input) {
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

.unit-text {
	font-weight: 500;
}

:deep(.unit-create-modal.el-dialog) {
	overflow: hidden;
	border-radius: 14px;
	background: var(--color-surface);
	box-shadow: 0 20px 60px rgb(15 23 42 / 0.24);
}

:deep(.unit-create-modal .el-dialog__header) {
	margin: 0;
	padding: 0;
}

:deep(.unit-create-modal .el-dialog__body) {
	padding: 0;
}

:deep(.unit-create-modal .el-dialog__footer) {
	padding: 0;
	border-top: 0;
}

.unit-modal__header {
	position: relative;
	display: flex;
	align-items: center;
	gap: 18px;
	min-height: 92px;
	padding: 20px 28px;
	background: #eff6ff;
}

.unit-modal__header-icon {
	display: grid;
	width: 64px;
	height: 64px;
	flex: 0 0 64px;
	place-items: center;
	border-radius: 16px;
	background: #dbeafe;
	color: var(--color-primary);
}

.unit-modal__header-icon :deep(.el-icon) {
	font-size: 34px;
}

.unit-modal__header-copy {
	min-width: 0;
}

.unit-modal__header-copy h2 {
	margin: 0;
	color: #172554;
	font-size: 22px;
	font-weight: 700;
	line-height: 1.25;
}

.unit-modal__header-copy p {
	margin: 8px 0 0;
	color: var(--color-text-secondary);
	font-size: 14px;
	line-height: 1.4;
}

.unit-modal__close {
	position: absolute;
	top: 28px;
	right: 24px;
	width: 36px;
	height: 36px;
	padding: 0;
	color: var(--color-primary);
	font-size: 25px;
}

.unit-modal__form {
	padding: 24px 28px 28px;
}

.unit-modal__form:not(.el-form) {
	display: grid;
	gap: 18px;
}

.unit-modal__form.el-form {
	display: grid;
	grid-template-columns: 145px minmax(0, 1fr);
	gap: 18px 24px;
}

.unit-modal__form.el-form :deep(.el-form-item) {
	display: grid;
	grid-template-columns: subgrid;
	grid-column: 1 / -1;
	align-items: center;
	margin: 0;
}

.unit-modal__form.el-form :deep(.el-form-item__label) {
	display: flex;
	align-items: center;
	height: 42px;
	padding: 0;
	color: var(--color-text-primary);
	font-size: 15px;
	font-weight: 700;
	line-height: 1.35;
}

.unit-modal__label b {
	color: #ef4444;
}

.unit-modal__form.el-form :deep(.el-form-item__content) {
	min-width: 0;
	margin-left: 0 !important;
}

.unit-modal__form :deep(.el-input),
.unit-modal__form :deep(.el-select) {
	width: 100%;
}

.unit-modal__form :deep(.el-input__wrapper),
.unit-modal__form :deep(.el-select__wrapper) {
	min-height: 42px;
	border: 1px solid #cbd5e1;
	border-radius: 8px;
	box-shadow: none;
}

.unit-modal__form :deep(.el-input__wrapper.is-focus),
.unit-modal__form :deep(.el-select__wrapper.is-focused) {
	border-color: var(--color-primary);
	box-shadow: 0 0 0 2px rgb(37 99 235 / 0.12);
}

.unit-modal__form :deep(.el-input__prefix),
.unit-modal__form :deep(.el-select__prefix) {
	color: #60a5fa;
}

.unit-modal__form :deep(.el-textarea__inner) {
	min-height: 92px !important;
	padding: 12px 14px 28px 40px;
	border: 1px solid #cbd5e1;
	border-radius: 8px;
	box-shadow: none;
	resize: vertical;
}

.unit-modal__form :deep(.el-textarea .el-input__count) {
	right: 12px;
	bottom: 8px;
	color: var(--color-text-secondary);
}

.unit-modal__value {
	min-height: 42px;
	display: flex;
	align-items: center;
	padding: 0 14px;
	border: 1px solid #e2e8f0;
	border-radius: 8px;
	color: var(--color-text-primary);
	font-weight: 500;
}

.unit-modal__value--multiline {
	align-items: flex-start;
	min-height: 78px;
	padding-top: 12px;
	white-space: pre-wrap;
}

.unit-modal__footer {
	display: flex;
	justify-content: flex-end;
	gap: 12px;
	padding: 20px 28px;
	border-top: 1px solid #e2e8f0;
	background: #f8fafc;
}

.unit-modal__footer :deep(.el-button) {
	min-width: 92px;
	height: 40px;
	border-radius: 8px;
	font-size: 14px;
	font-weight: 600;
}

.unit-page-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--space-6);
	margin-bottom: var(--space-6);
}

.unit-page-header__content {
	display: flex;
	align-items: center;
	gap: var(--space-4);
	min-width: 0;
}

.unit-page-header__icon {
	display: grid;
	width: 64px;
	height: 64px;
	flex: 0 0 64px;
	place-items: center;
	border-radius: 16px;
	background: #dbeafe;
	color: var(--color-primary);
}

.unit-page-header__icon :deep(.el-icon) {
	font-size: 34px;
}

.unit-page-header h1 {
	margin: 0;
	color: var(--color-text-primary);
	font-size: var(--font-size-page-title);
	font-weight: var(--font-weight-bold);
	line-height: 1.25;
}

.unit-page-header p {
	margin: var(--space-2) 0 0;
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
	line-height: 1.5;
}

.unit-page-header__create {
	min-width: 132px;
	height: 44px;
	border-radius: var(--radius-button);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-semibold);
}

.unit-filter-card,
.unit-table-card {
	padding: var(--space-4);
	border: 1px solid var(--color-border);
	border-radius: var(--radius-card);
	background: var(--color-surface);
	box-shadow: var(--shadow-card);
}

.unit-filter-card {
	margin-bottom: var(--space-6);
}

.unit-filter-card__header {
	margin-bottom: var(--space-4);
	padding: var(--space-3) var(--space-4);
	min-height: 48px;
	box-sizing: border-box;
	border-radius: var(--radius-input);
	background: #eff6ff;
}

.unit-filter-card__title {
	display: inline-flex;
	align-items: center;
	gap: var(--space-3);
	color: var(--color-text-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-bold);
}

.unit-filter-card__title :deep(.el-icon) {
	color: var(--color-primary);
	font-size: 20px;
}

.unit-filter-form {
	display: grid;
	grid-template-columns: repeat(3, minmax(0, 1fr)) minmax(240px, 0.78fr);
	gap: var(--space-4);
	align-items: end;
}

.unit-filter-form__item {
	min-width: 0;
	margin-bottom: 0;
}

.unit-filter-form__item :deep(.el-input),
.unit-filter-form__item :deep(.el-select) {
	width: 100%;
}

.unit-filter-form__label {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	color: var(--color-text-primary);
	font-size: 14px;
	font-weight: var(--font-weight-semibold);
}

.unit-filter-form__label :deep(.el-icon) {
	color: var(--color-text-primary);
	font-size: 16px;
}

.unit-filter-form__item :deep(.el-form-item__label) {
	padding-bottom: 8px;
}

.unit-filter-form__item :deep(.el-input__wrapper),
.unit-filter-form__item :deep(.el-select__wrapper) {
	height: 40px;
	min-height: 40px;
	border-radius: 5px;
}

.unit-filter-form__actions {
	display: flex;
	justify-content: flex-end;
	gap: var(--space-3);
}

.unit-filter-form__actions :deep(.el-button) {
	min-width: 96px;
	height: 40px;
	border-radius: 5px;
	font-size: 12px;
}

.unit-table-card {
	margin-top: var(--space-6);
}

.unit-table-card__header,
.unit-table-card__footer {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--space-4);
}

.unit-table-card__header {
	margin-bottom: var(--space-4);
}

.unit-table-card__title,
.unit-table-card__page-size {
	display: inline-flex;
	align-items: center;
	gap: var(--space-3);
}

.unit-table-card__title {
	color: var(--color-text-primary);
	font-size: var(--font-size-page-title);
	font-weight: var(--font-weight-bold);
}

.unit-table-card__title > :deep(.el-icon) {
	color: var(--color-primary);
	font-size: 28px;
}

.unit-table-card__total {
	padding: 8px 16px;
	border-radius: var(--radius-badge);
	background: var(--color-primary-subtle);
	color: var(--color-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-semibold);
}

.unit-table-card__page-size {
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
}

.unit-table-card__page-size :deep(.el-select) {
	width: 144px;
}

.unit-table-card__page-size :deep(.el-select__wrapper) {
	height: 40px;
	min-height: 40px;
	border-radius: var(--radius-input);
}

.unit-table-card :deep(.app-table__scroll) {
	border: 1px solid var(--color-border);
	border-radius: var(--radius-input);
}

.unit-table-card :deep(.app-table__pagination) {
	display: none;
}

.unit-table-card :deep(.app-table__table) {
	min-width: 0;
}

.unit-table-card :deep(.app-table__table .el-table__header-wrapper th.el-table__cell) {
	height: 48px;
	padding: 12px 14px;
	background: var(--color-primary-subtle);
	color: var(--color-text-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-bold);
}

.unit-table-card :deep(.app-table__table .el-table__body-wrapper td.el-table__cell) {
	height: 64px;
	padding: 12px 14px;
	font-size: var(--font-size-body);
	white-space: normal;
	overflow-wrap: anywhere;
}

.unit-table-card :deep(.app-table__table .el-table__body tr:nth-child(even) > td.el-table__cell) {
	background: #f8fafc;
}

.unit-table-card :deep(.app-table__table .el-table__body tr:hover > td.el-table__cell) {
	background: var(--color-primary-subtle);
}

.unit-table__name,
.unit-table__date {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
}

.unit-table__name-icon {
	display: inline-grid;
	width: 32px;
	height: 32px;
	flex: 0 0 32px;
	place-items: center;
	border-radius: var(--radius-input);
	background: var(--color-primary-subtle);
	color: var(--color-primary);
}

.unit-table__status {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	padding: 8px 14px;
	border-radius: var(--radius-badge);
	font-weight: var(--font-weight-semibold);
	white-space: nowrap;
}

.unit-table__status.is-active {
	background: #dcfce7;
	color: #15803d;
}

.unit-table__status.is-inactive {
	background: var(--color-border-subtle);
	color: var(--color-text-secondary);
}

.unit-table__status-dot {
	width: 10px;
	height: 10px;
	border-radius: 50%;
	background: currentColor;
}

.unit-table__date {
	white-space: nowrap;
}

.unit-table__date :deep(.el-icon) {
	color: var(--color-text-primary);
	font-size: 20px;
}

.unit-table__actions {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	white-space: nowrap;
}

.unit-table__actions :deep(.el-button) {
	margin-left: 0;
	padding: 4px;
	font-size: var(--font-size-caption);
	font-weight: var(--font-weight-semibold);
}

.unit-table-card__footer {
	margin-top: var(--space-6);
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
}

.unit-table-card__footer :deep(.el-pagination) {
	gap: var(--space-1);
}

.unit-table-card__footer :deep(.el-pagination button),
.unit-table-card__footer :deep(.el-pagination .el-pager li) {
	min-width: 40px;
	height: 40px;
	border: 1px solid var(--color-border);
	border-radius: var(--radius-input);
	background: var(--color-surface);
}

.unit-table-card__footer :deep(.el-pagination .el-pager li.is-active) {
	border-color: var(--color-primary);
	background: var(--color-primary);
}

@media (max-width: 768px) {
	:deep(.unit-create-modal.el-dialog) {
		width: calc(100vw - 32px) !important;
		max-height: calc(100vh - 32px);
		margin: 16px auto;
	}

	.unit-modal__header {
		min-height: 78px;
		padding: 16px 18px;
	}

	.unit-modal__header-icon {
		width: 48px;
		height: 48px;
		flex-basis: 48px;
		border-radius: 12px;
	}

	.unit-modal__header-icon :deep(.el-icon) {
		font-size: 26px;
	}

	.unit-modal__header-copy h2 {
		font-size: 18px;
	}

	.unit-modal__header-copy p {
		margin-top: 4px;
		font-size: 12px;
	}

	.unit-modal__close {
		top: 20px;
		right: 12px;
	}

	.unit-modal__form.el-form {
		display: block;
		padding: 20px 18px;
		overflow-y: auto;
		max-height: calc(100vh - 230px);
	}

	.unit-modal__form.el-form :deep(.el-form-item) {
		display: block;
		margin-bottom: 16px;
	}

	.unit-modal__form.el-form :deep(.el-form-item__label) {
		height: auto;
		margin-bottom: 6px;
	}

	.unit-modal__form:not(.el-form) {
		padding: 20px 18px;
	}

	.unit-modal__footer {
		padding: 14px 18px;
	}

	.unit-modal__footer :deep(.el-button) {
		flex: 1;
		min-width: 0;
	}

	.unit-page-header {
		align-items: stretch;
		flex-direction: column;
		gap: var(--space-4);
	}

	.unit-page-header__content {
		align-items: flex-start;
	}

	.unit-page-header__create {
		width: 100%;
	}

	.unit-filter-card,
	.unit-table-card {
		padding: var(--space-3);
	}

	.unit-filter-form {
		grid-template-columns: 1fr;
		gap: var(--space-3);
	}

	.unit-filter-form__actions {
		justify-content: stretch;
	}

	.unit-filter-form__actions :deep(.el-button) {
		flex: 1 1 0;
		min-width: 0;
	}

	.unit-table-card__header,
	.unit-table-card__footer {
		align-items: flex-start;
		flex-direction: column;
	}

	.unit-table-card__page-size,
	.unit-table-card__page-size :deep(.el-select) {
		width: 100%;
	}

	.unit-table-card__footer :deep(.el-pagination) {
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

	.search-form__item {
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
