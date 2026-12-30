<script setup lang="ts">
import AppTable from '@/components/common/AppTable.vue'
import type { TableColumn } from '@/types/table.ts'
import { ref, onMounted, onUnmounted, reactive } from 'vue'
import AppModal from '@/components/common/AppModal.vue'
import { ElMessage } from 'element-plus'
import {
	Box,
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
import type { Product, ProductFormRequest, ProductFormState } from '@/types/product.ts'
import {
	createProductApi,
	deleteProductApi,
	getProductList,
	showProductApi,
	updateProductApi,
} from '@/api/product.api.ts'
import type { Pagination } from '@/types/pagination.ts'
import { getCategoryList } from '@/api/category.api.ts'
import { getUnitList } from '@/api/unit.api.ts'
import type { UnitOptionListData } from '@/types/unit'
import type { CategoryOptionListData } from '@/types/category'
import { runConfirmedAction } from '@/utils/actions.ts'
import { getApiErrorMessage } from '@/utils/notify.ts'

//table
const columns: TableColumn[] = [
	{ prop: 'name', label: 'Tên sản phẩm', minWidth: 210 },
	{ prop: 'sku', label: 'Mã sản phẩm', minWidth: 150 },
	{ prop: 'unit_name', label: 'Đơn vị', minWidth: 120 },
	{ prop: 'category_name', label: 'Nhóm sản phẩm', minWidth: 150 },
	{ prop: 'is_active', label: 'Trạng thái', minWidth: 180, align: 'center' },
	{ prop: 'created_at', label: 'Ngày tạo', minWidth: 130 },
	{ key: 'actions', label: 'Thao tác', type: 'actions', width: 250 },
]

//form
const createDefaultForm = (): ProductFormState => ({
	id: 0,
	business_id: null,
	name: null,
	sku: null,
	description: null,
	is_active: true,
	unit_id: null,
	category_id: null,
	unit_name: null,
	category_name: null,
})
const form = reactive<ProductFormState>(createDefaultForm())

const products = ref<Product[]>([])
//lấy option
const unitOptions = ref<UnitOptionListData>([])
const categoryOptions = ref<CategoryOptionListData>([])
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
let productSearchTimer: ReturnType<typeof setTimeout> | undefined
const productSearchDebounceMs = 300
const resetCreateForm = () => {
	form.id = 0
	form.business_id = 0
	form.name = ''
	form.description = ''
	form.is_active = true
	form.unit_id = null
	form.category_id = null
	form.sku = ''
}

//even
const handlePageChange = (page: number) => {
	pagination.page = page
	fetchProducts()
}
const handlePageSizeChange = (pageSize: number) => {
	pagination.page = 1
	pagination.pageSize = pageSize
	fetchProducts()
}
const handleAction = async (payload: { key: string; row: Record<string, any> }) => {
	if (payload.key === 'edit') {
		modalMode.value = 'edit'
		await handleViewProduct(payload.row.id)
	}

	if (payload.key === 'view') {
		modalMode.value = 'view'
		await handleViewProduct(payload.row.id)
	}

	if (payload.key === 'delete') {
		const id = Number(payload.row.id)
		if (!Number.isInteger(id)) return
		if (
			await runConfirmedAction(
				`Xóa sản phẩm "${String(payload.row.name ?? '')}"?`,
				async () => {
					await deleteProductApi(id)
				},
				'Xóa sản phẩm thành công',
				'Không thể xóa sản phẩm.',
			)
		) {
			await fetchProducts()
		}
	}
}
const handleReset = () => {
	if (productSearchTimer) {
		clearTimeout(productSearchTimer)
		productSearchTimer = undefined
	}
	searchForm.name = ''
	searchForm.is_active = null
	pagination.page = 1
	fetchProducts()
}
const handleSearch = () => {
	if (productSearchTimer) {
		clearTimeout(productSearchTimer)
		productSearchTimer = undefined
	}
	pagination.page = 1
	fetchProducts()
}
const scheduleProductSearch = () => {
	if (productSearchTimer) {
		clearTimeout(productSearchTimer)
	}

	productSearchTimer = setTimeout(() => {
		pagination.page = 1
		fetchProducts()
		productSearchTimer = undefined
	}, productSearchDebounceMs)
}
const handleProductSearchClear = () => {
	if (productSearchTimer) {
		clearTimeout(productSearchTimer)
		productSearchTimer = undefined
	}

	pagination.page = 1
	fetchProducts()
}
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
// gọi thêm api
const fetchUnitOptions = async () => {
	try {
		const res = await getUnitList({ is_option: 1 })
		unitOptions.value = (res.data.data as unknown as UnitOptionListData) ?? []
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải dữ liệu sản phẩm.'))
	}
}

const fetchCategoryOptions = async () => {
	try {
		const res = await getCategoryList({ is_option: 1 })
		categoryOptions.value = (res.data.data as unknown as CategoryOptionListData) ?? []
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải danh sách đơn vị.'))
	}
}

const fetchProducts = async () => {
	try {
		loading.value = true
		const res = await getProductList({
			page: pagination.page,
			per_page: pagination.pageSize,
			name: searchForm.name,
			is_active:
				searchForm.is_active === '' ||
				searchForm.is_active === null ||
				searchForm.is_active === undefined
					? undefined
					: Number(searchForm.is_active),
		})
		const responseData = res.data.data
		products.value = (responseData.items ?? []).map((item: any) => ({
			...item,
			is_active: item.is_active ? 'hoạt động' : 'Ngừng hoạt động',
			unit_name: item.unit?.name ?? null,
			category_name: item.category?.name ?? null,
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

const handleViewProduct = async (id: number) => {
	try {
		const res = await showProductApi(id)
		const product = res.data.data
		form.id = product.id
		form.name = product.name
		form.description = product.description ?? null
		form.sku = product.sku ?? null
		form.is_active = Boolean(product.is_active)
		form.unit_id = Number(product.unit_id) ?? undefined
		form.category_id = Number(product.category_id) ?? undefined
		form.category_name = product.category?.name ?? null
		form.unit_name = product.unit?.name ?? null
		showCreateModal.value = true
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải danh sách sản phẩm.'))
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
	if (isoMatch) {
		return `${isoMatch[3]}/${isoMatch[2]}/${isoMatch[1]}`
	}

	const displayMatch = /^(\d{2})\/(\d{2})\/(\d{4})/.exec(text)
	return displayMatch ? text.slice(0, 10) : text
}
const handleSubmit = async () => {
	try {
		loading.value = true
		const payload: ProductFormRequest = {
			name: form.name ?? '',
			description: form.description ?? undefined,
			is_active: form.is_active,
			unit_id: form.unit_id ?? undefined,
			category_id: form.category_id ?? undefined,
		}
		if (modalMode.value === 'create') {
			payload.sku = form.sku ?? undefined
		}
		if (!form.id) {
			//create
			await createProductApi(payload)
			ElMessage.success('Tạo sản phẩm thành công')
		} else {
			//update
			await updateProductApi(form.id, payload)
			ElMessage.success('Cập nhật sản phẩm thành công')
		}
		handleCloseCreateModal()
		await fetchProducts()
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải dữ liệu sản phẩm.'))
	} finally {
		loading.value = false
	}
}

onMounted(async () => {
	try {
		loading.value = true
		await Promise.all([fetchProducts(), fetchUnitOptions(), fetchCategoryOptions()])
	} catch (error) {
		ElMessage.error(getApiErrorMessage(error, 'Không thể tải dữ liệu sản phẩm.'))
	} finally {
		loading.value = false
	}
})

onUnmounted(() => {
	if (productSearchTimer) {
		clearTimeout(productSearchTimer)
	}
})
</script>
<template>
	<div class="unit-list-view">
		<section class="product-page-header">
			<div class="product-page-header__content">
				<div class="product-page-header__icon" aria-hidden="true">
					<el-icon><Box /></el-icon>
				</div>
				<div>
					<h1>Danh mục sản phẩm</h1>
					<p>Quản lý danh sách sản phẩm trong kho hàng.</p>
				</div>
			</div>
			<el-button
				type="primary"
				class="product-page-header__create"
				:icon="Plus"
				@click="handleOpenCreateModal"
			>
				Thêm mới
			</el-button>
		</section>

		<section class="product-filter-card">
			<div class="product-filter-card__header">
				<div class="product-filter-card__title">
					<el-icon><Filter /></el-icon>
					<span>Bộ lọc tìm kiếm</span>
				</div>
			</div>
			<el-form
				class="product-filter-form"
				label-position="top"
				@submit.prevent="handleSearch"
			>
				<el-form-item class="product-filter-form__item">
					<template #label>
						<span class="product-filter-form__label"><el-icon><Box /></el-icon>Tên sản phẩm</span>
					</template>
					<el-input
						v-model="searchForm.name"
						placeholder="Nhập tên sản phẩm"
						clearable
						@input="scheduleProductSearch"
						@clear="handleProductSearchClear"
					/>
				</el-form-item>
				<el-form-item class="product-filter-form__item">
					<template #label>
						<span class="product-filter-form__label"><el-icon><Files /></el-icon>Trạng thái</span>
					</template>
					<el-select
						v-model="searchForm.is_active"
						placeholder="Chọn trạng thái"
						clearable
						@change="scheduleProductSearch"
						@clear="handleProductSearchClear"
					>
						<el-option label="Hoạt động" :value="true" />
						<el-option label="Ngừng hoạt động" :value="false" />
					</el-select>
				</el-form-item>
				<div class="product-filter-form__actions">
					<el-button type="primary" :icon="Search" native-type="submit">Tìm kiếm</el-button>
					<el-button :icon="Refresh" @click="handleReset">Đặt lại</el-button>
				</div>
			</el-form>
		</section>

		<section class="product-table-card">
			<div class="product-table-card__header">
				<div class="product-table-card__title">
					<el-icon><List /></el-icon>
					<span>Danh sách sản phẩm</span>
					<span class="product-table-card__total">Tổng: {{ pagination.total }} sản phẩm</span>
				</div>
				<div class="product-table-card__page-size">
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
				:data="products"
				:columns="columns"
				:loading="loading"
				:pagination="pagination"
				@action="handleAction"
				@page-change="handlePageChange"
			>
				<template #cell-name="{ value }">
					<span class="product-table__name">
						<span class="product-table__name-icon"><el-icon><Box /></el-icon></span>
						<span>{{ displayValue(value) }}</span>
					</span>
				</template>
				<template #cell-sku="{ value }">{{ displayValue(value) }}</template>
				<template #cell-unit_name="{ value }">
					<span class="product-table__unit">{{ displayValue(value) }}</span>
				</template>
				<template #cell-category_name="{ value }">{{ displayValue(value) }}</template>
				<template #cell-is_active="{ value }">
					<span
						class="product-table__status"
						:class="String(value).toLowerCase() === 'hoạt động' ? 'is-active' : 'is-inactive'"
					>
						<span class="product-table__status-dot" />
						{{ String(value).toLowerCase() === 'hoạt động' ? 'Hoạt động' : 'Không hoạt động' }}
					</span>
				</template>
				<template #cell-created_at="{ value }">
					<span class="product-table__date">
						<el-icon><Calendar /></el-icon>{{ formatCreatedDate(value) }}
					</span>
				</template>
				<template #cell-actions="{ row }">
					<div class="product-table__actions">
						<el-button link type="primary" :icon="View" @click="handleAction({ key: 'view', row })">
							Xem
						</el-button>
						<el-dropdown trigger="click" @command="(command) => handleAction({ key: command, row })">
							<el-button :icon="MoreFilled" circle plain aria-label="Thao tác sản phẩm" />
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
			<div class="product-table-card__footer">
				<span>
					Hiển thị
					{{ pagination.total ? (pagination.page - 1) * pagination.pageSize + 1 : 0 }}
					-
					{{ Math.min(pagination.page * pagination.pageSize, pagination.total) }}
					trong tổng số {{ pagination.total }} sản phẩm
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
					? 'Tạo mới sản phẩm'
					: modalMode === 'edit'
						? 'Cập nhật sản phẩm'
						: 'Chi tiết sản phẩm'
			"
			variant="metadata"
			subtitle="Tạo và quản lý sản phẩm trong kho hàng."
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

					<el-form-item label="Đơn vị">
						<span class="unit-text">{{ form?.unit_name }}</span>
					</el-form-item>

					<el-form-item label="Nhóm sản phẩm">
						<span class="unit-text">{{ form?.category_name }}</span>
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

					<el-form-item label="Mã sản phẩm(SKU)">
						<el-input
							v-model="form.sku"
							autocomplete="off"
							:disabled="modalMode === 'edit'"
						/>
					</el-form-item>

					<el-form-item label="Mô tả">
						<el-input v-model="form.description" autocomplete="off" />
					</el-form-item>

					<el-form-item label="Đơn vị">
						<el-select v-model="form.unit_id">
							<el-option
								v-for="unit in unitOptions"
								:key="unit.id"
								:label="unit.name"
								:value="unit.id"
							/>
						</el-select>
					</el-form-item>

					<el-form-item label="Nhóm sản phẩm">
						<el-select v-model="form.category_id">
							<el-option
								v-for="category in categoryOptions"
								:key="category.id"
								:label="category.name"
								:value="category.id"
							/>
						</el-select>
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

.product-page-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--space-6);
	margin-bottom: var(--space-6);
}

.product-page-header__content {
	display: flex;
	align-items: center;
	gap: var(--space-4);
	min-width: 0;
}

.product-page-header__icon {
	display: grid;
	width: 64px;
	height: 64px;
	flex: 0 0 64px;
	place-items: center;
	border-radius: 16px;
	background: #dbeafe;
	color: var(--color-primary);
}

.product-page-header__icon :deep(.el-icon) {
	font-size: 34px;
}

.product-page-header h1 {
	margin: 0;
	color: var(--color-text-primary);
	font-size: var(--font-size-page-title);
	font-weight: var(--font-weight-bold);
	line-height: 1.25;
}

.product-page-header p {
	margin: var(--space-2) 0 0;
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
	line-height: 1.5;
}

.product-page-header__create {
	min-width: 132px;
	height: 44px;
	border-radius: var(--radius-button);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-semibold);
}

.product-filter-card {
	margin-bottom: var(--space-6);
	padding: var(--space-4);
	border: 1px solid var(--color-border);
	border-radius: var(--radius-card);
	background: var(--color-surface);
	box-shadow: var(--shadow-card);
}

.product-filter-card__header {
	margin-bottom: var(--space-4);
	padding: var(--space-3) var(--space-4);
	min-height: 48px;
	box-sizing: border-box;
	border-radius: var(--radius-input);
	background: #eff6ff;
}

.product-filter-card__title {
	display: inline-flex;
	align-items: center;
	gap: var(--space-3);
	color: var(--color-text-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-bold);
}

.product-filter-card__title :deep(.el-icon) {
	color: var(--color-primary);
	font-size: 20px;
}

.product-filter-form {
	display: grid;
	grid-template-columns: minmax(280px, 1fr) minmax(260px, 0.8fr) minmax(240px, 0.78fr);
	gap: var(--space-4);
	align-items: end;
}

.product-filter-form__item {
	min-width: 0;
	margin-bottom: 0;
}

.product-filter-form__item :deep(.el-input),
.product-filter-form__item :deep(.el-select) {
	width: 100%;
}

.product-filter-form__label {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	color: var(--color-text-primary);
	font-size: 14px;
	font-weight: var(--font-weight-semibold);
}

.product-filter-form__label :deep(.el-icon) {
	color: var(--color-text-primary);
	font-size: 16px;
}

.product-filter-form__item :deep(.el-form-item__label) {
	padding-bottom: 8px;
}

.product-filter-form__item :deep(.el-input__wrapper),
.product-filter-form__item :deep(.el-select__wrapper) {
	height: 40px;
	min-height: 40px;
	border-radius: 5px;
}

.product-filter-form__actions {
	display: flex;
	justify-content: flex-end;
	gap: var(--space-3);
}

.product-filter-form__actions :deep(.el-button) {
	min-width: 96px;
	height: 40px;
	border-radius: 5px;
	font-size: 12px;
}

.product-table-card {
	padding: var(--space-4);
	border: 1px solid var(--color-border);
	border-radius: var(--radius-card);
	background: var(--color-surface);
	box-shadow: var(--shadow-card);
}

.product-table-card__header,
.product-table-card__footer {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: var(--space-4);
}

.product-table-card__header {
	margin-bottom: var(--space-4);
}

.product-table-card__title,
.product-table-card__page-size {
	display: inline-flex;
	align-items: center;
	gap: var(--space-3);
}

.product-table-card__title {
	color: var(--color-text-primary);
	font-size: var(--font-size-page-title);
	font-weight: var(--font-weight-bold);
}

.product-table-card__title > :deep(.el-icon) {
	color: var(--color-primary);
	font-size: 28px;
}

.product-table-card__total {
	padding: 8px 16px;
	border-radius: var(--radius-badge);
	background: var(--color-primary-subtle);
	color: var(--color-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-semibold);
}

.product-table-card__page-size {
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
}

.product-table-card__page-size :deep(.el-select) {
	width: 144px;
}

.product-table-card__page-size :deep(.el-select__wrapper) {
	height: 40px;
	min-height: 40px;
	border-radius: var(--radius-input);
}

.product-table-card :deep(.app-table__scroll) {
	border: 1px solid var(--color-border);
	border-radius: var(--radius-input);
}

.product-table-card :deep(.app-table__pagination) {
	display: none;
}

.product-table-card :deep(.app-table__table) {
	min-width: 0;
}

.product-table-card :deep(.app-table__table .el-table__header-wrapper th.el-table__cell) {
	height: 48px;
	padding: 12px 14px;
	background: var(--color-primary-subtle);
	color: var(--color-text-primary);
	font-size: var(--font-size-body);
	font-weight: var(--font-weight-bold);
}

.product-table-card :deep(.app-table__table .el-table__body-wrapper td.el-table__cell) {
	height: 64px;
	padding: 12px 14px;
	font-size: var(--font-size-body);
	white-space: normal;
	overflow-wrap: anywhere;
}

.product-table-card :deep(.app-table__table .el-table__body tr:nth-child(even) > td.el-table__cell) {
	background: #f8fafc;
}

.product-table-card :deep(.app-table__table .el-table__body tr:hover > td.el-table__cell) {
	background: var(--color-primary-subtle);
}

.product-table__name,
.product-table__date {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
}

.product-table__name {
	align-items: flex-start;
}

.product-table__name-icon {
	display: inline-grid;
	width: 32px;
	height: 32px;
	flex: 0 0 32px;
	place-items: center;
	border-radius: var(--radius-input);
	background: var(--color-primary-subtle);
	color: var(--color-primary);
}

.product-table__unit {
	display: inline-flex;
	padding: 6px 12px;
	border-radius: var(--radius-badge);
	background: #dbeafe;
	color: var(--color-primary);
	font-weight: var(--font-weight-semibold);
	white-space: nowrap;
}

.product-table__status {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	padding: 8px 14px;
	border-radius: var(--radius-badge);
	font-weight: var(--font-weight-semibold);
	white-space: nowrap;
}

.product-table__status.is-active {
	background: #dcfce7;
	color: #15803d;
}

.product-table__status.is-inactive {
	background: var(--color-border-subtle);
	color: var(--color-text-secondary);
}

.product-table__status-dot {
	width: 10px;
	height: 10px;
	border-radius: 50%;
	background: currentColor;
}

.product-table__date :deep(.el-icon) {
	flex: 0 0 auto;
	color: var(--color-text-primary);
	font-size: 20px;
}

.product-table__date {
	white-space: nowrap;
}

.product-table__actions {
	display: inline-flex;
	align-items: center;
	gap: var(--space-2);
	white-space: nowrap;
}

.product-table__actions :deep(.el-button) {
	margin-left: 0;
	padding: 4px;
	font-size: var(--font-size-caption);
	font-weight: var(--font-weight-semibold);
}

.product-table-card__footer {
	margin-top: var(--space-6);
	color: var(--color-text-secondary);
	font-size: var(--font-size-body);
}

.product-table-card__footer :deep(.el-pagination) {
	gap: var(--space-1);
}

.product-table-card__footer :deep(.el-pagination button),
.product-table-card__footer :deep(.el-pagination .el-pager li) {
	min-width: 40px;
	height: 40px;
	border: 1px solid var(--color-border);
	border-radius: var(--radius-input);
	background: var(--color-surface);
}

.product-table-card__footer :deep(.el-pagination .el-pager li.is-active) {
	border-color: var(--color-primary);
	background: var(--color-primary);
}

@media (max-width: 768px) {
	.product-page-header {
		align-items: stretch;
		flex-direction: column;
		gap: var(--space-4);
	}

	.product-page-header__content {
		align-items: flex-start;
	}

	.product-page-header__create {
		width: 100%;
	}

	.product-filter-card {
		padding: var(--space-3);
	}

	.product-filter-form {
		grid-template-columns: 1fr;
		gap: var(--space-3);
	}

	.product-filter-form__actions {
		justify-content: stretch;
	}

	.product-filter-form__actions :deep(.el-button) {
		flex: 1 1 0;
		min-width: 0;
	}

	.product-table-card {
		padding: var(--space-3);
	}

	.product-table-card :deep(.app-table__table) {
		min-width: 1280px;
	}

	.product-table-card__header,
	.product-table-card__footer {
		align-items: flex-start;
		flex-direction: column;
	}

	.product-table-card__page-size,
	.product-table-card__page-size :deep(.el-select) {
		width: 100%;
	}

	.product-table-card__footer :deep(.el-pagination) {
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
