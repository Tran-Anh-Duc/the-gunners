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
	List,
	MoreFilled,
	Plus,
	Refresh,
	Search,
	View,
} from '@element-plus/icons-vue'
import type { Category, CategoryFormRequest, CategoryFormState } from '@/types/category.ts'
import {
	getCategoryList,
	showCategoryApi,
	createCategoryApi,
	deleteCategoryApi,
	updateCategoryApi,
} from '@/api/category.api.ts'
import type { Pagination } from '@/types/pagination.ts'
import { runConfirmedAction } from '@/utils/actions.ts'
import { getApiErrorMessage } from '@/utils/notify.ts'
//table
const columns: TableColumn[] = [
	{ prop: 'name', label: 'Tên loại sản phẩm', minWidth: 220 },
	{ prop: 'description', label: 'Mô tả', minWidth: 260 },
	{ prop: 'is_active', label: 'Trạng thái', minWidth: 180, align: 'center' },
	{ prop: 'created_at', label: 'Ngày tạo', minWidth: 130 },
	{ key: 'actions', label: 'Thao tác', type: 'actions', width: 220 },
]
//form
const form = reactive<CategoryFormState>({
	id: 0,
	business_id: null,
	name: '',
	description: null,
	is_active: true,
})
const categories = ref<Category[]>([])
const loading = ref(false)
const pagination = reactive<Pagination>({
	page: 1,
	pageSize: 10,
	total: 0,
})
const searchForm = reactive({
	name: '',
	is_active: null,
})
let categorySearchTimer: ReturnType<typeof setTimeout> | undefined
const categorySearchDebounceMs = 300
const resetCreateForm = () => {
	form.id = 0
	form.business_id = 0
	form.name = ''
	form.description = ''
	form.is_active = true
}
//even
const handlePageChange = (page: number) => {
	pagination.page = page
	fetchCategories()
}
const handlePageSizeChange = (pageSize: number) => {
	pagination.page = 1
	pagination.pageSize = pageSize
	fetchCategories()
}
const handleAction = async (payload: { key: string; row: Record<string, any> }) => {
	if (payload.key === 'edit') {
		modalMode.value = 'edit'
		await handleViewCategory(payload.row.id)
	}

	if (payload.key === 'view') {
		modalMode.value = 'view'
		await handleViewCategory(payload.row.id)
	}

	if (payload.key === 'delete') {
		const id = Number(payload.row.id)
		if (!Number.isInteger(id)) return
		if (
			await runConfirmedAction(
				`Xóa danh mục "${String(payload.row.name ?? '')}"?`,
				async () => {
					await deleteCategoryApi(id)
				},
				'Xóa danh mục thành công',
				'Không thể xóa danh mục.',
			)
		) {
			await fetchCategories()
		}
	}
}
const handleReset = () => {
	clearCategorySearchTimer()
	searchForm.name = ''
	searchForm.is_active = null
	pagination.page = 1
	fetchCategories()
}
const handleSearch = () => {
	clearCategorySearchTimer()
	pagination.page = 1
	fetchCategories()
}
const clearCategorySearchTimer = () => {
	if (categorySearchTimer) {
		clearTimeout(categorySearchTimer)
		categorySearchTimer = undefined
	}
}
const scheduleCategorySearch = () => {
	clearCategorySearchTimer()
	categorySearchTimer = setTimeout(() => {
		pagination.page = 1
		fetchCategories()
		categorySearchTimer = undefined
	}, categorySearchDebounceMs)
}
const handleCategoryFilterClear = () => {
	clearCategorySearchTimer()
	pagination.page = 1
	fetchCategories()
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

//function
const fetchCategories = async () => {
	try {
		loading.value = true
		const res = await getCategoryList({
			page: pagination.page,
			per_page: pagination.pageSize,
			name: searchForm.name,
			is_active:
				searchForm.is_active === null || searchForm.is_active === '' || searchForm.is_active === undefined
					? undefined
					: Number(searchForm.is_active),
		})
		const responseData = res.data.data
		categories.value = responseData.items.map((item: any) => ({
			...item,
			is_active: item.is_active ? 'hoạt động' : 'Ngừng hoạt động',
		}))
		pagination.page = responseData.current_page ?? 1
		pagination.pageSize = responseData.per_page ?? 10
		pagination.total = responseData.total ?? 0
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải danh sách danh mục.'))
	} finally {
		loading.value = false
	}
}

const handleViewCategory = async (id: number) => {
	try {
		const res = await showCategoryApi(id)
		const category = res.data.data
		form.id = category.id
		form.name = category.name
		form.description = category.description
		form.is_active = Boolean(category.is_active)
		showCreateModal.value = true
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải dữ liệu danh mục.'))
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
		const payload: CategoryFormRequest = {
			name: form.name,
			description: form.description ?? undefined,
			is_active: form.is_active,
		}
		if (!form.id) {
			//create
			await createCategoryApi(payload)
			ElMessage.success('Tạo danh mục thành công')
		} else {
			//edit
			await updateCategoryApi(form.id, payload)
			ElMessage.success('Cập nhật danh mục thành công')
		}
		handleCloseCreateModal()
		await fetchCategories()
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể lưu danh mục.'))
	}
}

onMounted(() => {
	fetchCategories()
})

onUnmounted(clearCategorySearchTimer)
</script>
<template>
	<div class="unit-list-view">
		<section class="category-page-header">
			<div class="category-page-header__content">
				<div class="category-page-header__icon" aria-hidden="true">
					<el-icon><List /></el-icon>
				</div>
				<div>
					<h1>Danh mục loại sản phẩm</h1>
					<p>Quản lý các nhóm sản phẩm trong kho hàng.</p>
				</div>
			</div>
			<el-button
				type="primary"
				class="category-page-header__create"
				:icon="Plus"
				@click="handleOpenCreateModal"
			>
				Thêm mới
			</el-button>
		</section>

		<section class="category-filter-card">
			<div class="category-filter-card__header">
				<div class="category-filter-card__title">
					<el-icon><Filter /></el-icon>
					<span>Bộ lọc tìm kiếm</span>
				</div>
			</div>
			<el-form
				class="category-filter-form"
				label-position="top"
				@submit.prevent="handleSearch"
			>
				<el-form-item class="category-filter-form__item">
					<template #label>
						<span class="category-filter-form__label"><el-icon><List /></el-icon>Tên</span>
					</template>
					<el-input
						v-model="searchForm.name"
						placeholder="Nhập tên"
						clearable
						@input="scheduleCategorySearch"
						@clear="handleCategoryFilterClear"
					/>
				</el-form-item>
				<el-form-item class="category-filter-form__item">
					<template #label>
						<span class="category-filter-form__label"><el-icon><Files /></el-icon>Trạng thái</span>
					</template>
					<el-select
						v-model="searchForm.is_active"
						placeholder="Chọn trạng thái"
						clearable
						@change="scheduleCategorySearch"
						@clear="handleCategoryFilterClear"
					>
						<el-option label="Hoạt động" :value="true" />
						<el-option label="Ngừng hoạt động" :value="false" />
					</el-select>
				</el-form-item>
				<div class="category-filter-form__actions">
					<el-button type="primary" :icon="Search" native-type="submit">Tìm kiếm</el-button>
					<el-button :icon="Refresh" @click="handleReset">Đặt lại</el-button>
				</div>
			</el-form>
		</section>

		<section class="category-table-card">
			<div class="category-table-card__header">
				<div class="category-table-card__title">
					<el-icon><List /></el-icon>
					<span>Danh sách loại sản phẩm</span>
					<span class="category-table-card__total">Tổng: {{ pagination.total }} loại</span>
				</div>
				<div class="category-table-card__page-size">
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
				:data="categories"
				:columns="columns"
				:loading="loading"
				:pagination="pagination"
				@action="handleAction"
				@page-change="handlePageChange"
			>
				<template #cell-name="{ value }">
					<span class="category-table__name">
						<span class="category-table__name-icon"><el-icon><List /></el-icon></span>
						<span>{{ displayValue(value) }}</span>
					</span>
				</template>
				<template #cell-description="{ value }">{{ displayValue(value) }}</template>
				<template #cell-is_active="{ value }">
					<span
						class="category-table__status"
						:class="String(value).toLowerCase() === 'hoạt động' ? 'is-active' : 'is-inactive'"
					>
						<span class="category-table__status-dot" />
						{{ String(value).toLowerCase() === 'hoạt động' ? 'Hoạt động' : 'Không hoạt động' }}
					</span>
				</template>
				<template #cell-created_at="{ value }">
					<span class="category-table__date">
						<el-icon><Calendar /></el-icon>{{ formatCreatedDate(value) }}
					</span>
				</template>
				<template #cell-actions="{ row }">
					<div class="category-table__actions">
						<el-button link type="primary" :icon="View" @click="handleAction({ key: 'view', row })">
							Xem
						</el-button>
						<el-dropdown trigger="click" @command="(command) => handleAction({ key: command, row })">
							<el-button :icon="MoreFilled" circle plain aria-label="Thao tác loại sản phẩm" />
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
			<div class="category-table-card__footer">
				<span>
					Hiển thị
					{{ pagination.total ? (pagination.page - 1) * pagination.pageSize + 1 : 0 }}
					-
					{{ Math.min(pagination.page * pagination.pageSize, pagination.total) }}
					trong tổng số {{ pagination.total }} loại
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
					? 'Tạo mới loại sản phẩm'
					: modalMode === 'edit'
						? 'Cập nhật loại sản phẩm'
						: 'Chi tiết loại sản phẩm'
			"
			variant="metadata"
			subtitle="Quản lý loại sản phẩm trong danh mục."
			@close="handleCloseCreateModal"
			@confirm="handleSubmit"
		>
			<template v-if="modalMode === 'view'">
				<el-form label-width="140px" label-position="left">
					<el-form-item label="Tên">
						<span class="unit-text">{{ form?.name }}</span>
					</el-form-item>

					<el-form-item label="Mô tả">
						<span class="unit-text">{{ form?.description }}</span>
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

					<el-form-item label="Mô tả">
						<el-input v-model="form.description" autocomplete="off" />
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
	width: 220px;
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

.category-page-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--space-6);
	margin-bottom: var(--space-6);
}

.category-page-header__content {
	display: flex;
	align-items: center;
	gap: var(--space-4);
	min-width: 0;
}

.category-page-header__icon {
	display: grid;
	width: 64px;
	height: 64px;
	flex: 0 0 64px;
	place-items: center;
	border-radius: 16px;
	background: #dbeafe;
	color: var(--color-primary);
}

.category-page-header__icon :deep(.el-icon) {
	font-size: 34px;
}

.category-page-header h1 {
	margin: 0;
	color: var(--color-text-primary);
	font-size: var(--font-size-page-title);
	font-weight: var(--font-weight-bold);
	line-height: 1.25;
}

.category-page-header p {
	margin: var(--space-2) 0 0;
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
	line-height: 1.5;
}

.category-page-header__create {
	min-width: 132px;
	height: 44px;
	border-radius: var(--radius-button);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-semibold);
}

.category-filter-card,
.category-table-card {
	padding: var(--space-4);
	border: 1px solid var(--color-border);
	border-radius: var(--radius-card);
	background: var(--color-surface);
	box-shadow: var(--shadow-card);
}

.category-filter-card {
	margin-bottom: var(--space-6);
}

.category-filter-card__header {
	margin-bottom: var(--space-4);
	padding: var(--space-3) var(--space-4);
	min-height: 48px;
	box-sizing: border-box;
	border-radius: var(--radius-input);
	background: #eff6ff;
}

.category-filter-card__title {
	display: inline-flex;
	align-items: center;
	gap: var(--space-3);
	color: var(--color-text-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-bold);
}

.category-filter-card__title :deep(.el-icon) {
	color: var(--color-primary);
	font-size: 20px;
}

.category-filter-form {
	display: grid;
	grid-template-columns: minmax(280px, 1fr) minmax(260px, 0.8fr) minmax(240px, 0.78fr);
	gap: var(--space-4);
	align-items: end;
}

.category-filter-form__item {
	min-width: 0;
	margin-bottom: 0;
}

.category-filter-form__item :deep(.el-input),
.category-filter-form__item :deep(.el-select) {
	width: 100%;
}

.category-filter-form__label {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	color: var(--color-text-primary);
	font-size: 14px;
	font-weight: var(--font-weight-semibold);
}

.category-filter-form__label :deep(.el-icon) {
	color: var(--color-text-primary);
	font-size: 16px;
}

.category-filter-form__item :deep(.el-form-item__label) {
	padding-bottom: 8px;
}

.category-filter-form__item :deep(.el-input__wrapper),
.category-filter-form__item :deep(.el-select__wrapper) {
	height: 40px;
	min-height: 40px;
	border-radius: 5px;
}

.category-filter-form__actions {
	display: flex;
	justify-content: flex-end;
	gap: var(--space-3);
}

.category-filter-form__actions :deep(.el-button) {
	min-width: 96px;
	height: 40px;
	border-radius: 5px;
	font-size: 12px;
}

.category-table-card {
	margin-top: var(--space-6);
}

.category-table-card__header,
.category-table-card__footer {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--space-4);
}

.category-table-card__header {
	margin-bottom: var(--space-4);
}

.category-table-card__title,
.category-table-card__page-size {
	display: inline-flex;
	align-items: center;
	gap: var(--space-3);
}

.category-table-card__title {
	color: var(--color-text-primary);
	font-size: var(--font-size-page-title);
	font-weight: var(--font-weight-bold);
}

.category-table-card__title > :deep(.el-icon) {
	color: var(--color-primary);
	font-size: 28px;
}

.category-table-card__total {
	padding: 8px 16px;
	border-radius: var(--radius-badge);
	background: var(--color-primary-subtle);
	color: var(--color-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-semibold);
}

.category-table-card__page-size {
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
}

.category-table-card__page-size :deep(.el-select) {
	width: 144px;
}

.category-table-card__page-size :deep(.el-select__wrapper) {
	height: 40px;
	min-height: 40px;
	border-radius: var(--radius-input);
}

.category-table-card :deep(.app-table__scroll) {
	border: 1px solid var(--color-border);
	border-radius: var(--radius-input);
}

.category-table-card :deep(.app-table__pagination) {
	display: none;
}

.category-table-card :deep(.app-table__table) {
	min-width: 0;
}

.category-table-card :deep(.app-table__table .el-table__header-wrapper th.el-table__cell) {
	height: 48px;
	padding: 12px 14px;
	background: var(--color-primary-subtle);
	color: var(--color-text-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-bold);
}

.category-table-card :deep(.app-table__table .el-table__body-wrapper td.el-table__cell) {
	height: 64px;
	padding: 12px 14px;
	font-size: var(--font-size-body);
	white-space: normal;
	overflow-wrap: anywhere;
}

.category-table-card :deep(.app-table__table .el-table__body tr:nth-child(even) > td.el-table__cell) {
	background: #f8fafc;
}

.category-table-card :deep(.app-table__table .el-table__body tr:hover > td.el-table__cell) {
	background: var(--color-primary-subtle);
}

.category-table__name,
.category-table__date {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
}

.category-table__name-icon {
	display: inline-grid;
	width: 32px;
	height: 32px;
	flex: 0 0 32px;
	place-items: center;
	border-radius: var(--radius-input);
	background: var(--color-primary-subtle);
	color: var(--color-primary);
}

.category-table__status {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	padding: 8px 14px;
	border-radius: var(--radius-badge);
	font-weight: var(--font-weight-semibold);
	white-space: nowrap;
}

.category-table__status.is-active {
	background: #dcfce7;
	color: #15803d;
}

.category-table__status.is-inactive {
	background: var(--color-border-subtle);
	color: var(--color-text-secondary);
}

.category-table__status-dot {
	width: 10px;
	height: 10px;
	border-radius: 50%;
	background: currentColor;
}

.category-table__date {
	white-space: nowrap;
}

.category-table__date :deep(.el-icon) {
	color: var(--color-text-primary);
	font-size: 20px;
}

.category-table__actions {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	white-space: nowrap;
}

.category-table__actions :deep(.el-button) {
	margin-left: 0;
	padding: 4px;
	font-size: var(--font-size-caption);
	font-weight: var(--font-weight-semibold);
}

.category-table-card__footer {
	margin-top: var(--space-6);
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
}

.category-table-card__footer :deep(.el-pagination) {
	gap: var(--space-1);
}

.category-table-card__footer :deep(.el-pagination button),
.category-table-card__footer :deep(.el-pagination .el-pager li) {
	min-width: 40px;
	height: 40px;
	border: 1px solid var(--color-border);
	border-radius: var(--radius-input);
	background: var(--color-surface);
}

.category-table-card__footer :deep(.el-pagination .el-pager li.is-active) {
	border-color: var(--color-primary);
	background: var(--color-primary);
}

@media (max-width: 768px) {
	.category-page-header {
		align-items: stretch;
		flex-direction: column;
		gap: var(--space-4);
	}

	.category-page-header__content {
		align-items: flex-start;
	}

	.category-page-header__create {
		width: 100%;
	}

	.category-filter-card,
	.category-table-card {
		padding: var(--space-3);
	}

	.category-filter-form {
		grid-template-columns: 1fr;
		gap: var(--space-3);
	}

	.category-filter-form__actions {
		justify-content: stretch;
	}

	.category-filter-form__actions :deep(.el-button) {
		flex: 1 1 0;
		min-width: 0;
	}

	.category-table-card__header,
	.category-table-card__footer {
		align-items: flex-start;
		flex-direction: column;
	}

	.category-table-card__page-size,
	.category-table-card__page-size :deep(.el-select) {
		width: 100%;
	}

	.category-table-card__footer :deep(.el-pagination) {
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
